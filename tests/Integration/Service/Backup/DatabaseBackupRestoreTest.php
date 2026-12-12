<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\SettingFile;
use App\Entity\Teacher;
use App\Service\Backup\BackupException;
use App\Service\Backup\BackupManifest;
use App\Service\Backup\DatabaseBackup;
use App\Service\Backup\DatabaseRestore;
use App\Service\Backup\SchemaMigrator;
use App\Service\Backup\SchemaTouchedException;
use App\Tests\Integration\RepositoryTestCase;
use App\Tests\Support\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Symfony\Component\Uid\Uuid;

/** Copia de seguridad portable y su restauración (SQLite, la base de datos de los tests). */
class DatabaseBackupRestoreTest extends RepositoryTestCase
{
    use \App\Tests\Support\BackupMessages;

    private DatabaseBackup $backup;
    private DatabaseRestore $restore;
    private Connection $db;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        /** @var DatabaseBackup $backup */
        $backup = self::getContainer()->get(DatabaseBackup::class);
        /** @var DatabaseRestore $restore */
        $restore = self::getContainer()->get(DatabaseRestore::class);
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.default_connection');

        $this->backup  = $backup;
        $this->restore = $restore;
        $this->db      = $db;
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testTheBackupLooksInsideTheDatabaseAndKeepsTheMessageQueueApart(): void
    {
        $this->world();
        // La tabla de la cola de mensajes ya existe en el esquema de pruebas.
        $this->emptyQueue();
        $this->queue('correo pendiente');

        $path     = $this->zipPath();
        $manifest = $this->backup->create($path);

        self::assertSame(BackupManifest::FORMAT, $manifest->format);
        self::assertSame(TestDatabase::platform($this->db), $manifest->platform);
        self::assertSame(1, $manifest->tables['educational_centre']['rows']);
        self::assertSame(1, $manifest->tables['academic_year']['rows']);
        self::assertSame(1, $manifest->tables['group_tutor']['rows'], 'Las tablas de unión sin entidad también entran.');
        self::assertSame(1, $manifest->tables['setting_file']['rows']);
        self::assertArrayNotHasKey('messenger_messages', $manifest->tables, 'La cola no es una tabla de datos: va aparte, porque restaurarla reenviaría correos ya enviados.');
        self::assertSame(['doctrine_migration_versions'], $manifest->excluded);
        self::assertSame(1, $manifest->messageCount());
        self::assertSame(1, $manifest->tables['teacher']['rows']);

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        self::assertNotFalse($zip->locateName('manifest.json'));
        self::assertNotFalse($zip->locateName('data/academic_year.ndjson'));
        self::assertNotFalse($zip->locateName('data/messenger_messages.ndjson'));
        $zip->close();

        // El manifiesto del .zip lo dice igual al leerlo.
        self::assertSame(1, $this->restore->readManifest($path)->messageCount());
    }

    public function testARestoreLeavesTheCurrentQueueAloneUnlessTheMessagesAreRequested(): void
    {
        $this->world();
        $this->emptyQueue();
        $this->queue('de la copia');
        $zip = $this->zipPath();
        $this->backup->create($zip);

        // Después de la copia salió ese correo y se puso en cola otro.
        $this->emptyQueue();
        $this->queue('posterior');

        $restored = $this->restore->restore($zip);
        self::assertSame(['posterior'], $this->queueBodies(), 'Por defecto la cola actual se deja como está.');
        self::assertArrayNotHasKey('messenger_messages', $restored);

        $restored = $this->restore->restore($zip, null, false, true);
        self::assertSame(['de la copia'], $this->queueBodies(), 'Con los mensajes, los de la copia sustituyen a los de ahora.');
        self::assertSame(1, $restored['messenger_messages']);

        // Restaurar otra vez la misma copia con los mensajes no los duplica…
        $this->restore->restore($zip, null, false, true);
        self::assertSame(['de la copia'], $this->queueBodies());

        // …y la cola sigue siendo utilizable (en PostgreSQL, la secuencia está detrás del mayor id).
        $this->queue('nuevo');
        self::assertSame(['de la copia', 'nuevo'], $this->queueBodies());
    }

    public function testACopyWithoutMessagesIgnoresTheRequestToRestoreThem(): void
    {
        $this->world();
        $this->emptyQueue();
        $this->queue('de la copia');
        $zip = $this->zipPath();
        $this->backup->create($zip);

        // Una copia hecha con una versión que no guardaba la cola: sin `messages` en el manifiesto ni fichero.
        $old = $this->withoutMessages($zip);
        self::assertSame(0, $this->restore->readManifest($old)->messageCount());

        $this->emptyQueue();
        $this->queue('actual');
        $restored = $this->restore->restore($old, null, false, true);

        self::assertSame(['actual'], $this->queueBodies());
        self::assertArrayNotHasKey('messenger_messages', $restored);
    }

