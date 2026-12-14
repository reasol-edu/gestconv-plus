<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\TranslatorTrait;
use App\Entity\EducationalCentre;
use App\Entity\LocationOptionCategory;
use App\Repository\EducationalCentreRepository;
use App\Repository\LocationOptionCategoryRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\ActivityLogService;
use App\Service\PendingImportStore;
use App\Service\SenecaScheduleXmlImporter;
use App\Service\TenantContext;
use App\Service\UploadLimits;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Importación de los datos básicos del XML «Exportación de horarios» de Séneca (tramos horarios, cursos y grupos, y
 * dependencias) con vista previa: se elige qué parte importar y, dentro de cada una, qué elementos. Se importa siempre en
 * el curso académico activo y nunca se borra nada.
 *
 * @phpstan-import-type SenecaFile from SenecaScheduleXmlImporter
 */
#[Route('/centro/{centreId}/importar-seneca')]
class SenecaScheduleImportController extends AbstractController
{
    use TranslatorTrait;

    private const IMPORT_KIND = 'seneca_schedule';

    public function __construct(
        private readonly EducationalCentreRepository $centres,
        private readonly LocationOptionCategoryRepository $categories,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly SenecaScheduleXmlImporter $importer,
        private readonly UploadLimits $uploadLimits,
        private readonly ActivityLogService $activityLog,
        private readonly PendingImportStore $pendingImports,
    ) {}

    /** Paso 1: elegir el fichero. Paso 2 (POST): vista previa y selección. */
    #[Route('', name: 'app_centre_seneca_import', methods: ['GET', 'POST'])]
    public function import(string $centreId, Request $request): Response
    {
        $centre = $this->requireImportableCentre($centreId);

        if (!$request->isMethod('POST')) {
            return $this->render('admin/seneca_import/import.html.twig', ['centre' => $centre]);
        }

        $this->checkCsrf($request, 'import_seneca');

        $file    = $request->files->get('xml');
        $problem = $this->uploadLimits->fileProblem($file);
        if ($problem !== null) {
            $this->addFlash('error', $problem);

            return $this->render('admin/seneca_import/import.html.twig', ['centre' => $centre]);
        }
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', $this->t('seneca_import.error.no_file'));

            return $this->render('admin/seneca_import/import.html.twig', ['centre' => $centre]);
        }

        $content = (string) file_get_contents($file->getPathname());
        $parsed  = $this->importer->parse($content);
        if ($parsed === null) {
            $this->addFlash('error', $this->t('seneca_import.error.invalid'));

            return $this->render('admin/seneca_import/import.html.twig', ['centre' => $centre]);
        }
        if ($this->importer->isEmpty($parsed)) {
            $this->addFlash('error', $this->t('seneca_import.error.empty'));

            return $this->render('admin/seneca_import/import.html.twig', ['centre' => $centre]);
        }

        // El fichero se guarda hasta la confirmación (se conserva si hay que volver a mostrar la vista previa).
        $importId = $this->pendingImports->save($request->getSession(), self::IMPORT_KIND, $content);

