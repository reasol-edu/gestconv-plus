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
 * centro (administración, comisión de convivencia, orientación y coordinación de actividades), las tutorías, las materias que imparte
 * en cada grupo y las guardias, con su tiempo acumulado ({@see GuardAccumulation}). Es una **copia**: el docente sustituido conserva
 * lo suyo. No se copia la condición de administrador global, que es de la cuenta y no del curso.
 *
 * Queda anotado qué se añadió ({@see TeacherSubstitution}) y al terminar la sustitución se le quita al sustituto/a eso y solo eso.
 *
 * Ningún método hace flush.
 */
final class TeacherReplacement
{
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
     * que falte.
     *
     * @param \DateTimeImmutable|null $startsOn desde cuándo le sustituye (por defecto, hoy)
     * @param bool                    $adopt    si lo que ambos ya tenían en común es también de la sustitución (se le copió antes a mano
     *                                          o con una versión anterior): se le quitará al terminar
     *
     * @return array{profiles: int, tutorships: int, subjects: int, guards: int} lo que se ha copiado (sin contar lo que $to ya tenía)
     *
     * @throws TeacherReplacementException
     */
    public function start(Teacher $from, Teacher $to, AcademicYear $year, ?Teacher $actor = null, ?\DateTimeImmutable $startsOn = null, bool $adopt = false): array
    {
        if ($from === $to) {
            throw new TeacherReplacementException(TeacherReplacementException::SAME_TEACHER);
        }
        $today = $this->clock->now()->setTime(0, 0);
        $startsOn ??= $today;
        if ($startsOn > $today) {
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
            $substitution = new TeacherSubstitution($year, $from, $to, $startsOn, $actor);
            $this->em->persist($substitution);
        }

        $copied    = ['profiles' => 0, 'tutorships' => 0, 'subjects' => 0, 'guards' => 0];
        $inherited = [];
        foreach ($this->assignmentsOf($from, $year) as $key => $item) {
            if ($this->has($to, $key, $item, $year)) {
                if ($adopt) {
                    $inherited[] = $key;
                }
                continue;
            }
            $this->add($to, $key, $item, $year);
            $inherited[] = $key;
            ++$copied[self::COUNTERS[self::kindOf($key)]];
        }
        $substitution->addInherited($inherited);

        return $copied;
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
     * Termina todas las sustituciones que esté haciendo un docente (porque deja el curso).
     *
     * @return list<Teacher> a quienes sustituía
     */
    public function endAllBy(Teacher $substitute, AcademicYear $year, ?Teacher $actor = null): array
    {
        $replaced = [];
        foreach ($this->substitutions->findOpenBySubstitute($year, $substitute) as $substitution) {
            $this->finish($substitution, $actor);
            $replaced[] = $substitution->getReplaced();
        }

        return $replaced;
    }

    /** @return array{substitute: Teacher, removed: int, kept: int} */
    private function finish(TeacherSubstitution $substitution, ?Teacher $actor): array
    {
        $year       = $substitution->getAcademicYear();
        $substitute = $substitution->getSubstitute();
        // Una fecha anterior al comienzo no puede ser: las dos son de hoy como muy tarde.
        $substitution->end($this->clock->now(), $actor);

        [$removed, $kept] = $this->withdraw($substitute, $substitution->getInherited(), $substitution, $year);

        return ['substitute' => $substitute, 'removed' => $removed, 'kept' => $kept];
    }

    /**
     * Quita a un docente lo que heredó en una sustitución, salvo lo que le siga correspondiendo por otra en curso. Si a él también le
     * sustituye alguien, que lo heredó a su vez, se le quita igualmente.
     *
     * @param list<string> $keys
     *
     * @return array{0: int, 1: int} lo quitado y las materias conservadas
     */
    private function withdraw(Teacher $teacher, array $keys, TeacherSubstitution $ended, AcademicYear $year): array
    {
        foreach ($this->substitutions->findOpenBySubstitute($year, $teacher) as $other) {
            if ($other === $ended) {
                continue;
            }
            $stillNeeded = array_values(array_intersect($keys, array_keys($this->assignmentsOf($other->getReplaced(), $year))));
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

        $next = $this->substitutions->findOpenByReplaced($year, $teacher);
        if ($next !== null) {
            $this->withdraw($next->getSubstitute(), array_values(array_intersect($keys, $next->getInherited())), $next, $year);
        }

        return [$removed, $kept];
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
        foreach (['admin', 'committee', 'counselor', 'activities'] as $profile) {
            if ($this->hasProfile($teacher, $profile, $centre)) {
                $result[self::PROFILE . $profile] = null;
            }
        }
        foreach ($this->groups->findTutoredByActiveYear($centre, $teacher, $year) as $group) {
            $result[self::TUTOR . $group->getId()->toRfc4122()] = $group;
        }
        foreach ($this->groupTeachers->findByTeacherAndAcademicYearOrdered($teacher, $year) as $assignment) {
            $result[self::SUBJECT . $assignment->getGroup()->getId()->toRfc4122() . ':' . $assignment->getSubject()] = $assignment;
        }
        foreach ($this->timeSlots->findGuardedByTeacherInYear($teacher, $year) as $slot) {
            $result[self::GUARD . $slot->getId()->toRfc4122()] = $slot;
        }

        return $result;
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
            default                       => $this->hasProfile($teacher, substr($key, strlen(self::PROFILE)), $year->getEducationalCentre()),
        };
    }

    private function add(Teacher $teacher, string $key, Group|GroupTeacher|TimeSlot|null $item, AcademicYear $year): void
    {
        $centre = $year->getEducationalCentre();
        match (true) {
            $item instanceof Group          => $item->addTutor($teacher),
            $item instanceof GroupTeacher   => $item->getGroup()->addTeacher($teacher, $item->getSubject()),
            $item instanceof TimeSlot       => $item->addGuard($teacher),
            $key === self::PROFILE . 'admin'      => $centre->addAdmin($teacher),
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
            $key === self::PROFILE . 'admin'      => $centre->removeAdmin($teacher),
            $key === self::PROFILE . 'committee'  => $centre->removeCommitteeMember($teacher),
            $key === self::PROFILE . 'counselor'  => $centre->removeCounselor($teacher),
            default                               => $centre->removeActivityCoordinator($teacher),
        };

        return true;
    }

    private function hasProfile(Teacher $teacher, string $profile, EducationalCentre $centre): bool
    {
        return match ($profile) {
            'admin'     => $centre->getAdmins()->contains($teacher),
            'committee' => $centre->getCommitteeMembers()->contains($teacher),
            'counselor' => $centre->getCounselors()->contains($teacher),
            default     => $centre->getActivityCoordinators()->contains($teacher),
        };
    }
}
