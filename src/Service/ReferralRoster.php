<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\IncidentReport;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\TasksCompletionStatus;
use App\Entity\Teacher;
use App\Repository\GuardShiftRepository;
use App\Repository\IncidentReportRepository;
use App\Repository\SanctionRepository;
use App\Repository\StudentReferralRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

use function Symfony\Component\String\u;

/**
 * El alumnado que se envía a un destino de expulsión (aula de convivencia, aula de reflexión…): quién se espera cada día y qué
 * pasó con cada alumno.
 *
 * A quién se espera un día en un destino se calcula, no se guarda:
 *  - los partes de ese día con ese destino (el alumno expulsado de clase), y
 *  - las sanciones vigentes (notificadas a la familia, no prescritas) con una medida que apunta a ese destino, cada día lectivo del
 *    rango de fechas.
 * La fila de {@see StudentReferral} nace cuando quien atiende el destino anota la llegada, que no se ha presentado, o añade a
 * alguien que no estaba previsto. Así, si se corrige un parte o una sanción no hay filas que sincronizar.
 *
 * Reglas:
 *  - Atiende el destino quien lo tiene asignado ese día en las guardias ({@see GuardRoster}) y la dirección. El profesorado puede
 *    corregir ese día, los futuros y hasta el siguiente día lectivo; la dirección, siempre.
 *  - Lo que se anota como tareas hechas se refleja en el parte de origen.
 *  - Cuando alguien al que se esperaba no se presenta, se avisa por push a quien lo envió y a la tutoría.
 *  - Las visitas que quedaron «presentes» de un día anterior las cierra sola {@see closeFinishedVisits()}.
 *
 * Cada operación que escribe toma un bloqueo sobre el destino y vuelve a leer lo anotado dentro de la misma transacción: si dos
 * personas marcan la llegada del mismo alumno a la vez, la segunda no crea una visita repetida.
 */
