<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\LocationOption;
use App\Entity\LocationOptionCategory;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Service\SenecaScheduleXmlImporter;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Importación de los datos básicos del XML de horarios de Séneca: tramos, cursos y grupos, y dependencias. */
class SenecaScheduleImportTest extends ControllerTestCase
{
    private static int $seq = 0;

    // ── lectura del fichero ───────────────────────────────────────────────────

    public function testParseReadsTheCataloguesOfAnIso88591File(): void
    {
        $parsed = $this->importer()->parse($this->xml());

        self::assertNotNull($parsed);
        self::assertSame('2026', $parsed['year']);
        self::assertCount(2, $parsed['shifts']);
        self::assertSame(1, $parsed['defaultShift'], 'la jornada que más dura es la del curso normal');
        self::assertSame([['name' => '1ª hora', 'start' => '08:15', 'end' => '09:15'], ['name' => '2ª hora', 'start' => '09:15', 'end' => '10:15']], $parsed['shifts'][1]['slots']);

        self::assertCount(2, $parsed['courses'], 'los cursos sin unidades no se ofrecen');
        self::assertSame('1º de E.S.O.', $parsed['courses'][0]['name']);
        self::assertSame(['1º ESO'], $parsed['courses'][0]['groups']);
        self::assertSame(['EBEP'], $parsed['courses'][1]['groups']);

        $locations = array_column($parsed['locations'], 'suggested', 'name');
        self::assertSame(['Aseos Alumnos 03' => false, 'Aula01' => true, 'Gimnasio' => true, 'Sala Caldera Gas' => false], $locations);
    }

    public function testParseRejectsWhatIsNotAScheduleExportOrCarriesEntities(): void
    {
        $importer = $this->importer();

        self::assertNull($importer->parse('esto no es xml'));
        self::assertNull($importer->parse('<SERVICIO modulo="ALUMNOS"><BLOQUE_DATOS/></SERVICIO>'));
        self::assertNull($importer->parse('<!DOCTYPE x [<!ENTITY a "b">]><SERVICIO modulo="HORARIOS"/>'));
    }

    // ── flujo completo ────────────────────────────────────────────────────────

    public function testPreviewOffersEverythingAndLeavesUnlikelyLocationsUnchecked(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);

        $preview = $this->upload($w, $this->xml());

