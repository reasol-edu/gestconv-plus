<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Las páginas de importar un catálogo comparten plantilla (admin/_catalog_import): cada una con su título, su vuelta y su token. */
class CatalogImportPagesTest extends ControllerTestCase
{
    /** @return iterable<string, array{string, string, string}> ruta, prefijo de traducción, ruta de la lista */
    public static function pages(): iterable
    {
        yield 'vías de comunicación' => ['metodos-comunicacion/import', 'communication_method', 'metodos-comunicacion'];
        yield 'tipos de nota' => ['tipos-notas/import', 'daily_note_type', 'tipos-notas'];
        yield 'motivos de salida' => ['motivos-salida/import', 'exit_reason', 'motivos-salida'];
        yield 'puestos de guardia' => ['puestos-guardia/import', 'guard_post', 'puestos-guardia'];
        yield 'conductas' => ['conductas/import', 'behavior', 'conductas'];
        yield 'ubicaciones' => ['ubicaciones/import', 'location', 'ubicaciones'];
        yield 'recursos' => ['recursos/import', 'resource_catalog', 'recursos'];
        yield 'medidas' => ['sanciones/medidas/import', 'sanction_measure', 'sanciones/medidas'];
        yield 'tipos de actividad' => ['tipos-actividad/import', 'school_event_type', 'tipos-actividad'];
        yield 'tramos horarios' => ['tramos-horarios/importar', 'time_slot', 'tramos-horarios'];
    }

    #[DataProvider('pages')]
    public function testTheImportPageShowsItsCatalog(string $path, string $key, string $listPath): void
    {
        $admin  = (new Teacher(new PersonName('Admin', 'User')))->setUsername('admin.import')->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $this->persist($admin, $centre, $year);
        $this->loginAs($admin, $centre);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/' . $path);

        self::assertResponseIsSuccessful();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        \assert($translator instanceof TranslatorInterface);
        self::assertSame($translator->trans($key . '.import.title', [], 'admin'), trim($crawler->filter('h1')->text()));
        self::assertCount(1, $crawler->filter('input[name="_token"]'));
        self::assertGreaterThan(0, $crawler->filter('a[href$="/centro/' . $centreId . '/' . $listPath . '"]')->count(), 'Cancelar vuelve a la lista del catálogo.');
    }
}