    public function testRebuildingTheSchemaKeepsTheCurrentQueueOrReplacesItWithTheCopysOne(): void
    {
        /** @var SchemaMigrator $migrator */
        $migrator = self::getContainer()->get(SchemaMigrator::class);

        $migrator->rebuildAt('DoctrineMigrations\Version20260101000084');
        $this->queue('de la copia antigua');
        $path = $this->zipPath();
        $this->backup->create($path);

        // La base de datos pasa a la última migración, con otros mensajes en cola.
        $migrator->migrateToLatest();
        $this->emptyQueue();
        $this->queue('actual 1');
        $this->queue('actual 2');

        // Sin pedir los mensajes: reconstruir el esquema borra la tabla, pero la cola de ahora vuelve a ella.
        self::assertTrue($this->restore->needsRebuild($this->restore->readManifest($path)));
        $this->restore->restore($path);
        self::assertSame($migrator->latest(), $this->db->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions'));
        self::assertSame(['actual 1', 'actual 2'], $this->queueBodies());

        // Pidiéndolos: la cola es la de la copia.
        $this->restore->restore($path, null, false, true);
        self::assertSame(['de la copia antigua'], $this->queueBodies());
    }

    public function testARestoreBringsEverythingBackIncludingBinariesAndRawByteIds(): void
    {
        $w   = $this->world();
        $zip = $this->zipPath();
        $this->backup->create($zip);

        // Cambios posteriores a la copia: se borra un docente y un fichero, se crea otro centro.
        $groupId = $w['group']->getId();
        $fileId  = $w['file']->getId();
        $other   = (new EducationalCentre())->setCode('41009999')->setName('Otro')->setCity('Cádiz');
        $this->persist($other);
        $this->em->remove($w['file']);
        $this->em->remove($w['group']);
        $this->flush();

        $restored = $this->restore->restore($zip);
        $this->em->clear();

        self::assertSame(1, $restored['group']);
        if (TestDatabase::platform($this->db) === 'sqlite') {
            // Como los guarda Doctrine en SQLite: un texto con los 16 bytes del UUID (no un BLOB).
            self::assertSame('text', $this->db->fetchOne('SELECT typeof(id) FROM "group"'));
        }

        self::assertSame(1, $restored['educational_centre'], 'La restauración vacía lo que no estaba en la copia.');
        self::assertNull($this->em->getRepository(EducationalCentre::class)->findOneBy(['code' => '41009999']));

        // Los ids de SQLite son 16 bytes en bruto: si se hubieran restaurado como BLOB, find() no los encontraría.
        $centre = $this->em->getRepository(EducationalCentre::class)->findOneBy(['code' => '41000001']);
        self::assertNotNull($centre);
        self::assertTrue($w['centre']->getId()->equals($centre->getId()));
        $group = $this->em->find(Group::class, $groupId);
        self::assertNotNull($group, 'Un grupo borrado después de la copia vuelve, y se encuentra por su id.');
        self::assertCount(1, $group->getTutors(), 'La tabla de unión group_tutor vuelve.');

        $file = $this->em->find(SettingFile::class, $fileId);
        self::assertNotNull($file);
        self::assertSame($w['bytes'], $file->getContent(), 'Los binarios vuelven idénticos.');
        self::assertNotNull($centre->getActiveAcademicYear(), 'Las referencias circulares (centro ↔ curso) vuelven.');

        // Lo restaurado es utilizable: se puede guardar algo que lo referencia.
        $next = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($next);
        self::assertNotNull($this->em->getRepository(AcademicYear::class)->findOneBy(['name' => '2026-2027']));
    }

    public function testAFailedRestoreChangesNothing(): void
    {
        $this->world();
        $zip = $this->zipPath();
        $this->backup->create($zip);

        // Se corrompe una fila de la copia.
        $broken = $this->zipPath();
        $this->corruptRows($zip, $broken, 'academic_year');

        $this->persist((new EducationalCentre())->setCode('41009999')->setName('Otro')->setCity('Cádiz'));
        $before = (int) $this->db->fetchOne('SELECT COUNT(*) FROM educational_centre');

        try {
            $this->restore->restore($broken);
            self::fail('Debería haber fallado.');
        } catch (BackupException $e) {
            self::assertStringContainsString('no se ha cambiado nada', $this->text($e));
        }

        self::assertSame($before, (int) $this->db->fetchOne('SELECT COUNT(*) FROM educational_centre'), 'La transacción deshace el vaciado.');
    }

    public function testACopyOfAnotherPlatformOrSchemaIsRefusedBeforeTouchingAnything(): void
    {
        $this->world();
        $this->db->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) PRIMARY KEY, executed_at TIMESTAMP NULL, execution_time INTEGER)');
        // Como parámetro: en MySQL la barra invertida de un literal SQL es un carácter de escape.
        $this->db->executeStatement('INSERT INTO doctrine_migration_versions (version) VALUES (?)', ['DoctrineMigrations\Version20260101000083']);