        return $this->renderPreview($centre, $importId, $parsed, null);
    }

    /** Paso 3: aplicar lo que se marcó en la vista previa. */
    #[Route('/confirmar', name: 'app_centre_seneca_import_confirm', methods: ['POST'])]
    public function confirm(string $centreId, Request $request): Response
    {
        $centre = $this->requireImportableCentre($centreId);
        $this->checkCsrf($request, 'import_seneca_confirm');

        $importId = $request->request->getString('import_id');
        $content  = $this->pendingImports->read($request->getSession(), self::IMPORT_KIND, $importId);
        $parsed   = $content !== null ? $this->importer->parse($content) : null;
        if ($parsed === null) {
            $this->addFlash('error', $this->t('seneca_import.error.expired'));

            return $this->redirectToRoute('app_centre_seneca_import', ['centreId' => $centreId]);
        }

        $year = $centre->getActiveAcademicYear();
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        // Todo lo que llega del formulario se valida contra el fichero: solo cuentan las posiciones que existen.
        $shiftIndex  = $this->indexes([$request->request->get('shift')], count($parsed['shifts']))[0] ?? null;
        $slotIndexes = $shiftIndex !== null
            ? $this->indexes($this->subList($request->request->all('slots'), $shiftIndex), count($parsed['shifts'][$shiftIndex]['slots']))
            : [];
        $days = array_values(array_intersect(
            SenecaScheduleXmlImporter::DAYS,
            $this->indexes($request->request->all('days'), 7),
        ));

        $courseIndexes = $this->indexes($request->request->all('courses'), count($parsed['courses']));
        $groupIndexes  = [];
        foreach ($request->request->all('groups') as $courseIndex => $list) {
            if (is_array($list) && isset($parsed['courses'][(int) $courseIndex])) {
                $groupIndexes[(int) $courseIndex] = $this->indexes($list, count($parsed['courses'][(int) $courseIndex]['groups']));
            }
        }

        $locationIndexes = $this->indexes($request->request->all('locations'), count($parsed['locations']));
        $category        = $locationIndexes !== [] ? $this->chosenCategory($centre, $request) : null;

        $slotsWanted = $slotIndexes !== [] && $days !== [];
        if (!$slotsWanted && $courseIndexes === [] && array_filter($groupIndexes) === [] && $locationIndexes === []) {
            return $this->renderPreview($centre, $importId, $parsed, $this->t('seneca_import.error.nothing_selected'));
        }

        $result = $this->importer->import(
            $parsed, $centre, $year,
            $slotsWanted ? $shiftIndex : null, $slotIndexes, $days,
            $courseIndexes, $groupIndexes,
            $locationIndexes, $category,
        );

        $this->activityLog->log('seneca_schedule.imported', [
            'entityId'        => $centre->getId()->toRfc4122(),
            'academicYear'    => $year->getName(),
            'slotsCreated'    => $result['slots'],
            'coursesCreated'  => $result['courses'],
            'groupsCreated'   => $result['groups'],
            'locationsCreated' => $result['locations'],
        ]);

        $this->pendingImports->discard($request->getSession(), self::IMPORT_KIND, $importId);

        $this->addFlash('success', $this->translator->trans('seneca_import.flash.summary', [
            '%slots%'     => $result['slots'],
            '%courses%'   => $result['courses'],
            '%groups%'    => $result['groups'],
            '%locations%' => $result['locations'],
        ], 'admin'));

        return $this->redirectToRoute('app_centre_index', ['centreId' => $centreId]);
    }

    /**
     * La categoría elegida para las ubicaciones: una del centro, o el nombre de una nueva (con uno por defecto).
     */
    private function chosenCategory(EducationalCentre $centre, Request $request): LocationOptionCategory|string
    {
        $chosen = $request->request->getString('location_category');
        foreach ($this->categories->findBy(['educationalCentre' => $centre]) as $category) {
            if ($category->getId()->toRfc4122() === $chosen) {
                return $category;
            }
        }

        $name = trim($request->request->getString('new_category_name'));

        return $name !== '' ? mb_substr($name, 0, 200) : $this->t('seneca_import.locations.default_category');
    }

    /**
     * @param SenecaFile $parsed
     */
    private function renderPreview(EducationalCentre $centre, string $importId, array $parsed, ?string $error): Response
    {
        $year = $centre->getActiveAcademicYear();
        if ($year === null) {
            throw $this->createNotFoundException();
        }
        if ($error !== null) {
            $this->addFlash('error', $error);
        }

        return $this->render('admin/seneca_import/preview.html.twig', [
            'centre'     => $centre,
            'year'       => $year,
            'importId'   => $importId,
            'file'       => $parsed,
            'preview'    => $this->importer->preview($parsed, $centre, $year),
            'categories' => $this->categories->findBy(['educationalCentre' => $centre], ['position' => 'ASC']),
        ]);
    }

    /**
     * La lista de la jornada elegida dentro de `slots[<jornada>][]`.
     *
     * @param array<mixed> $slots
     * @return array<mixed>
     */
    private function subList(array $slots, int $shiftIndex): array
    {
        $list = $slots[$shiftIndex] ?? [];

        return is_array($list) ? $list : [];
    }

    /**
     * Posiciones válidas (0 ≤ i < $count) de una lista que llega del formulario.
     *
     * @param array<mixed> $raw
     * @return list<int>
     */
    private function indexes(array $raw, int $count): array
    {
        $indexes = [];
        foreach ($raw as $value) {
            if ((is_string($value) || is_int($value)) && ctype_digit((string) $value) && (int) $value < $count) {
                $indexes[(int) $value] = (int) $value;
            }
        }

        return array_values($indexes);
    }

    private function checkCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /** Importar escribe en el curso activo: no se permite mientras se está viendo otro curso. */
    private function requireImportableCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findByIdWithActiveYear($centreId);
        if ($centre === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);
        if ($this->tenantContext->isViewingNonActiveYear($centre)) {
            throw $this->createAccessDeniedException('Write operations are not allowed while viewing a non-active academic year.');
        }
        if ($centre->getActiveAcademicYear() === null) {
            throw $this->createNotFoundException();
        }

        return $centre;
    }
}
