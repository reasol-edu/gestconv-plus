<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Activity;
use App\Entity\EducationalCentre;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardLogEntry;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\AbsenceRepository;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardShiftRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\String\u;

/**
 * El reparto del profesorado de guardia entre lo que hay que cubrir en un tramo y día: las aulas de los docentes ausentes (con o
 * sin actividad dejada, o sobrevenidas) y los puestos rotatorios habilitados en el tramo.
 *
 * Reglas:
 *  - Los minutos se anotan de 5 en 5 y un docente no puede sumar, entre todos sus puestos, más minutos que los del tramo
 *    (la duración del tramo redondeada hacia abajo a un múltiplo de 5: un tramo de 53 minutos admite 50).
 *  - Pueden estar varias personas a la vez en un puesto.
 *  - Candidatos: quien figura de guardia en el tramo y no está ausente ese día, más los refuerzos que añadió la dirección.
 *  - Se ordenan de menos a más tiempo acumulado en ese tramo semanal y tipo de puesto (aulas, o cada puesto rotatorio) a lo
 *    largo del curso; a igualdad, quien lleva más sin turno (o nunca lo ha tenido) y, por último, el orden alfabético. Mientras un
 *    docente sustituye a otro se le cuenta también lo del sustituido, que no es candidato ({@see GuardAccumulation}).
 *  - Asigna cualquiera de guardia en el tramo ese día (o con asignación como refuerzo) o la dirección y los administradores; el
 *    profesorado, el día de la guardia, los futuros y hasta el siguiente día lectivo. La dirección, siempre. Solo la dirección
 *    puede añadir refuerzos.
 *
 * Cada operación que escribe toma un bloqueo sobre el tramo y vuelve a comprobar los minutos dentro de la misma transacción:
 * así dos personas que asignan a la vez al mismo docente no pueden pasarse del tope. Todo lo que se anota deja una entrada en
 * el historial del tramo.
 */
#[AsDoctrineListener(event: Events::postFlush)]
final class GuardRoster implements ResetInterface
{
    /** @var array<string, list<Teacher>> docentes ausentes sin sustituto por curso y día (ver {@see absentTeachers()}) */
    private array $absentMemo = [];

