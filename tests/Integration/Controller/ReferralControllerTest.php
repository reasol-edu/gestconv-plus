<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** La página del alumnado expulsado: quién puede entrar, qué destinos ve y la navegación por días. Hoy es el miércoles 10 de enero de 2024. */
class ReferralControllerTest extends ControllerTestCase
{
    use ClockSensitiveTrait;

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private GuardPost $room;
    private GuardPost $reflection;
    private Teacher $admin;
    private Teacher $attendant;
    private Teacher $guard;
    private Teacher $plain;

    protected function setUp(): void
    {
        self::mockTime('2024-01-10 09:30:00');
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('50' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2023-09-15'), new \DateTimeImmutable('2024-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course      = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group = (new Group())->setName('1ºA')->setCourse($course);

        $this->admin     = $this->teacher('Dir', 'Directora');
        $this->attendant = $this->teacher('Ana', 'Álvarez');
        $this->guard     = $this->teacher('Gema', 'Guardia');
        $this->plain     = $this->teacher('Pepe', 'Plano');
        $this->centre->addAdmin($this->admin);

        $this->room       = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);
        $this->reflection = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(1);
        $this->persist($this->centre, $this->year, $course, $this->group, $this->room, $this->reflection, $this->admin, $this->attendant, $this->guard, $this->plain);

        // Ana atiende el aula de convivencia hoy; Gema tiene una guardia cualquiera (y por eso puede entrar, pero no atiende nada).
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(2)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $slot->addGuard($this->guard);
        $this->persist($slot);
        $coverage = (new GuardCoverage($slot, new \DateTimeImmutable('2024-01-10'), GuardCoverageKind::Post))->setGuardPost($this->room);
        $this->persist($coverage, new GuardShift($coverage, $this->attendant, 55));
        $this->attendant->addAcademicYear($this->year);
        $slot->addGuard($this->attendant);
        $this->persist($slot);
    }

    public function testATeacherWithoutGuardDutyCannotEnter(): void
    {
        $this->loginAs($this->plain, $this->centre);

        $this->client->request('GET', '/expulsiones');

        self::assertResponseStatusCodeSame(403);
    }

    public function testWhoAttendsADestinationSeesItAndNothingElse(): void
    {
        $this->loginAs($this->attendant, $this->centre);

        $crawler = $this->client->request('GET', '/expulsiones');

        self::assertResponseIsSuccessful();
        $text = $crawler->text();
        self::assertStringContainsString('Alumnado expulsado', $text);
        self::assertStringContainsString('Aula de convivencia', $text);
        self::assertStringNotContainsString('Aula de reflexión', $text);
        self::assertStringContainsString('Atiende: Ana Álvarez', $text);
        self::assertStringContainsString('Hoy: ', $text);
        self::assertGreaterThan(0, $crawler->filter('[data-poll]')->count(), 'hoy se refresca solo');
    }

    public function testAGuardWhoAttendsNoDestinationIsToldSo(): void
    {
        $this->loginAs($this->guard, $this->centre);

        $crawler = $this->client->request('GET', '/expulsiones');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Hoy no tienes asignado ningún destino de expulsión', $crawler->text());
        self::assertStringNotContainsString('Aula de convivencia', $crawler->text());
    }

    public function testManagementSeesAllTheDestinationsAndCanChooseOne(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/expulsiones');
        self::assertResponseIsSuccessful();
        self::assertSame(2, $crawler->filter('nav[aria-label="Destinos de expulsión"] a')->count());
        self::assertStringContainsString('Atiende: Ana Álvarez', $crawler->text(), 'por defecto, el primero');

        $crawler = $this->client->request('GET', '/expulsiones?destino=' . $this->reflection->getId()->toRfc4122());
        self::assertStringContainsString('Nadie tiene asignado este destino', $crawler->text());
        $current = $crawler->filter('nav[aria-label="Destinos de expulsión"] a[aria-current="page"]');
        self::assertCount(1, $current);
        self::assertStringContainsString('Aula de reflexión', $current->text());
    }

    public function testWithoutDestinationsManagementIsPointedToTheConfiguration(): void
    {
        $this->room->setAcceptsReferrals(false);
        $this->reflection->setAcceptsReferrals(false);
        $this->persist($this->room, $this->reflection);
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/expulsiones');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no tiene ningún destino de expulsión', $crawler->text());
        self::assertSame(1, $crawler->filter('a[href$="/puestos-guardia"]')->count());
    }

    public function testTheDayCanBeChangedAndSkipsTheWeekend(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/expulsiones?date=2024-01-12');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Hoy: ', $crawler->text());
        self::assertSame(0, $crawler->filter('[data-poll]')->count(), 'un día que no es hoy no se refresca solo');
        self::assertStringContainsString('date=2024-01-15', (string) $crawler->filter('a[aria-label="Día siguiente"]')->attr('href'));
        self::assertStringContainsString('date=2024-01-11', (string) $crawler->filter('a[aria-label="Día anterior"]')->attr('href'));
    }

    public function testTheMenuLinksToThePageForGuardsAndManagement(): void
    {
        $this->loginAs($this->guard, $this->centre);
        $crawler = $this->client->request('GET', '/expulsiones');
        self::assertGreaterThan(0, $crawler->filter('nav a[href="/expulsiones"]')->count());

        $this->loginAs($this->plain, $this->centre);
        $crawler = $this->client->request('GET', '/');
        self::assertSame(0, $crawler->filter('nav a[href="/expulsiones"]')->count());
    }

    public function testTheQueryCountDoesNotGrowWithTheNumberOfStudents(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            $student = (new Student(new PersonName('Alumno' . $i, 'Apellido' . $i)))->setStudentId('NIE' . $i . uniqid('', false));
            $this->group->addStudent($student);
            $this->persist($student);
            $this->persist((new IncidentReport())->setAcademicYear($this->year)->setNumber(100 + $i)->setStudent($student)->setGroup($this->group)
                ->setRegisteredBy($this->plain)->setOccurredAt(new \DateTimeImmutable('2024-01-10 10:20'))->setDescription('x')
                ->setExpelledFromClass(true)->setReferralPost($this->room)->setAssignedTasks('Tareas ' . $i));
        }
        $this->loginAs($this->attendant, $this->centre);

        $queries = $this->countQueries('/expulsiones');

        // 12 alumnos esperados con su parte: si cada tarjeta pidiera su parte, su autor o su grupo, solo eso serían decenas. Hoy son 22,
        // las mismas que con un solo alumno.
        self::assertLessThanOrEqual(26, $queries, sprintf('La pantalla del destino hace %d consultas con 12 alumnos.', $queries));
    }

    private function teacher(string $first, string $last): Teacher
    {
        $teacher = (new Teacher(new PersonName($first, $last)))->setUsername(strtolower($first) . uniqid('', false));
        $teacher->addAcademicYear($this->year);

        return $teacher;
    }
}
