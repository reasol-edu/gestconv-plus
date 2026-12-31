<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Repository\GroupRepository;
use App\Repository\GroupTeacherRepository;
use App\Repository\SanctionTaskRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Repository\TimeSlotRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Cuando un docente sustituye a otro (una baja, un cambio de plaza…), hereda lo que tenía el sustituido en el curso: los perfiles del
 * centro (comisión de convivencia, orientación y coordinación de actividades), las tutorías, las materias que imparte en cada grupo y
 * las guardias, con su tiempo acumulado ({@see GuardAccumulation}). Es una **copia**: el docente sustituido conserva lo suyo. No se
 * copian los roles generales, el equipo directivo (administración del centro) y la administración global: son de la persona.
 *
 * Queda anotado qué se añadió ({@see TeacherSubstitution}) y al terminar la sustitución se le quita al sustituto/a eso y solo eso.
 *
 * Una sustitución es de un solo curso: al activar otro terminan las que sigan abiertas ({@see endAll()}). Si no, el sustituto/a se
 * quedaría con los perfiles, que son del centro y no del curso.
 *
 * Ningún método hace flush y todos consultan la base de datos: hay que guardar entre dos llamadas que dependan una de la otra.
 */
final class TeacherReplacement
{
    /** Los perfiles del centro que puede tener anotados una sustitución. */
    public const array PROFILES = [self::CENTRE_ADMIN, 'committee', 'counselor', 'activities'];

    /** El equipo directivo ya no se hereda, pero las sustituciones que empezaron antes sí lo copiaron y hay que quitarlo al terminar. */
    private const string CENTRE_ADMIN = 'admin';

    /** Las claves con que se anota cada cosa heredada: el prefijo y el identificador de lo que sea. */
    public const string PROFILE = 'profile:';
    public const string TUTOR   = 'tutor:';
    public const string SUBJECT = 'subject:';
    public const string GUARD   = 'guard:';

    private const array COUNTERS = [self::PROFILE => 'profiles', self::TUTOR => 'tutorships', self::SUBJECT => 'subjects', self::GUARD => 'guards'];

