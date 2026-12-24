<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ExitReason;
use App\Entity\Issue;
use App\Entity\IssueType;
use App\Entity\PersonName;
use App\Entity\ResourceBooking;
use App\Entity\ResourceBookingStatus;
use App\Entity\SharedResource;
use App\Entity\Student;
use App\Entity\StudentExit;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Service\BookingInput;
use App\Service\IssueManager;
use App\Service\ResourceBookingManager;
use App\Service\StudentExitRegistrar;
use App\Tests\Integration\ControllerTestCase;
use App\Tests\Integration\ResourceBookingScenarioTrait;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Dos personas que guardan a la vez: el servicio vuelve a mirar al guardar, sin fiarse de la comprobación previa de la pantalla
 * (que aquí se omite, como si la otra persona se hubiera adelantado justo después de ella).
 */
class SimultaneousChangesTest extends ControllerTestCase
{
    use ClockSensitiveTrait;
    use ResourceBookingScenarioTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-09-14 09:00:00');
        parent::setUp();
    }

    public function testABookingIsNotCreatedInASlotTakenMeanwhile(): void
    {
        $w = $this->makeBookingWorld();
        $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-15', [$w['slots'][1][0]]);

        $created = $this->bookings()->create($w['year'], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0], $w['slots'][1][1]]), $w['owner'], [new \DateTimeImmutable('2026-09-15')]);

        self::assertCount(0, $created);
        self::assertCount(1, $this->em->getRepository(ResourceBooking::class)->findAll());
    }

    public function testASeriesSkipsTheDatesTakenMeanwhile(): void
    {
        $w = $this->makeBookingWorld();
        $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-22', [$w['slots'][1][0]]);
        $dates = [new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2026-09-22'), new \DateTimeImmutable('2026-09-29')];

        $created = $this->bookings()->create($w['year'], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]]), $w['owner'], $dates);

        self::assertSame(['2026-09-15', '2026-09-29'], array_map(static fn (ResourceBooking $b): string => $b->getDate()->format('Y-m-d'), $created));
    }

    public function testABookingIsNotMovedToASlotTakenMeanwhile(): void
    {
        $w       = $this->makeBookingWorld();
        $booking = $this->makeBooking($w['year'], $w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][1]]);
        $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-15', [$w['slots'][1][0]]);

        $occupied = $this->bookings()->update([$booking], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]], 'Cambiada'), $w['owner']);

        self::assertCount(1, $occupied);
        $this->em->clear();
        $saved = $this->em->find(ResourceBooking::class, $booking->getId());
        self::assertSame('2ª hora', $saved?->getTimeSlots()->first()->getName());
        self::assertNull($saved->getDescription());
    }

    public function testASeriesIsMovedWholeOrNotAtAll(): void
    {
        $w     = $this->makeBookingWorld();
        $first = $this->makeBooking($w['year'], $w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][1]]);
        $last  = $this->makeBooking($w['year'], $w['resource'], $w['owner'], '2026-09-22', [$w['slots'][1][1]]);
        $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-22', [$w['slots'][1][0]]);

        $occupied = $this->bookings()->update([$first, $last], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]]), $w['owner'], false);

        self::assertSame(['2026-09-22'], array_map(static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d'), $occupied));
        $this->em->clear();
        self::assertSame('2ª hora', $this->em->find(ResourceBooking::class, $first->getId())?->getTimeSlots()->first()->getName());
    }

    /** La otra reserva ya estaba cargada en memoria antes de que su titular la cambiara de hora: hay que releerla. */
    public function testABookingChangedByItsOwnerMeanwhileIsReadAgain(): void
    {
        $w       = $this->makeBookingWorld();
        $theirs  = $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-15', [$w['slots'][1][1]]);
        $changed = $this->em->getConnection()->executeStatement(
            'UPDATE resource_booking_time_slot SET time_slot_id = :new WHERE resource_booking_id = :id',
            ['new' => $w['slots'][1][0]->getId(), 'id' => $theirs->getId()],
            ['new' => 'uuid', 'id' => 'uuid'],
        );
        self::assertSame(1, $changed);

        $created = $this->bookings()->create($w['year'], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]]), $w['owner'], [new \DateTimeImmutable('2026-09-15')]);

        self::assertCount(0, $created);
    }

    public function testARejectedBookingIsNotPresentedAgainOverAnotherOne(): void
    {
        $w        = $this->makeBookingWorld();
        $rejected = $this->makeBooking($w['year'], $w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]], ResourceBookingStatus::Rejected);
        $this->makeBooking($w['year'], $w['resource'], $w['other'], '2026-09-15', [$w['slots'][1][0]]);

        $occupied = $this->bookings()->update([$rejected], $this->input($w['resource'], $w['owner'], '2026-09-15', [$w['slots'][1][0]]), $w['owner']);

        self::assertCount(1, $occupied);
        self::assertTrue($rejected->isRejected());
    }

    public function testAStudentCannotHaveTwoOpenExits(): void
    {
        $w       = $this->makeBookingWorld();
        $student = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE-' . uniqid('', false))->addGroup($w['group']);
        $reason  = (new ExitReason())->setEducationalCentre($w['centre'])->setName('Servicio')->setPosition(0);
        $this->persist($student, $reason);
        $registrar = self::getContainer()->get(StudentExitRegistrar::class);

        $first  = $registrar->authorize($w['year'], $student, $w['group'], $reason, null, $w['owner']);
        $second = $registrar->authorize($w['year'], $student, $w['group'], $reason, null, $w['other']);

        self::assertInstanceOf(StudentExit::class, $first);
        self::assertFalse($second instanceof StudentExit);
        self::assertCount(1, $this->em->getRepository(StudentExit::class)->findAll());

        $first->markReturned($w['owner']);
        $this->flush();
        self::assertNotNull($registrar->authorize($w['year'], $student, $w['group'], $reason, null, $w['other']), 'tras su regreso puede volver a salir');
    }

    /** El número se toma dentro de la transacción que bloquea el centro; si no, dos altas a la vez usarían el mismo. */
    public function testAnIssueIsNumberedInsideTheTransactionThatSavesIt(): void
    {
        $w    = $this->makeBookingWorld();
        $type = (new IssueType())->setEducationalCentre($w['centre'])->setName('Mantenimiento');
        $this->persist($type);
        $probe = new class {
            /** @var list<bool> */
            public array $inTransaction = [];

            public function prePersist(PrePersistEventArgs $args): void
            {
                if ($args->getObject() instanceof Issue) {
                    $this->inTransaction[] = $args->getObjectManager()->getConnection()->isTransactionActive();
                }
            }
        };
        $this->em->getEventManager()->addEventListener(Events::prePersist, $probe);

        $manager = self::getContainer()->get(IssueManager::class);
        $first   = $manager->create($w['centre'], $w['year'], $w['owner'], $type, null, null, '<p>Una</p>');
        $second  = $manager->create($w['centre'], $w['year'], $w['other'], $type, null, null, '<p>Otra</p>');

        self::assertSame([1, 2], [$first->getNumber(), $second->getNumber()]);
        self::assertSame([true, true], $probe->inTransaction);
    }

    private function bookings(): ResourceBookingManager
    {
        return self::getContainer()->get(ResourceBookingManager::class);
    }

    /** @param list<TimeSlot> $slots */
    private function input(SharedResource $resource, Teacher $teacher, string $date, array $slots, ?string $description = null): BookingInput
    {
        return new BookingInput($resource, $teacher, new \DateTimeImmutable($date), $slots, [], $description, false, null, []);
    }
}