        $manifest = $this->backup->create($this->zipPath());
        self::assertSame('DoctrineMigrations\Version20260101000083', $manifest->schemaVersion);
        self::assertSame([], $this->restore->problems($manifest));

        $here          = TestDatabase::platform($this->db);
        $otherPlatform = new BackupManifest(1, '1.0.0', $manifest->schemaVersion, TestDatabase::otherPlatform($this->db), $manifest->createdAt, $manifest->tables, []);
        self::assertStringContainsString('misma plataforma', $this->text($this->restore->problems($otherPlatform)));

        // Una copia de una migración anterior que la aplicación conoce se admite (se reconstruye el esquema y se migra después).
        $older = new BackupManifest(1, '1.30.0', 'DoctrineMigrations\Version20260101000079', $here, $manifest->createdAt, $manifest->tables, []);
        self::assertSame([], $this->restore->problems($older));
        self::assertTrue($this->restore->needsRebuild($older));
        self::assertFalse($this->restore->needsRebuild($manifest));

        // Una de una migración que esta aplicación no trae (de una versión posterior) se rechaza antes de tocar nada.
        $newer = new BackupManifest(1, '9.0.0', 'DoctrineMigrations\Version29990101000000', $here, $manifest->createdAt, $manifest->tables, []);
        $text  = $this->text($this->restore->problems($newer));
        self::assertStringContainsString('no conoce', $text);
        self::assertStringContainsString('9.0.0', $text);

        $withoutTable = $manifest->tables;
        unset($withoutTable['group_tutor']);
        self::assertStringContainsString('group_tutor', $this->text($this->restore->problems(new BackupManifest(1, '1', $manifest->schemaVersion, $here, $manifest->createdAt, $withoutTable, []))));