    public function __construct(
        private readonly GroupRepository $groups,
        private readonly GroupTeacherRepository $groupTeachers,
        private readonly TimeSlotRepository $timeSlots,
        private readonly SanctionTaskRepository $sanctionTasks,
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Empieza la sustitución de $from por $to (los dos del curso) y le copia lo que tenía. Si ya le estaba sustituyendo, completa lo
     * que falte (menos lo que se le quitó por el camino, que no se le devuelve) y, si se da un día, corrige desde cuándo.
     *
     * @param \DateTimeImmutable|null $startsOn desde cuándo le sustituye (por defecto, hoy o el día que ya tuviera)
     * @param bool                    $adopt    si lo que ambos ya tenían en común es también de la sustitución (se le copió antes a mano
     *                                          o con una versión anterior): se le quitará al terminar
     *
     * @return array{profiles: int, tutorships: int, subjects: int, guards: int, withheld: int, since: \DateTimeImmutable} lo que se
     *         ha copiado (sin contar lo que $to ya tenía), cuántas cosas no se le devuelven y desde cuándo le sustituye
     *
     * @throws TeacherReplacementException
     */
    public function start(Teacher $from, Teacher $to, AcademicYear $year, ?Teacher $actor = null, ?\DateTimeImmutable $startsOn = null, bool $adopt = false): array
    {
        if ($from === $to) {
            throw new TeacherReplacementException(TeacherReplacementException::SAME_TEACHER);
        }
        $today = $this->clock->now()->setTime(0, 0);
        if ($startsOn !== null && $startsOn > $today) {
            throw new TeacherReplacementException(TeacherReplacementException::FUTURE_START);
        }

        $substitution = $this->substitutions->findOpenByReplaced($year, $from);
        if ($substitution !== null && $substitution->getSubstitute() !== $to) {
            throw new TeacherReplacementException(TeacherReplacementException::ALREADY_REPLACED, $from, $substitution->getSubstitute());
        }
        // Quien ahora mismo tiene quien le sustituya no puede sustituir a nadie (tampoco se podría cerrar un círculo).
        $own = $this->substitutions->findOpenByReplaced($year, $to);
        if ($own !== null) {
            throw new TeacherReplacementException(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $to, $own->getSubstitute());
        }

        if ($substitution === null) {
            $substitution = new TeacherSubstitution($year, $from, $to, $startsOn ?? $today, $actor);
            $this->em->persist($substitution);
        } elseif ($startsOn !== null) {
            $substitution->setStartsOn($startsOn);
        }

        $copied    = ['profiles' => 0, 'tutorships' => 0, 'subjects' => 0, 'guards' => 0];
        $inherited = [];
        $withheld  = 0;
        $lost      = $substitution->getLost();
        foreach ($this->inheritableFrom($from, $year) as $key => $item) {
            if ($this->has($to, $key, $item, $year)) {
                if ($adopt) {
                    $inherited[] = $key;
                }
                continue;
            }
            if (isset($lost[$key])) {
                ++$withheld;
                continue;
            }
            $this->add($to, $key, $item, $year);
            $inherited[] = $key;
            ++$copied[self::COUNTERS[self::kindOf($key)]];
        }
        $substitution->addInherited($inherited);

        return $copied + ['withheld' => $withheld, 'since' => $substitution->getStartsOn()];
    }

    /**
     * Corrige desde cuándo se sustituye a un docente, sin tocar las asignaciones de nadie (también si su sustituto/a está sustituido).
     *
     * @return TeacherSubstitution|null la sustitución corregida (null: nadie le sustituye)
     *
     * @throws TeacherReplacementException
     */
    public function changeStart(Teacher $replaced, AcademicYear $year, \DateTimeImmutable $startsOn): ?TeacherSubstitution
    {
        if ($startsOn > $this->clock->now()->setTime(0, 0)) {
            throw new TeacherReplacementException(TeacherReplacementException::FUTURE_START);
        }

        return $this->substitutions->findOpenByReplaced($year, $replaced)?->setStartsOn($startsOn);
    }

    /**
     * Lo que tiene el sustituto/a de una sustitución en curso, según de dónde le viene, y lo que heredó y ya no tiene.
     *
     * @return array{own: list<InheritableAssignment>, others: list<InheritableAssignment>, inherited: list<InheritableAssignment>, lost: list<InheritableAssignment>}
     */
    public function breakdown(TeacherSubstitution $substitution): array
    {
        $year   = $substitution->getAcademicYear();
        $result = ['own' => [], 'others' => [], 'inherited' => [], 'lost' => []];

        /** @var array<string, Teacher> $others */
        $others = [];
        foreach ($this->substitutions->findOpenBySubstitute($year, $substitution->getSubstitute()) as $other) {
            if ($other !== $substitution) {
                $others += array_fill_keys($other->getInherited(), $other->getReplaced());
            }
        }

        $inherited = array_flip($substitution->getInherited());
        $current   = $this->assignmentsOf($substitution->getSubstitute(), $year);
        foreach ($current as $key => $item) {
            $source = match (true) {
                isset($inherited[$key]) => 'inherited',
                isset($others[$key])    => 'others',
                default                 => 'own',
            };
            $result[$source][] = self::describe($key, $item instanceof GroupTeacher ? $item->getGroup() : $item, $source === 'others' ? $others[$key] : null);
        }

        // Lo que falta solo se conoce por su clave: el grupo o el tramo hay que buscarlo (si se ha borrado, no se enseña).
        $gone = array_diff_key(array_fill_keys(array_keys($inherited), null) + $substitution->getLost(), $current);
        if ($gone !== []) {
            $items = [];
            foreach ([
                ...$this->groups->findByActiveYearOfCentreOrderedByName($year->getEducationalCentre(), $year),
                ...$this->timeSlots->findByAcademicYearOrdered($year),
            ] as $item) {
                $items[$item->getId()->toRfc4122()] = $item;
            }
            foreach (array_keys(self::COUNTERS) as $kind) {
                foreach ($gone as $key => $day) {
                    $item = $items[explode(':', $key, 3)[1] ?? ''] ?? null;
                    if (self::kindOf($key) === $kind && ($kind === self::PROFILE || $item !== null)) {
                        $result['lost'][] = self::describe($key, $item, lostOn: $day !== null ? new \DateTimeImmutable($day) : null);
                    }
                }
            }
        }

        return $result;
    }

    private static function describe(string $key, Group|TimeSlot|null $item, ?Teacher $from = null, ?\DateTimeImmutable $lostOn = null): InheritableAssignment
    {
        $kind = self::kindOf($key);

        return new InheritableAssignment(
            rtrim($kind, ':'),
            profile: $kind === self::PROFILE ? substr($key, strlen(self::PROFILE)) : null,
            group: $item instanceof Group ? $item : null,
            subject: $kind === self::SUBJECT ? explode(':', $key, 3)[2] ?? null : null,
            slot: $item instanceof TimeSlot ? $item : null,
            from: $from,
            lostOn: $lostOn,
        );
    }

    /**
     * Termina la sustitución en curso de un docente: el tiempo de guardia acumulado vuelve a él y al sustituto/a se le quita lo que se
     * le añadió.
     *
     * @return array{substitute: Teacher, removed: int, kept: int}|null lo que se ha quitado y cuántas materias se conservan porque
     *                                                                  tienen tareas de sanción (null: nadie le sustituía)
     */
    public function end(Teacher $replaced, AcademicYear $year, ?Teacher $actor = null): ?array
    {
        $substitution = $this->substitutions->findOpenByReplaced($year, $replaced);

        return $substitution === null ? null : $this->finish($substitution, $actor);
    }

    /**
     * Termina todas las sustituciones en curso de un curso académico (porque se activa otro, o porque ya no es el activo).
     *
     * @return int cuántas eran
     */
    public function endAll(AcademicYear $year, ?Teacher $actor = null): int
    {
        $open = $this->substitutions->findOpenByAcademicYear($year);
        foreach ($open as $substitution) {
            $this->finish($substitution, $actor);
        }

        return count($open);
    }

    /**
     * Termina todas las sustituciones que esté haciendo un docente (porque deja el curso). Si a él también le sustituye alguien, esa
     * persona pasa a sustituir directamente a quienes él sustituía y conserva lo que ya había heredado.
     *
     * @return array{replaced: list<Teacher>, heir: Teacher|null} a quienes sustituía y quién les sustituye ahora (null: nadie)
     */
    public function endAllBy(Teacher $substitute, AcademicYear $year, ?Teacher $actor = null): array
    {
        $ending = $this->substitutions->findOpenBySubstitute($year, $substitute);
        $next   = $ending === [] ? null : $this->substitutions->findOpenByReplaced($year, $substitute);
        if ($next !== null) {
            $this->handOver($ending, $next, $actor);
        } else {
            foreach ($ending as $substitution) {
                $this->finish($substitution, $actor);
            }
        }

        return [
            'replaced' => array_map(static fn (TeacherSubstitution $s): Teacher => $s->getReplaced(), $ending),
            'heir'     => $next?->getSubstitute(),
        ];
    }

    /**
     * Quita de en medio de una cadena a un docente: su sustituto/a ($next) toma, desde hoy, las sustituciones que él hacía ($ending).
     *
     * La sustitución $next se cierra también, salvo que el docente tuviera algo por su cuenta: entonces su sustituto/a lo sigue
     * cubriendo, y se termina aparte.
     *
     * @param list<TeacherSubstitution> $ending
     */
    private function handOver(array $ending, TeacherSubstitution $next, ?Teacher $actor): void
    {
        $year   = $next->getAcademicYear();
        $leaver = $next->getReplaced();
        $heir   = $next->getSubstitute();
        $own    = array_keys($this->inheritableFrom($leaver, $year));

        $handedOver = [];
        foreach ($ending as $substitution) {
            $replaced = $substitution->getReplaced();
            // Lo que tiene el sustituido y al heredero le llegó por el docente que se va, aunque este lo tuviera ya por su cuenta.
            $covered = array_diff(
                [...$substitution->getInherited(), ...array_keys($this->inheritableFrom($replaced, $year))],
                [self::PROFILE . self::CENTRE_ADMIN],
            );
            $keys = array_values(array_intersect($next->getInherited(), $covered));

            $direct = new TeacherSubstitution($year, $replaced, $heir, $this->clock->now(), $actor);
            $this->em->persist($direct->addInherited($keys));
            // Lo que ya se le había quitado al heredero sigue quitado: repetir «Sustituir» no se lo devuelve.
            foreach (array_intersect_key($next->getLost(), array_flip($covered)) as $key => $day) {
                $direct->addInherited([$key])->markLost([$key], new \DateTimeImmutable($day));
            }
            $handedOver = [...$handedOver, ...$keys];

            $this->finish($substitution, $actor, cascade: false);
            $own = array_diff($own, $substitution->getInherited());
        }

        if ($own === []) {
            $next->end($this->clock->now(), $actor);
            $this->withdraw($heir, array_values(array_diff($next->getInherited(), $handedOver)), $next, $year);
        } else {
            // Lo traspasado ya no es de $next: si siguiera anotado, no se le quitaría al heredero al volver el primer sustituido.
            $next->markLost(array_values(array_diff($handedOver, $own)), $this->clock->now());
        }
    }

    /**
     * @param bool $cascade si lo quitado se le quita también a quien sustituya al sustituto/a
     *
     * @return array{substitute: Teacher, removed: int, kept: int}
     */
    private function finish(TeacherSubstitution $substitution, ?Teacher $actor, bool $cascade = true): array
    {
        $year       = $substitution->getAcademicYear();
        $substitute = $substitution->getSubstitute();
        // Una fecha anterior al comienzo no puede ser: las dos son de hoy como muy tarde.
        $substitution->end($this->clock->now(), $actor);

        [$removed, $kept] = $this->withdraw($substitute, $substitution->getInherited(), $substitution, $year, $cascade);

        return ['substitute' => $substitute, 'removed' => $removed, 'kept' => $kept];
    }

    /**
     * Quita a un docente lo que heredó en una sustitución, salvo lo que le siga correspondiendo por otra en curso. Si a él también le
     * sustituye alguien, que lo heredó a su vez, se le quita igualmente (con $cascade).
     *
     * @param list<string> $keys
     *
     * @return array{0: int, 1: int} lo quitado y las materias conservadas
     */
    private function withdraw(Teacher $teacher, array $keys, TeacherSubstitution $ended, AcademicYear $year, bool $cascade = true): array
    {
        $others = $this->substitutions->findOpenBySubstitute($year, $teacher);
        // Los perfiles son del centro: al terminar una sustitución de un curso anterior, puede necesitarlos por otra del activo.
        $active = $year->getEducationalCentre()->getActiveAcademicYear();
        if ($active !== null && $active !== $year) {
            $others = [...$others, ...$this->substitutions->findOpenBySubstitute($active, $teacher)];
        }
        foreach ($others as $other) {
            if ($other === $ended) {
                continue;
            }
            // También lo que esa otra ya tiene anotado, aunque el sustituido haya dejado de tenerlo: se le quitará cuando termine ella.
            // Y el equipo directivo, que solo puede venir de una sustitución anterior a la 1.50.0: esas lo conservan hasta que terminen.
            $stillNeeded = array_values(array_intersect(
                $keys,
                [...$other->getInherited(), ...array_keys($this->assignmentsOf($other->getReplaced(), $other->getAcademicYear()))],
            ));
            $other->addInherited($stillNeeded);
            $keys = array_values(array_diff($keys, $stillNeeded));
        }

        $removed = $kept = 0;
        foreach (array_intersect_key($this->assignmentsOf($teacher, $year), array_flip($keys)) as $key => $item) {
            if ($this->remove($teacher, $key, $item, $year)) {
                ++$removed;
            } else {
                ++$kept;
            }
        }

        $next = $cascade ? $this->substitutions->findOpenByReplaced($year, $teacher) : null;
        if ($next !== null) {
            $this->withdraw($next->getSubstitute(), array_values(array_intersect($keys, $next->getInherited())), $next, $year);
        }

        return [$removed, $kept];
    }

    /**
     * Lo que hereda quien sustituye a un docente en el curso: todo lo que tiene menos los roles generales.
     *
     * @return array<string, Group|GroupTeacher|TimeSlot|null>
     */
    private function inheritableFrom(Teacher $teacher, AcademicYear $year): array
    {
        return array_diff_key($this->assignmentsOf($teacher, $year), [self::PROFILE . self::CENTRE_ADMIN => true]);
    }

    /**
     * Lo que tiene un docente en el curso, por clave.
     *
     * @return array<string, Group|GroupTeacher|TimeSlot|null> (los perfiles no tienen más dato que su clave)
     */
    private function assignmentsOf(Teacher $teacher, AcademicYear $year): array
    {
        $centre = $year->getEducationalCentre();
        $result = [];
        foreach (self::PROFILES as $profile) {
            if (self::hasProfile($teacher, $profile, $centre)) {
                $result[self::PROFILE . $profile] = null;
            }
        }
        foreach ($this->groups->findTutoredByActiveYear($centre, $teacher, $year) as $group) {
            $result[self::TUTOR . $group->getId()->toRfc4122()] = $group;
        }
        foreach ($this->groupTeachers->findByTeacherAndAcademicYearOrdered($teacher, $year) as $assignment) {
            $result[self::subjectKey($assignment)] = $assignment;
        }
        foreach ($this->timeSlots->findGuardedByTeacherInYear($teacher, $year) as $slot) {
            $result[self::GUARD . $slot->getId()->toRfc4122()] = $slot;
        }

        return $result;
    }

    public static function subjectKey(GroupTeacher $assignment): string
    {
        return self::SUBJECT . $assignment->getGroup()->getId()->toRfc4122() . ':' . $assignment->getSubject();
    }

    private static function kindOf(string $key): string
    {
        return substr($key, 0, (int) strpos($key, ':') + 1);
    }

    /** Si el docente ya tiene eso mismo (en memoria: puede ser un alta que todavía no se ha guardado). */
    private function has(Teacher $teacher, string $key, Group|GroupTeacher|TimeSlot|null $item, AcademicYear $year): bool
    {
        return match (true) {
            $item instanceof Group        => $item->getTutors()->contains($teacher),
            $item instanceof GroupTeacher => $item->getGroup()->hasTeacherSubject($teacher, $item->getSubject()),
            $item instanceof TimeSlot     => $item->getGuards()->contains($teacher),
            default                       => self::hasProfile($teacher, substr($key, strlen(self::PROFILE)), $year->getEducationalCentre()),
        };
    }

    private function add(Teacher $teacher, string $key, Group|GroupTeacher|TimeSlot|null $item, AcademicYear $year): void
    {
        $centre = $year->getEducationalCentre();
        match (true) {
            $item instanceof Group          => $item->addTutor($teacher),
            $item instanceof GroupTeacher   => $item->getGroup()->addTeacher($teacher, $item->getSubject()),
            $item instanceof TimeSlot       => $item->addGuard($teacher),
            $key === self::PROFILE . 'committee'  => $centre->addCommitteeMember($teacher),
            $key === self::PROFILE . 'counselor'  => $centre->addCounselor($teacher),
            default                               => $centre->addActivityCoordinator($teacher),
        };
    }

    /** @return bool falso si se conserva: borrar una materia con tareas de sanción borraría también las tareas */
    private function remove(Teacher $teacher, string $key, Group|GroupTeacher|TimeSlot|null $item, AcademicYear $year): bool
    {
        if ($item instanceof GroupTeacher && $this->sanctionTasks->existsForGroupTeacher($item)) {
            return false;
        }

        $centre = $year->getEducationalCentre();
        match (true) {
            $item instanceof Group          => $item->removeTutor($teacher),
            $item instanceof GroupTeacher   => $item->getGroup()->removeTeacherAssignment($item),
            $item instanceof TimeSlot       => $item->removeGuard($teacher),
            $key === self::PROFILE . self::CENTRE_ADMIN => $centre->removeAdmin($teacher),
            $key === self::PROFILE . 'committee'  => $centre->removeCommitteeMember($teacher),
            $key === self::PROFILE . 'counselor'  => $centre->removeCounselor($teacher),
            default                               => $centre->removeActivityCoordinator($teacher),
        };

        return true;
    }

    public static function hasProfile(Teacher $teacher, string $profile, EducationalCentre $centre): bool
    {
        return match ($profile) {
            self::CENTRE_ADMIN => $centre->getAdmins()->contains($teacher),
            'committee' => $centre->getCommitteeMembers()->contains($teacher),
            'counselor' => $centre->getCounselors()->contains($teacher),
            default     => $centre->getActivityCoordinators()->contains($teacher),
        };
    }
}
