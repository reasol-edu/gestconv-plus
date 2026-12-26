<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\GuardCompensation;
use App\Entity\GuardLogEntry;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\AbsenceRepository;
use App\Repository\GuardCompensationRepository;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\String\u;

/**
 * Las compensaciones de minutos de un tramo ({@see GuardCompensation}): qué se propone, darlas de alta y anularlas. Solo la dirección y
 * los administradores. Todo queda en el historial del tramo del día desde el que cuentan.
 */
final class GuardCompensator
{
    /** Tope por categoría: evita que una errata (300 por 30) deje a alguien fuera del reparto todo el curso sin que se note. */
    public const int MAX_MINUTES = 3000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GuardRoster $roster,
        private readonly GuardAccumulation $accumulation,
        private readonly GuardCompensationRepository $compensations,
        private readonly AbsenceRepository $absences,
    ) {}

    /**
     * A quién se puede compensar: quien tiene guardia en el tramo y no está sustituido ese día (entonces es otro quien ocupa su turno).
     *
     * @return list<Teacher> por orden alfabético
     */
    public function teachers(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        $substituted = $this->absences->findSubstitutedTeacherIdsOn($slot->getAcademicYear(), $date);
        $teachers    = array_values(array_filter(
            $slot->getGuards()->toArray(),
            static fn (Teacher $t): bool => !isset($substituted[$t->getId()->toRfc4122()]),
        ));
        $key = static fn (Teacher $t): string => u($t->getName()->sortable())->ascii()->lower()->toString();
        usort($teachers, static fn (Teacher $a, Teacher $b): int => $key($a) <=> $key($b));

        return $teachers;
    }

    /**
     * Lo que lleva un docente en cada categoría del tramo y el mínimo de sus compañeros.
     *
     * @return list<GuardCompensationRow> las aulas y después los puestos habilitados
     */
    public function rows(TimeSlot $slot, \DateTimeImmutable $date, Teacher $teacher): array
    {
        $peers = array_filter($this->teachers($slot, $date), static fn (Teacher $t): bool => !$t->getId()->equals($teacher->getId()));

        $rows = [];
        foreach ($this->categories($slot) as $key => $post) {
            $accumulated = $this->accumulation->accumulated($slot, $post, $date);
            $minutes     = array_map(static fn (Teacher $t): int => $accumulated[$t->getId()->toRfc4122()]['minutes'] ?? 0, $peers);
            $rows[]      = new GuardCompensationRow(
                $key,
                $post?->getName(),
                $accumulated[$teacher->getId()->toRfc4122()]['minutes'] ?? 0,
                $minutes === [] ? null : min($minutes),
            );
        }

        return $rows;
    }

    /**
     * @param array<string, int> $minutes por categoría; las que no son del tramo o suman 0 se ignoran
     *
     * @throws GuardRosterException
     */
    public function compensate(TimeSlot $slot, \DateTimeImmutable $date, Teacher $teacher, array $minutes, string $reason, Teacher $actor): GuardCompensation
    {
        $this->assertManagement($slot, $actor);
        if (!in_array($teacher->getId()->toRfc4122(), array_map(static fn (Teacher $t): string => $t->getId()->toRfc4122(), $this->teachers($slot, $date)), true)) {
            throw new GuardRosterException(GuardRosterException::NOT_AVAILABLE);
        }

        $added = $names = [];
        foreach ($this->categories($slot) as $key => $post) {
            $value = $minutes[$key] ?? 0;
            if ($value < 0 || $value > self::MAX_MINUTES || $value % GuardShift::STEP !== 0) {
                throw new GuardRosterException(GuardRosterException::INVALID_COMPENSATION, ['max' => self::MAX_MINUTES]);
            }
            if ($value > 0) {
                $added[$key] = $value;
                if ($post !== null) {
                    $names[] = $post->getName() . ': ' . $value;
                }
            }
        }
        if ($added === []) {
            throw new GuardRosterException(GuardRosterException::NO_MINUTES);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new GuardRosterException(GuardRosterException::REASON_REQUIRED);
        }

        $compensation = new GuardCompensation($slot, $teacher, $date, $added, $reason, $actor);
        $this->em->persist($compensation);
        $this->em->persist(new GuardLogEntry($slot, $date, $actor, GuardLogEntry::COMPENSATED, [
            'teacher' => $teacher->getName()->full(),
            'classes' => $added[GuardCompensation::CLASSES] ?? null,
            'posts'   => $names === [] ? null : implode(', ', $names),
            'reason'  => $reason,
        ]));
        $this->em->flush();

        return $compensation;
    }

    /**
     * Anula una compensación: deja de contar, también en los días pasados. Se anota en el historial del mismo día en que se puso.
     *
     * @throws GuardRosterException
     */
    public function cancel(TimeSlot $slot, string $id, Teacher $actor): void
    {
        $this->assertManagement($slot, $actor);
        $compensation = $this->compensations->findActiveForSlotAndId($slot, $id);
        if ($compensation === null) {
            throw new GuardRosterException(GuardRosterException::NOT_FOUND);
        }

        $compensation->cancel();
        $this->em->persist(new GuardLogEntry($slot, $compensation->getDate(), $actor, GuardLogEntry::COMPENSATION_CANCELLED, [
            'teacher' => $compensation->getTeacher()->getName()->full(),
            'minutes' => array_sum($compensation->getMinutes()),
        ]));
        $this->em->flush();
    }

    /** @return array<string, GuardPost|null> las aulas (null) y los puestos activos habilitados en el tramo, por su clave */
    private function categories(TimeSlot $slot): array
    {
        $categories = [GuardCompensation::CLASSES => null];
        foreach ($slot->getGuardPosts() as $post) {
            if ($post->isActive()) {
                $categories[GuardCompensation::keyOf($post)] = $post;
            }
        }

        return $categories;
    }

    private function assertManagement(TimeSlot $slot, Teacher $actor): void
    {
        if (!$this->roster->isManagement($actor, $slot->getAcademicYear()->getEducationalCentre())) {
            throw new GuardRosterException(GuardRosterException::FORBIDDEN);
        }
    }
}
