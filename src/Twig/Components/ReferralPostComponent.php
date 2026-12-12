<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\ReferralStatus;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\TasksCompletionStatus;
use App\Entity\Teacher;
use App\Repository\GuardPostRepository;
use App\Repository\IncidentReportRepository;
use App\Repository\StudentReferralRepository;
use App\Service\ReferralEntry;
use App\Service\ReferralException;
use App\Service\ReferralRoster;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * El alumnado de un destino de expulsión (aula de convivencia…) un día: los que se esperan y los que ya están, han salido o no se
 * presentaron, con un toque para anotar la llegada, la ausencia o la salida; las tareas hechas y las observaciones; el cambio de
 * destino y el alta de un alumno no previsto. Las reglas son de {@see ReferralRoster}.
 */
#[AsLiveComponent]
class ReferralPostComponent extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public GuardPost $post;

    /** El día, «Y-m-d». */
    #[LiveProp]
    public string $date = '';

    /** La visita cuyo panel de tareas y observaciones está abierto. */
    #[LiveProp]
    public string $notesId = '';

    /** La visita para la que se está eligiendo otro destino. */
    #[LiveProp]
    public string $moveId = '';

    #[LiveProp]
    public bool $addOpen = false;

    #[LiveProp(writable: true)]
    public string $notesText = '';

    #[LiveProp(writable: true)]
    public string $addQuery = '';

    #[LiveProp]
    public string $error = '';

    /** @var list<ReferralEntry>|null */
    private ?array $entries = null;

    public function __construct(
        private readonly ReferralRoster $roster,
        private readonly StudentReferralRepository $visits,
        private readonly GuardPostRepository $posts,
        private readonly IncidentReportRepository $reports,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    public function mount(GuardPost $post, string $date): void
    {
        $this->post = $post;
        $this->date = $date;
        if (!$this->roster->canView($this->actor(), $post, $this->day())) {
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
        return $this->roster->canEdit($this->actor(), $this->post, $this->day());
    }

    /** @return list<ReferralEntry> */
    public function getEntries(): array
    {
        return $this->entries ??= $this->roster->entries($this->post, $this->day());
    }

    /** @return array{expected: int, present: int, noShow: int, left: int} */
    public function getCounts(): array
    {
        $counts = ['expected' => 0, 'present' => 0, 'noShow' => 0, 'left' => 0];
        foreach ($this->getEntries() as $entry) {
            match ($entry->status()) {
                null                    => ++$counts['expected'],
                ReferralStatus::Present => ++$counts['present'],
                ReferralStatus::NoShow  => ++$counts['noShow'],
                ReferralStatus::Left    => ++$counts['left'],
            };
        }

        return $counts;
    }

    /** @return list<Teacher> Quién atiende el destino ese día, según las guardias. */
    public function getAttendants(): array
    {
        return $this->roster->attendants($this->post, $this->day());
    }

    /** @return list<GuardPost> Los demás destinos del centro, para cambiar a un alumno de sala. */
    public function getOtherDestinations(): array
    {
        return array_values(array_filter(
            $this->posts->findActiveReferralTargets($this->post->getEducationalCentre()),
            fn (GuardPost $other): bool => !$other->getId()->equals($this->post->getId()),
        ));
    }

    /** @return list<array{student: Student, group: Group}> Los alumnos que coinciden con la búsqueda de «añadir alumno». */
    public function getSearchResults(): array
    {
        $query = trim($this->addQuery);
        if (!$this->addOpen || mb_strlen($query) < 2) {
            return [];
        }

        return $this->reports->searchStudentGroupPairs($this->post->getEducationalCentre(), $query, 8);
    }

    /** La clave con que las acciones señalan a un alumno: su visita si ya la tiene o «new:» y su identificador si solo se le espera. */
    public function keyOf(ReferralEntry $entry): string
    {
        return $entry->visit !== null ? 'visit:' . $entry->visit->getId()->toRfc4122() : 'new:' . $entry->student->getId()->toRfc4122();
    }

    // ── Acciones ─────────────────────────────────────────────────────────────

    #[LiveAction]
    public function arrive(#[LiveArg] string $key): void
    {
        $this->attempt(function () use ($key): void {
            $this->roster->arrive($this->entry($key), $this->actor());
        });
    }

    #[LiveAction]
    public function noShow(#[LiveArg] string $key): void
    {
        $this->attempt(function () use ($key): void {
            $this->roster->markNoShow($this->entry($key), $this->actor());
        });
    }

    #[LiveAction]
    public function leave(#[LiveArg] string $visitId): void
    {
        $this->attempt(function () use ($visitId): void {
            $this->roster->leave($this->visit($visitId), $this->actor());
            $this->notesId = '';
        });
    }

    #[LiveAction]
    public function reopen(#[LiveArg] string $visitId): void
    {
        $this->attempt(function () use ($visitId): void {
            $this->roster->reopen($this->visit($visitId), $this->actor());
        });
    }

    #[LiveAction]
    public function revert(#[LiveArg] string $visitId): void
    {
        $this->attempt(function () use ($visitId): void {
            $this->roster->revert($this->visit($visitId), $this->actor());
            $this->notesId = $this->moveId = '';
        });
    }

    #[LiveAction]
    public function toggleNotes(#[LiveArg] string $visitId): void
    {
        $this->error = '';
        $this->moveId = '';
        if ($this->notesId === $visitId) {
            $this->notesId = '';

            return;
        }

        $this->notesId   = $visitId;
        $this->notesText = $this->findVisit($visitId)?->getObservations() ?? '';
    }

    /** Anota con un toque si el alumno ha hecho las tareas. */
    #[LiveAction]
    public function setTasks(#[LiveArg] string $visitId, #[LiveArg] string $value): void
    {
        $this->attempt(function () use ($visitId, $value): void {
            $status = TasksCompletionStatus::tryFrom($value) ?? throw new ReferralException(ReferralException::NOT_FOUND);
            $visit  = $this->visit($visitId);
            $this->roster->annotate($visit, $status, $visit->getObservations(), $this->actor());
        });
    }

    #[LiveAction]
    public function saveNotes(#[LiveArg] string $visitId): void
    {
        $this->attempt(function () use ($visitId): void {
            $visit = $this->visit($visitId);
            $this->roster->annotate($visit, $visit->getTasksDone(), $this->notesText, $this->actor());
            $this->notesId = '';
        });
    }

    #[LiveAction]
    public function toggleMove(#[LiveArg] string $visitId): void
    {
        $this->error   = '';
        $this->notesId = '';
        $this->moveId  = $this->moveId === $visitId ? '' : $visitId;
    }

    #[LiveAction]
    public function move(#[LiveArg] string $visitId, #[LiveArg] string $postId): void
    {
        $this->attempt(function () use ($visitId, $postId): void {
            $target = $this->posts->findById($postId) ?? throw new ReferralException(ReferralException::NOT_FOUND);
            $this->roster->move($this->visit($visitId), $target, $this->actor());
            $this->moveId = '';
        });
    }

    #[LiveAction]
    public function toggleAdd(): void
    {
        $this->error    = '';
        $this->addOpen  = !$this->addOpen;
        $this->addQuery = '';
    }

    #[LiveAction]
    public function addStudent(#[LiveArg] string $studentId, #[LiveArg] string $groupId): void
    {
        $this->attempt(function () use ($studentId, $groupId): void {
            $found = null;
            foreach ($this->getSearchResults() as $pair) {
                if ($pair['student']->getId()->toRfc4122() === $studentId && $pair['group']->getId()->toRfc4122() === $groupId) {
                    $found = $pair;
                    break;
                }
            }
            if ($found === null) {
                throw new ReferralException(ReferralException::NOT_FOUND);
            }

            $this->roster->addStudent($this->post, $this->day(), $found['student'], $found['group'], $this->actor());
            $this->addOpen  = false;
            $this->addQuery = '';
        });
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** Ejecuta una acción y, si las reglas la rechazan, deja el motivo traducido en pantalla. */
    private function attempt(callable $action): void
    {
        $this->error = '';
        try {
            $action();
        } catch (ReferralException $e) {
            $this->error = $this->translator->trans('referral.error.' . $e->reason, [], 'admin');
        }
        $this->entries = null;
    }

    private function actor(): Teacher
    {
        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function entry(string $key): ReferralEntry
    {
        foreach ($this->getEntries() as $entry) {
            if ($this->keyOf($entry) === $key) {
                return $entry;
            }
        }

        throw new ReferralException(ReferralException::NOT_FOUND);
    }

    /** La visita de este destino y día con ese identificador, si existe. */
    private function findVisit(string $id): ?StudentReferral
    {
        $visit = $this->visits->findById($id);

        return $visit !== null && $visit->getReferralPost()->getId()->equals($this->post->getId()) && $visit->getDate() == $this->day() ? $visit : null;
    }

    private function visit(string $id): StudentReferral
    {
        return $this->findVisit($id) ?? throw new ReferralException(ReferralException::NOT_FOUND);
    }
}
