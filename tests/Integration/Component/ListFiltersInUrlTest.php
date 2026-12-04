<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentBehaviorCategory;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;

/**
 * Los filtros de los listados viajan en la URL: al recargar, volver atrás o compartir el enlace, el listado se abre con los
 * mismos filtros. Un valor que no tiene sentido en la URL no rompe la página.
 */
class ListFiltersInUrlTest extends ControllerTestCase
{
    public function testTheReportListOpensWithTheFiltersInTheUrl(): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/partes?search=Zurita');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Iris', $html, 'El parte que coincide con la búsqueda aparece.');
        self::assertStringNotContainsString('Bernal', $html, 'El que no coincide, no.');
        self::assertSame('Zurita', $this->client->getCrawler()->filter('input[data-model$="search"]')->first()->attr('value'));
    }

    /** @return iterable<string, array{string}> */
    public static function listsWithNonsense(): iterable
    {
        yield 'partes'      => ['/partes?search=x&ownOnly=quizas&serious=zz&page=abc'];
        yield 'sanciones'   => ['/sanciones?search=x&pendingOnly=quizas'];
        yield 'notas'       => ['/notas?groupId=no-es-un-id&ownOnly=2'];
        yield 'salidas'     => ['/salidas?from=ayer&sort=hackeo&sortDir=lateral'];
        yield 'mi tutoría'  => ['/mi-tutoria?sort=hackeo&sortDir=x'];
        yield 'incidencias' => ['/incidencias?overdueOnly=quizas&sort=hackeo'];
        yield 'reservas'    => ['/reservas/listado?dateFrom=mañana&status=raro'];
        yield 'actividades' => ['/actividades?typeId=no-es-un-id'];
        yield 'ausencias'   => ['/ausencias?dateFrom=nunca'];
        yield 'registro'    => ['/admin/registro-actividad?dateFrom=nunca&sort=hackeo'];
        yield 'usuarios'    => ['/admin/usuarios?search=%27%22%3C'];
        yield 'centros'     => ['/admin/centros?sort=hackeo'];
        yield 'estudiantes' => ['/centro/{centre}/estudiantes?sort=hackeo&groupId=x'];
        yield 'avisos'      => ['/centro/{centre}/registro-avisos?dateFrom=nunca&status=raro'];
        yield 'docentes'    => ['/centro/{centre}/docentes-curso?search=x'];
    }

    /** @dataProvider listsWithNonsense */
    #[\PHPUnit\Framework\Attributes\DataProvider('listsWithNonsense')]
    public function testNonsenseInTheUrlDoesNotBreakTheList(string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', str_replace('{centre}', $centre->getId()->toRfc4122(), $url));

        self::assertResponseIsSuccessful();
    }

    /** @return array{Teacher, EducationalCentre} */
    private function scenario(): array
    {
        $admin  = (new Teacher(new PersonName('Admin', 'Url')))->setUsername('admin.url.' . bin2hex(random_bytes(3)))->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('4' . random_int(1000000, 9999999))->setName('IES Url')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $course = (new Course())->setName('ESO')->setAcademicYear($year);
        $group  = (new Group())->setName('1ºA')->setCourse($course)->addTutor($admin);
        $cat    = (new IncidentBehaviorCategory())->setEducationalCentre($centre)->setName('Contrarias')->setSerious(false)->setPosition(0);
        $beh    = (new IncidentBehavior())->setEducationalCentre($centre)->setCategory($cat)->setName('Perturbación')->setPosition(0)->setActive(true);
        $centre->setActiveAcademicYear($year);
        $this->persist($admin, $centre, $year, $course, $group, $cat, $beh);

        foreach ([['Iris', 'Zurita'], ['Pablo', 'Bernal']] as $i => [$first, $last]) {
            $student = (new Student(new PersonName($first, $last)))->setStudentId('NIE-URL-' . $i . bin2hex(random_bytes(3)));
            $report  = (new IncidentReport())
                ->setAcademicYear($year)->setNumber($i + 1)->setStudent($student)->setGroup($group)->setRegisteredBy($admin)
                ->setOccurredAt(new \DateTimeImmutable('2025-10-0' . ($i + 1) . ' 10:00'))->setDescription('<p>x</p>')->setExpelledFromClass(false);
            $report->addBehavior($beh);
            $this->persist($student, $report);
        }

        return [$admin, $centre];
    }
}
