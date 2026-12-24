<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\CurrentCentre;
use App\Dto\IncidentReportFormData;
use App\Entity\EducationalCentre;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentReport;
use App\Entity\IncidentReportObservation;
use App\Entity\LocationOption;
use App\Entity\Teacher;
use App\Repository\CommunicationRepository;
use App\Repository\DailyNoteRepository;
use App\Repository\GroupRepository;
use App\Repository\IncidentBehaviorRepository;
use App\Repository\IncidentReportObservationRepository;
use App\Repository\IncidentReportRepository;
use App\Repository\LocationOptionRepository;
use App\Repository\StudentReferralRepository;
use App\Repository\StudentRepository;
use App\Repository\TeacherRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Security\Voter\IncidentReportObservationVoter;
use App\Security\Voter\IncidentReportVoter;
use App\Service\ActivityLogService;
use App\Service\EntityChangeTracker;
use App\Service\IncidentEmailNotifier;
use App\Service\IncidentReportFormHandler;
use App\Service\ObservationFormHandler;
use App\Service\ReportRepetitionAlert;
use App\Service\Pdf\IncidentReportPdf;
use App\Service\QuickStudentSelection;
use App\Service\StudentConductContext;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/partes')]
class IncidentReportController extends AbstractController
{
    use PastYearGuardTrait;
    use TranslatorTrait;

    /** @var list<string> */
    private const LOGGED_REPORT_FIELDS = [
        'description',
        'occurredAt',
        'expelledFromClass',
        'assignedTasks',
        'tasksCompleted',
        'prescribedAt',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EntityManagerInterface $em,
        private readonly IncidentReportRepository $reports,
        private readonly IncidentBehaviorRepository $behaviors,
        private readonly LocationOptionRepository $locations,
        private readonly GroupRepository $groups,
        private readonly StudentRepository $students,
        private readonly TeacherRepository $teachers,
        private readonly CommunicationRepository $communications,
        private readonly DailyNoteRepository $dailyNotes,
        private readonly IncidentReportObservationRepository $observations,
        private readonly StudentConductContext $studentContext,
        private readonly QuickStudentSelection $quickSelection,
        private readonly IncidentEmailNotifier $notifier,
        private readonly ReportRepetitionAlert $repetitionAlert,
        private readonly TranslatorInterface $translator,
        private readonly ActivityLogService $activityLog,
        private readonly EntityChangeTracker $changeTracker,
        private readonly IncidentReportPdf $reportPdf,
        private readonly IncidentReportFormHandler $formHandler,
        private readonly ObservationFormHandler $observationHandler,
        private readonly ClockInterface $clock,
        private readonly StudentReferralRepository $referrals,
    ) {}

