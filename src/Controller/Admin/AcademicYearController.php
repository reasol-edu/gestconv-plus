<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\TranslatorTrait;
use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Repository\AcademicYearRepository;
use App\Repository\EducationalCentreRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\ActivityLogService;
use App\Service\StudentAnonymizer;
use App\Service\TeacherReplacement;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/centro/{centreId}/cursos')]
class AcademicYearController extends AbstractController
{
    use TranslatorTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EducationalCentreRepository $centres,
        private readonly AcademicYearRepository $years,
        private readonly TranslatorInterface $translator,
        private readonly ActivityLogService $activityLog,
        private readonly StudentAnonymizer $anonymizer,
        private readonly TeacherReplacement $replacement,
        private readonly TeacherSubstitutionRepository $substitutions,
    ) {}

    #[Route('', name: 'app_centre_years_index')]
    public function index(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);

        $years  = $this->years->findByCentreOrderedByName($centre);
        $active = $centre->getActiveAcademicYear();

        return $this->render('admin/academic_year/index.html.twig', [
            'centre'       => $centre,
            'years'        => $years,
            // Las que terminarán al activar otro curso: se avisa antes.
            'openSubstitutions' => $active !== null ? count($this->substitutions->findOpenByAcademicYear($active)) : 0,
            // Los cursos cuyo alumnado se puede anonimizar (ya terminados y que no son el activo).
            'anonymizable' => array_values(array_map(
                static fn (AcademicYear $y): string => $y->getId()->toRfc4122(),
                array_filter($years, $this->anonymizer->isAnonymizable(...)),
            )),
        ]);
    }

    #[Route('/nuevo', name: 'app_centre_years_add', methods: ['POST'])]
    public function add(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        if (!$this->isCsrfTokenValid('add_year_' . $centreId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $name = trim($request->request->getString('name'));
        $from = $this->parseDay($request->request->getString('start_date'));
        $to   = $this->parseDay($request->request->getString('end_date'));

        if ($name === '') {
            $this->addFlash('error', $this->t('year.flash.name_required'));
        } elseif (($from === null) !== ($to === null) || ($from !== null && $to !== null && $from >= $to)) {
            $this->addFlash('error', $this->t('year.flash.dates_invalid'));
        } else {
            $year = (new AcademicYear())
                ->setName($name)
                ->setEducationalCentre($centre);
            // Sin fechas, las que salen del nombre («2026-2027» → 15/09/2026 a 14/09/2027).
            if ($from !== null && $to !== null) {
                $year->setDates($from, $to);
            }

            $this->em->persist($year);
            $this->em->flush();

            $this->activityLog->log('academic_year.created', [
                'entityId' => $year->getId()->toRfc4122(),
                'centreId' => $centre->getId()->toRfc4122(),
                'name'     => $year->getName(),
            ]);

            $this->addFlash('success', $this->t('year.flash.added'));
        }

        return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
    }

    #[Route('/{yearId}/editar', name: 'app_centre_years_edit')]
    public function edit(string $centreId, string $yearId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        $year = $this->years->findByCentreAndId($centre, $yearId);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_year_' . $yearId, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $name = trim($request->request->getString('name'));
            $from = $this->parseDay($request->request->getString('start_date'));
            $to   = $this->parseDay($request->request->getString('end_date'));

            if ($name === '') {
                $errors['name'] = $this->t('year.error.name_required');
            }
            if ($from === null || $to === null) {
                $errors['dates'] = $this->t('year.error.dates_required');
            } elseif ($from >= $to) {
                $errors['dates'] = $this->t('year.error.dates_order');
            } elseif ($errors === []) {
                $year->setName($name)->setDates($from, $to);
                $this->em->flush();

                $this->addFlash('success', $this->t('year.flash.saved'));

                return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
            }
        }

        return $this->render('admin/academic_year/edit.html.twig', [
            'centre' => $centre,
            'year'   => $year,
            'errors' => $errors,
        ]);
    }

    #[Route('/{yearId}/eliminar', name: 'app_centre_years_delete', methods: ['POST'])]
    public function delete(string $centreId, string $yearId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        if (!$this->isCsrfTokenValid('delete_year_' . $yearId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $year = $this->years->findByCentreAndId($centre, $yearId);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        if ($centre->getActiveAcademicYear() === $year) {
            $this->addFlash('error', $this->t('year.flash.delete_active_error'));
        } else {
            try {
                $this->em->remove($year);
                $this->em->flush();
                $this->addFlash('success', $this->t('year.flash.deleted'));
            } catch (ForeignKeyConstraintViolationException) {
                // Tiene grupos, tramos, partes…: solo se elimina un curso vacío.
                $this->addFlash('error', $this->t('year.flash.delete_error'));
            }
        }

        return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
    }

    /**
     * Anonimización del alumnado de un curso ya cerrado (RGPD): primero se explica qué se hará y a cuántos estudiantes afecta; para
     * ejecutarla hay que escribir el nombre del curso y confirmar que hay copia de seguridad. No se puede deshacer.
     */
    #[Route('/{yearId}/anonimizar', name: 'app_centre_years_anonymize', methods: ['GET', 'POST'])]
    public function anonymize(string $centreId, string $yearId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        $year = $this->years->findByCentreAndId($centre, $yearId);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        if (!$this->anonymizer->isAnonymizable($year)) {
            $this->addFlash('error', $this->t('year.anonymize.flash.not_allowed'));

            return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('anonymize_year_' . $yearId, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            if (trim($request->request->getString('confirm_name')) !== $year->getName()) {
                $error = $this->t('year.anonymize.error.name');
            } elseif (!$request->request->getBoolean('confirm_backup')) {
                $error = $this->t('year.anonymize.error.backup');
            } else {
                $count = $this->anonymizer->anonymize($year);

                $this->activityLog->log('academic_year.anonymized', [
                    'entityId' => $year->getId()->toRfc4122(),
                    'centreId' => $centre->getId()->toRfc4122(),
                    'name'     => $year->getName(),
                    'students' => $count,
                ]);
                $this->addFlash('success', $this->translator->trans('year.anonymize.flash.done', ['%count%' => $count], 'admin'));

                return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
            }
        }

        return $this->render('admin/academic_year/anonymize.html.twig', [
            'centre' => $centre,
            'year'   => $year,
            'count'  => $this->anonymizer->count($year),
            'error'  => $error,
        ]);
    }

    #[Route('/{yearId}/activar', name: 'app_centre_years_activate', methods: ['POST'])]
    public function activate(string $centreId, string $yearId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        if (!$this->isCsrfTokenValid('activate_year_' . $yearId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $year = $this->years->findByCentreAndId($centre, $yearId);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        // Una sustitución es de un solo curso: las que sigan abiertas en el que deja de ser el activo terminan con él.
        $ended = $this->em->wrapInTransaction(function () use ($centre, $year): ?int {
            $previous = $centre->getActiveAcademicYear();
            $user     = $this->getUser();
            $ended    = 0;
            if ($previous !== null && $previous !== $year) {
                $this->em->lock($previous, LockMode::PESSIMISTIC_WRITE);
                // Otra persona ha podido activar otro mientras se esperaba: las sustituciones que hay que terminar serían las de ese.
                if (!$this->centres->isActiveYear($centre, $previous)) {
                    return null;
                }
                $ended = $this->replacement->endAll($previous, $user instanceof Teacher ? $user : null);
                $this->em->flush();
            }
            $centre->setActiveAcademicYear($year);

            return $ended;
        });

        if ($ended === null) {
            $this->addFlash('error', $this->t('year.flash.active_changed'));

            return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
        }

        $this->addFlash('success', $this->t('year.flash.activated'));
        if ($ended > 0) {
            $this->addFlash('success', $this->translator->trans('year.flash.substitutions_ended', ['%count%' => $ended], 'admin'));
        }

        return $this->redirectToRoute('app_centre_years_index', ['centreId' => $centreId]);
    }

    /** Un día enviado por un `<input type="date">` (Y-m-d); null si está vacío o no es una fecha real. */
    private function parseDay(string $raw): ?\DateTimeImmutable
    {
        $raw = trim($raw);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return $day !== false && $day->format('Y-m-d') === $raw ? $day : null;
    }

    private function requireCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findByIdWithActiveYear($centreId);
        if ($centre === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);

        return $centre;
    }
}