final class ReferralRoster
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IncidentReportRepository $reports,
        private readonly SanctionRepository $sanctions,
        private readonly StudentReferralRepository $visits,
        private readonly GuardShiftRepository $shifts,
        private readonly GuardRoster $guards,
        private readonly NonWorkingDayChecker $workingDays,
        private readonly ReferralNotifier $notifier,
        private readonly ClockInterface $clock,
    ) {}

    // ── Consultas ────────────────────────────────────────────────────────────

    /** Quién puede ver el destino ese día: la dirección y quien lo tiene asignado en las guardias. */
    public function canView(Teacher $actor, GuardPost $post, \DateTimeImmutable $date): bool
    {
        return $this->guards->isManagement($actor, $post->getEducationalCentre())
            || $this->shifts->teacherAttendsPostOn($actor, $post, $date->setTime(0, 0));
    }

    /** Si puede anotar y corregir: lo anterior y, si no es de la dirección, que no haya pasado el siguiente día lectivo. */
    public function canEdit(Teacher $actor, GuardPost $post, \DateTimeImmutable $date): bool
    {
        if (!$this->canView($actor, $post, $date)) {
            return false;
        }

        return $this->guards->isManagement($actor, $post->getEducationalCentre()) || $this->withinEditWindow($post, $date);
    }

    /**
     * Quién tiene asignado el destino ese día en las guardias (por orden de tramo), para mostrar «atiende X».
     *
     * @return list<Teacher>
     */
    public function attendants(GuardPost $post, \DateTimeImmutable $date): array
    {
        return $this->shifts->teachersAtPostOn($post, $date->setTime(0, 0));
    }

    /**
     * Los alumnos de un destino un día: los que ya tienen su visita anotada y los que se esperan. Primero los que se esperan y los
     * que están ahora, después los que no se presentaron y los que ya se han ido; por apellidos dentro de cada grupo.
     *
     * @return list<ReferralEntry>
     */
    public function entries(GuardPost $post, \DateTimeImmutable $date): array
    {
        $date = $date->setTime(0, 0);

        $entries  = [];
        $students = [];
        foreach ($this->visits->findByPostAndDate($post, $date) as $visit) {
            $entries[]                                         = new ReferralEntry($post, $date, $visit->getStudent(), $visit->getGroup(), $visit->getIncidentReport(), $visit->getSanction(), $visit);
            $students[$visit->getStudent()->getId()->toRfc4122()] = true;
        }

        foreach ($this->expected($post, $date) as $studentId => $expected) {
            if (!isset($students[$studentId])) {
                $entries[] = new ReferralEntry($post, $date, $expected['student'], $expected['group'], $expected['report'], $expected['sanction'], null);
            }
        }

        usort($entries, static function (ReferralEntry $a, ReferralEntry $b): int {
            return [self::rank($a), self::nameKey($a->student)] <=> [self::rank($b), self::nameKey($b->student)];
        });

        return $entries;
    }

    // ── Anotar ───────────────────────────────────────────────────────────────

    /** El alumno ha llegado al destino. Si ya constaba como «no se ha presentado», se corrige. */
    public function arrive(ReferralEntry $entry, Teacher $actor): StudentReferral
    {
        return $this->locked($entry->post, function () use ($entry, $actor): StudentReferral {
            $this->assertEditable($actor, $entry->post, $entry->date);

            $visit = $this->currentVisit($entry);
            if ($visit === null) {
                return $this->create($entry, ReferralStatus::Present, $actor);
            }
            if ($visit->getStatus() === ReferralStatus::Left) {
                throw new ReferralException(ReferralException::INVALID_STATE);
            }
            if ($visit->getStatus() === ReferralStatus::NoShow) {
                $visit->setStatus(ReferralStatus::Present)->setArrivedAt($this->momentOn($entry->date))->setAttendedBy($actor);
                $this->em->flush();
            }

            return $visit;
        });
    }

    /** El alumno al que se esperaba no se ha presentado: se anota y se avisa a quien lo envió y a la tutoría. */
    public function markNoShow(ReferralEntry $entry, Teacher $actor): StudentReferral
    {
        $changed = false;
        $visit   = $this->locked($entry->post, function () use ($entry, $actor, &$changed): StudentReferral {
            $this->assertEditable($actor, $entry->post, $entry->date);

            $visit = $this->currentVisit($entry);
            if ($visit === null) {
                $changed = true;

                return $this->create($entry, ReferralStatus::NoShow, $actor);
            }
            if ($visit->getStatus() !== ReferralStatus::NoShow) {
                // Si el alumno ya estaba en el destino no se le da por ausente: antes hay que deshacer su llegada.
                throw new ReferralException(ReferralException::INVALID_STATE);
            }

            return $visit;
        });

        if ($changed) {
            $this->notifier->noShow($visit, $actor);
        }

        return $visit;
    }

    /** Añade a un alumno que nadie había enviado ni anotado: llega al destino ahora. */
    public function addStudent(GuardPost $post, \DateTimeImmutable $date, Student $student, Group $group, Teacher $actor): StudentReferral
    {
        $date = $date->setTime(0, 0);

        return $this->locked($post, function () use ($post, $date, $student, $group, $actor): StudentReferral {
            $this->assertEditable($actor, $post, $date);
            $this->assertDestination($post);
            if (!$group->getCourse()->getAcademicYear()->getEducationalCentre()->getId()->equals($post->getEducationalCentre()->getId())) {
                throw new ReferralException(ReferralException::NOT_FOUND);
            }
            foreach ($this->visits->findByPostAndDate($post, $date) as $existing) {
                if ($existing->getStudent()->getId()->equals($student->getId())) {
                    throw new ReferralException(ReferralException::ALREADY);
                }
            }

            return $this->create(new ReferralEntry($post, $date, $student, $group, null, null, null), ReferralStatus::Present, $actor);
        });
    }

    /** El alumno se va del destino: queda anotada la hora (si es hoy) y su visita como terminada. */
    public function leave(StudentReferral $visit, Teacher $actor): void
    {
        $this->locked($visit->getReferralPost(), function () use ($visit, $actor): void {
            $this->assertEditable($actor, $visit->getReferralPost(), $visit->getDate());
            if ($visit->getStatus() !== ReferralStatus::Present) {
                throw new ReferralException(ReferralException::INVALID_STATE);
            }

            $visit->setStatus(ReferralStatus::Left)->setLeftAt($this->momentOn($visit->getDate()));
            $this->em->flush();
        });
    }

    /** Deshace la salida de un alumno: vuelve a figurar presente. */
    public function reopen(StudentReferral $visit, Teacher $actor): void
    {
        $this->locked($visit->getReferralPost(), function () use ($visit, $actor): void {
            $this->assertEditable($actor, $visit->getReferralPost(), $visit->getDate());
            if ($visit->getStatus() !== ReferralStatus::Left) {
                throw new ReferralException(ReferralException::INVALID_STATE);
            }

            $visit->setStatus(ReferralStatus::Present)->setLeftAt(null)->setAutoClosedAt(null);
            $this->em->flush();
        });
    }

    /** Borra la visita anotada (p. ej. por error): el alumno vuelve a la lista de los esperados si venía de un parte o una sanción. */
    public function revert(StudentReferral $visit, Teacher $actor): void
    {
        $this->locked($visit->getReferralPost(), function () use ($visit, $actor): void {
            $this->assertEditable($actor, $visit->getReferralPost(), $visit->getDate());

            $this->em->remove($visit);
            $this->em->flush();
        });
    }

    /** Anota si hizo las tareas y lo que se quiera contar. Las tareas hechas se reflejan en el parte de origen. */
    public function annotate(StudentReferral $visit, ?TasksCompletionStatus $tasksDone, ?string $observations, Teacher $actor): void
    {
        $this->locked($visit->getReferralPost(), function () use ($visit, $tasksDone, $observations, $actor): void {
            $this->assertEditable($actor, $visit->getReferralPost(), $visit->getDate());

            $observations = $observations === null ? null : trim($observations);
            $visit->setTasksDone($tasksDone)->setObservations($observations === '' ? null : $observations)->setAttendedBy($actor);
            if ($tasksDone !== null) {
                $visit->getIncidentReport()?->setTasksCompleted($tasksDone);
            }
            $this->em->flush();
        });
    }

    /**
     * Cambia al alumno a otro destino (acabó en otra sala). Si venía de un parte, el parte pasa a apuntar al nuevo destino; si venía
     * de una sanción, solo cambia la visita de ese día.
     */
    public function move(StudentReferral $visit, GuardPost $to, Teacher $actor): void
    {
        $this->locked($visit->getReferralPost(), function () use ($visit, $to, $actor): void {
            $this->assertEditable($actor, $visit->getReferralPost(), $visit->getDate());
            $this->assertDestination($to);
            if (!$to->getEducationalCentre()->getId()->equals($visit->getReferralPost()->getEducationalCentre()->getId())) {
                throw new ReferralException(ReferralException::NOT_FOUND);
            }
            foreach ($this->visits->findByPostAndDate($to, $visit->getDate()) as $existing) {
                if ($existing->getStudent()->getId()->equals($visit->getStudent()->getId())) {
                    throw new ReferralException(ReferralException::ALREADY);
                }
            }

            $visit->setReferralPost($to);
            $visit->getIncidentReport()?->setReferralPost($to);
            $this->em->flush();
        });
    }

    /**
     * Cierra las visitas de días anteriores que siguen «presentes»: nadie anotó la salida. No inventa una hora (`leftAt` queda
     * vacío): anota `autoClosedAt` y las pasa a terminadas. Lo ejecuta la tarea nocturna.
     *
     * @return int cuántas visitas se han cerrado
     */
    public function closeFinishedVisits(): int
    {
        $now    = $this->clock->now();
        $closed = 0;
        foreach ($this->visits->findOpenBefore($now->setTime(0, 0)) as $visit) {
            $visit->setStatus(ReferralStatus::Left)->setAutoClosedAt($now);
            ++$closed;
        }
        $this->em->flush();

        return $closed;
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /**
     * A quién se espera ese día en el destino y no tiene visita anotada, por identificador del alumno. Si un alumno viene de un
     * parte y de una sanción a la vez, es una sola persona con las dos referencias.
     *
     * @return array<string, array{student: Student, group: Group, report: ?IncidentReport, sanction: ?Sanction}>
     */
    private function expected(GuardPost $post, \DateTimeImmutable $date): array
    {
        $reports = $this->reports->findReferredTo($post, $date);
        $year    = $this->yearOf($post);

        $sanctions = [];
        if ($year === null || !$this->workingDays->isNonWorkingDay($year, $date)) {
            $sanctions = $this->sanctions->findExpectedAtPost($post, $date);
        }

        $reportVisits   = $this->visits->findByReports($reports);
        $sanctionVisits = $this->visits->findBySanctionsOn($sanctions, $date);

        $expected = [];
        foreach ($reports as $report) {
            if (isset($reportVisits[$report->getId()->toRfc4122()])) {
                continue; // ya anotado, en este destino o en el que se le cambió
            }
            $expected[$report->getStudent()->getId()->toRfc4122()] ??= ['student' => $report->getStudent(), 'group' => $report->getGroup(), 'report' => $report, 'sanction' => null];
        }
        foreach ($sanctions as $sanction) {
            if (isset($sanctionVisits[$sanction->getId()->toRfc4122()])) {
                continue;
            }
            $key = $sanction->getStudent()->getId()->toRfc4122();
            if (isset($expected[$key])) {
                $expected[$key]['sanction'] ??= $sanction;
            } else {
                $expected[$key] = ['student' => $sanction->getStudent(), 'group' => $sanction->getGroup(), 'report' => null, 'sanction' => $sanction];
            }
        }

        return $expected;
    }

    /** La visita ya anotada de esa entrada (por su parte, su sanción ese día, o el alumno en ese destino ese día), si hay. */
    private function currentVisit(ReferralEntry $entry): ?StudentReferral
    {
        if ($entry->visit !== null) {
            return $entry->visit;
        }
        if ($entry->report !== null) {
            $found = $this->visits->findByReports([$entry->report])[$entry->report->getId()->toRfc4122()] ?? null;
            if ($found !== null) {
                return $found;
            }
        }
        if ($entry->sanction !== null) {
            $found = $this->visits->findBySanctionsOn([$entry->sanction], $entry->date)[$entry->sanction->getId()->toRfc4122()] ?? null;
            if ($found !== null) {
                return $found;
            }
        }
        foreach ($this->visits->findByPostAndDate($entry->post, $entry->date) as $existing) {
            if ($existing->getStudent()->getId()->equals($entry->student->getId())) {
                return $existing;
            }
        }

        return null;
    }

    private function create(ReferralEntry $entry, ReferralStatus $status, Teacher $actor): StudentReferral
    {
        $year = $entry->report?->getAcademicYear() ?? $entry->sanction?->getAcademicYear() ?? $this->yearOf($entry->post);
        if ($year === null) {
            throw new ReferralException(ReferralException::NOT_FOUND);
        }

        $visit = (new StudentReferral($year, $entry->student, $entry->group, $entry->post, $entry->date, $status))
            ->setIncidentReport($entry->report)
            ->setSanction($entry->sanction)
            ->setAttendedBy($actor)
            ->setCreatedBy($actor);
        if ($status === ReferralStatus::Present) {
            $visit->setArrivedAt($this->momentOn($entry->date));
        }
        $this->em->persist($visit);
        $this->em->flush();

        return $visit;
    }

    private function assertEditable(Teacher $actor, GuardPost $post, \DateTimeImmutable $date): void
    {
        if (!$this->canView($actor, $post, $date)) {
            throw new ReferralException(ReferralException::FORBIDDEN);
        }
        if (!$this->guards->isManagement($actor, $post->getEducationalCentre()) && !$this->withinEditWindow($post, $date)) {
            throw new ReferralException(ReferralException::CLOSED);
        }
    }

    /** Solo un puesto activo que admite expulsados puede recibir alumnado nuevo. */
    private function assertDestination(GuardPost $post): void
    {
        if (!$post->isActive() || !$post->acceptsReferrals()) {
            throw new ReferralException(ReferralException::NOT_FOUND);
        }
    }

    private function withinEditWindow(GuardPost $post, \DateTimeImmutable $date): bool
    {
        $year = $this->yearOf($post);

        // Sin curso activo no hay calendario con el que contar días lectivos: solo se corrige el propio día y los futuros.
        return $year === null
            ? $this->clock->now()->setTime(0, 0) <= $date->setTime(0, 0)
            : $this->guards->isWithinEditWindow($year, $date);
    }

    private function yearOf(GuardPost $post): ?AcademicYear
    {
        return $post->getEducationalCentre()->getActiveAcademicYear();
    }

    /** La hora «de ahora» para anotar una llegada o una salida, solo si el día es hoy: en un día pasado no se inventa una hora. */
    private function momentOn(\DateTimeImmutable $date): ?\DateTimeImmutable
    {
        $now = $this->clock->now();

        return $now->format('Y-m-d') === $date->format('Y-m-d') ? $now : null;
    }

    /** Esperados y presentes primero. */
    private static function rank(ReferralEntry $entry): int
    {
        return match ($entry->status()) {
            null                   => 0,
            ReferralStatus::Present => 1,
            ReferralStatus::NoShow  => 2,
            ReferralStatus::Left    => 3,
        };
    }

    private static function nameKey(Student $student): string
    {
        return u($student->getName()->sortable())->ascii()->lower()->toString();
    }

    /**
     * Ejecuta una operación en una transacción con el destino bloqueado: las altas de un mismo destino se hacen de una en una, así
     * que dos personas que marcan al mismo alumno a la vez no crean dos visitas. Sin `wrapInTransaction`, que cierra el
     * EntityManager ante cualquier excepción: rechazar por las reglas es lo normal y la petición tiene que poder seguir.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function locked(GuardPost $post, callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->lock($post, LockMode::PESSIMISTIC_WRITE);
            $result = $operation();
            $connection->commit();

            return $result;
        } catch (ReferralException $e) {
            $connection->rollBack();

            throw $e;
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->close();

            throw $e;
        }
    }
}