        self::assertResponseIsSuccessful();
        self::assertCount(2, $preview->filter('input[name="shift"]'));
        self::assertCount(1, $preview->filter('input[name="shift"][value="1"][checked]'), 'la jornada normal viene marcada');
        self::assertCount(5, $preview->filter('input[name="days[]"][checked]'));
        self::assertCount(2, $preview->filter('input[name="courses[]"][checked]'));
        self::assertCount(4, $preview->filter('input[name="locations[]"]'));
        self::assertCount(2, $preview->filter('input[name="locations[]"][checked]'), 'aseos y sala de caldera vienen sin marcar');
    }

    public function testConfirmImportsTheChosenShiftDaysCoursesAndLocations(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);
        $preview = $this->upload($w, $this->xml());

        $this->confirm($w, $preview, [
            'shift'             => '1',
            'slots'             => [1 => ['0', '1'], 0 => ['0']],
            'days'              => ['0', '1'],
            'courses'           => ['0'],
            'groups'            => [0 => ['0']],
            'locations'         => ['1', '2'],
            'location_category' => 'new',
            'new_category_name' => 'Espacios',
        ]);

        self::assertResponseRedirects();
        $this->em->clear();

        $slots = $this->em->getRepository(TimeSlot::class)->findBy(['academicYear' => $w['year']]);
        self::assertCount(4, $slots, 'dos tramos de la jornada elegida en dos días; los de la otra jornada no se importan');
        self::assertSame(['1ª hora', '1ª hora', '2ª hora', '2ª hora'], $this->sorted(array_map(static fn (TimeSlot $s): string => $s->getName(), $slots)));
        self::assertContains('08:15', array_map(static fn (TimeSlot $s): string => $s->getStartTime()->format('H:i'), $slots));
        self::assertSame([0, 1], $this->sorted(array_unique(array_map(static fn (TimeSlot $s): int => $s->getDayOfWeek(), $slots))));

        $courses = $this->em->getRepository(Course::class)->findBy(['academicYear' => $w['year']]);
        self::assertCount(1, $courses);
        self::assertSame('1º de E.S.O.', $courses[0]->getName());
        self::assertCount(1, $this->em->getRepository(Group::class)->findBy(['course' => $courses[0]]));

        $category = $this->em->getRepository(LocationOptionCategory::class)->findOneBy(['educationalCentre' => $w['centre']]);
        self::assertSame('Espacios', $category?->getName());
        $names = array_map(static fn (LocationOption $l): string => $l->getName(), $this->em->getRepository(LocationOption::class)->findBy(['educationalCentre' => $w['centre']]));
        self::assertSame(['Aula01', 'Gimnasio'], $this->sorted($names));
    }

    public function testImportingTwiceDoesNotDuplicateAnything(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);
        $fields = ['shift' => '1', 'slots' => [1 => ['0', '1']], 'days' => ['0'], 'courses' => ['0', '1'], 'groups' => [0 => ['0'], 1 => ['0']], 'locations' => ['1'], 'location_category' => 'new'];

        $this->confirm($w, $this->upload($w, $this->xml()), $fields);
        $second = $this->upload($w, $this->xml());
        self::assertStringContainsString('Ya existe', $second->html());
        $this->confirm($w, $second, $fields);
        $this->em->clear();

        self::assertCount(2, $this->em->getRepository(TimeSlot::class)->findBy(['academicYear' => $w['year']]));
        self::assertCount(2, $this->em->getRepository(Course::class)->findBy(['academicYear' => $w['year']]));
        self::assertCount(2, $this->em->getRepository(Group::class)->findAll());
        self::assertCount(1, $this->em->getRepository(LocationOption::class)->findBy(['educationalCentre' => $w['centre']]));
    }

    public function testChoosingAGroupImportsItsCourseAndAnExistingCategoryIsReused(): void
    {
        $w        = $this->makeWorld();
        $category = (new LocationOptionCategory())->setEducationalCentre($w['centre'])->setName('Aulas')->setPosition(0);
        $this->persist($category);
        $this->flush();
        $this->loginAs($w['admin'], $w['centre']);

        $this->confirm($w, $this->upload($w, $this->xml()), [
            'groups'            => [1 => ['0']],
            'locations'         => ['1'],
            'location_category' => $category->getId()->toRfc4122(),
        ]);
        $this->em->clear();

        $courses = $this->em->getRepository(Course::class)->findBy(['academicYear' => $w['year']]);
        self::assertSame(['2º F.P.B.'], array_map(static fn (Course $c): string => $c->getName(), $courses));
        self::assertCount(1, $this->em->getRepository(LocationOptionCategory::class)->findBy(['educationalCentre' => $w['centre']]), 'no se crea otra categoría');
        self::assertCount(1, $this->em->getRepository(LocationOption::class)->findBy(['category' => $category->getId()]));
        self::assertCount(0, $this->em->getRepository(TimeSlot::class)->findBy(['academicYear' => $w['year']]), 'sin tramos marcados no se crea ninguno');
    }

    public function testSlotsWithoutAnyDayAreNotImportedAndNothingSelectedKeepsThePreview(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);

        $crawler = $this->confirm($w, $this->upload($w, $this->xml()), ['shift' => '1', 'slots' => [1 => ['0']]]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('al menos un elemento', $crawler->html());
        self::assertCount(0, $this->em->getRepository(TimeSlot::class)->findBy(['academicYear' => $w['year']]));
    }

    public function testInvalidFileExpiredPreviewAndBadCsrf(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);

        $invalid = $this->upload($w, 'no es xml');
        self::assertStringContainsString('no es una exportación de horarios', $invalid->html());

        $preview = $this->upload($w, $this->xml());
        $this->confirm($w, $preview, ['import_id' => '00000000-0000-4000-8000-000000000000', 'courses' => ['0']]);
        self::assertResponseRedirects($this->url($w['centre']));

        $this->client->request('POST', $this->url($w['centre']) . '/confirmar', ['_token' => 'malo', 'import_id' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testImportIsDeniedWhileViewingAPastYear(): void
    {
        $w = $this->makeWorld();
        $this->loginAs($w['admin'], $w['centre']);
        $this->viewPastYear($w['pastYear']);

        $this->client->request('GET', $this->url($w['centre']));

        self::assertResponseStatusCodeSame(403);
    }

    // ── ayudas ────────────────────────────────────────────────────────────────

    /**
     * Un XML mínimo con la estructura de la exportación de Séneca, en ISO-8859-1 como el real.
     */
    private function xml(): string
    {
        $utf8 = <<<'XML'
<?xml version="1.0" encoding="ISO-8859-1"?>
<SERVICIO modulo="HORARIOS" tipo="E" autor="SENECA" fecha="14/12/2026 09:56:57">
  <BLOQUE_DATOS>
    <grupo_datos seq="ANNO_ACADEMICO">
      <dato nombre_dato="C_ANNO">2026</dato>
      <dato nombre_dato="F_INIHORREG">01/09/2026</dato>
      <dato nombre_dato="F_FINHORREG">31/08/2027</dato>
    </grupo_datos>
    <grupo_datos seq="CURSOS_DEL_CENTRO" registros="3">
      <grupo_datos seq="CURSO_1"><dato nombre_dato="X_OFERTAMATRIG">101</dato><dato nombre_dato="D_OFERTAMATRIG">1º de E.S.O.</dato></grupo_datos>
      <grupo_datos seq="CURSO_2"><dato nombre_dato="X_OFERTAMATRIG">102</dato><dato nombre_dato="D_OFERTAMATRIG">2º F.P.B.</dato></grupo_datos>
      <grupo_datos seq="CURSO_3"><dato nombre_dato="X_OFERTAMATRIG">103</dato><dato nombre_dato="D_OFERTAMATRIG">3º sin unidades</dato></grupo_datos>
    </grupo_datos>
    <grupo_datos seq="JORNADAS_ESCOLARES" registros="2">
      <grupo_datos seq="JORNADA_ESCOLAR_1">
        <dato nombre_dato="X_PLAJORESCCEN">1</dato><dato nombre_dato="C_NOMBRE">Antes del inicio de las clases</dato>
        <dato nombre_dato="F_INIHORREG">01/09/2026</dato><dato nombre_dato="F_FINHORREG">14/09/2026</dato>
      </grupo_datos>
      <grupo_datos seq="JORNADA_ESCOLAR_2">
        <dato nombre_dato="X_PLAJORESCCEN">2</dato><dato nombre_dato="C_NOMBRE">Normal hasta junio</dato>
        <dato nombre_dato="F_INIHORREG">15/09/2026</dato><dato nombre_dato="F_FINHORREG">31/08/2027</dato>
      </grupo_datos>
    </grupo_datos>
    <grupo_datos seq="TRAMOS_HORARIOS" registros="3">
      <grupo_datos seq="TRAMO_1"><dato nombre_dato="X_TRAMO">1</dato><dato nombre_dato="T_HORCEN">1ª hora</dato><dato nombre_dato="N_INICIO">540</dato><dato nombre_dato="N_FIN">600</dato><dato nombre_dato="X_PLAJORESCCEN">1</dato></grupo_datos>
      <grupo_datos seq="TRAMO_2"><dato nombre_dato="X_TRAMO">2</dato><dato nombre_dato="T_HORCEN">2ª hora</dato><dato nombre_dato="N_INICIO">555</dato><dato nombre_dato="N_FIN">615</dato><dato nombre_dato="X_PLAJORESCCEN">2</dato></grupo_datos>
      <grupo_datos seq="TRAMO_3"><dato nombre_dato="X_TRAMO">3</dato><dato nombre_dato="T_HORCEN">1ª hora</dato><dato nombre_dato="N_INICIO">495</dato><dato nombre_dato="N_FIN">555</dato><dato nombre_dato="X_PLAJORESCCEN">2</dato></grupo_datos>
    </grupo_datos>
    <grupo_datos seq="UNIDADES" registros="3">
      <grupo_datos seq="UNIDAD_CURSO_1"><dato nombre_dato="X_UNIDAD">1</dato><dato nombre_dato="T_NOMBRE">1º ESO</dato><dato nombre_dato="X_OFERTAMATRIG">101</dato></grupo_datos>
      <grupo_datos seq="UNIDAD_CURSO_2"><dato nombre_dato="X_UNIDAD">2</dato><dato nombre_dato="T_NOMBRE">EBEP</dato><dato nombre_dato="X_OFERTAMATRIG">102</dato></grupo_datos>
    </grupo_datos>
    <grupo_datos seq="DEPENDENCIAS" registros="4">
      <grupo_datos seq="DEPENDENCIA_1"><dato nombre_dato="X_DEPENDENCIA">1</dato><dato nombre_dato="D_DEPENDENCIA">Gimnasio</dato></grupo_datos>
      <grupo_datos seq="DEPENDENCIA_2"><dato nombre_dato="X_DEPENDENCIA">2</dato><dato nombre_dato="D_DEPENDENCIA">Aula01</dato></grupo_datos>
      <grupo_datos seq="DEPENDENCIA_3"><dato nombre_dato="X_DEPENDENCIA">3</dato><dato nombre_dato="D_DEPENDENCIA">Aseos Alumnos 03</dato></grupo_datos>
      <grupo_datos seq="DEPENDENCIA_4"><dato nombre_dato="X_DEPENDENCIA">4</dato><dato nombre_dato="D_DEPENDENCIA">Sala Caldera Gas</dato></grupo_datos>
    </grupo_datos>
  </BLOQUE_DATOS>
</SERVICIO>
XML;

        return mb_convert_encoding($utf8, 'ISO-8859-1', 'UTF-8');
    }

    /**
     * Un centro con su curso activo (vacío) y un curso pasado, y una persona administradora.
     *
     * @return array{admin: Teacher, centre: EducationalCentre, year: AcademicYear, pastYear: AcademicYear}
     */
    private function makeWorld(): array
    {
        $seq    = ++self::$seq;
        $admin  = (new Teacher(new PersonName('Admin', 'Séneca')))->setUsername("admin.seneca.$seq")->setAdmin(true);
        $centre = (new EducationalCentre())->setCode("4300{$seq}66")->setName("IES Séneca $seq")->setCity('Sevilla');
        $past   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $active = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);

        $this->persist($admin, $centre, $past, $active);
        $centre->setActiveAcademicYear($active);
        $centre->addAdmin($admin);
        $this->flush();

        return ['admin' => $admin, 'centre' => $centre, 'year' => $active, 'pastYear' => $past];
    }

    /** @param array<string, mixed> $w */
    private function upload(array $w, string $content): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($w['centre']));
        $token   = $crawler->filter('[name="_token"]')->attr('value');
        $path    = tempnam(sys_get_temp_dir(), 'seneca') . '.xml';
        file_put_contents($path, $content);

        return $this->client->request(
            'POST',
            $this->url($w['centre']),
            ['_token' => $token],
            ['xml' => new UploadedFile($path, 'horarios.xml', 'application/xml', null, true)],
        );
    }

    /**
     * @param array<string, mixed> $w
     * @param array<string, mixed> $fields
     */
    private function confirm(array $w, Crawler $preview, array $fields): Crawler
    {
        $form = $preview->filter('form[action$="/confirmar"]');

        return $this->client->request('POST', $this->url($w['centre']) . '/confirmar', $fields + [
            '_token'    => $form->filter('[name="_token"]')->attr('value'),
            'import_id' => $form->filter('[name="import_id"]')->attr('value'),
        ]);
    }

    /**
     * @template T of int|string
     * @param array<array-key, T> $values
     * @return list<T>
     */
    private function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
    }

    private function url(EducationalCentre $centre): string
    {
        return '/centro/' . $centre->getId()->toRfc4122() . '/importar-seneca';
    }

    private function importer(): SenecaScheduleXmlImporter
    {
        return self::getContainer()->get(SenecaScheduleXmlImporter::class);
    }
}
