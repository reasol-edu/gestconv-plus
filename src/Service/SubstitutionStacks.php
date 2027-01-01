<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Absence;
use App\Entity\GroupTeacher;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;

/**
 * Las sustituciones en vigor de un curso, como una pila por plaza.
 *
 * La plaza es del titular (`replaced`) y ejerce en ella el último en llegar. Si Ana cae enferma y la sustituye Nico, y a Nico Quim, la
 * plaza de Ana es [Nico, Quim]: las dos sustituciones son de Ana, no una de la otra. Cuando vuelve alguien salen los que llegaron
 * después que él; si alguien se marcha de en medio, los demás siguen igual.
 *
 * Un docente está sustituido si tiene a alguien encima en alguna pila: en la suya, o en la de aquel a quien sustituía.
 */
final readonly class SubstitutionStacks
{
    /** @var array<string, non-empty-list<TeacherSubstitution>> por id (RFC 4122) del titular, de la primera a la última en llegar */
    private array $stacks;

    /** @param list<TeacherSubstitution> $substitutions */
    private function __construct(array $substitutions)
    {
        // Los ids son UUID v7: ordenarlos es ordenar por cuándo se registraron.
        usort($substitutions, static fn (TeacherSubstitution $a, TeacherSubstitution $b): int => $a->getId()->toRfc4122() <=> $b->getId()->toRfc4122());
        $stacks = [];
        foreach ($substitutions as $substitution) {
            $stacks[self::idOf($substitution->getReplaced())][] = $substitution;
        }
        $this->stacks = $stacks;
    }

    /** @param list<TeacherSubstitution> $substitutions las de un curso: se queda con las que siguen abiertas */
    public static function open(array $substitutions): self
    {
        return new self(array_values(array_filter($substitutions, static fn (TeacherSubstitution $s): bool => $s->isOpen())));
    }

    /** @param list<TeacherSubstitution> $substitutions las de un curso: se queda con las que estaban en vigor ese día */
    public static function on(array $substitutions, \DateTimeImmutable $day): self
    {
        return new self(array_values(array_filter(
            $substitutions,
            static fn (TeacherSubstitution $s): bool => $s->getStartsOn() <= $day && ($s->getEndedOn() === null || $day < $s->getEndedOn()),
        )));
    }

    /**
     * Los días de una ausencia en que nadie sustituye al docente, por tramos seguidos (vacío: está cubierta entera).
     *
     * @param list<TeacherSubstitution> $substitutions las de su curso
     *
     * @return list<UncoveredAbsence>
     */
    public static function uncovered(array $substitutions, Absence $absence): array
    {
        if ($absence->hasSubstitute()) {
            return [];
        }
        $from = $absence->getStartDate();
        $to   = $absence->getEndDate();
        // Solo cambia algo los días en que empieza o termina alguna sustitución: basta con mirar entre uno y otro.
        $days = [$from->format('Y-m-d') => $from];
        foreach ($substitutions as $substitution) {
            foreach ([$substitution->getStartsOn(), $substitution->getEndedOn()] as $day) {
                if ($day !== null && $day > $from && $day <= $to) {
                    $days[$day->format('Y-m-d')] = $day;
                }
            }
        }
        ksort($days);
        $days = array_values($days);

        $result = [];
        $start  = null;
        foreach ($days as $i => $day) {
            $covered = isset(self::on($substitutions, $day)->absentIds()[self::idOf($absence->getTeacher())]);
            if (!$covered) {
                $start ??= $day;
            }
            $last = !isset($days[$i + 1]);
            if ($start !== null && ($covered || $last)) {
                $result[] = new UncoveredAbsence($absence, $start, $covered ? $day->modify('-1 day') : $to);
                $start    = null;
            }
        }

        return $result;
    }

    /** @return list<TeacherSubstitution> las que hace un docente, una por cada plaza que ocupa */
    public function by(Teacher $substitute): array
    {
        return array_values(array_filter(array_merge(...array_values($this->stacks)), static fn (TeacherSubstitution $s): bool => $s->getSubstitute() === $substitute));
    }

    /**
     * Las de quien sustituye directamente a un docente, una por cada plaza que ocupaba (vacío: nadie le sustituye).
     *
     * @return list<TeacherSubstitution>
     */
    public function over(Teacher $teacher): array
    {
        $result = [];
        foreach ($this->parts($teacher) as $above) {
            if ($above !== []) {
                $result[] = $above[0];
            }
        }

        return $result;
    }

    /**
     * Todas las que terminan si un docente vuelve: las de quienes llegaron después que él a las plazas que ocupa.
     *
     * @return list<TeacherSubstitution>
     */
    public function above(Teacher $teacher): array
    {
        return array_merge(...$this->parts($teacher));
    }

    /** A quién sustituye directamente: al que estaba antes en la pila o, si era el primero, al titular. */
    public function below(TeacherSubstitution $substitution): Teacher
    {
        $previous = $substitution->getReplaced();
        foreach ($this->stacks[self::idOf($previous)] ?? [] as $other) {
            if ($other === $substitution) {
                break;
            }
            $previous = $other->getSubstitute();
        }

        return $previous;
    }

    /** Quién ejerce en la plaza de un titular: el último en llegar o, si no hay nadie, él mismo. */
    public function occupant(Teacher $titular): Teacher
    {
        $stack = $this->stacks[self::idOf($titular)] ?? [];

        return $stack === [] ? $titular : $stack[array_key_last($stack)]->getSubstitute();
    }

    public function occupantId(string $titularId): string
    {
        $stack = $this->stacks[$titularId] ?? [];

        return $stack === [] ? $titularId : self::idOf($stack[array_key_last($stack)]->getSubstitute());
    }

    /** @return array<string, true> ids (RFC 4122) de quienes tienen a alguien que les sustituye */
    public function absentIds(): array
    {
        $result = [];
        foreach ($this->stacks as $titularId => $stack) {
            $result[$titularId] = true;
            foreach (array_slice($stack, 0, -1) as $substitution) {
                $result[self::idOf($substitution->getSubstitute())] = true;
            }
        }

        return $result;
    }

    /**
     * Las materias de un grupo que alguien está dando: sin las de un docente sustituido que ya da su sustituto/a.
     *
     * @param iterable<GroupTeacher> $assignments
     *
     * @return list<GroupTeacher>
     */
    public function taught(iterable $assignments): array
    {
        $all    = [...$assignments];
        $result = [];
        foreach ($all as $assignment) {
            $above = array_map(static fn (TeacherSubstitution $s): Teacher => $s->getSubstitute(), $this->above($assignment->getTeacher()));
            if (!array_any($all, static fn (GroupTeacher $gt): bool => $gt->getSubject() === $assignment->getSubject() && in_array($gt->getTeacher(), $above, true))) {
                $result[] = $assignment;
            }
        }

        return $result;
    }

    /** Cuántas personas están sustituyendo a otra: quien ocupa varias plazas del mismo docente cuenta una vez, como en el listado. */
    public function count(): int
    {
        $pairs = [];
        foreach ($this->stacks as $stack) {
            foreach ($stack as $substitution) {
                $pairs[self::idOf($this->below($substitution)) . '|' . self::idOf($substitution->getSubstitute())] = true;
            }
        }

        return count($pairs);
    }

    /** @return list<list<TeacherSubstitution>> por cada plaza en que está un docente, las que tiene encima */
    private function parts(Teacher $teacher): array
    {
        $own    = $this->stacks[self::idOf($teacher)] ?? [];
        $result = [$own];
        foreach ($this->stacks as $stack) {
            foreach ($stack as $i => $substitution) {
                if ($substitution->getSubstitute() === $teacher) {
                    $result[] = array_slice($stack, $i + 1);
                }
            }
        }

        return $result;
    }

    private static function idOf(Teacher $teacher): string
    {
        return $teacher->getId()->toRfc4122();
    }
}
