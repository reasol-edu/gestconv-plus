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
 * Si al sustituto/a también le sustituyen, las plazas se apilan ({@see SubstitutionStacks}): quien llega ocupa todas las del anterior.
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
        private readonly SanctionTaskMover $sanctionTasks,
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

        $stacks = $this->substitutions->findOpenStacks($year);
        $rows   = [];
        foreach ($stacks->over($from) as $substitution) {
            if ($substitution->getSubstitute() !== $to) {
                throw new TeacherReplacementException(TeacherReplacementException::ALREADY_REPLACED, $from, $substitution->getSubstitute());
            }
            $rows[$substitution->getReplaced()->getId()->toRfc4122()] = $substitution;
        }
        // Quien ahora mismo tiene quien le sustituya no puede sustituir a nadie (tampoco se podría cerrar un círculo).
        $over = $stacks->over($to)[0] ?? null;
        if ($over !== null) {
            throw new TeacherReplacementException(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $to, $over->getSubstitute());
        }

        $since = $startsOn ?? ((reset($rows) ?: null)?->getStartsOn() ?? $today);
        if ($startsOn !== null) {
            foreach ($rows as $substitution) {
                $substitution->setStartsOn($startsOn);
            }
        }

        $items    = $this->inheritableFrom($from, $year);
        $copied   = ['profiles' => 0, 'tutorships' => 0, 'subjects' => 0, 'guards' => 0];
        $withheld = 0;
        $own      = array_keys($this->assignmentsOf($to, $year));
        foreach ($this->byPost($from, array_keys($items), $stacks) as [$titular, $keys]) {
            $substitution = $rows[$titular->getId()->toRfc4122()] ?? null;
            if ($substitution === null) {
                $substitution = new TeacherSubstitution($year, $titular, $to, $since, $actor);
                $substitution->setOwn($own);
                $this->em->persist($substitution);
            }
            $inherited = [];
            foreach ($keys as $key) {
                if ($this->has($to, $key, $items[$key], $year)) {
                    if ($adopt) {
                        $inherited[] = $key;
                    }
                } elseif ($substitution->hasInherited($key)) {
                    // Lo tuvo y se le quitó por el camino: no se le devuelve.
                    ++$withheld;
                } else {
                    $this->add($to, $key, $items[$key], $year);
                    $inherited[] = $key;
                    ++$copied[self::COUNTERS[self::kindOf($key)]];
                }
                if ($items[$key] instanceof GroupTeacher) {
                    // Quien llega se encarga también de las tareas de sanción que estén por hacer.
                    $this->moveTasks($items[$key], $to, $today);
                }
            }
            $substitution->addInherited($inherited);
        }

        return $copied + ['withheld' => $withheld, 'since' => $since];
    }

    /**
     * Reparte lo que tiene un docente entre las plazas que ocupa: la de cada titular al que sustituye y la suya propia, que solo cuenta
     * si tiene algo por su cuenta (o si no sustituye a nadie). Quien le sustituya las ocupará todas. Lo que se le asignó mientras
     * sustituía a una sola persona también es de esa plaza.
     *
     * @param list<string> $keys
     *
     * @return list<array{0: Teacher, 1: list<string>}>
     */
    private function byPost(Teacher $teacher, array $keys, SubstitutionStacks $stacks): array
    {
        $result = [];
        $by     = $stacks->by($teacher);
        foreach ($by as $substitution) {
            $gained   = count($by) === 1 && $substitution->getOwn() !== null ? array_diff($keys, $substitution->getOwn()) : [];
            $rest     = array_values(array_diff($keys, $substitution->getInherited(), $gained));
            $result[] = [$substitution->getReplaced(), array_values(array_diff($keys, $rest))];
            $keys     = $rest;
        }
        if ($keys !== [] || $result === []) {
            $result[] = [$teacher, $keys];
        }

        return $result;
    }

    /**
     * Corrige desde cuándo se sustituye a un docente, sin tocar las asignaciones de nadie (también si su sustituto/a está sustituido).
     *
     * @return Teacher|null quién le sustituye (null: nadie)
     *
     * @throws TeacherReplacementException
     */
    public function changeStart(Teacher $replaced, AcademicYear $year, \DateTimeImmutable $startsOn): ?Teacher
    {
        if ($startsOn > $this->clock->now()->setTime(0, 0)) {
            throw new TeacherReplacementException(TeacherReplacementException::FUTURE_START);
        }

        $substitute = null;
        foreach ($this->substitutions->findOpenStacks($year)->over($replaced) as $substitution) {
            $substitute = $substitution->setStartsOn($startsOn)->getSubstitute();
        }

        return $substitute;
    }

    /**
     * Lo que tiene quien sustituye ahora a un docente, según de dónde le viene, y lo que heredó y ya no tiene.
     *
     * @return array{own: list<InheritableAssignment>, others: list<InheritableAssignment>, inherited: list<InheritableAssignment>, lost: list<InheritableAssignment>}
     */
    public function breakdown(Teacher $replaced, AcademicYear $year): array
    {
        $result = ['own' => [], 'others' => [], 'inherited' => [], 'lost' => []];
        $stacks = $this->substitutions->findOpenStacks($year);
        $over   = $stacks->over($replaced);
        if ($over === []) {
            return $result;
        }

        $substitute = $over[0]->getSubstitute();
        $inherited  = [];
        /** @var array<string, Teacher> $others */
        $others = [];
        foreach ($stacks->by($substitute) as $substitution) {
            if (in_array($substitution, $over, true)) {
                $inherited += array_fill_keys($substitution->getInherited(), true);
            } else {
                $others += array_fill_keys($substitution->getInherited(), $stacks->below($substitution));
            }
        }

        $current = $this->assignmentsOf($substitute, $year);
        foreach ($current as $key => $item) {
            $source = match (true) {
                isset($inherited[$key]) => 'inherited',
                isset($others[$key])    => 'others',
                default                 => 'own',
            };
            $result[$source][] = self::describe($key, $item instanceof GroupTeacher ? $item->getGroup() : $item, $source === 'others' ? $others[$key] : null);
        }
        $result['lost'] = $this->describeKeys(array_keys(array_diff_key($inherited, $current)), $year);

        return $result;
    }

    /**
     * De lo que alguien ya no tiene solo se conoce la clave: el grupo o el tramo hay que buscarlo (si se ha borrado, no se enseña).
     *
     * @param list<string> $keys
     *
     * @return list<InheritableAssignment>
     */
    private function describeKeys(array $keys, AcademicYear $year): array
    {
        if ($keys === []) {
            return [];
        }
        $items = [];
        foreach ([
            ...$this->groups->findByActiveYearOfCentreOrderedByName($year->getEducationalCentre(), $year),
            ...$this->timeSlots->findByAcademicYearOrdered($year),
        ] as $item) {
            $items[$item->getId()->toRfc4122()] = $item;
        }

        $result = [];
        foreach (array_keys(self::COUNTERS) as $kind) {
            foreach ($keys as $key) {
                $item = $items[explode(':', $key, 3)[1] ?? ''] ?? null;
                if (self::kindOf($key) === $kind && ($kind === self::PROFILE || $item !== null)) {
                    $result[] = self::describe($key, $item);
                }
            }
        }

        return $result;
    }

    private static function describe(string $key, Group|TimeSlot|null $item, ?Teacher $from = null): InheritableAssignment
    {
        $kind = self::kindOf($key);

        return new InheritableAssignment(
            $key,
            rtrim($kind, ':'),
            profile: $kind === self::PROFILE ? substr($key, strlen(self::PROFILE)) : null,
            group: $item instanceof Group ? $item : null,
            subject: $kind === self::SUBJECT ? explode(':', $key, 3)[2] ?? null : null,
            slot: $item instanceof TimeSlot ? $item : null,
            from: $from,
        );
    }

    /** Lo que hay que decidir si vuelve un docente ({@see end()}). $actor es quien lo está haciendo, que no se quita a sí mismo. */
    public function ending(Teacher $replaced, AcademicYear $year, ?Teacher $actor = null): SubstitutionEnding
    {
        $stacks = $this->substitutions->findOpenStacks($year);
        $gained = $proposed = $lost = $leavers = $leaving = [];
        $theirs = $this->assignmentsOf($replaced, $year);
        $ending = [];
        foreach ($stacks->above($replaced) as $substitution) {
            $ending[$substitution->getSubstitute()->getId()->toRfc4122()][] = $substitution;
        }
        foreach ($ending as $rows) {
            $teacher   = $rows[0]->getSubstitute();
            $current   = $this->assignmentsOf($teacher, $year);
            $by        = $stacks->by($teacher);
            $inherited = array_merge(...array_map(static fn (TeacherSubstitution $s): array => $s->getInherited(), $by));
            $rest      = array_diff_key($current, array_flip($inherited));
            $own       = $rows[0]->getOwn();
            // El equipo directivo es de la persona: no pasa a nadie.
            $new       = $own === null ? [] : array_diff_key($rest, array_flip([...$own, self::PROFILE . self::CENTRE_ADMIN]));
            $nothing   = count($by) === count($rows) && count($rest) === count($new);
            foreach ($new as $key => $item) {
                $gained[$key] ??= self::describe($key, $item instanceof GroupTeacher ? $item->getGroup() : $item, $teacher);
                if ($nothing) {
                    $proposed[$key] = true;
                }
            }
            foreach ($rows as $row) {
                foreach (array_diff_key(array_intersect_key($theirs, array_flip($row->getInherited())), $current) as $key => $item) {
                    if (!$item instanceof GroupTeacher || !$this->sanctionTasks->hasTasks($item)) {
                        $lost[$key] ??= self::describe($key, $item instanceof GroupTeacher ? $item->getGroup() : $item, $teacher);
                    }
                }
            }
            if (count($by) === count($rows) && $teacher !== $actor && $year->getTeachers()->contains($teacher)
                && !self::hasProfile($teacher, self::CENTRE_ADMIN, $year->getEducationalCentre())
            ) {
                $leavers[] = $teacher;
                if ($nothing) {
                    $leaving[] = $teacher;
                }
            }
        }

        return new SubstitutionEnding($gained, $proposed, $lost, $leavers, $leaving);
    }

    /**
     * Un docente vuelve: terminan las sustituciones de quienes llegaron después que él, recupera el tiempo de guardia acumulado y a
     * ellos se les quita lo que se les añadió.
     *
     * De las decisiones solo se atiende lo que ofrece {@see ending()}.
     *
     * @param \DateTimeImmutable|null $day     el día en que vuelve (por defecto, hoy)
     * @param list<string>            $pass    claves de lo asignado durante la sustitución que pasa a quien vuelve
     * @param list<string>            $drop    claves de lo que se quitó a los sustitutos y tampoco tendrá quien vuelve
     * @param list<string>            $leavers ids (RFC 4122) de los sustitutos que dejan el curso
     *
     * @return array{substitute: Teacher, removed: int, kept: int, passed: int, dropped: int, left: list<Teacher>}|null quién le sustituía,
     *         lo que se ha quitado a los sustitutos, cuántas materias conservan porque tienen tareas que no se han podido pasar y lo
     *         decidido (null: nadie le sustituía)
     *
     * @throws TeacherReplacementException
     */
    public function end(
        Teacher $replaced,
        AcademicYear $year,
        ?Teacher $actor = null,
        ?\DateTimeImmutable $day = null,
        array $pass = [],
        array $drop = [],
        array $leavers = [],
    ): ?array {
        $stacks = $this->substitutions->findOpenStacks($year);
        $over   = $stacks->over($replaced)[0] ?? null;
        if ($over === null) {
            return null;
        }
        $today = $this->clock->now()->setTime(0, 0);
        $day ??= $today;
        if ($day > $today) {
            throw new TeacherReplacementException(TeacherReplacementException::FUTURE_END);
        }
        if ($day < $over->getStartsOn()) {
            throw new TeacherReplacementException(TeacherReplacementException::END_BEFORE_START, $replaced, $over->getSubstitute());
        }

        $decisions = $this->ending($replaced, $year, $actor);
        $pass      = array_intersect_key($decisions->gained, array_flip($pass));
        $left      = array_values(array_filter($decisions->leavers, static fn (Teacher $t): bool => in_array($t->getId()->toRfc4122(), $leavers, true)));
        $ending    = $stacks->above($replaced);
        foreach ($ending as $substitution) {
            // Cuenta como heredado: se le quita al terminar y sus guardias en ese tramo son de la plaza.
            $current = $this->assignmentsOf($substitution->getSubstitute(), $year);
            $taken   = in_array($substitution->getSubstitute(), $left, true) ? $decisions->gained : $pass;
            $own     = $substitution->getOwn();
            $substitution->addInherited($own === null ? [] : array_values(array_diff(array_keys(array_intersect_key($current, $taken)), $own)));
            foreach (array_intersect_key($current, $pass) as $key => $item) {
                if (!$this->has($replaced, $key, $item, $year)) {
                    $this->add($replaced, $key, $item, $year);
                }
            }
        }

        $result  = ['removed' => 0, 'kept' => 0];
        $keeping = [];
        foreach ($this->finish($ending, $year, $actor, $day) as $id => $counts) {
            $result['removed'] += $counts['removed'];
            $result['kept']    += $counts['kept'];
            if ($counts['kept'] > 0) {
                $keeping[] = $id;
            }
        }

        $dropped = 0;
        foreach (array_intersect_key($this->assignmentsOf($replaced, $year), $decisions->lost, array_flip($drop)) as $key => $item) {
            $dropped += (int) $this->remove($replaced, $key, $item, $year);
        }
        // Quien se queda con alguna tarea sigue en el curso: si no, nadie la vería.
        $left = array_values(array_filter($left, static fn (Teacher $t): bool => !in_array($t->getId()->toRfc4122(), $keeping, true)));
        foreach ($left as $teacher) {
            $year->removeTeacher($teacher);
        }

        return ['substitute' => $over->getSubstitute()] + $result + ['passed' => count($pass), 'dropped' => $dropped, 'left' => $left];
    }

    /**
     * Termina todas las sustituciones en curso de un curso académico (porque se activa otro, o porque ya no es el activo).
     *
     * @return int cuántas eran
     */
    public function endAll(AcademicYear $year, ?Teacher $actor = null): int
    {
        $open  = $this->substitutions->findOpenByAcademicYear($year);
        $count = SubstitutionStacks::open($open)->count();
        $this->finish($open, $year, $actor);

        return $count;
    }

    /**
     * Termina todas las sustituciones que esté haciendo un docente (porque deja el curso). Si a él también le sustituye alguien, esa
     * persona sigue en las mismas plazas, ahora sustituyendo directamente a quienes él sustituía.
     *
     * @return array{replaced: list<Teacher>, heir: Teacher|null} a quienes sustituía y quién les sustituye ahora (null: nadie)
     */
    public function endAllBy(Teacher $substitute, AcademicYear $year, ?Teacher $actor = null): array
    {
        $stacks = $this->substitutions->findOpenStacks($year);
        $ending = $stacks->by($substitute);
        $result = [
            'replaced' => array_map($stacks->below(...), $ending),
            'heir'     => $ending === [] ? null : ($stacks->over($substitute)[0] ?? null)?->getSubstitute(),
        ];
        $this->finish($ending, $year, $actor);

        return $result;
    }

    /**
     * @param list<TeacherSubstitution> $ending
     *
     * @return array<string, array{removed: int, kept: int}> por id (RFC 4122) del sustituto/a
     */
    private function finish(array $ending, AcademicYear $year, ?Teacher $actor, ?\DateTimeImmutable $day = null): array
    {
        // Primero se cierran todas: así ninguna de ellas cuenta como motivo para conservar algo.
        foreach ($ending as $substitution) {
            $substitution->end($day ?? $this->clock->now(), $actor);
        }

        $result = [];
        foreach ($ending as $substitution) {
            $id = $substitution->getSubstitute()->getId()->toRfc4122();
            [$removed, $kept] = $this->withdraw($substitution, $year);
            $result[$id] = ['removed' => ($result[$id]['removed'] ?? 0) + $removed, 'kept' => ($result[$id]['kept'] ?? 0) + $kept];
        }

        return $result;
    }

    /**
     * Quita a un docente lo que heredó en una sustitución ya cerrada, salvo lo que le siga correspondiendo por otra en curso. Las tareas
     * de sanción de esas materias pasan a quien ocupa ahora la plaza.
     *
     * @return array{0: int, 1: int} lo quitado y las materias conservadas
     */
    private function withdraw(TeacherSubstitution $ended, AcademicYear $year): array
    {
        $teacher = $ended->getSubstitute();
        $keys    = $ended->getInherited();
        $stacks  = $this->substitutions->findOpenStacks($year);
        $others  = $stacks->by($teacher);
        // Los perfiles son del centro: al terminar una sustitución de un curso anterior, puede necesitarlos por otra del activo.
        $active = $year->getEducationalCentre()->getActiveAcademicYear();
        if ($active !== null && $active !== $year) {
            $others = [...$others, ...$this->substitutions->findOpenStacks($active)->by($teacher)];
        }
        foreach ($others as $other) {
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
            if ($item instanceof GroupTeacher) {
                $this->moveTasks($item, $stacks->occupant($ended->getReplaced()));
                $this->moveTasks($item, $ended->getReplaced());
            }
            if ($this->remove($teacher, $key, $item, $year)) {
                ++$removed;
            } else {
                ++$kept;
            }
        }

        return [$removed, $kept];
    }

    /** Pasa las tareas de sanción de una materia a otro docente, si también la tiene asignada. */
    private function moveTasks(GroupTeacher $from, Teacher $to, ?\DateTimeImmutable $pendingOn = null): void
    {
        $target = $from->getGroup()->getTeacherAssignments()->findFirst(
            static fn (int $i, GroupTeacher $gt): bool => $gt->getTeacher() === $to && $gt->getSubject() === $from->getSubject(),
        );
        if ($target !== null && $target !== $from) {
            $this->sanctionTasks->move($from, $target, $pendingOn);
        }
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
        if ($item instanceof GroupTeacher && $this->sanctionTasks->hasTasks($item)) {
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
