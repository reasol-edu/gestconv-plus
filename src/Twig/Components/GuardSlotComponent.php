<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Activity;
use App\Entity\GuardCompensation;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardLogEntry;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\ActivityRepository;
use App\Repository\GuardCompensationRepository;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardLogEntryRepository;
use App\Repository\GuardShiftRepository;
use App\Repository\TeacherRepository;
use App\Service\GuardBoardTarget;
use App\Service\GuardCandidate;
use App\Service\GuardCompensationRow;
use App\Service\GuardCompensator;
use App\Service\GuardRoster;
use App\Service\GuardRosterException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * El reparto del profesorado de guardia de un tramo y día: una tarjeta por cada clase a cubrir y por cada puesto rotatorio
 * habilitado, con quién la cubre y cuántos minutos; un panel para asignar con el profesorado ordenado de menos a más tiempo
 * acumulado, el ajuste rápido de minutos, el alta de clases sobrevenidas y el historial. Las reglas son de {@see GuardRoster}.
 */
#[AsLiveComponent]
class GuardSlotComponent extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public TimeSlot $timeSlot;

    /** El día, «Y-m-d». */
    #[LiveProp]
    public string $date = '';

    /** La tarjeta con el panel de asignar abierto («activity:…», «coverage:…» o «post:…»). */
    #[LiveProp]
    public string $openKey = '';

    /** La asignación cuyos minutos se están ajustando. */
    #[LiveProp]
    public string $editShiftId = '';

    #[LiveProp]
    public bool $showHistory = false;

    #[LiveProp]
    public bool $classFormOpen = false;

    #[LiveProp(writable: true)]
    public string $classAbsentId = '';

    #[LiveProp(writable: true)]
    public string $classGroups = '';

    #[LiveProp(writable: true)]
    public string $classRoom = '';

    #[LiveProp(writable: true)]
    public string $classNote = '';

    #[LiveProp(writable: true)]
    public string $reinforcementId = '';

    #[LiveProp]
    public bool $compensationOpen = false;

    #[LiveProp(writable: true, onUpdated: 'proposeCompensation')]
    public string $compensationTeacherId = '';

    /** @var array<string, int|string> los minutos que se añadirán en cada categoría, tal como están en el formulario */
    #[LiveProp(writable: true)]
    public array $compensationMinutes = [];

    #[LiveProp(writable: true)]
    public string $compensationReason = '';

    #[LiveProp]
    public string $error = '';

    /** @var list<GuardBoardTarget>|null */
    private ?array $board = null;

    public function __construct(
        private readonly GuardRoster $roster,
        private readonly GuardCompensator $compensator,
        private readonly GuardCompensationRepository $compensations,
        private readonly GuardCoverageRepository $coverages,
        private readonly GuardShiftRepository $shifts,
        private readonly GuardLogEntryRepository $history,
        private readonly ActivityRepository $activities,
        private readonly TeacherRepository $teachers,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    public function mount(TimeSlot $timeSlot, string $date): void
    {
        $this->timeSlot = $timeSlot;
        $this->date     = $date;
        if (!$this->roster->canView($this->actor(), $timeSlot, $this->day())) {
            throw $this->createAccessDeniedException();
        }
    }

    // ── Datos de la pantalla ─────────────────────────────────────────────────

    public function day(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $this->date) ?: throw $this->createNotFoundException();
    }

    public function isToday(): bool
    {
        return $this->clock->now()->format('Y-m-d') === $this->date;
    }

    public function canEdit(): bool
    {
        return $this->roster->canEdit($this->actor(), $this->timeSlot, $this->day());
    }

    public function isManagement(): bool
    {
        return $this->roster->isManagement($this->actor(), $this->timeSlot->getAcademicYear()->getEducationalCentre());
    }

    public function slotMinutes(): int
    {
        return $this->roster->slotMinutes($this->timeSlot);
    }

    /** @return list<GuardBoardTarget> Las clases a cubrir y después los puestos habilitados. */
    public function getBoard(): array
    {
        if ($this->board !== null) {
            return $this->board;
        }

        $day       = $this->day();
        $cap       = $this->slotMinutes();
        $coverages = $this->coverages->findForSlotAndDate($this->timeSlot, $day);

        /** @var array<string, GuardCoverage> $byActivity */
        $byActivity = [];
        /** @var array<string, GuardCoverage> $byPost */
        $byPost = [];
        /** @var list<GuardCoverage> $manual */
        $manual = [];
        foreach ($coverages as $coverage) {
            if ($coverage->getActivity() !== null) {
                $byActivity[$coverage->getActivity()->getId()->toRfc4122()] = $coverage;
            } elseif ($coverage->getGuardPost() !== null) {
                $byPost[$coverage->getGuardPost()->getId()->toRfc4122()] = $coverage;
            } else {
                $manual[] = $coverage;
            }
        }

        $board = [];
        foreach ($this->activities->findByTimeSlotAndDate($this->timeSlot, $day) as $activity) {
            $coverage = $byActivity[$activity->getId()->toRfc4122()] ?? null;
            $board[]  = new GuardBoardTarget(GuardBoardTarget::ACTIVITY, $activity, $coverage, null, $this->shiftsOf($coverage), $cap);
        }
        foreach ($manual as $coverage) {
            $board[] = new GuardBoardTarget(GuardBoardTarget::CLASS_ROOM, null, $coverage, null, $this->shiftsOf($coverage), $cap);
        }
        foreach ($this->timeSlot->getGuardPosts() as $post) {
            if (!$post->isActive()) {
                continue;
            }
            $coverage = $byPost[$post->getId()->toRfc4122()] ?? null;
            $board[]  = new GuardBoardTarget(GuardBoardTarget::POST, null, $coverage, $post, $this->shiftsOf($coverage), $post->getPeopleNeeded() * $cap);
        }

        // Los puestos, por el orden del catálogo; las clases, antes y en el de alta.
        usort($board, static fn (GuardBoardTarget $a, GuardBoardTarget $b): int => [$a->isPost() ? 1 : 0, $a->post?->getPosition() ?? 0] <=> [$b->isPost() ? 1 : 0, $b->post?->getPosition() ?? 0]);

        return $this->board = $board;
    }

    /**
     * Docentes ausentes ese día cuya clase en este tramo no tiene todavía una tarjeta: se puede cubrir con un toque.
     *
     * @return list<Teacher>
     */
    public function getAbsentWithoutCard(): array
    {
        $listed = [];
        foreach ($this->getBoard() as $target) {
            $absent = $target->activity?->getAbsence()->getTeacher() ?? $target->coverage?->getAbsentTeacher();
            if ($absent !== null) {
                $listed[$absent->getId()->toRfc4122()] = true;
            }
        }

        return array_values(array_filter(
            $this->roster->absentTeachers($this->timeSlot->getAcademicYear(), $this->day()),
            static fn (Teacher $teacher): bool => !isset($listed[$teacher->getId()->toRfc4122()]),
        ));
    }

    /** @return list<GuardCandidate> El profesorado para la tarjeta con el panel abierto, del recomendado al último. */
    public function getCandidates(): array
    {
        $target = $this->openTarget();
        if ($target === null) {
            return [];
        }

        return $this->roster->candidates($this->timeSlot, $this->day(), $target->post);
    }

    /** Los minutos con que se asigna a un candidato de un toque: lo que falta por cubrir (o todo su tiempo libre si ya está cubierto). */
    public function defaultMinutes(GuardBoardTarget $target, GuardCandidate $candidate): int
    {
        return $target->missingMinutes() > 0 ? min($candidate->freeMinutes, $target->missingMinutes()) : $candidate->freeMinutes;
    }

    /** @return list<Teacher> A quién puede añadir la dirección como refuerzo: docentes del curso que no figuran entre los candidatos. */
    public function getReinforcementOptions(): array
    {
        if (!$this->isManagement()) {
            return [];
        }

        $inRoster = [];
        foreach ($this->roster->roster($this->timeSlot, $this->day()) as $teacher) {
            $inRoster[$teacher->getId()->toRfc4122()] = true;
        }

        return array_values(array_filter(
            $this->teachers->findByAcademicYearOrderedByName($this->timeSlot->getAcademicYear()),
            static fn (Teacher $teacher): bool => !isset($inRoster[$teacher->getId()->toRfc4122()]),
        ));
    }

    /** @return list<Teacher> Docentes del curso, para elegir el ausente de una clase sobrevenida. */
    public function getTeacherOptions(): array
    {
        return array_values($this->teachers->findByAcademicYearOrderedByName($this->timeSlot->getAcademicYear()));
    }

    /** @return list<array{time: string, text: string}> El historial del tramo ese día, del más reciente al más antiguo. */
    public function getHistoryLines(): array
    {
        $lines = [];
        foreach ($this->history->findForSlotAndDate($this->timeSlot, $this->day()) as $entry) {
            $lines[] = ['time' => $entry->getCreatedAt()->format('H:i'), 'text' => $this->describeLog($entry)];
        }

        return $lines;
    }

    /** @return list<Teacher> A quién se puede compensar en este tramo (vacío si no es de la dirección). */
    public function getCompensationTeachers(): array
    {
        return $this->isManagement() ? $this->compensator->teachers($this->timeSlot, $this->day()) : [];
    }

    /** @return list<GuardCompensationRow> Las categorías del formulario de compensación para el docente elegido. */
    public function getCompensationRows(): array
    {
        $teacher = $this->isManagement() && $this->compensationTeacherId !== '' ? $this->teacher($this->compensationTeacherId) : null;

        return $teacher === null ? [] : $this->compensator->rows($this->timeSlot, $this->day(), $teacher);
    }

    /** Los minutos escritos en una categoría (0 si no hay un número). */
    public function compensationValue(string $key): int
    {
        $value = $this->compensationMinutes[$key] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @return list<GuardCompensation> Las compensaciones en vigor del tramo (vacío si no es de la dirección: llevan el motivo). */
    public function getActiveCompensations(): array
    {
        return $this->isManagement() ? $this->compensations->findActiveForSlot($this->timeSlot) : [];
    }

    /** Al elegir docente, propone lo que le falta para igualar al compañero que menos lleva en cada categoría. */
    public function proposeCompensation(): void
    {
        $this->error               = '';
        $this->compensationMinutes = [];
        foreach ($this->getCompensationRows() as $row) {
            $this->compensationMinutes[$row->key] = $row->proposal();
        }
    }

    /**
     * Las opciones rápidas de minutos al ajustar una asignación: de mayor a menor, sin pasar de lo que puede tener.
     *
     * @return list<int>
     */
    public function quickMinutes(GuardShift $shift): array
    {
        $max     = $shift->getMinutes() + $this->roster->freeMinutes($this->timeSlot, $this->day(), $shift->getTeacher());
        $options = [];
        foreach ([$max, 30, 25, 20, 15, 10, 5] as $value) {
            if ($value >= GuardShift::STEP && $value <= $max && !in_array($value, $options, true)) {
                $options[] = $value;
            }
        }
        rsort($options);

        return $options;
    }

    /** Lo máximo que puede tener esa asignación: sus minutos más lo que le queda libre en el tramo. */
    public function maxMinutes(GuardShift $shift): int
    {
        return $shift->getMinutes() + $this->roster->freeMinutes($this->timeSlot, $this->day(), $shift->getTeacher());
    }

    // ── Acciones ─────────────────────────────────────────────────────────────

    #[LiveAction]
    public function toggleAssign(#[LiveArg] string $key): void
    {
        $this->error       = '';
        $this->editShiftId = '';
        $this->openKey     = $this->openKey === $key ? '' : $key;
    }

    #[LiveAction]
    public function assign(#[LiveArg] string $key, #[LiveArg] string $teacherId, #[LiveArg] bool $reinforcement = false): void
    {
        $this->attempt(function () use ($key, $teacherId, $reinforcement): void {
            $teacher = $this->teacher($teacherId);
            $target  = $this->boardTarget($key);
            if ($teacher === null || $target === null) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }

            $free = $this->roster->freeMinutes($this->timeSlot, $this->day(), $teacher);
            if ($free <= 0) {
                throw new GuardRosterException(GuardRosterException::OVER_CAPACITY, ['free' => 0]);
            }
            $minutes = $target->missingMinutes() > 0 ? min($free, $target->missingMinutes()) : $free;
            $actor   = $this->actor();

            if ($target->type === GuardBoardTarget::ACTIVITY && $target->activity !== null) {
                $this->roster->assignToActivity($target->activity, $teacher, $minutes, $actor, $reinforcement);
            } elseif ($target->type === GuardBoardTarget::POST && $target->post !== null) {
                $this->roster->assignToPost($this->timeSlot, $this->day(), $target->post, $teacher, $minutes, $actor, $reinforcement);
            } elseif ($target->coverage !== null) {
                $this->roster->assignToCoverage($target->coverage, $teacher, $minutes, $actor, $reinforcement);
            }

            $this->openKey         = '';
            $this->reinforcementId = '';
        });
    }

    #[LiveAction]
    public function addReinforcement(#[LiveArg] string $key): void
    {
        $this->assign($key, $this->reinforcementId, true);
    }

    #[LiveAction]
    public function adjust(#[LiveArg] string $shiftId): void
    {
        $this->error       = '';
        $this->openKey     = '';
        $this->editShiftId = $this->editShiftId === $shiftId ? '' : $shiftId;
    }

    #[LiveAction]
    public function setMinutes(#[LiveArg] string $shiftId, #[LiveArg] int $minutes): void
    {
        $this->attempt(function () use ($shiftId, $minutes): void {
            $shift = $this->shift($shiftId);
            if ($shift === null) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }
            $this->roster->setMinutes($shift, $minutes, $this->actor());
        });
    }

    #[LiveAction]
    public function removeShift(#[LiveArg] string $shiftId): void
    {
        $this->attempt(function () use ($shiftId): void {
            $shift = $this->shift($shiftId);
            if ($shift === null) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }
            $this->roster->removeShift($shift, $this->actor());
            $this->editShiftId = '';
        });
    }

    #[LiveAction]
    public function toggleClassForm(): void
    {
        $this->error         = '';
        $this->classFormOpen = !$this->classFormOpen;
    }

    #[LiveAction]
    public function saveClass(): void
    {
        $this->attempt(function (): void {
            $absent = $this->classAbsentId === '' ? null : $this->teacher($this->classAbsentId);
            $this->roster->addClass($this->timeSlot, $this->day(), $this->actor(), $absent, $this->classGroups, $this->classRoom, $this->classNote);
            $this->resetClassForm();
        });
    }

    /** Da de alta, con un toque, la clase de un docente ausente que no dejó actividad. */
    #[LiveAction]
    public function coverAbsent(#[LiveArg] string $teacherId): void
    {
        $this->attempt(function () use ($teacherId): void {
            $absent = $this->teacher($teacherId);
            if ($absent === null) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }
            $this->roster->addClass($this->timeSlot, $this->day(), $this->actor(), $absent, null, null, null);
        });
    }

    #[LiveAction]
    public function removeClass(#[LiveArg] string $coverageId): void
    {
        $this->attempt(function () use ($coverageId): void {
            $coverage = $this->coverages->findById($coverageId);
            if ($coverage === null || !$coverage->getTimeSlot()->getId()->equals($this->timeSlot->getId()) || $coverage->getDate() != $this->day()) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }
            $this->roster->removeClass($coverage, $this->actor());
        });
    }

    #[LiveAction]
    public function toggleCompensation(): void
    {
        $this->error = '';
        $open        = !$this->compensationOpen;
        $this->resetCompensationForm();
        $this->compensationOpen = $open;
    }

    /** Sube o baja de 5 en 5 los minutos de una categoría, sin pasar de 0. */
    #[LiveAction]
    public function stepCompensation(#[LiveArg] string $key, #[LiveArg] int $delta): void
    {
        $this->compensationMinutes[$key] = max(0, $this->compensationValue($key) + $delta);
    }

    #[LiveAction]
    public function saveCompensation(): void
    {
        $this->attempt(function (): void {
            $teacher = $this->teacher($this->compensationTeacherId);
            if ($teacher === null) {
                throw new GuardRosterException(GuardRosterException::NOT_FOUND);
            }
            $minutes = [];
            foreach (array_keys($this->compensationMinutes) as $key) {
                $minutes[$key] = $this->compensationValue($key);
            }
            $this->compensator->compensate($this->timeSlot, $this->day(), $teacher, $minutes, $this->compensationReason, $this->actor());
            $this->resetCompensationForm();
        });
    }

    #[LiveAction]
    public function cancelCompensation(#[LiveArg] string $id): void
    {
        $this->attempt(fn () => $this->compensator->cancel($this->timeSlot, $id, $this->actor()));
        if ($this->compensationTeacherId !== '') {
            $error = $this->error;
            $this->proposeCompensation();   // lo que lleva el docente elegido puede haber cambiado
            $this->error = $error;
        }
    }

    #[LiveAction]
    public function toggleHistory(): void
    {
        $this->showHistory = !$this->showHistory;
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** Ejecuta una acción y, si las reglas la rechazan, deja el motivo traducido en pantalla. */
    private function attempt(callable $action): void
    {
        $this->error = '';
        try {
            $action();
        } catch (GuardRosterException $e) {
            $params = [];
            foreach ($e->params as $name => $value) {
                $params['%' . $name . '%'] = $value;
            }
            $this->error = $this->translator->trans('guard.error.' . $e->reason, $params, 'admin');
        }
        $this->board = null;
    }

    private function actor(): Teacher
    {
        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function teacher(string $id): ?Teacher
    {
        return Uuid::isValid($id) ? $this->teachers->findByAcademicYearAndId($this->timeSlot->getAcademicYear(), $id) : null;
    }

    private function shift(string $id): ?GuardShift
    {
        $shift = $this->shifts->findById($id);
        if ($shift === null) {
            return null;
        }
        $coverage = $shift->getCoverage();

        return $coverage->getTimeSlot()->getId()->equals($this->timeSlot->getId()) && $coverage->getDate() == $this->day() ? $shift : null;
    }

    private function openTarget(): ?GuardBoardTarget
    {
        return $this->openKey === '' ? null : $this->boardTarget($this->openKey);
    }

    private function boardTarget(string $key): ?GuardBoardTarget
    {
        foreach ($this->getBoard() as $target) {
            if ($target->key() === $key) {
                return $target;
            }
        }

        return null;
    }

    /** @return list<GuardShift> */
    private function shiftsOf(?GuardCoverage $coverage): array
    {
        if ($coverage === null) {
            return [];
        }
        $shifts = $coverage->getShifts()->toArray();
        usort($shifts, static fn (GuardShift $a, GuardShift $b): int => $a->getCreatedAt() <=> $b->getCreatedAt());

        return $shifts;
    }

    private function resetClassForm(): void
    {
        $this->classFormOpen = false;
        $this->classAbsentId = '';
        $this->classGroups   = '';
        $this->classRoom     = '';
        $this->classNote     = '';
    }

    private function resetCompensationForm(): void
    {
        $this->compensationOpen      = false;
        $this->compensationTeacherId = '';
        $this->compensationMinutes   = [];
        $this->compensationReason    = '';
    }

    /**
     * Las categorías de una compensación con sus minutos: «Aulas: 30, Biblioteca: 10».
     *
     * @param array<string, scalar|null> $data
     */
    private function compensationDetail(array $data): string
    {
        return implode(', ', array_filter([
            is_int($data['classes'] ?? null) ? $this->translator->trans('guard.compensation.classes', [], 'admin') . ': ' . $data['classes'] : null,
            is_string($data['posts'] ?? null) ? $data['posts'] : null,
        ]));
    }

    /** Una línea del historial, redactada con los datos guardados en la entrada (se lee aunque luego se borren personas o clases). */
    private function describeLog(GuardLogEntry $entry): string
    {
        $data = $entry->getData();
        $what = $this->whatOf($data);

        $params = [
            '%actor%'   => $entry->getActorName(),
            '%teacher%' => (string) ($data['teacher'] ?? ''),
            '%minutes%' => (string) ($data['minutes'] ?? ''),
            '%from%'    => (string) ($data['from'] ?? ''),
            '%what%'    => $what,
            '%detail%'  => $this->compensationDetail($data),
        ];
        $text = $this->translator->trans('guard.log.' . $entry->getAction(), $params, 'admin');
        // El motivo de una compensación puede contar cosas personales: el resto del profesorado de guardia no lo lee.
        if (is_string($data['reason'] ?? null) && $this->isManagement()) {
            $text .= ' ' . $this->translator->trans('guard.log.compensation_reason', ['%reason%' => $data['reason']], 'admin');
        }

        return ($data['reinforcement'] ?? false) === true ? $text . ' ' . $this->translator->trans('guard.log.reinforcement', [], 'admin') : $text;
    }

    /** @param array<string, scalar|null> $data */
    private function whatOf(array $data): string
    {
        if (is_string($data['post'] ?? null) && $data['post'] !== '') {
            return $data['post'];
        }

        $parts = array_filter([
            is_string($data['groups'] ?? null) ? $data['groups'] : null,
            is_string($data['absent'] ?? null) ? $this->translator->trans('guard.log.absent_of', ['%name%' => $data['absent']], 'admin') : null,
            is_string($data['classroom'] ?? null) ? $data['classroom'] : null,
        ], static fn (?string $part): bool => $part !== null && $part !== '');

        return $parts === [] ? $this->translator->trans('guard.log.a_class', [], 'admin') : implode(' · ', $parts);
    }
}
