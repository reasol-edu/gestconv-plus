<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentBehaviorCategory;
use App\Entity\IncidentReport;
use App\Entity\LocationOption;
use App\Entity\LocationOptionCategory;
use App\Entity\PersonName;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\Teacher;
use App\Service\DayDetailBuilder;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** La integración del destino de expulsión con el parte, la ficha del alumno y el detalle del día. Hoy es el miércoles 10 de enero de 2024. */
class IncidentReportReferralTest extends ControllerTestCase
{
    use ClockSensitiveTrait;

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private Student $student;
    private Teacher $teacher;
    private IncidentBehavior $behavior;
    private LocationOption $location;
    private GuardPost $room;

    protected function setUp(): void
    {
        self::mockTime('2024-01-10 09:30:00');
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('60' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2023-09-15'), new \DateTimeImmutable('2024-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course        = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group   = (new Group())->setName('1ºA')->setCourse($course);
        $this->student = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE-' . uniqid('', false));
        $this->group->addStudent($this->student);
        $this->teacher = (new Teacher(new PersonName('Tomás', 'Docente')))->setUsername('t' . uniqid('', false));
        $this->teacher->addAcademicYear($this->year);

        $category       = (new IncidentBehaviorCategory())->setEducationalCentre($this->centre)->setName('Contrarias')->setSerious(false)->setPosition(0);
        $this->behavior = (new IncidentBehavior())->setEducationalCentre($this->centre)->setCategory($category)->setName('Perturbar')->setPosition(0)->setActive(true);
        $locationCategory = (new LocationOptionCategory())->setEducationalCentre($this->centre)->setName('General')->setPosition(0);
        $this->location   = (new LocationOption())->setEducationalCentre($this->centre)->setCategory($locationCategory)->setName('Aula')->setPosition(0)->setActive(true);
        $this->room       = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);

        $this->persist($this->centre, $this->year, $course, $this->group, $this->student, $this->teacher, $category, $this->behavior, $locationCategory, $this->location, $this->room);
    }

    public function testTheFormOffersASingleDestinationAsAToggle(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[type="checkbox"][name="referral_post_id"]'));
        self::assertCount(0, $crawler->filter('input[type="radio"][name="referral_post_id"]'));
        self::assertStringContainsString('Va a «Aula de convivencia»', $crawler->text());
        self::assertStringContainsString('Hoy nadie lo tiene asignado', $crawler->text());
    }

    public function testTheFormOffersSeveralDestinationsAsChoicesWithANoneOption(): void
    {
        $this->persist((new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(1));
        $this->persist((new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setAcceptsReferrals(false)->setPosition(2));
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');

        self::assertCount(3, $crawler->filter('input[type="radio"][name="referral_post_id"]'), 'dos destinos y «sin destino concreto»');
        self::assertStringNotContainsString('Biblioteca', $crawler->filter('fieldset')->text());
    }

    public function testTheFormShowsNothingWithoutDestinations(): void
    {
        $this->room->setAcceptsReferrals(false);
        $this->persist($this->room);
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');

        self::assertSame(0, $crawler->filter('[name="referral_post_id"]')->count());
    }

    public function testACreatedReportKeepsTheDestination(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $this->client->request('POST', '/partes/nuevo', $this->postData() + ['referral_post_id' => $this->room->getId()->toRfc4122(), '_token' => $this->newToken()]);

        self::assertResponseRedirects();
        $this->em->clear();
        $report = $this->em->getRepository(IncidentReport::class)->findOneBy([]);
        self::assertNotNull($report);
        self::assertSame('Aula de convivencia', $report->getReferralPost()?->getName());
    }

    public function testTheDestinationIsDroppedIfTheStudentIsNotExpelled(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $data = $this->postData();
        $data['expelled_from_class'] = 'no';
        $this->client->request('POST', '/partes/nuevo', $data + ['referral_post_id' => $this->room->getId()->toRfc4122(), '_token' => $this->newToken()]);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNull($this->em->getRepository(IncidentReport::class)->findOneBy([])?->getReferralPost());
    }

    public function testAPostThatIsNotAnActiveDestinationOfTheCentreIsRejected(): void
    {
        $library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setAcceptsReferrals(false)->setPosition(1);
        $this->persist($library);
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('POST', '/partes/nuevo', $this->postData() + ['referral_post_id' => $library->getId()->toRfc4122(), '_token' => $this->newToken()]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('El destino elegido no es válido', $crawler->text());
        self::assertSame(0, $this->em->getRepository(IncidentReport::class)->count([]));
    }

    public function testTheReportPageShowsWhereTheStudentIsExpectedAndWhatHappenedThere(): void
    {
        $report = $this->report();
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());
        self::assertSelectorTextContains('[data-testid="referral-status"]', 'Aula de convivencia');
        self::assertSelectorTextContains('[data-testid="referral-status"]', 'Se le espera');

        $visit = $this->visit($report, ReferralStatus::Present);
        $this->persist($visit);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());
        self::assertSelectorTextContains('[data-testid="referral-status"]', 'Está allí desde las 09:20');

        $visit = $this->em->find(StudentReferral::class, $visit->getId());
        $visit->setStatus(ReferralStatus::NoShow)->setObservations('Se ha ido a otra parte');
        $this->persist($visit);
        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());
        self::assertStringContainsString('No se ha presentado', $crawler->filter('[data-testid="referral-status"]')->text());
        self::assertStringContainsString('Se ha ido a otra parte', $crawler->filter('[data-testid="referral-status"]')->text());
    }