    #[Route('', name: 'app_incidents_index')]
    public function index(#[CurrentCentre] EducationalCentre $centre): Response
    {
        if (!$this->getUser() instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('incident/index.html.twig', [
            'centre' => $centre,
        ]);
    }

    #[Route('/buscar-alumnos', name: 'app_incidents_search_students', methods: ['GET'])]
    public function searchStudentGroups(Request $request): JsonResponse
    {
        $centre = $this->tenantContext->getSelectedCentre();
        if ($centre === null || !$this->getUser() instanceof Teacher) {
            return $this->json([]);
        }

        $q = trim($request->query->getString('q'));
        if (strlen($q) < 2) {
            return $this->json([]);
        }

        $pairs   = $this->reports->searchStudentGroupPairs($centre, $q, 20);
        $results = [];

        foreach ($pairs as $pair) {
            $student    = $pair['student'];
            $group      = $pair['group'];
            $results[] = [
                'value'     => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
                'label'     => $student->getName()->sortable(),
                'secondary' => $group->getName(),
            ];
        }

        return $this->json($results);
    }

    /**
     * Estudiantes de un grupo del curso activo, para la «selección rápida» del formulario de parte.
     * Mismo formato que la búsqueda: el valor es el par «estudiante::grupo».
     */
    #[Route('/buscar-alumnos/grupo/{groupId}', name: 'app_incidents_group_students', requirements: ['groupId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function groupStudents(string $groupId): JsonResponse
    {
        $centre = $this->tenantContext->getSelectedCentre();
        if ($centre === null || !$this->getUser() instanceof Teacher) {
            return $this->json([]);
        }

        $group = $this->groups->findByIdAndCentre($groupId, $centre);
        if ($group === null || $group->getAcademicYear() !== $centre->getActiveAcademicYear()) {
            return $this->json([]);
        }

        $results = [];
        foreach ($this->students->findByGroupOrdered($group) as $student) {
            $results[] = [
                'value'     => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
                'label'     => $student->getName()->sortable(),
                'secondary' => $group->getName(),
            ];
        }

        return $this->json($results);
    }

    /**
     * Resumen de convivencia de un estudiante para el formulario de nuevo parte (partes del último mes,
     * sanción vigente, notas activas). Solo contiene lo que la ficha del estudiante enseña a quien lo pide.
     */
    #[Route('/contexto-alumno/{studentId}', name: 'app_incidents_student_context', requirements: ['studentId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function studentContext(string $studentId): JsonResponse
    {
        $centre = $this->tenantContext->getSelectedCentre();
        $user   = $this->getUser();
        if ($centre === null || !$user instanceof Teacher) {
            return $this->json([]);
        }

        $year    = $centre->getActiveAcademicYear();
        $student = $this->students->findById($studentId);
        if ($year === null || $student === null || !$this->students->belongsToCentre($student, $centre)) {
            return $this->json([]);
        }

        return $this->json($this->studentContext->build($user, $centre, $student, $year));
    }

    #[Route('/buscar-ubicaciones', name: 'app_incidents_search_locations', methods: ['GET'])]
    public function searchLocations(Request $request): JsonResponse
    {
        $centre = $this->tenantContext->getSelectedCentre();
        if ($centre === null || !$this->getUser() instanceof Teacher) {
            return $this->json([]);
        }

        $q       = trim($request->query->getString('q'));
        $options = $this->locations->searchActiveByCentre($centre, $q, 200);
        $results = [];

        foreach ($options as $option) {
            $results[] = [
                'value'     => $option->getId()->toRfc4122(),
                'label'     => $option->getName(),
                'secondary' => $option->getCategory()->getName(),
                'category'  => $option->getCategory()->getId()->toRfc4122(),
            ];
        }

        return $this->json($results);
    }

    #[Route('/nuevo', name: 'app_incidents_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $this->denyIfViewingPastYear($centre);

        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        $behaviorsByCategory = $this->groupBehaviorsByCategory($this->behaviors->findByCentreActive($centre));
        $errors              = [];
        $formData            = IncidentReportFormData::blank()->toTemplateArray();
        $preloadedStudents   = [];
        $preloadedLocation   = null;
        $canChooseTeacher    = $this->isGranted(EducationalCentreVoter::SECTION, $centre);
        $activeYear          = $centre->getActiveAcademicYear();
        $registeredBy        = $user;
        // El usuario actual solo se preselecciona si es un docente válido del
        // curso académico activo; si no lo es (p. ej. un administrador que no
        // imparte clase), dejar el desplegable vacío obliga a elegir un
        // docente en vez de guardar con un valor que fallaría la validación.
        $selectedTeacher     = $activeYear !== null && $this->teachers->findByAcademicYearAndId($activeYear, $user->getId()->toRfc4122()) !== null
            ? $user
            : null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('new_incident', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $fromDailyNotes = $request->request->getBoolean('from_daily_notes');
            $data           = IncidentReportFormData::fromRequest($request);

            if ($canChooseTeacher) {
                $chosenTeacher = $activeYear !== null && $data->registeredByRaw !== ''
                    ? $this->teachers->findByAcademicYearAndId($activeYear, $data->registeredByRaw)
                    : null;
                if ($chosenTeacher === null) {
                    $errors['registered_by'] = $this->t('incident.error.invalid_teacher');
                    $selectedTeacher         = null;
                } else {
                    $registeredBy    = $chosenTeacher;
                    $selectedTeacher = $chosenTeacher;
                }
            }

            $result = $this->formHandler->validate($data, $centre, forCreation: true);
            $errors += $result->errors;

            if (empty($errors) && $result->location !== null && $result->occurredAt !== null) {
                $createdReports = $this->formHandler->create(
                    $data,
                    $centre,
                    $registeredBy,
                    $result->location,
                    $result->occurredAt,
                    $result->behaviors,
                    $result->referralPost,
                );

                if ($createdReports === []) {
                    $this->addFlash('error', $this->t('incident.error.no_students'));

                    return $this->redirectToRoute('app_incidents_new');
                }

                foreach ($createdReports as $createdReport) {
                    $this->notifier->reportCreated($createdReport, $user);
                    $this->repetitionAlert->check($createdReport);

                    $this->activityLog->log('incident_report.created', [
                        'entityId'  => $createdReport->getId()->toRfc4122(),
                        'studentId' => $createdReport->getStudent()->getId()->toRfc4122(),
                        'groupId'   => $createdReport->getGroup()->getId()->toRfc4122(),
                        'number'    => $createdReport->getNumber(),
                    ]);
                }

                $deactivatedNotes = 0;
                if ($fromDailyNotes && count($createdReports) === 1) {
                    $deactivatedNotes = $this->dailyNotes->deactivateAllActiveForStudent(
                        $createdReports[0]->getStudent(),
                        $createdReports[0]->getAcademicYear(),
                    );
                }

                return $this->redirectToRoute('app_incidents_created', [
                    'ids' => implode(',', array_map(
                        static fn (IncidentReport $r): string => $r->getId()->toRfc4122(),
                        $createdReports,
                    )),
                    'deactivatedNotes' => $deactivatedNotes,
                ]);
            }

            // Validation failed — preserve submitted values for re-render
            $formData          = $data->toTemplateArray();
            $preloadedLocation = $this->locationOption($result->location);

            foreach ($data->studentPairs as $pair) {
                $parts = explode('::', $pair, 2);
                if (count($parts) !== 2) {
                    continue;
                }
                [$studentId, $groupId] = $parts;
                $student = $this->students->findById($studentId);
                $group   = $this->groups->findByIdAndCentre($groupId, $centre);
                if ($student !== null && $group !== null) {
                    $preloadedStudents[] = [
                        'value'     => $pair,
                        'label'     => $student->getName()->sortable(),
                        'secondary' => $group->getName(),
                    ];
                }
            }
        } else {
            $fromDailyNotes = trim($request->query->getString('fromDailyNotes')) === '1';
            $studentId      = trim($request->query->getString('studentId'));
            $groupId        = trim($request->query->getString('groupId'));
            if ($studentId !== '' && $groupId !== '') {
                $student = $this->students->findById($studentId);
                $group   = $this->groups->findByIdAndCentre($groupId, $centre);
                if ($student !== null && $group !== null && $student->getGroups()->contains($group)) {
                    $preloadedStudents[] = [
                        'value'     => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
                        'label'     => $student->getName()->sortable(),
                        'secondary' => $group->getName(),
                    ];
                }
            }
        }

        $availableGroups = $this->groups->findByActiveYearOfCentreOrderedByName($centre);
        $lockedStudent   = $fromDailyNotes && count($preloadedStudents) === 1;

        // Selección rápida (ajuste global, de centro y de docente): grupos propios y resto.
        $quick = $this->quickSelection->groupsFor($user, $centre);

        return $this->render('incident/new.html.twig', [
            'centre'              => $centre,
            'behaviorsByCategory' => $behaviorsByCategory,
            'availableGroups'     => $availableGroups,
            'quickMine'           => $quick['mine'],
            'quickOthers'         => $quick['others'],
            'errors'              => $errors,
            'formData'            => $formData,
            'preloadedStudents'   => $preloadedStudents,
            'preloadedLocation'   => $preloadedLocation,
            'canChooseTeacher'    => $canChooseTeacher,
            'selectedTeacher'     => $selectedTeacher,
            'fromDailyNotes'      => $fromDailyNotes,
            'lockedStudent'       => $lockedStudent,
            'referralTargets'     => $this->formHandler->referralTargets($centre),
        ]);
    }

    #[Route('/creados', name: 'app_incidents_created', methods: ['GET'])]
    public function created(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        if (!$this->getUser() instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        $ids = array_slice(
            array_values(array_filter(explode(',', $request->query->getString('ids')))),
            0,
            50,
        );

        $reportsById    = $this->reports->findByIds($ids);
        $createdReports = [];
        foreach ($ids as $id) {
            $report = $reportsById[$id] ?? null;
            if ($report !== null && $this->isGranted(IncidentReportVoter::VIEW, $report)) {
                $createdReports[] = $report;
            }
        }

        if ($createdReports === []) {
            return $this->redirectToRoute('app_incidents_index');
        }

        return $this->render('incident/created.html.twig', [
            'centre'           => $centre,
            'reports'          => $createdReports,
            'deactivatedNotes' => max(0, $request->query->getInt('deactivatedNotes')),
        ]);
    }

    #[Route('/{id}', name: 'app_incidents_show', methods: ['GET'])]
    public function show(string $id, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportVoter::VIEW, $report);

        $visit = $report->getReferralPost() !== null ? ($this->referrals->findByReports([$report])[$report->getId()->toRfc4122()] ?? null) : null;

        return $this->render('incident/show.html.twig', [
            'centre'          => $centre,
            'referralVisit'   => $visit,
            // «Se le espera» solo mientras el día del parte no ha pasado; después, una visita sin anotar es simplemente «sin anotar».
            'referralPending' => $report->getOccurredAt()->format('Y-m-d') >= $this->clock->now()->format('Y-m-d'),
            'report'       => $report,
            'history'      => $this->communications->findByIncidentReport($report),
            'observations' => $this->observations->findByIncidentReport($report),
        ]);
    }

    #[Route('/{id}/pdf', name: 'app_incidents_pdf', methods: ['GET'])]
    public function pdf(string $id, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportVoter::VIEW, $report);

        return $this->reportPdf->render($report, $centre);
    }

