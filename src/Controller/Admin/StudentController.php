<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\TranslatorTrait;
use App\Controller\PastYearGuardTrait;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\Student;
use App\Repository\EducationalCentreRepository;
use App\Repository\GroupRepository;
use App\Repository\StudentRepository;
use App\Service\ActivityLogService;
use App\Service\CsvReader;
use App\Service\EntityChangeTracker;
use App\Service\PendingImportStore;
use App\Service\StudentImporter;
use App\Service\TenantContext;
use App\Service\UploadLimits;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Security\Voter\EducationalCentreVoter;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/centro/{centreId}/estudiantes')]
class StudentController extends AbstractController
{
    use PastYearGuardTrait;
    use TranslatorTrait;

    /** @var list<string> */
    private const LOGGED_FIELDS = [
        'studentId', 'details',
        'tutorName1', 'tutorEmail1', 'tutorName2', 'tutorEmail2',
        'contactPhone1', 'contactPhone1Notes',
        'contactPhone2', 'contactPhone2Notes',
        'contactPhone3', 'contactPhone3Notes',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EducationalCentreRepository $centres,
        private readonly StudentRepository $students,
        private readonly GroupRepository $groups,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly CsvReader $csvReader,
        private readonly ActivityLogService $activityLog,
        private readonly EntityChangeTracker $changeTracker,
        private readonly UploadLimits $uploadLimits,
        private readonly PendingImportStore $pendingImports,
        private readonly StudentImporter $importer,
    ) {}

    private const IMPORT_KIND = 'students';

    #[Route('', name: 'app_centre_students_index')]
    public function index(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->render('admin/student/index.html.twig', ['centre' => $centre]);
    }

    #[Route('/nuevo', name: 'app_centre_students_new')]
    public function new(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);
        $errors = [];
        $values = $this->emptyValues();
        $selectedGroupIds = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('new_student', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $values = $this->valuesFromRequest($request);
            $selectedGroupIds = $request->request->all('groups');

            if ($values['firstName'] === '') {
                $errors['firstName'] = $this->t('student.error.first_name_required');
            }
            if ($values['lastName'] === '') {
                $errors['lastName'] = $this->t('student.error.last_name_required');
            }
            if ($values['studentId'] === '') {
                $errors['studentId'] = $this->t('student.error.student_id_required');
            } elseif ($this->students->findByStudentId($values['studentId']) !== null) {
                $errors['studentId'] = $this->t('student.error.student_id_duplicate');
            }

            if (empty($errors)) {
                $student = new Student(new PersonName($values['firstName'], $values['lastName']));
                $student->setStudentId($values['studentId']);
                $this->applyValues($student, $values);

                $centreGroupsById = $this->indexGroupsById($centre);
                foreach ($selectedGroupIds as $groupId) {
                    if (!is_string($groupId)) {
                        continue;
                    }
                    if (isset($centreGroupsById[$groupId])) {
                        $student->addGroup($centreGroupsById[$groupId]);
                    }
                }

                $this->em->persist($student);
                $this->em->flush();

                $this->activityLog->log('student.created', [
                    'entityId'  => $student->getId()->toRfc4122(),
                    'studentId' => $student->getStudentId(),
                    'firstName' => $student->getName()->getFirstName(),
                    'lastName'  => $student->getName()->getLastName(),
                ]);

                $this->addFlash('success', $this->t('student.flash.created'));

                return $this->redirectToRoute('app_centre_students_index', ['centreId' => $centre->getId()]);
            }
        }