        $before = (int) $this->db->fetchOne('SELECT COUNT(*) FROM educational_centre');
        try {
            $this->restore->restore($this->zipWithManifest($newer));
            self::fail('Debería rechazarse.');
        } catch (BackupException $e) {
            self::assertNotInstanceOf(SchemaTouchedException::class, $e);
        }
        self::assertSame($before, (int) $this->db->fetchOne('SELECT COUNT(*) FROM educational_centre'), 'No se ha tocado nada.');
    }

    public function testACopyOfAnOlderMigrationIsRestoredRebuildingTheSchemaAndMigratingUpToTheLatest(): void
    {
        /** @var SchemaMigrator $migrator */
        $migrator = self::getContainer()->get(SchemaMigrator::class);

        // Esquema en la migración anterior a las copias automáticas (085), con sus datos sembrados, y copia de él.
        $old = 'DoctrineMigrations\Version20260101000084';
        $migrator->rebuildAt($old);
        self::assertSame($old, $this->db->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions'));
        self::assertSame(0, $this->countDefinition('backup.auto_policy'));
        $this->db->executeStatement("INSERT INTO educational_centre (id, code, name, city) VALUES (?, '41000009', 'IES Antiguo', 'Cádiz')", [$this->newId()]);
        $definitions = (int) $this->db->fetchOne('SELECT COUNT(*) FROM setting_definition');

        $path     = $this->zipPath();
        $manifest = $this->backup->create($path);
        self::assertSame($old, $manifest->schemaVersion);

        // La base de datos pasa a la última migración (con otros datos): la copia ya es «antigua».
        $migrator->migrateToLatest();
        $this->db->executeStatement("INSERT INTO educational_centre (id, code, name, city) VALUES (?, '41000010', 'IES Nuevo', 'Huelva')", [$this->newId()]);
        self::assertTrue($this->restore->needsRebuild($manifest));
        self::assertSame([], $this->restore->problems($manifest));

        $restored = $this->restore->restore($path);

        self::assertGreaterThan(0, $restored['setting_definition']);
        self::assertSame($migrator->latest(), $this->db->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions'), 'Después de restaurar se migra hasta la última.');
        self::assertSame(['IES Antiguo'], $this->db->fetchFirstColumn('SELECT name FROM educational_centre'), 'Están los datos de la copia, no los de antes.');
        self::assertSame(1, $this->countDefinition('backup.auto_policy'), 'Las migraciones posteriores se han aplicado.');
        // Hasta la última: la 089 cambia los ~45 ajustes de encabezado por tipo de informe por los únicos.
        self::assertSame(1, $this->countDefinition('reports.document_header'));
        self::assertSame(0, $this->countDefinition('reports.incident_header_left'));
        self::assertNotSame($definitions, (int) $this->db->fetchOne('SELECT COUNT(*) FROM setting_definition'));
    }

    public function testAFailureAfterRebuildingTheSchemaIsReportedAsTouched(): void
    {
        /** @var SchemaMigrator $migrator */
        $migrator = self::getContainer()->get(SchemaMigrator::class);
        $old      = 'DoctrineMigrations\Version20260101000084';
        $migrator->rebuildAt($old);

        $path = $this->zipPath();
        $this->backup->create($path);
        $migrator->migrateToLatest();
        $this->corruptRows($path, $copy = $this->tmpFile(), 'setting_definition');

        try {
            $this->restore->restore($copy);
            self::fail('Debería fallar.');
        } catch (SchemaTouchedException $e) {
            self::assertStringContainsString('estado intermedio', $this->text($e));
        }

        // Con la copia buena y `rebuild`, se vuelve a un estado coherente.
        $this->restore->restore($path, null, true);
        self::assertSame($migrator->latest(), $this->db->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions'));
    }

    public function testAFileThatIsNotACopyIsRejected(): void
    {
        $notZip = $this->tmpFile();
        file_put_contents($notZip, 'esto no es un zip');
        try {
            $this->restore->readManifest($notZip);
            self::fail();
        } catch (BackupException $e) {
            self::assertStringContainsString('zip', $this->text($e));
        }

        $empty = $this->tmpFile();
        $zip   = new \ZipArchive();
        $zip->open($empty, \ZipArchive::OVERWRITE | \ZipArchive::CREATE);
        $zip->addFromString('otra-cosa.txt', 'x');
        $zip->close();
        $this->expectException(BackupException::class);
        $this->restore->readManifest($empty);
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /** Un id para insertar a mano: binario en MySQL (BINARY(16)) y texto en las demás. */
    private function emptyQueue(): void
    {
        $this->db->executeStatement('DELETE FROM messenger_messages');
    }

    private function queue(string $body): void
    {
        $this->db->executeStatement(
            "INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, '[]', 'default', '2026-01-01 00:00:00', '2026-01-01 00:00:00')",
            [$body],
        );
    }

    /** @return list<string> */
    private function queueBodies(): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT body FROM messenger_messages ORDER BY id'));
    }

    /** Una copia de `$from` como la harían las versiones que no guardaban la cola de mensajes. */
    private function withoutMessages(string $from): string
    {
        $to = $this->tmpFile();
        copy($from, $to);

        $zip = new \ZipArchive();
        $zip->open($to);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        unset($manifest['messages']);
        $manifest['excluded'] = ['messenger_messages', 'doctrine_migration_versions'];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $zip->deleteName('data/messenger_messages.ndjson');
        $zip->close();

        return $to;
    }

    private function newId(): string
    {
        return $this->db->getDatabasePlatform() instanceof AbstractMySQLPlatform ? Uuid::v7()->toBinary() : Uuid::v7()->toRfc4122();
    }

    private function countDefinition(string $key): int
    {
        return (int) $this->db->fetchOne(sprintf('SELECT COUNT(*) FROM setting_definition WHERE %s = ?', $this->db->quoteSingleIdentifier('key')), [$key]);
    }

    /** @return array{centre: EducationalCentre, group: Group, file: SettingFile, bytes: string} */
    private function world(): array
    {
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Uno')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $teacher = (new Teacher(new PersonName('Ana', 'López')))->setUsername('ana.lopez')->setPassword('x');
        $course  = (new Course())->setName('DAW')->setAcademicYear($year);
        $group   = (new Group())->setName('1A')->setCourse($course)->addTutor($teacher);

        // Bytes que no son UTF-8 válido (cabecera PNG).
        $bytes = "\x89PNG\r\n\x1a\n\x00\xff\xfe" . random_bytes(32);
        $file  = new SettingFile(hash('sha256', $bytes), $bytes, 'image/png', strlen($bytes));

        $this->persist($centre, $year, $teacher, $course, $group, $file);

        return ['centre' => $centre, 'group' => $group, 'file' => $file, 'bytes' => $bytes];
    }

    private function tmpFile(): string
    {
        $path = sys_get_temp_dir() . '/gc-test-' . bin2hex(random_bytes(5)) . '.zip';
        $this->tmpFiles[] = $path;

        return $path;
    }

    private function zipPath(): string
    {
        return $this->tmpFile();
    }

    /** Copia `$from` a `$to` con basura en una de las tablas. */
    private function corruptRows(string $from, string $to, string $table): void
    {
        copy($from, $to);
        $zip = new \ZipArchive();
        $zip->open($to);
        $zip->addFromString('data/' . $table . '.ndjson', "{esto no es json\n");
        $zip->close();
    }

    private function zipWithManifest(BackupManifest $manifest): string
    {
        $path = $this->tmpFile();
        $zip  = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode($manifest->toArray(), JSON_THROW_ON_ERROR));
        $zip->close();

        return $path;
    }
}
