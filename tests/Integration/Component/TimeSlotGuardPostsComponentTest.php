<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\Absence;
use App\Entity\AcademicYear;
use App\Entity\Activity;
use App\Entity\EducationalCentre;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\ResourceBooking;
use App\Entity\ResourceCategory;
use App\Entity\SharedResource;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/** Puestos de guardia habilitados por tramo en el editor de tramos horarios. */
class TimeSlotGuardPostsComponentTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    protected function setUp(): void
    {
        parent::setUp();

        // El componente lee el curso visto de la sesión ya al montarse (TenantContext): hace falta una petición con sesión.
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $stack */
        $stack = self::getContainer()->get('request_stack');
        $stack->push($request);
    }

    public function testTogglePostEnablesAndDisablesItInTheSelectedSlot(): void
    {
        [$admin, $centre, $slots, $posts] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->call('togglePost', ['id' => $posts['library']->getId()->toRfc4122()]);
        self::assertSame(['Biblioteca'], $this->postsOf($slots['mon3']));

        $component->call('togglePost', ['id' => $posts['library']->getId()->toRfc4122()]);
        self::assertSame([], $this->postsOf($slots['mon3']));
    }

    public function testPostOfAnotherCentreIsIgnored(): void
    {
        [$admin, $centre, $slots] = $this->makeScenario();
        $otherCentre = (new EducationalCentre())->setCode('42' . substr(md5(uniqid('', true)), 0, 6))->setName('Otro')->setCity('Sevilla');
        $foreign     = (new GuardPost())->setEducationalCentre($otherCentre)->setName('Ajeno');
        $this->persist($otherCentre, $foreign);
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->call('togglePost', ['id' => $foreign->getId()->toRfc4122()]);

        self::assertSame([], $this->postsOf($slots['mon3']));
    }

    public function testCopyToSameHourReplacesThePostsOfTheSlotsAtTheSameTime(): void
    {
        [$admin, $centre, $slots, $posts] = $this->makeScenario();
        $slots['mon3']->addGuardPost($posts['library'])->addGuardPost($posts['room']);
        $slots['tue3']->addGuardPost($posts['room']);       // misma hora: se deja igual que lunes
        $slots['mon4']->addGuardPost($posts['room']);       // otra hora: no se toca
        $this->flush();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->call('copyPostsToSameHour');

        self::assertSame(['Aula de convivencia', 'Biblioteca'], $this->postsOf($slots['tue3']));
        self::assertSame(['Aula de convivencia'], $this->postsOf($slots['mon4']));
    }

    public function testCopyToAllLeavesEverySlotWithTheSamePosts(): void
    {
        [$admin, $centre, $slots, $posts] = $this->makeScenario();
        $slots['mon3']->addGuardPost($posts['library']);
        $slots['mon4']->addGuardPost($posts['room']);
        $this->flush();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->call('copyPostsToAll');

        foreach (['tue3', 'mon4'] as $key) {
            self::assertSame(['Biblioteca'], $this->postsOf($slots[$key]), $key);
        }
    }

    public function testEditorShowsThePostChipsOfTheCentre(): void
    {
        [$admin, $centre, $slots] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);

        $html = (string) $component->render();
        self::assertStringContainsString('Biblioteca', $html);
        self::assertStringContainsString('Aula de convivencia', $html);
        self::assertStringContainsString('togglePost', $html);
    }

    public function testASlotWithRegisteredGuardsBookingsOrTasksCannotBeDeleted(): void
    {
        [$admin, $centre, $slots] = $this->makeScenario();
        $year     = $slots['mon3']->getAcademicYear();
        $date     = new \DateTimeImmutable('2026-10-05');
        $coverage = new GuardCoverage($slots['mon3'], $date, GuardCoverageKind::ClassRoom);
        $coverage->addShift(new GuardShift($coverage, $admin, 30, $admin));
        $category = (new ResourceCategory())->setEducationalCentre($centre)->setName('Aulas')->setColor('#2563eb');
        $resource = (new SharedResource())->setCategory($category)->setName('Informática');
        $booking  = (new ResourceBooking())->setAcademicYear($year)->setResource($resource)->setTeacher($admin)->setDate($date)->setTimeSlots([$slots['tue3']]);
        $absence  = (new Absence())->setTeacher($admin)->setAcademicYear($year)->setStartDate($date)->setEndDate($date);
        $activity = (new Activity())->setAbsence($absence)->setDate($date)->setTimeSlot($slots['mon4'])->setDescription('Tarea');
        $this->persist($coverage, $category, $resource, $booking, $absence, $activity);
        $this->loginAs($admin, $centre);

        foreach ($slots as $name => $slot) {
            $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slot->getId()->toRfc4122()], $this->client);
            $component->call('askDelete');
            self::assertStringContainsString('No se puede eliminar', (string) $component->render(), $name);
            $component->call('deleteSelected');
        }

        $this->em->clear();
        self::assertCount(3, $this->em->getRepository(TimeSlot::class)->findAll());
        self::assertCount(1, $this->em->getRepository(GuardShift::class)->findAll());
    }

    public function testTheDayOfASlotInUseCannotBeChangedButItsNameAndHoursCan(): void
    {
        [$admin, $centre, $slots] = $this->makeScenario();
        $this->persist(new GuardCoverage($slots['mon3'], new \DateTimeImmutable('2026-10-05'), GuardCoverageKind::ClassRoom));
        $this->loginAs($admin, $centre);

        // En uso: el día no cambia, y nada de lo escrito se guarda a medias.
        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->set('editName', 'Renombrado')->set('editDayOfWeek', 2)->call('saveDetail');
        self::assertStringContainsString('No se puede cambiar el día', (string) $component->render());
        $this->em->clear();
        $slot = $this->em->find(TimeSlot::class, $slots['mon3']->getId());
        self::assertSame([0, 'Lunes 3ª'], [$slot?->getDayOfWeek(), $slot?->getName()]);

        $component->set('editDayOfWeek', 0)->set('editStart', '10:20')->call('saveDetail');
        $this->em->clear();
        $slot = $this->em->find(TimeSlot::class, $slots['mon3']->getId());
        self::assertSame(['Renombrado', '10:20'], [$slot?->getName(), $slot?->getStartTime()->format('H:i')]);

        // Sin nada registrado, sí cambia de día.
        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['tue3']->getId()->toRfc4122()], $this->client);
        $component->set('editDayOfWeek', 2)->call('saveDetail');
        $this->em->clear();
        self::assertSame(2, $this->em->find(TimeSlot::class, $slots['tue3']->getId())?->getDayOfWeek());
    }

    public function testAnUnusedSlotCanStillBeDeleted(): void
    {
        [$admin, $centre, $slots] = $this->makeScenario();
        $slots['mon3']->addGuard($admin);
        $this->flush();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('Admin:TimeSlotComponent', ['centre' => $centre, 'selectedId' => $slots['mon3']->getId()->toRfc4122()], $this->client);
        $component->call('askDelete');
        $component->call('deleteSelected');

        $this->em->clear();
        self::assertNull($this->em->find(TimeSlot::class, $slots['mon3']->getId()));
    }

    /** @return list<string> Nombres ordenados de los puestos habilitados del tramo, leídos de nuevo de la base de datos. */
    private function postsOf(TimeSlot $slot): array
    {
        $this->em->clear();
        $reloaded = $this->em->find(TimeSlot::class, $slot->getId());
        self::assertNotNull($reloaded);
        $names = array_map(static fn (GuardPost $p): string => $p->getName(), $reloaded->getGuardPosts()->toArray());
        sort($names);

        return $names;
    }

    /**
     * @return array{0: Teacher, 1: EducationalCentre, 2: array<string, TimeSlot>, 3: array<string, GuardPost>}
     */
    private function makeScenario(): array
    {
        $admin  = (new Teacher(new PersonName('Admin', 'Centre')))->setUsername('cadmin.' . uniqid('', false))->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41' . substr(uniqid('', false), 0, 6))->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $centre->addAdmin($admin);

        $library = (new GuardPost())->setEducationalCentre($centre)->setName('Biblioteca')->setPosition(0);
        $room    = (new GuardPost())->setEducationalCentre($centre)->setName('Aula de convivencia')->setPosition(1);
        $slots   = [
            'mon3' => $this->slot($year, 'Lunes 3ª', 0, '10:15', '11:10'),
            'tue3' => $this->slot($year, 'Martes 3ª', 1, '10:15', '11:10'),
            'mon4' => $this->slot($year, 'Lunes 4ª', 0, '11:40', '12:35'),
        ];
        $this->persist($admin, $centre, $year, $library, $room, ...array_values($slots));

        return [$admin, $centre, $slots, ['library' => $library, 'room' => $room]];
    }

    private function slot(AcademicYear $year, string $name, int $day, string $start, string $end): TimeSlot
    {
        return (new TimeSlot())
            ->setName($name)
            ->setDayOfWeek($day)
            ->setStartTime(new \DateTimeImmutable($start))
            ->setEndTime(new \DateTimeImmutable($end))
            ->setAcademicYear($year);
    }
}