    /** @var array<string, array<string, true>> docentes ausentes con sustituto por curso y día (ver {@see absentIds()}) */
    private array $substitutedMemo = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GuardCoverageRepository $coverages,
        private readonly GuardShiftRepository $shifts,
        private readonly GuardAccumulation $accumulation,
        private readonly AbsenceRepository $absences,
        private readonly NonWorkingDayChecker $workingDays,
        private readonly ClockInterface $clock,
    ) {}

    // ── Consultas ────────────────────────────────────────────────────────────

    /** Los minutos de un tramo que se pueden repartir: su duración redondeada hacia abajo a un múltiplo de 5. */
    public function slotMinutes(TimeSlot $slot): int
    {
        $minutes = intdiv($slot->getEndTime()->getTimestamp() - $slot->getStartTime()->getTimestamp(), 60);

        return intdiv(max(0, $minutes), GuardShift::STEP) * GuardShift::STEP;
    }

    /** Los minutos que le quedan libres a un docente un día en un tramo, sumando todos sus puestos. */
    public function freeMinutes(TimeSlot $slot, \DateTimeImmutable $date, Teacher $teacher): int
    {
        $used = $this->shifts->minutesByTeacher($slot, $date)[$teacher->getId()->toRfc4122()] ?? 0;

        return max(0, $this->slotMinutes($slot) - $used);
    }

    public function isManagement(Teacher $teacher, EducationalCentre $centre): bool
    {
        return $teacher->isAdmin() || self::isIn($centre->getAdmins(), $teacher);
    }

    /**
     * Si el docente está en la colección, comparando por identificador (no por instancia).
     *
     * @param iterable<Teacher> $teachers
     */
    private static function isIn(iterable $teachers, Teacher $teacher): bool
    {
        foreach ($teachers as $candidate) {
            if ($candidate->getId()->equals($teacher->getId())) {
                return true;
            }
        }

        return false;
    }

    /** Quién puede ver el historial y la gestión del tramo ese día: la dirección y quien tiene guardia en él. */
    public function canView(Teacher $actor, TimeSlot $slot, \DateTimeImmutable $date): bool
    {
        return $this->isManagement($actor, $slot->getAcademicYear()->getEducationalCentre())
            || self::isIn($slot->getGuards(), $actor)
            || $this->shifts->teacherHasShiftOn($actor, $slot, $date);
    }

    /** Si puede anotar y cambiar: lo anterior y, si no es de la dirección, que no haya pasado el siguiente día lectivo. */
    public function canEdit(Teacher $actor, TimeSlot $slot, \DateTimeImmutable $date): bool
    {
        if (!$this->canView($actor, $slot, $date)) {
            return false;
        }

        return $this->isManagement($actor, $slot->getAcademicYear()->getEducationalCentre()) || $this->withinEditWindow($slot, $date);
    }

    /**
     * Quién está disponible en el tramo ese día: el profesorado de guardia que no está ausente (con o sin sustituto) y los
     * refuerzos que ya tienen asignación. Por orden alfabético.
     *
     * @return list<Teacher>
     */
    public function roster(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        $absent = $this->absentIds($slot, $date);

        /** @var array<string, Teacher> $people */
        $people = [];
        foreach ($slot->getGuards() as $guard) {
            $people[$guard->getId()->toRfc4122()] = $guard;
        }
        foreach ($this->shifts->reinforcements($slot, $date) as $reinforcement) {
            $people[$reinforcement->getId()->toRfc4122()] = $reinforcement;
        }
        $people = array_filter($people, static fn (string $id): bool => !isset($absent[$id]), \ARRAY_FILTER_USE_KEY);

        $list = array_values($people);
        usort($list, static fn (Teacher $a, Teacher $b): int => self::nameKey($a) <=> self::nameKey($b));

        return $list;
    }

    /**
     * Los candidatos para un puesto (`$post` = null: las aulas a cubrir), del recomendado al último: primero quienes tienen
     * tiempo libre, de menos a más acumulado; después quienes ya están completos.
     *
     * @return list<GuardCandidate>
     */
    public function candidates(TimeSlot $slot, \DateTimeImmutable $date, ?GuardPost $post): array
    {
        $cap         = $this->slotMinutes($slot);
        $used        = $this->shifts->minutesByTeacher($slot, $date);
        $accumulated = $this->accumulation->accumulated($slot, $post, $date);
        $course      = $this->accumulation->courseMinutes($slot->getAcademicYear(), $date);

        $candidates = [];
        foreach ($this->roster($slot, $date) as $teacher) {
            $id           = $teacher->getId()->toRfc4122();
            $usedMinutes  = $used[$id] ?? 0;
            $candidates[] = new GuardCandidate(
                $teacher,
                $accumulated[$id]['minutes'] ?? 0,
                $accumulated[$id]['last'] ?? null,
                $course[$id] ?? 0,
                $usedMinutes,
                max(0, $cap - $usedMinutes),
                !self::isIn($slot->getGuards(), $teacher),
                compensationMinutes: $accumulated[$id]['compensation'] ?? 0,
            );
        }

        usort($candidates, static function (GuardCandidate $a, GuardCandidate $b): int {
            return [$a->isAvailable() ? 0 : 1, $a->accumulatedMinutes, $a->lastAssigned?->getTimestamp() ?? \PHP_INT_MIN, self::nameKey($a->teacher)]
                <=> [$b->isAvailable() ? 0 : 1, $b->accumulatedMinutes, $b->lastAssigned?->getTimestamp() ?? \PHP_INT_MIN, self::nameKey($b->teacher)];
        });

        if ($candidates !== [] && $candidates[0]->isAvailable()) {
            $first         = $candidates[0];
            $candidates[0] = new GuardCandidate(
                $first->teacher,
                $first->accumulatedMinutes,
                $first->lastAssigned,
                $first->courseMinutes,
                $first->usedMinutes,
                $first->freeMinutes,
                $first->reinforcement,
                true,
                $first->compensationMinutes,
            );
        }

        return $candidates;
    }

    // ── Asignaciones ─────────────────────────────────────────────────────────

    /**
     * Asigna a un docente a una cobertura ya creada. Sin `$minutes` se le da lo que le queda libre en el tramo («todo el
     * tramo»). Si ya estaba en esa cobertura, se sustituyen sus minutos.
     *
     * @throws GuardRosterException
     */
    public function assignToCoverage(GuardCoverage $coverage, Teacher $teacher, ?int $minutes, Teacher $actor, bool $reinforcement = false): GuardShift
    {
        return $this->locked($coverage->getTimeSlot(), fn (): GuardShift => $this->doAssign($coverage, $teacher, $minutes, $actor, $reinforcement));
    }

    /**
     * Asigna a un docente a un puesto rotatorio del tramo, creando la cobertura del día si no existía.
     *
     * @throws GuardRosterException
     */
    public function assignToPost(TimeSlot $slot, \DateTimeImmutable $date, GuardPost $post, Teacher $teacher, ?int $minutes, Teacher $actor, bool $reinforcement = false): GuardShift
    {
        return $this->locked($slot, function () use ($slot, $date, $post, $teacher, $minutes, $actor, $reinforcement): GuardShift {
            $this->assertEditable($actor, $slot, $date);
            $enabled = false;
            foreach ($slot->getGuardPosts() as $enabledPost) {
                $enabled = $enabled || $enabledPost->getId()->equals($post->getId());
            }
            if (!$post->isActive() || !$enabled || !$post->getEducationalCentre()->getId()->equals($slot->getAcademicYear()->getEducationalCentre()->getId())) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }

            $coverage = $this->coverages->findPostCoverage($slot, $date, $post)
                ?? (new GuardCoverage($slot, $date, GuardCoverageKind::Post))->setGuardPost($post)->setCreatedBy($actor);

            return $this->doAssign($coverage, $teacher, $minutes, $actor, $reinforcement);
        });
    }

    /**
     * Asigna a un docente a la clase de una actividad que dejó un docente ausente, creando la cobertura si no existía.
     *
     * @throws GuardRosterException
     */
    public function assignToActivity(Activity $activity, Teacher $teacher, ?int $minutes, Teacher $actor, bool $reinforcement = false): GuardShift
    {
        $slot = $activity->getTimeSlot();
        $date = $activity->getDate();

        return $this->locked($slot, function () use ($activity, $slot, $date, $teacher, $minutes, $actor, $reinforcement): GuardShift {
            $this->assertEditable($actor, $slot, $date);

            $coverage = $this->coverages->findByActivity($activity)
                ?? (new GuardCoverage($slot, $date, GuardCoverageKind::ClassRoom))
                    ->setActivity($activity)
                    ->setAbsentTeacher($activity->getAbsence()->getTeacher())
                    ->setGroupsLabel($this->groupsOf($activity))
                    ->setClassroom($activity->getClassroom())
                    ->setCreatedBy($actor);

            return $this->doAssign($coverage, $teacher, $minutes, $actor, $reinforcement);
        });
    }

    /**
     * Cambia los minutos de una asignación.
     *
     * @throws GuardRosterException
     */
    public function setMinutes(GuardShift $shift, int $minutes, Teacher $actor): void
    {
        $this->locked($shift->getCoverage()->getTimeSlot(), function () use ($shift, $minutes, $actor): void {
            $coverage = $shift->getCoverage();
            $slot     = $coverage->getTimeSlot();
            $this->assertEditable($actor, $slot, $coverage->getDate());
            $this->assertMinutes($minutes);
            $this->assertCapacity($slot, $coverage->getDate(), $shift->getTeacher(), $minutes, $shift);

            $before = $shift->getMinutes();
            if ($before === $minutes) {
                return;
            }
            $shift->setMinutes($minutes, $actor);
            $this->log($slot, $coverage->getDate(), $actor, GuardLogEntry::MINUTES_CHANGED, $this->describe($coverage) + [
                'teacher' => $shift->getTeacher()->getName()->full(),
                'from'    => $before,
                'minutes' => $minutes,
            ]);
            $this->em->flush();
        });
    }

    /**
     * Quita una asignación.
     *
     * @throws GuardRosterException
     */
    public function removeShift(GuardShift $shift, Teacher $actor): void
    {
        $this->locked($shift->getCoverage()->getTimeSlot(), function () use ($shift, $actor): void {
            $coverage = $shift->getCoverage();
            $slot     = $coverage->getTimeSlot();
            $this->assertEditable($actor, $slot, $coverage->getDate());

            $this->log($slot, $coverage->getDate(), $actor, GuardLogEntry::REMOVED, $this->describe($coverage) + [
                'teacher' => $shift->getTeacher()->getName()->full(),
                'minutes' => $shift->getMinutes(),
            ]);
            $coverage->removeShift($shift);
            $this->em->remove($shift);
            $this->em->flush();
        });
    }

    /**
     * Da de alta una clase a cubrir que no sale de ninguna actividad (una baja sobrevenida o un docente que se va a mitad de
     * mañana): el docente ausente, si se sabe, los grupos y el aula son opcionales.
     *
     * @throws GuardRosterException
     */
    public function addClass(TimeSlot $slot, \DateTimeImmutable $date, Teacher $actor, ?Teacher $absent, ?string $groups, ?string $classroom, ?string $note): GuardCoverage
    {
        return $this->locked($slot, function () use ($slot, $date, $actor, $absent, $groups, $classroom, $note): GuardCoverage {
            $this->assertEditable($actor, $slot, $date);

            $coverage = (new GuardCoverage($slot, $date, GuardCoverageKind::ClassRoom))
                ->setAbsentTeacher($absent)
                ->setGroupsLabel($groups)
                ->setClassroom($classroom)
                ->setNote($note)
                ->setCreatedBy($actor);
            $this->em->persist($coverage);
            $this->log($slot, $date, $actor, GuardLogEntry::CLASS_ADDED, $this->describe($coverage));
            $this->em->flush();

            return $coverage;
        });
    }

    /**
     * Borra una clase dada de alta a mano que todavía no tiene a nadie asignado.
     *
     * @throws GuardRosterException
     */
    public function removeClass(GuardCoverage $coverage, Teacher $actor): void
    {
        $this->locked($coverage->getTimeSlot(), function () use ($coverage, $actor): void {
            $slot = $coverage->getTimeSlot();
            $this->assertEditable($actor, $slot, $coverage->getDate());
            if ($coverage->isPost() || $coverage->getActivity() !== null || !$coverage->getShifts()->isEmpty()) {
                throw new GuardRosterException(GuardRosterException::IN_USE);
            }

            $this->log($slot, $coverage->getDate(), $actor, GuardLogEntry::COVERAGE_REMOVED, $this->describe($coverage));
            $this->em->remove($coverage);
            $this->em->flush();
        });
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /**
     * Ejecuta una operación en una transacción con el tramo bloqueado: las asignaciones de un mismo tramo se hacen de una en
     * una, así que la suma de minutos que se comprueba dentro no puede cambiar hasta confirmar (SQLite ya serializa las
     * escrituras por sí solo).
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function locked(TimeSlot $slot, callable $operation): mixed
    {
        // No se usa wrapInTransaction: ante cualquier excepción cierra el EntityManager, y aquí un rechazo por las reglas (tope de
        // minutos, plazo…) es lo normal y la petición tiene que poder seguir. Las operaciones validan antes de persistir nada,
        // así que al rechazar no queda nada pendiente de guardar.
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->lock($slot, LockMode::PESSIMISTIC_WRITE);
            $result = $operation();
            $connection->commit();

            return $result;
        } catch (GuardRosterException $e) {
            $connection->rollBack();

            throw $e;
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->close();

            throw $e;
        }
    }

    private function doAssign(GuardCoverage $coverage, Teacher $teacher, ?int $minutes, Teacher $actor, bool $reinforcement): GuardShift
    {
        $slot = $coverage->getTimeSlot();
        $date = $coverage->getDate();
        $this->assertEditable($actor, $slot, $date);

        $isGuard = self::isIn($slot->getGuards(), $teacher);
        $isAlreadyHere = $this->shifts->teacherHasShiftOn($teacher, $slot, $date);
        if (isset($this->absentIds($slot, $date)[$teacher->getId()->toRfc4122()])) {
            throw new GuardRosterException(GuardRosterException::NOT_AVAILABLE);
        }
        if (!$isGuard && !$isAlreadyHere) {
            // Solo la dirección puede sumar a alguien que no figura de guardia en el tramo.
            if (!$reinforcement || !$this->isManagement($actor, $slot->getAcademicYear()->getEducationalCentre())) {
                throw new GuardRosterException(GuardRosterException::NOT_AVAILABLE);
            }
        }

        $existing = null;
        foreach ($coverage->getShifts() as $shift) {
            if ($shift->getTeacher()->getId()->equals($teacher->getId())) {
                $existing = $shift;
                break;
            }
        }

        $used = $this->shifts->minutesByTeacher($slot, $date)[$teacher->getId()->toRfc4122()] ?? 0;
        $free = $this->slotMinutes($slot) - $used + ($existing?->getMinutes() ?? 0);
        $minutes ??= $free;
        $this->assertMinutes($minutes);
        $this->assertCapacity($slot, $date, $teacher, $minutes, $existing);

        if ($existing !== null) {
            $before = $existing->getMinutes();
            if ($before !== $minutes) {
                $existing->setMinutes($minutes, $actor);
                $this->log($slot, $date, $actor, GuardLogEntry::MINUTES_CHANGED, $this->describe($coverage) + [
                    'teacher' => $teacher->getName()->full(),
                    'from'    => $before,
                    'minutes' => $minutes,
                ]);
            }
            $this->em->flush();

            return $existing;
        }

        // Superadas todas las comprobaciones, ahora sí se guarda (la cobertura es nueva si es la primera asignación).
        if (!$this->em->contains($coverage)) {
            $this->em->persist($coverage);
        }
        $shift = new GuardShift($coverage, $teacher, $minutes, $actor);
        $shift->setReinforcement(!$isGuard);
        $coverage->addShift($shift);
        $this->em->persist($shift);
        $this->log($slot, $date, $actor, GuardLogEntry::ASSIGNED, $this->describe($coverage) + [
            'teacher'       => $teacher->getName()->full(),
            'minutes'       => $minutes,
            'reinforcement' => !$isGuard,
        ]);
        $this->em->flush();

        return $shift;
    }

    /** Clave para ordenar por nombre sin que influyan los acentos ni las mayúsculas ni la configuración regional del servidor. */
    private static function nameKey(Teacher $teacher): string
    {
        return u($teacher->getName()->sortable())->ascii()->lower()->toString();
    }

    private function assertEditable(Teacher $actor, TimeSlot $slot, \DateTimeImmutable $date): void
    {
        if (!$this->canView($actor, $slot, $date)) {
            throw new GuardRosterException(GuardRosterException::FORBIDDEN);
        }
        if (!$this->isManagement($actor, $slot->getAcademicYear()->getEducationalCentre()) && !$this->withinEditWindow($slot, $date)) {
            throw new GuardRosterException(GuardRosterException::CLOSED);
        }
    }

    private function assertMinutes(int $minutes): void
    {
        if ($minutes < GuardShift::STEP || $minutes % GuardShift::STEP !== 0) {
            throw new GuardRosterException(GuardRosterException::INVALID_MINUTES);
        }
    }

    /** Que sumando `$minutes` (en lugar de lo que ya tenía en `$replacing`) el docente no pase de los minutos del tramo. */
    private function assertCapacity(TimeSlot $slot, \DateTimeImmutable $date, Teacher $teacher, int $minutes, ?GuardShift $replacing): void
    {
        $used = ($this->shifts->minutesByTeacher($slot, $date)[$teacher->getId()->toRfc4122()] ?? 0) - ($replacing?->getMinutes() ?? 0);
        $free = max(0, $this->slotMinutes($slot) - $used);
        if ($minutes > $free) {
            throw new GuardRosterException(GuardRosterException::OVER_CAPACITY, ['free' => $free]);
        }
    }

    /** Hasta el siguiente día lectivo después de la guardia (y siempre antes de ella, para planificar). */
    private function withinEditWindow(TimeSlot $slot, \DateTimeImmutable $date): bool
    {
        return $this->isWithinEditWindow($slot->getAcademicYear(), $date);
    }

    /**
     * El plazo en que el profesorado puede corregir lo anotado de un día: ese día, los futuros y hasta el siguiente día lectivo.
     * Lo comparten el reparto de guardias y la atención de los destinos de expulsión.
     */
    public function isWithinEditWindow(AcademicYear $year, \DateTimeImmutable $date): bool
    {
        $today = $this->clock->now()->setTime(0, 0);
        $last  = $this->workingDays->addSchoolDays($year, $date->setTime(0, 0)->modify('+1 day'), 1);

        return $today <= $last;
    }

    /**
     * Quién no hace su guardia ese día por una ausencia o porque alguien le sustituye. Es el mismo dato para todos los tramos del día
     * y la pantalla de guardias monta uno por tramo: se resuelve una vez por curso y día y se recuerda hasta el final de la petición.
     *
     * @return array<string, true> ids de los docentes que ese día no hacen su guardia
     */
    private function absentIds(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        $year = $slot->getAcademicYear();
        $key  = $year->getId()->toRfc4122() . '|' . $date->format('Y-m-d');

        if (!isset($this->substitutedMemo[$key])) {
            $this->substitutedMemo[$key] = $this->absences->findSubstitutedTeacherIdsOn($year, $date);
        }
        $absent = $this->substitutedMemo[$key];
        foreach ($this->absentTeachers($year, $date) as $teacher) {
            $absent[$teacher->getId()->toRfc4122()] = true;
        }

        return $absent;
    }

    /**
     * El profesorado ausente ese día sin sustituto (por orden alfabético). Lo consultan todos los tramos de la pantalla de guardias:
     * se resuelve una vez por curso y día y se recuerda hasta el final de la petición.
     *
     * @return list<Teacher>
     */
    public function absentTeachers(AcademicYear $year, \DateTimeImmutable $date): array
    {
        $key = $year->getId()->toRfc4122() . '|' . $date->format('Y-m-d');

        return $this->absentMemo[$key] ??= $this->absences->findTeachersAbsentOn($year, $date);
    }

    /** Una ausencia nueva o corregida cambia la respuesta: la memoria se vacía en cada flush. */
    public function postFlush(): void
    {
        $this->reset();
    }

    /** También entre peticiones: el proceso puede ser de larga vida. */
    public function reset(): void
    {
        $this->absentMemo     = [];
        $this->substitutedMemo = [];
    }

    private function groupsOf(Activity $activity): ?string
    {
        $names = [];
        foreach ($activity->getSubjects() as $groupTeacher) {
            $names[$groupTeacher->getGroup()->getName()] = true;
        }

        return $names === [] ? null : implode(', ', array_keys($names));
    }

    /**
     * Cómo se describe una cobertura en el historial (texto, para que se lea aunque luego se borre).
     *
     * @return array<string, scalar|null>
     */
    private function describe(GuardCoverage $coverage): array
    {
        return [
            'post'      => $coverage->getGuardPost()?->getName(),
            'groups'    => $coverage->getGroupsLabel(),
            'absent'    => $coverage->getAbsentLabel(),
            'classroom' => $coverage->getClassroom(),
        ];
    }

    /** @param array<string, scalar|null> $data */
    private function log(TimeSlot $slot, \DateTimeImmutable $date, Teacher $actor, string $action, array $data): void
    {
        $this->em->persist(new GuardLogEntry($slot, $date, $actor, $action, $data));
    }
}
