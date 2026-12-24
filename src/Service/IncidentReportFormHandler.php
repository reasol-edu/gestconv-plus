<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\IncidentReportFormData;
use App\Dto\IncidentReportFormResult;
use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentReport;
use App\Entity\LocationOption;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\ReferralRoster;
use App\Repository\GroupRepository;
use App\Repository\GuardPostRepository;
use App\Repository\StudentReferralRepository;
use App\Repository\IncidentBehaviorRepository;
use App\Repository\IncidentReportRepository;
use App\Repository\LocationOptionRepository;
use App\Repository\StudentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Caso de uso de alta/edición de partes: valida el formulario común a ambos
 * flujos y crea los partes numerados en transacción.
 */
class IncidentReportFormHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IncidentReportRepository $reports,
        private readonly IncidentBehaviorRepository $behaviors,
        private readonly LocationOptionRepository $locations,
        private readonly StudentRepository $students,
        private readonly GroupRepository $groups,
        private readonly GuardPostRepository $guardPosts,
        private readonly StudentReferralRepository $visits,
        private readonly ReferralRoster $roster,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Los destinos de expulsión que ofrece el formulario, con quién los atiende hoy (para que el docente sepa a quién avisar). En la
     * edición se mantiene el que el parte ya tenía aunque ahora esté desactivado.
     *
     * @return list<array{id: string, name: string, attendants: string}>
     */
    public function referralTargets(EducationalCentre $centre, ?GuardPost $current = null): array
    {
        $posts = $this->guardPosts->findActiveReferralTargets($centre);
        if ($current !== null && !in_array($current, $posts, true)) {
            $posts[] = $current;
        }

        $today   = $this->clock->now();
        $targets = [];
        foreach ($posts as $post) {
            $names = array_map(
                static fn (Teacher $t): string => $t->getName()->full(),
                $this->roster->attendants($post, $today),
            );
            $targets[] = ['id' => $post->getId()->toRfc4122(), 'name' => $post->getName(), 'attendants' => implode(', ', array_unique($names))];
        }

        return $targets;
    }

    /**
     * En el alta ($forCreation) exige alumnado seleccionado y, si no se indica
     * fecha, usa el momento actual; en edición una fecha vacía se ignora
     * (se conserva la existente).
     */
    public function validate(IncidentReportFormData $data, EducationalCentre $centre, bool $forCreation, ?IncidentReport $current = null): IncidentReportFormResult
    {
        $errors = [];

        $referralPost = null;
        if ($data->expelled && $data->referralPostRaw !== '') {
            $referralPost = $this->guardPosts->findById($data->referralPostRaw);
            // Se admite el destino que el parte ya tenía aunque se haya desactivado después; uno nuevo ha de estar activo y admitir expulsados.
            $keeps = $referralPost !== null && $current?->getReferralPost() === $referralPost;
            if ($referralPost === null || $referralPost->getEducationalCentre() !== $centre
                || (!$keeps && (!$referralPost->isActive() || !$referralPost->acceptsReferrals()))
            ) {
                $errors['referral_post'] = $this->t('incident.error.invalid_referral_post');
                $referralPost            = null;
            }
        }

        // Una vez anotada la visita del alumno en el destino, el parte ya no puede retirarlo ni llevarlo a otro desde aquí: la
        // visita y el parte dirían cosas distintas. Se corrige en la pantalla del destino.
        if ($current !== null && $current->getReferralPost() !== null && $referralPost !== $current->getReferralPost() && !isset($errors['referral_post'])
            && $this->visits->findByReports([$current]) !== []
        ) {
            $errors['referral_post'] = $this->t('incident.error.referral_already_noted');
        }

        if ($forCreation && $data->studentPairs === []) {
            $errors['students'] = $this->t('incident.error.no_students');
        } elseif ($forCreation) {
            foreach ($data->studentPairs as $pair) {
                if ($this->resolvePair($pair, $centre) === null) {
                    // Se avisa en lugar de omitirlo: con varios estudiantes elegidos, faltaría un parte sin que nadie lo notara.
                    $errors['students'] = $this->t('incident.error.student_not_in_group');
                    break;
                }
            }
        }

        $location = null;
        if ($data->locationId !== '') {
            $location = $this->locations->findById($data->locationId);
            if ($location === null || $location->getEducationalCentre() !== $centre) {
                $location = null;
            }
        }

        if ($location === null) {
            $errors['location'] = $this->t('incident.error.no_location');
        }

        if ($data->behaviorIds === []) {
            $errors['behaviors'] = $this->t('incident.error.no_behaviors');
        }

        if ($data->description === '') {
            $errors['description'] = $this->t('incident.error.description_required');
        }

        $occurredAt = null;
        if ($data->occurredAtRaw !== '') {
            $occurredAt = DateInput::parse($data->occurredAtRaw);
            if ($occurredAt === null) {
                $errors['occurred_at'] = $this->t('incident.error.occurred_at_invalid');
            } elseif ($occurredAt > $this->clock->now() && $occurredAt->format('Y-m-d H:i') !== $current?->getOccurredAt()->format('Y-m-d H:i')) {
                // Un parte antiguo que ya tuviera una fecha futura se puede seguir editando sin tocarla.
                $errors['occurred_at'] = $this->t('incident.error.occurred_at_future');
            }
        } elseif ($forCreation) {
            $occurredAt = $this->clock->now();
        }

        /** @var list<IncidentBehavior> $selectedBehaviors */
        $selectedBehaviors = [];
        foreach ($data->behaviorIds as $bid) {
            $b = $this->behaviors->findById($bid);
            if ($b !== null && $b->getEducationalCentre() === $centre) {
                $selectedBehaviors[] = $b;
            }
        }

        return new IncidentReportFormResult($errors, $location, $occurredAt, $selectedBehaviors, $referralPost);
    }

    /**
     * Crea un parte por cada par alumno::grupo válido, numerándolos en
     * transacción con bloqueo del curso académico.
     *
     * @param list<IncidentBehavior> $behaviors
     * @return list<IncidentReport>
     */
    public function create(
        IncidentReportFormData $data,
        EducationalCentre $centre,
        Teacher $registeredBy,
        LocationOption $location,
        \DateTimeImmutable $occurredAt,
        array $behaviors,
        ?GuardPost $referralPost = null,
    ): array {
        $tasksCompleted = $data->tasksCompleted();

        /** @var list<IncidentReport> $createdReports */
        $createdReports = $this->em->wrapInTransaction(function () use (
            $data,
            $centre,
            $registeredBy,
            $location,
            $occurredAt,
            $behaviors,
            $tasksCompleted,
            $referralPost,
        ): array {
            /** @var array<string, int> $nextNumbers siguiente número por ID de curso académico */
            $nextNumbers = [];

            /** @var list<IncidentReport> $createdReports */
            $createdReports = [];

            foreach ($data->studentPairs as $pair) {
                $resolved = $this->resolvePair($pair, $centre);
                if ($resolved === null) {
                    continue;
                }
                [$student, $group] = $resolved;

                $academicYear = $group->getAcademicYear();
                $yearKey      = $academicYear->getId()->toRfc4122();

                if (!array_key_exists($yearKey, $nextNumbers)) {
                    // El lock serializa los registros concurrentes del mismo curso:
                    // sin él, dos peticiones podrían leer el mismo MAX(number) y chocar
                    // contra el índice único uq_ir_year_number.
                    $this->em->lock($academicYear, LockMode::PESSIMISTIC_WRITE);
                    $nextNumbers[$yearKey] = $this->reports->nextNumberForYear($academicYear);
                } else {
                    $nextNumbers[$yearKey]++;
                }

                $report = new IncidentReport();
                $report->setAcademicYear($academicYear)
                       ->setNumber($nextNumbers[$yearKey])
                       ->setStudent($student)
                       ->setGroup($group)
                       ->setRegisteredBy($registeredBy)
                       ->setOccurredAt($occurredAt)
                       ->setLocation($location)
                       ->setDescription($data->description)
                       ->setExpelledFromClass($data->expelled)
                       ->setReferralPost($referralPost)
                       ->setAssignedTasks($data->expelled ? $data->assignedTasks : null)
                       ->setTasksCompleted($tasksCompleted);

                foreach ($behaviors as $beh) {
                    $report->addBehavior($beh);
                }

                $this->em->persist($report);
                $createdReports[] = $report;
            }

            return $createdReports;
        });

        return $createdReports;
    }

    /**
     * El estudiante y el grupo de un par «studentId::groupId» del formulario, o null si no valen: el grupo ha de ser del centro y
     * del curso indicado (el activo, si no se dice otro) y el estudiante, de ese grupo (si no, manipulando el formulario se
     * llegaría al alumnado de otro centro).
     *
     * @return array{0: Student, 1: Group}|null
     */
    public function resolvePair(string $pair, EducationalCentre $centre, ?AcademicYear $year = null): ?array
    {
        $parts = explode('::', $pair, 2);
        if (count($parts) !== 2 || !Uuid::isValid($parts[0]) || !Uuid::isValid($parts[1])) {
            return null;
        }

        $student = $this->students->findById($parts[0]);
        $group   = $this->groups->findByIdAndCentre($parts[1], $centre);
        if ($student === null || $group === null
            || $group->getAcademicYear() !== ($year ?? $centre->getActiveAcademicYear())
            || !$student->getGroups()->contains($group)
        ) {
            return null;
        }

        return [$student, $group];
    }

    private function t(string $key): string
    {
        return $this->translator->trans($key, [], 'admin');
    }
}
