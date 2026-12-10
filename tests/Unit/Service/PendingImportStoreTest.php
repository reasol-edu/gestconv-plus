<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\PendingImportStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** El fichero de una importación entre la vista previa y la confirmación: privado, ligado a la sesión y con caducidad. */
class PendingImportStoreTest extends TestCase
{
    private string $tmp;
    private PendingImportStore $store;
    private Session $session;

    protected function setUp(): void
    {
        $this->tmp     = sys_get_temp_dir() . '/gc-pending-' . bin2hex(random_bytes(4));
        $this->store   = new PendingImportStore($this->tmp);
        $this->session = new Session(new MockArraySessionStorage());
    }

    protected function tearDown(): void
    {
        foreach ([$this->store->directory(), $this->tmp . '/student-imports', $this->tmp] as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                is_file($file) && unlink($file);
            }
            is_dir($dir) && rmdir($dir);
        }
    }

    public function testWhatIsSavedIsReadBackOnlyFromTheSameSession(): void
    {
        $id = $this->store->save($this->session, 'students', 'contenido');

        self::assertSame('contenido', $this->store->read($this->session, 'students', $id));
        self::assertNull($this->store->read(new Session(new MockArraySessionStorage()), 'students', $id), 'Otra sesión no lo ve.');
        self::assertNull($this->store->read($this->session, 'teachers', $id), 'Ni otro tipo de importación.');
    }

    public function testFolderAndFileAreOnlyReadableByTheServerUser(): void
    {
        $this->store->save($this->session, 'students', 'x');

        self::assertSame('0700', substr(sprintf('%o', fileperms($this->store->directory())), -4));
        $files = glob($this->store->directory() . '/*') ?: [];
        self::assertCount(1, $files);
        self::assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));
    }

    public function testTakeDeletesTheFileAndCannotBeRepeated(): void
    {
        $id = $this->store->save($this->session, 'students', 'x');

        self::assertSame('x', $this->store->take($this->session, 'students', $id));
        self::assertNull($this->store->take($this->session, 'students', $id));
        self::assertSame([], glob($this->store->directory() . '/*') ?: []);
    }

    public function testIdsThatAreNotUuidsAreRefused(): void
    {
        $this->store->save($this->session, 'students', 'x');
        $this->session->set('pending_import.students', '../../etc/passwd');

        self::assertNull($this->store->read($this->session, 'students', '../../etc/passwd'));
    }

    public function testAFileOlderThanAnHourHasExpiredAndIsPurgedOnTheNextSave(): void
    {
        $id   = $this->store->save($this->session, 'students', 'viejo');
        $file = (glob($this->store->directory() . '/*') ?: [])[0];
        touch($file, time() - PendingImportStore::TTL_SECONDS - 60);

        self::assertNull($this->store->read($this->session, 'students', $id), 'Caducado: ya no se puede confirmar.');

        $this->store->save(new Session(new MockArraySessionStorage()), 'offer', 'nuevo');

        self::assertFileDoesNotExist($file);
    }

    public function testFilesLeftInTheFoldersOfPreviousVersionsArePurgedToo(): void
    {
        mkdir($this->tmp . '/student-imports', 0755, true);
        $old = $this->tmp . '/student-imports/abandonado.csv';
        file_put_contents($old, 'datos de menores');
        touch($old, time() - PendingImportStore::TTL_SECONDS - 60);

        $this->store->save($this->session, 'students', 'x');

        self::assertFileDoesNotExist($old);
    }
}
