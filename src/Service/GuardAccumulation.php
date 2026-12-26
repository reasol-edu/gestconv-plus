<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\GuardPost;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Repository\GuardCompensationRepository;
use App\Repository\GuardShiftRepository;
use App\Repository\TeacherSubstitutionRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

/**
 * El tiempo de guardia acumulado con el que se ordena al profesorado, teniendo en cuenta las sustituciones del curso.
 *
 * Las guardias anotadas dicen quién las hizo y no se tocan (es lo que enseña el informe). Lo que cambia es a quién se le cuentan:
 *  - mientras dura una sustitución, lo del sustituido se le cuenta al sustituto/a, que ocupa su lugar en el turno;
 *  - al terminar vuelve al sustituido, junto con lo que el sustituto/a hizo entretanto en las guardias que heredó de él.
 *
 * Por eso cada guardia tiene un «titular» (a quién pertenece el turno) y, en una fecha, alguien que lo ocupa. Las sustituciones se
 * encadenan: si el sustituto/a también es sustituido, lo ocupa el último.
 */
#[AsDoctrineListener(event: Events::postFlush)]
final class GuardAccumulation implements ResetInterface
{
    /** @var array<string, list<TeacherSubstitution>> sustituciones por curso, recordadas hasta el siguiente flush */
    private array $memo = [];

    public function __construct(
        private readonly GuardShiftRepository $shifts,
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly GuardCompensationRepository $compensations,
    ) {}

    /**
     * Lo acumulado por cada docente en un tramo y tipo de puesto (`$post` null: las aulas) hasta una fecha.
     *
     * Incluye las compensaciones de la dirección, que se cuentan a quien ocupa el turno igual que las guardias; `compensation` es la
     * parte de los minutos que sale de ellas.
     *
     * @return array<string, array{minutes: int, last: ?\DateTimeImmutable, compensation: int}> por id (RFC 4122) del docente
     */
    public function accumulated(TimeSlot $slot, ?GuardPost $post, \DateTimeImmutable $upTo): array
    {
        $year          = $slot->getAcademicYear();
        $totals        = $this->shifts->accumulated($slot, $post, $upTo);
        $substitutions = $this->startedBy($year, $upTo);
        if ($substitutions !== []) {
            $totals = $this->reassign($year, $totals, $this->shifts->minutesInSubstitutionsForSlot($slot, $post, $upTo), $upTo);
        }

        $result = array_map(static fn (array $t): array => $t + ['compensation' => 0], $totals);
        foreach ($this->compensations->findActiveForSlot($slot) as $compensation) {
            $minutes = $compensation->minutesFor($post);
            if ($minutes === 0 || $compensation->getDate() > $upTo) {
                continue;
            }
            $holder = $this->holder($substitutions, self::idOf($compensation->getTeacher()), $slot->getId()->toRfc4122(), $compensation->getDate());
            $id     = $this->occupant($substitutions, $holder, $upTo);
            $result[$id] ??= ['minutes' => 0, 'last' => null, 'compensation' => 0];
            $result[$id]['minutes']      += $minutes;
            $result[$id]['compensation'] += $minutes;
        }

        return $result;
    }

    /**
     * Los minutos de cada docente en todo el curso hasta una fecha, en cualquier tramo y puesto (sin compensaciones: es un dato informativo).
     *
     * @return array<string, int> por id (RFC 4122) del docente
     */
    public function courseMinutes(AcademicYear $year, \DateTimeImmutable $upTo): array
    {
        $minutes = $this->shifts->courseMinutes($year, $upTo);
        if ($this->startedBy($year, $upTo) === []) {
            return $minutes;
        }

        $totals = array_map(static fn (int $m): array => ['minutes' => $m, 'last' => null], $minutes);

        return array_map(
            static fn (array $t): int => $t['minutes'],
            $this->reassign($year, $totals, $this->shifts->minutesInSubstitutions($year, $upTo), $upTo),
        );
    }

    /** Un cambio en las sustituciones cambia la respuesta: la memoria se vacía en cada flush. */
    public function postFlush(): void
    {
        $this->reset();
    }

    public function reset(): void
    {
        $this->memo = [];
    }

    /**
     * Quita de los totales a quienes intervienen en alguna sustitución y reparte sus guardias, una a una, entre quienes ocupan su turno.
     *
     * @param array<string, array{minutes: int, last: ?\DateTimeImmutable}>                             $totals
     * @param list<array{teacherId: string, slotId: string, date: \DateTimeImmutable, minutes: int}> $rows
     *
     * @return array<string, array{minutes: int, last: ?\DateTimeImmutable}>
     */
    private function reassign(AcademicYear $year, array $totals, array $rows, \DateTimeImmutable $upTo): array
    {
        $substitutions = $this->startedBy($year, $upTo);
        foreach ($rows as $row) {
            unset($totals[$row['teacherId']]);
        }

        foreach ($rows as $row) {
            $id    = $this->occupant($substitutions, $this->holder($substitutions, $row['teacherId'], $row['slotId'], $row['date']), $upTo);
            $entry = $totals[$id] ?? ['minutes' => 0, 'last' => null];
            $totals[$id] = [
                'minutes' => $entry['minutes'] + $row['minutes'],
                'last'    => $entry['last'] === null || $row['date'] > $entry['last'] ? $row['date'] : $entry['last'],
            ];
        }

        return $totals;
    }

    /**
     * A quién pertenece el turno de una guardia: a quien la hizo o, si la hizo sustituyendo a alguien en un tramo heredado, al sustituido.
     *
     * @param list<TeacherSubstitution> $substitutions
     */
    private function holder(array $substitutions, string $teacherId, string $slotId, \DateTimeImmutable $date): string
    {
        $seen = [];
        while (!isset($seen[$teacherId])) {
            $seen[$teacherId] = true;
            foreach ($substitutions as $s) {
                if (self::idOf($s->getSubstitute()) === $teacherId
                    && $s->getStartsOn() <= $date
                    && ($s->getEndedOn() === null || $date <= $s->getEndedOn())
                    && in_array(TeacherReplacement::GUARD . $slotId, $s->getInherited(), true)
                ) {
                    $teacherId = self::idOf($s->getReplaced());
                    continue 2;
                }
            }

            break;
        }

        return $teacherId;
    }

    /**
     * Quién ocupa el turno de un docente en una fecha: él mismo o, si entonces tiene quien le sustituya, el último de la cadena.
     *
     * @param list<TeacherSubstitution> $substitutions
     */
    private function occupant(array $substitutions, string $teacherId, \DateTimeImmutable $on): string
    {
        $seen = [];
        while (!isset($seen[$teacherId])) {
            $seen[$teacherId] = true;
            foreach ($substitutions as $s) {
                if (self::idOf($s->getReplaced()) === $teacherId && ($s->getEndedOn() === null || $on < $s->getEndedOn())) {
                    $teacherId = self::idOf($s->getSubstitute());
                    continue 2;
                }
            }

            break;
        }

        return $teacherId;
    }

    /** @return list<TeacherSubstitution> las que ya habían empezado en una fecha */
    private function startedBy(AcademicYear $year, \DateTimeImmutable $date): array
    {
        $all = $this->memo[$year->getId()->toRfc4122()] ??= $this->substitutions->findByAcademicYear($year);

        return array_values(array_filter($all, static fn (TeacherSubstitution $s): bool => $s->getStartsOn() <= $date));
    }

    private static function idOf(Teacher $teacher): string
    {
        return $teacher->getId()->toRfc4122();
    }
}