        return $this->render('admin/student/new.html.twig', [
            'centre'           => $centre,
            'errors'           => $errors,
            'values'           => $values,
            'availableGroups'  => $this->groups->findByActiveYearOfCentreOrderedByName($centre),
            'selectedGroupIds' => $selectedGroupIds,
        ]);
    }

    #[Route('/{id}/editar', name: 'app_centre_students_edit')]
    public function edit(string $centreId, string $id, Request $request): Response
    {
        $centre  = $this->requireCentre($centreId);
        $this->denyIfViewingPastYear($centre);
        $student = $this->requireStudent($id, $centre);

        $centreGroupsById = $this->indexGroupsById($centre);

        $errors = [];
        $values = [
            'firstName'          => $student->getName()->getFirstName(),
            'lastName'           => $student->getName()->getLastName(),
            'studentId'          => $student->getStudentId(),
            'details'            => $student->getDetails() ?? '',
            'tutorName1'         => $student->getTutorName1() ?? '',
            'tutorEmail1'        => $student->getTutorEmail1() ?? '',
            'tutorName2'         => $student->getTutorName2() ?? '',
            'tutorEmail2'        => $student->getTutorEmail2() ?? '',
            'contactPhone1'      => $student->getContactPhone1() ?? '',
            'contactPhone1Notes' => $student->getContactPhone1Notes() ?? '',
            'contactPhone2'      => $student->getContactPhone2() ?? '',
            'contactPhone2Notes' => $student->getContactPhone2Notes() ?? '',
            'contactPhone3'      => $student->getContactPhone3() ?? '',
            'contactPhone3Notes' => $student->getContactPhone3Notes() ?? '',
        ];

        // Los grupos del alumno se cargan en una sola consulta: contains() sobre la colección
        // EXTRA_LAZY lanzaría una consulta por cada grupo del centro.
        $studentGroupIds = [];
        foreach ($student->getGroups() as $studentGroup) {
            $studentGroupIds[$studentGroup->getId()->toRfc4122()] = true;
        }
        $selectedGroupIds = [];
        foreach ($centreGroupsById as $gId => $group) {
            if (isset($studentGroupIds[$group->getId()->toRfc4122()])) {
                $selectedGroupIds[] = $gId;
            }
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_student_' . $student->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $values = $this->valuesFromRequest($request);
            $selectedGroupIds = $request->request->all('groups');

            if ($values['firstName'] === '') {
                $errors['firstName'] = $this->t('student.error.first_name_required');
            }
            if ($values['lastName'] === '') {
                $errors['lastName'] = $this->t('student.error.last_name_required');
            }
            if ($values['studentId'] === '') {
                $errors['studentId'] = $this->t('student.error.student_id_required');
            } else {
                $existing = $this->students->findByStudentId($values['studentId']);
                if ($existing !== null && !$existing->getId()->equals($student->getId())) {
                    $errors['studentId'] = $this->t('student.error.student_id_duplicate');
                }
            }

            if (empty($errors)) {
                $before     = $this->changeTracker->snapshot($student, self::LOGGED_FIELDS);
                $nameBefore = ['firstName' => $student->getName()->getFirstName(), 'lastName' => $student->getName()->getLastName()];

                $student->setName(new PersonName($values['firstName'], $values['lastName']))
                        ->setStudentId($values['studentId']);
                $this->applyValues($student, $values);

                foreach ($student->getGroups()->toArray() as $group) {
                    if (isset($centreGroupsById[$group->getId()->toRfc4122()])) {
                        $student->removeGroup($group);
                    }
                }
                foreach ($selectedGroupIds as $groupId) {
                    if (!is_string($groupId)) {
                        continue;
                    }
                    if (isset($centreGroupsById[$groupId])) {
                        $student->addGroup($centreGroupsById[$groupId]);
                    }
                }

                $this->em->flush();

                $changes = $this->changeTracker->diff($before, $student, self::LOGGED_FIELDS);

                $nameAfter = ['firstName' => $student->getName()->getFirstName(), 'lastName' => $student->getName()->getLastName()];
                if ($nameBefore !== $nameAfter) {
                    $changes['name'] = ['before' => $nameBefore, 'after' => $nameAfter];
                }

                if ($changes !== []) {
                    $this->activityLog->log('student.updated', [
                        'entityId' => $student->getId()->toRfc4122(),
                        'changes'  => $changes,
                    ]);
                }

                $this->addFlash('success', $this->t('student.flash.saved'));

                return $this->redirectToRoute('app_centre_students_index', ['centreId' => $centre->getId()]);
            }
        }

        return $this->render('admin/student/edit.html.twig', [
            'centre'           => $centre,
            'student'          => $student,
            'errors'           => $errors,
            'values'           => $values,
            'availableGroups'  => array_values($centreGroupsById),
            'selectedGroupIds' => $selectedGroupIds,
        ]);
    }

    #[Route('/importar', name: 'app_centre_students_import')]
    public function import(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        if (!$request->isMethod('POST')) {
            return $this->render('admin/student/import.html.twig', ['centre' => $centre]);
        }

        // ── Paso 2: confirmación de la vista previa ──────────────────────────
        if ($request->request->getString('import_confirmed') === '1') {
            if (!$this->isCsrfTokenValid('import_students_confirm', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $content = $this->pendingImports->take($request->getSession(), self::IMPORT_KIND, $request->request->getString('import_id'));
            if ($content === null) {
                $this->addFlash('error', $this->t('students.import.error.expired'));
                return $this->redirectToRoute('app_centre_students_import', ['centreId' => $centre->getId()]);
            }

            // Los grupos nuevos elegidos en la vista previa: los que no tenían duda y, de los ambiguos, el curso que se ha elegido.
            $conflictChoices = [];
            $conflictCourses = $request->request->all('conflict_group_courses');
            foreach ($request->request->all('conflict_group_names') as $i => $groupName) {
                $courseName = $conflictCourses[$i] ?? null;
                if (is_string($groupName) && is_string($courseName)) {
                    $conflictChoices[] = ['group' => $groupName, 'course' => $courseName];
                }
            }
            $created = $this->importer->createGroups($centre, $this->stringList($request->request->all('new_groups')), $conflictChoices);

            $rows   = $this->csvReader->parse($content)['rows'];
            $result = $this->importer->import($centre, $rows, [...$this->stringList($request->request->all('groups')), ...$created]);
            $this->em->flush();

            $this->activityLog->log('student.imported', [
                'created' => $result['created'],
                'updated' => $result['updated'],
                'skipped' => $result['skipped'],
            ]);

            $this->buildImportFlash($result);

            return $this->redirectToRoute('app_centre_students_index', ['centreId' => $centre->getId()]);
        }

        // ── Paso 1: subida del fichero → vista previa ────────────────────────
        if (!$this->isCsrfTokenValid('import_students', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $file    = $request->files->get('csv');
        $problem = $this->uploadLimits->fileProblem($file);
        if ($problem !== null) {
            $this->addFlash('error', $problem);

            return $this->render('admin/student/import.html.twig', ['centre' => $centre]);
        }

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', $this->t('students.import.error.no_file'));
            return $this->render('admin/student/import.html.twig', ['centre' => $centre]);
        }

        $content = (string) file_get_contents($file->getPathname());
        $parsed  = $this->csvReader->parse($content);

        if ($parsed['headers'] === []) {
            $this->addFlash('error', $this->t('students.import.error.empty_file'));
            return $this->render('admin/student/import.html.twig', ['centre' => $centre]);
        }

        $missing = $this->csvReader->findMissingColumn($parsed['headers'], StudentImporter::REQUIRED_COLUMNS);
        if ($missing !== null) {
            $this->addFlash('error', $this->t('students.import.error.missing_column') . ' «' . $missing . '»');
            return $this->render('admin/student/import.html.twig', ['centre' => $centre]);
        }

        $result = $this->importer->preview($centre, $parsed['rows']);

        $importId = $this->pendingImports->save($request->getSession(), self::IMPORT_KIND, $content);

        return $this->render('admin/student/import_preview.html.twig', [
            'centre'              => $centre,
            'importId'            => $importId,
            'created'             => $result['created'],
            'updated'             => $result['updated'],
            'skipped'             => $result['skipped'],
            'newCourses'          => $result['newCourses'],
            'existingGroupStats'  => $result['existingGroupStats'],
            'conflictGroups'      => $result['conflictGroups'],
        ]);
    }

    /** @param array{created: int, updated: int, skipped: int} $result */
    private function buildImportFlash(array $result): void
    {
        $this->addFlash('success', $this->translator->trans('students.import.flash.summary', [
            '%created%' => $result['created'],
            '%updated%' => $result['updated'],
            '%skipped%' => $result['skipped'],
        ], 'admin'));
    }

    /**
     * Los textos no vacíos de una lista que llega del formulario.
     *
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    private function stringList(array $values): array
    {
        return array_values(array_filter($values, static fn (mixed $v): bool => is_string($v) && $v !== ''));
    }

    #[Route('/{id}/eliminar', name: 'app_centre_students_delete', methods: ['POST'])]
    public function delete(string $centreId, string $id, Request $request): Response
    {
        $centre  = $this->requireCentre($centreId);
        $this->denyIfViewingPastYear($centre);
        $student = $this->requireStudent($id, $centre);

        if (!$this->isCsrfTokenValid('delete_student_' . $student->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $entityId  = $student->getId()->toRfc4122();
        $studentId = $student->getStudentId();

        try {
            $this->em->remove($student);
            $this->em->flush();
        } catch (ForeignKeyConstraintViolationException) {
            // Tiene partes, sanciones, notas o salidas: su historial no se borra con él.
            $this->addFlash('error', $this->t('student.flash.delete_error'));

            return $this->redirectToRoute('app_centre_students_edit', ['centreId' => $centreId, 'id' => $id]);
        }

        $this->activityLog->log('student.deleted', [
            'entityId'  => $entityId,
            'studentId' => $studentId,
        ]);

        $this->addFlash('success', $this->t('student.flash.deleted'));

        return $this->redirectToRoute('app_centre_students_index', ['centreId' => $centre->getId()]);
    }

    private function requireCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findById($centreId);
        if ($centre === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);

        return $centre;
    }

    private function requireCentreWithActiveYear(string $centreId): EducationalCentre
    {
        $centre = $this->requireCentre($centreId);
        if ($centre->getActiveAcademicYear() === null) {
            throw $this->createNotFoundException('No active academic year');
        }

        return $centre;
    }

    private function requireStudent(string $id, EducationalCentre $centre): Student
    {
        $student = $this->students->findById($id);
        if ($student === null || !$this->students->belongsToCentre($student, $centre)) {
            throw $this->createNotFoundException();
        }

        return $student;
    }

    /** @return array<string, Group> keyed by UUID string */
    private function indexGroupsById(EducationalCentre $centre): array
    {
        $result = [];
        foreach ($this->groups->findByActiveYearOfCentreOrderedByName($centre) as $group) {
            $result[$group->getId()->toRfc4122()] = $group;
        }

        return $result;
    }

    /** @return array<string, string> */
    private function emptyValues(): array
    {
        return [
            'firstName' => '', 'lastName' => '', 'studentId' => '', 'details' => '',
            'tutorName1' => '', 'tutorEmail1' => '',
            'tutorName2' => '', 'tutorEmail2' => '',
            'contactPhone1' => '', 'contactPhone1Notes' => '',
            'contactPhone2' => '', 'contactPhone2Notes' => '',
            'contactPhone3' => '', 'contactPhone3Notes' => '',
        ];
    }

    /** @return array<string, string> */
    private function valuesFromRequest(Request $request): array
    {
        $s = static fn(string $k) => trim($request->request->getString($k));
        return [
            'firstName'          => $s('firstName'),
            'lastName'           => $s('lastName'),
            'studentId'          => $s('studentId'),
            'details'            => $s('details'),
            'tutorName1'         => $s('tutorName1'),
            'tutorEmail1'        => $s('tutorEmail1'),
            'tutorName2'         => $s('tutorName2'),
            'tutorEmail2'        => $s('tutorEmail2'),
            'contactPhone1'      => $s('contactPhone1'),
            'contactPhone1Notes' => $s('contactPhone1Notes'),
            'contactPhone2'      => $s('contactPhone2'),
            'contactPhone2Notes' => $s('contactPhone2Notes'),
            'contactPhone3'      => $s('contactPhone3'),
            'contactPhone3Notes' => $s('contactPhone3Notes'),
        ];
    }

    /** @param array<string, string> $values */
    private function applyValues(Student $student, array $values): void
    {
        $n = static fn(string $v): ?string => $v !== '' ? $v : null;
        $student->setDetails($n($values['details']))
                ->setTutorName1($n($values['tutorName1']))
                ->setTutorEmail1($n($values['tutorEmail1']))
                ->setTutorName2($n($values['tutorName2']))
                ->setTutorEmail2($n($values['tutorEmail2']))
                ->setContactPhone1($n($values['contactPhone1']))
                ->setContactPhone1Notes($n($values['contactPhone1Notes']))
                ->setContactPhone2($n($values['contactPhone2']))
                ->setContactPhone2Notes($n($values['contactPhone2Notes']))
                ->setContactPhone3($n($values['contactPhone3']))
                ->setContactPhone3Notes($n($values['contactPhone3Notes']));
    }
}