    public function testEditingIsBlockedOnceTheVisitIsNotedButAnUntouchedFormStillSaves(): void
    {
        $report = $this->report();
        $this->persist($this->visit($report, ReferralStatus::Present));
        $this->loginAs($this->teacher, $this->centre);
        $id = $report->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/partes/' . $id . '/editar');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');
        $post    = $this->postData() + ['_token' => $token];

        // Quitar el destino: rechazado.
        $crawler = $this->client->request('POST', '/partes/' . $id . '/editar', $post);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('El alumno ya consta en ese destino', $crawler->text());

        // Dejar el destino como estaba: se guarda.
        $this->client->request('POST', '/partes/' . $id . '/editar', $post + ['referral_post_id' => $this->room->getId()->toRfc4122()]);
        self::assertResponseRedirects('/partes/' . $id);
    }

    public function testWithoutAVisitTheDestinationCanBeChangedOrRemovedInTheReport(): void
    {
        $report = $this->report();
        $this->loginAs($this->teacher, $this->centre);
        $id = $report->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/partes/' . $id . '/editar');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');
        self::assertCount(1, $crawler->filter('input[name="referral_post_id"][checked]'), 'el destino del parte viene marcado');

        $this->client->request('POST', '/partes/' . $id . '/editar', $this->postData() + ['_token' => $token]);

        self::assertResponseRedirects('/partes/' . $id);
        $this->em->clear();
        self::assertNull($this->em->find(IncidentReport::class, $report->getId())?->getReferralPost());
    }

    public function testTheStudentSheetListsTheirVisits(): void
    {
        $report = $this->report();
        $this->persist($this->visit($report, ReferralStatus::Left)->setObservations('Ha trabajado bien'));
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/alumnado/' . $this->student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('[data-testid="student-referrals"]');
        self::assertCount(1, $card);
        self::assertStringContainsString('Aula de convivencia', $card->text());
        self::assertStringContainsString('Ha trabajado bien', $card->text());
    }

    public function testTheStudentSheetHasNoCardWithoutVisits(): void
    {
        $this->report();
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/alumnado/' . $this->student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="student-referrals"]'));
    }

    public function testTheDayDetailShowsWhereASanctionedStudentIsAttended(): void
    {
        $category = (new SanctionMeasureCategory())->setEducationalCentre($this->centre)->setName('Contrarias')->setPosition(0);
        $withRoom = (new SanctionMeasure())->setEducationalCentre($this->centre)->setCategory($category)->setName('Atención en el aula')->setHasDateRange(true)->setReferralPost($this->room)->setPosition(0);
        $plain    = (new SanctionMeasure())->setEducationalCentre($this->centre)->setCategory($category)->setName('Amonestación')->setPosition(1);
        $this->persist($category, $withRoom, $plain);

        $sanction = (new Sanction())->setAcademicYear($this->year)->setStudent($this->student)->setGroup($this->group)->setRegisteredBy($this->teacher)
            ->setDetails('Detalle')->setNoMeasureApplied(false)
            ->setEffectiveFrom(new \DateTimeImmutable('2024-01-09'))->setEffectiveTo(new \DateTimeImmutable('2024-01-11'));
        $sanction->addMeasure($withRoom);
        $sanction->addMeasure($plain);
        $this->persist($sanction);
        $method = (new CommunicationMethod())->setEducationalCentre($this->centre)->setName('Llamada')->setPosition(0)->setActive(true);
        $this->persist($method);
        $communication = Communication::forSanction($sanction, $method, $this->teacher, new \DateTimeImmutable('2024-01-08'), CommunicationResult::Notified);
        $this->persist($communication);
        $sanction->setNotifiedCommunication($communication);
        $this->persist($sanction);
        $this->em->clear();

        $report = self::getContainer()->get(DayDetailBuilder::class)->build(
            $this->em->getRepository(AcademicYear::class)->find($this->year->getId()),
            null,
            false,
            new \DateTimeImmutable('2024-01-10'),
            false,
        );

        self::assertCount(1, $report->sanctionedStudents);
        self::assertSame('Aula de convivencia', $report->sanctionedStudents[0]->destination);
    }

    public function testTheRgpdExportIncludesTheVisitsOfEachYear(): void
    {
        $this->centre->addAdmin($this->teacher);
        $report = $this->report();
        $this->persist($this->visit($report, ReferralStatus::Left)->setObservations('Ha trabajado bien'));
        $this->loginAs($this->teacher, $this->centre);

        $this->client->request('GET', '/alumnado/' . $this->student->getId()->toRfc4122() . '/datos');

        self::assertResponseIsSuccessful();
        $path = tempnam(sys_get_temp_dir(), 'gestconv_test_zip_');
        self::assertIsString($path);
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        /** @var array{cursos: list<array{atencion_en_destinos_de_expulsion: list<array<string, mixed>>}>} $json */
        $json = json_decode((string) $zip->getFromName('datos.json'), true, flags: \JSON_THROW_ON_ERROR);
        $zip->close();
        unlink($path);

        self::assertCount(1, $json['cursos'][0]['atencion_en_destinos_de_expulsion']);
        $visit = $json['cursos'][0]['atencion_en_destinos_de_expulsion'][0];
        self::assertSame('Aula de convivencia', $visit['destino']);
        self::assertSame('left', $visit['estado']);
        self::assertSame('Ha trabajado bien', $visit['observaciones']);
        self::assertSame(1, $visit['parte']);
    }

    public function testTheStudentReportCarriesTheVisitsOnlyForWhoIsRelated(): void
    {
        $report = $this->report();
        $this->persist($this->visit($report, ReferralStatus::Left));
        $stranger = (new Teacher(new PersonName('Ajeno', 'Total')))->setUsername('x' . uniqid('', false));
        $this->persist($stranger);
        $builder = self::getContainer()->get(\App\Service\StudentConductReportBuilder::class);

        $mine = $builder->build($this->teacher, $this->centre, $this->student, $this->year);
        $theirs = $builder->build($stranger, $this->centre, $this->student, $this->year);

        self::assertCount(1, $mine->referrals);
        self::assertSame([], $theirs->referrals);
    }

    /** @return array<string, mixed> */
    private function postData(): array
    {
        return [
            'students'            => [$this->student->getId()->toRfc4122() . '::' . $this->group->getId()->toRfc4122()],
            'behaviors'           => [$this->behavior->getId()->toRfc4122()],
            'location_id'         => $this->location->getId()->toRfc4122(),
            'occurred_at'         => '2024-01-10T09:00',
            'description'         => '<p>Interrumpe la clase.</p>',
            'expelled_from_class' => 'yes',
            'assigned_tasks'      => 'Ejercicios 3 a 7',
        ];
    }

    /** El token del formulario de alta (hay que haber iniciado sesión antes). */
    private function newToken(): string
    {
        $crawler = $this->client->request('GET', '/partes/nuevo');

        return (string) $crawler->filter('[name="_token"]')->first()->attr('value');
    }

    /** Una visita del alumno al aula ese día, con el parte como origen (las entidades se piden de nuevo: la petición anterior vació el gestor). */
    private function visit(IncidentReport $report, ReferralStatus $status): StudentReferral
    {
        $visit = new StudentReferral(
            $this->em->getReference(AcademicYear::class, $this->year->getId()),
            $this->em->getReference(Student::class, $this->student->getId()),
            $this->em->getReference(Group::class, $this->group->getId()),
            $this->em->getReference(GuardPost::class, $this->room->getId()),
            new \DateTimeImmutable('2024-01-10'),
            $status,
        );

        return $visit->setIncidentReport($this->em->getReference(IncidentReport::class, $report->getId()))->setArrivedAt(new \DateTimeImmutable('2024-01-10 09:20'));
    }

    private function report(): IncidentReport
    {
        $report = (new IncidentReport())->setAcademicYear($this->year)->setNumber(1)->setStudent($this->student)->setGroup($this->group)
            ->setRegisteredBy($this->teacher)->setOccurredAt(new \DateTimeImmutable('2024-01-10 09:00'))->setDescription('<p>x</p>')
            ->setExpelledFromClass(true)->setReferralPost($this->room)->setAssignedTasks('Tareas');
        $report->addBehavior($this->behavior);
        $this->persist($report);

        return $report;
    }
}