    #[Route('/{id}/observaciones', name: 'app_incidents_add_observation', methods: ['POST'])]
    public function addObservation(string $id, Request $request): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportVoter::VIEW, $report);
        $this->denyIfViewingPastYear($this->centreFor($report));

        if (!$this->isCsrfTokenValid('add_observation_' . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $user = $this->getUser();
        \assert($user instanceof Teacher);

        $text = trim($request->request->getString('text'));

        if ($text === '') {
            $this->addFlash('error', $this->t('incident.observation.error.text_required'));

            return $this->redirectToRoute('app_incidents_show', ['id' => $id]);
        }

        $observation = new IncidentReportObservation($report, $user, $this->clock->now(), $text);
        $this->observationHandler->create($observation);

        $this->activityLog->log('incident_report_observation.created', [
            'entityId' => $observation->getId()->toRfc4122(),
            'reportId' => $report->getId()->toRfc4122(),
        ]);

        $this->addFlash('success', $this->t('incident.observation.flash.added'));

        return $this->redirectToRoute('app_incidents_show', ['id' => $id]);
    }

    #[Route('/{id}/observaciones/{observationId}/editar', name: 'app_incidents_edit_observation', methods: ['GET', 'POST'])]
    public function editObservation(string $id, string $observationId, Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $observation = $this->observations->findById($observationId);
        if ($observation === null || $observation->getIncidentReport() !== $report) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportObservationVoter::EDIT, $observation);
        $this->denyIfViewingPastYear($centre);

        $canEditDate = $this->isGranted(IncidentReportObservationVoter::EDIT_DATE, $observation);

        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_observation_' . $observationId, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            ['errors' => $errors, 'registeredAt' => $registeredAt, 'text' => $text] =
                $this->observationHandler->validateEdit($request, $observation, $canEditDate, 'incident.observation');

            if (empty($errors) && $registeredAt !== null) {
                $changes = $this->observationHandler->applyEdit($observation, $registeredAt, $text);
                if ($changes !== []) {
                    $this->activityLog->log('incident_report_observation.updated', [
                        'entityId' => $observation->getId()->toRfc4122(),
                        'reportId' => $report->getId()->toRfc4122(),
                        'changes'  => $changes,
                    ]);
                }

                $this->addFlash('success', $this->t('incident.observation.flash.updated'));

                return $this->redirectToRoute('app_incidents_show', ['id' => $id]);
            }
        }

        return $this->render('incident/observation_edit.html.twig', [
            'centre'      => $centre,
            'report'      => $report,
            'observation' => $observation,
            'canEditDate' => $canEditDate,
            'errors'      => $errors,
        ]);
    }

    #[Route('/{id}/observaciones/{observationId}/eliminar', name: 'app_incidents_delete_observation', methods: ['POST'])]
    public function deleteObservation(string $id, string $observationId, Request $request): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $observation = $this->observations->findById($observationId);
        if ($observation === null || $observation->getIncidentReport() !== $report) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportObservationVoter::DELETE, $observation);
        $this->denyIfViewingPastYear($this->centreFor($report));

        if (!$this->isCsrfTokenValid('delete_observation_' . $observationId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $entityId = $observation->getId()->toRfc4122();

        $this->observationHandler->delete($observation);

        $this->activityLog->log('incident_report_observation.deleted', [
            'entityId' => $entityId,
            'reportId' => $report->getId()->toRfc4122(),
        ]);

        $this->addFlash('success', $this->t('incident.observation.flash.deleted'));

        return $this->redirectToRoute('app_incidents_show', ['id' => $id]);
    }

    #[Route('/{id}/editar', name: 'app_incidents_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportVoter::EDIT, $report);
        $this->denyIfViewingPastYear($centre);

        $user = $this->getUser();
        \assert($user instanceof Teacher);

        // Con las que ya tiene aunque se hayan desactivado después: si no se ofrecieran, se perderían al guardar.
        $behaviorsByCategory = $this->groupBehaviorsByCategory([
            ...$this->behaviors->findByCentreActive($centre),
            ...array_values(array_filter($report->getBehaviors()->toArray(), static fn (IncidentBehavior $b): bool => !$b->isActive())),
        ]);
        $errors              = [];
        // Lo que muestra el formulario: lo guardado al abrirlo y, si no se puede guardar, lo que se envió (no se pierde lo escrito).
        $data     = IncidentReportFormData::fromReport($report);
        $location = $report->getLocation();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_incident_' . $id, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $data = IncidentReportFormData::fromRequest($request);

            $canReassign  = $this->isGranted(IncidentReportVoter::REASSIGN, $report);
            $canPrescribe = $this->isGranted(IncidentReportVoter::PRESCRIBE, $report);
            $registeredBy = $report->getRegisteredBy();
            $student      = $report->getStudent();
            $group        = $report->getGroup();

            if ($canReassign) {
                $registeredBy = $this->teachers->findByAcademicYearAndId($report->getAcademicYear(), $data->registeredByRaw);
                if ($registeredBy === null) {
                    $errors['registered_by'] = $this->t('incident.error.invalid_teacher');
                }

                $studentGroupParts = explode('::', $data->studentGroupRaw, 2);
                $student           = null;
                $group             = null;
                if (count($studentGroupParts) === 2) {
                    [$studentId, $groupId] = $studentGroupParts;
                    $student     = $this->students->findById($studentId);
                    $groupResult = $this->groups->find($groupId);
                    $group       = $groupResult instanceof \App\Entity\Group ? $groupResult : null;
                }
                if ($student === null || $group === null
                    || $group->getAcademicYear() !== $report->getAcademicYear()
                ) {
                    $errors['student_group'] = $this->t('incident.error.invalid_student');
                    $student  = null;
                    $group    = null;
                }
            }

            $result   = $this->formHandler->validate($data, $centre, forCreation: false, current: $report);
            $errors  += $result->errors;
            $location = $result->location ?? $location;

            if (empty($errors)) {
                $wasPrescribed    = $report->isPrescribed();
                $before           = $this->changeTracker->snapshot($report, self::LOGGED_REPORT_FIELDS);
                $locationIdBefore = $report->getLocation()?->getId()->toRfc4122();
                $referralBefore   = $report->getReferralPost()?->getId()->toRfc4122();

                if ($result->occurredAt !== null) {
                    $report->setOccurredAt($result->occurredAt);
                }
                $report->setLocation($result->location);
                if ($canReassign && $registeredBy !== null && $student !== null) {
                    $report->setRegisteredBy($registeredBy)
                           ->setStudent($student)
                           ->setGroup($group);
                }
                $report->setDescription($data->description)
                       ->setExpelledFromClass($data->expelled)
                       ->setReferralPost($result->referralPost)
                       ->setAssignedTasks($data->expelled ? $data->assignedTasks : null)
                       ->setTasksCompleted($data->tasksCompleted());

                // Replace behaviors
                foreach ($report->getBehaviors()->toArray() as $b) {
                    $report->removeBehavior($b);
                }
                foreach ($result->behaviors as $b) {
                    $report->addBehavior($b);
                }

                if ($canPrescribe) {
                    $prescribedAt = $data->prescribedAtRaw === ''
                        ? null
                        : (\DateTimeImmutable::createFromFormat('Y-m-d', $data->prescribedAtRaw) ?: null);
                    $report->setPrescribedAt($prescribedAt);
                }

                $this->em->flush();

                if (!$wasPrescribed && $report->isPrescribed()) {
                    $this->notifier->reportPrescribed($report, $user);
                    $this->activityLog->log('incident_report.prescribed', [
                        'entityId' => $report->getId()->toRfc4122(),
                    ]);
                } else {
                    $this->notifier->reportModified($report, $user);

                    $changes = $this->changeTracker->diff($before, $report, self::LOGGED_REPORT_FIELDS);

                    $locationIdAfter = $report->getLocation()?->getId()->toRfc4122();
                    if ($locationIdBefore !== $locationIdAfter) {
                        $changes['locationId'] = ['before' => $locationIdBefore, 'after' => $locationIdAfter];
                    }

                    $referralAfter = $report->getReferralPost()?->getId()->toRfc4122();
                    if ($referralBefore !== $referralAfter) {
                        $changes['referralPostId'] = ['before' => $referralBefore, 'after' => $referralAfter];
                    }

                    if ($changes !== []) {
                        $this->activityLog->log('incident_report.updated', [
                            'entityId' => $report->getId()->toRfc4122(),
                            'changes'  => $changes,
                        ]);
                    }
                }

                $this->addFlash('success', $this->t('incident.flash.updated'));

                return $this->redirectToRoute('app_incidents_show', ['id' => $id]);
            }
        }

        return $this->render('incident/edit.html.twig', [
            'centre'              => $centre,
            'report'              => $report,
            'behaviorsByCategory' => $behaviorsByCategory,
            'errors'              => $errors,
            'formData'            => $data->toTemplateArray(),
            'preloadedLocation'   => $this->locationOption($location),
            'referralTargets'     => $this->formHandler->referralTargets($centre, $report->getReferralPost()),
        ]);
    }

    /**
     * La ubicación con la que arranca el desplegable (el mismo formato que la búsqueda de ubicaciones), o null.
     *
     * @return array{value: string, label: string, secondary: string, category: string}|null
     */
    private function locationOption(?LocationOption $location): ?array
    {
        return $location === null ? null : [
            'value'     => $location->getId()->toRfc4122(),
            'label'     => $location->getName(),
            'secondary' => $location->getCategory()->getName(),
            'category'  => $location->getCategory()->getId()->toRfc4122(),
        ];
    }

    #[Route('/{id}/eliminar', name: 'app_incidents_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(IncidentReportVoter::DELETE, $report);
        $this->denyIfViewingPastYear($this->centreFor($report));

        if (!$this->isCsrfTokenValid('delete_incident_' . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $user = $this->getUser();
        \assert($user instanceof Teacher);

        $this->notifier->reportDeleted($report, $user);

        $entityId  = $report->getId()->toRfc4122();
        $studentId = $report->getStudent()->getId()->toRfc4122();
        $number    = $report->getNumber();

        $this->em->remove($report);
        $this->em->flush();

        $this->activityLog->log('incident_report.deleted', [
            'entityId'  => $entityId,
            'studentId' => $studentId,
            'number'    => $number,
        ]);

        $this->addFlash('success', $this->t('incident.flash.deleted'));

        return $this->redirectToRoute('app_incidents_index');
    }

    /**
     * Groups a flat list of behaviors (ordered by category.position, behavior.position)
     * into an array of ['category' => ..., 'behaviors' => [...]] entries.
     *
     * @param list<\App\Entity\IncidentBehavior> $behaviors
     * @return list<array{category: \App\Entity\IncidentBehaviorCategory, behaviors: list<\App\Entity\IncidentBehavior>}>
     */
    private function groupBehaviorsByCategory(array $behaviors): array
    {
        $groups = [];
        foreach ($behaviors as $beh) {
            $catId = $beh->getCategory()->getId()->toRfc4122();
            if (!isset($groups[$catId])) {
                $groups[$catId] = ['category' => $beh->getCategory(), 'behaviors' => []];
            }
            $groups[$catId]['behaviors'][] = $beh;
        }

        return array_values($groups);
    }

    private function centreFor(IncidentReport $report): EducationalCentre
    {
        return $report->getGroup()->getAcademicYear()->getEducationalCentre();
    }

}
