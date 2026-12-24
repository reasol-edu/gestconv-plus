<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\TranslatorTrait;
use App\Entity\EducationalCentre;
use App\Repository\EducationalCentreRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\GuardDutyReport;
use App\Service\GuardDutyReportBuilder;
use App\Service\GuardDutyRow;
use App\Service\PdfHeaderBuilder;
use App\Service\PdfRenderer;
use App\Service\TenantContext;
use App\Service\TimeSlotExporter;
use App\Service\TimeSlotImporter;
use App\Service\UploadLimits;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/centro/{centreId}/tramos-horarios')]
class TimeSlotController extends AbstractController
{
    use TranslatorTrait;

    /** Allowed values for the guard-duty PDF's teacher name text size, as a percentage. */
    public const TEXT_SIZES = [80, 90, 100, 110, 120];

    public function __construct(
        private readonly EducationalCentreRepository $centres,
        private readonly TenantContext $tenantContext,
        private readonly TimeSlotExporter $exporter,
        private readonly TimeSlotImporter $importer,
        private readonly GuardDutyReportBuilder $guardDutyReport,
        private readonly PdfRenderer $pdfRenderer,
        private readonly PdfHeaderBuilder $pdfHeaderBuilder,
        private readonly TranslatorInterface $translator,
        private readonly UploadLimits $uploadLimits,
    ) {}

    #[Route('', name: 'app_centre_time_slots_index')]
    public function index(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->render('admin/time_slot/index.html.twig', ['centre' => $centre]);
    }

    #[Route('/export', name: 'app_centre_time_slots_export', methods: ['GET'])]
    public function export(string $centreId): JsonResponse
    {
        $centre = $this->requireCentre($centreId);
        $year   = $this->tenantContext->getViewYear($centre);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        $data     = $this->exporter->export($year);
        $filename = 'tramos-horarios-' . $centre->getCode() . '.json';
        $json     = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new JsonResponse($json, Response::HTTP_OK, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ], true);
    }

    #[Route('/pdf/opciones', name: 'app_centre_time_slots_pdf_options', methods: ['GET'])]
    public function pdfOptions(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);
        $year   = $this->tenantContext->getViewYear($centre);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        $report = $this->guardDutyReport->build($year);

        return $this->render('admin/time_slot/pdf_options.html.twig', [
            'centre'    => $centre,
            'report'    => $report,
            'textSizes' => self::TEXT_SIZES,
        ]);
    }

    #[Route('/pdf', name: 'app_centre_time_slots_pdf', methods: ['GET'])]
    public function pdf(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);
        $year   = $this->tenantContext->getViewYear($centre);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        $report = $this->guardDutyReport->build($year);
        if ($request->query->has('time_slots')) {
            $selectedKeys = array_values(array_filter($request->query->all('time_slots'), 'is_string'));
            $report       = new GuardDutyReport(array_values(array_filter(
                $report->rows,
                static fn (GuardDutyRow $row): bool => in_array($row->key, $selectedKeys, true),
            )));
        }

        $textSize = $request->query->getInt('text_size', 100);
        if (!in_array($textSize, self::TEXT_SIZES, true)) {
            $textSize = 100;
        }

        $title = $this->t('pdf.guard_duty.title');

        $header = $this->pdfHeaderBuilder->build($centre, [
            'title'         => $title,
            'centre_name'   => $centre->getName(),
            'academic_year' => $year->getName(),
        ]);

        return $this->pdfRenderer->render(
            'pdf/guard_duty.html.twig',
            [
                'centre'          => $centre,
                'year'            => $year,
                'report'          => $report,
                'textSizePercent' => $textSize,
            ],
            $title,
            sprintf('profesorado-de-guardia-%s.pdf', $centre->getCode()),
            header: $header,
            orientation: 'L',
            centre: $centre,
            reportType: 'guard_duty',
        );
    }

    #[Route('/importar', name: 'app_centre_time_slots_import')]
    public function import(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);
        $year   = $this->tenantContext->getViewYear($centre);
        if ($year === null) {
            throw $this->createNotFoundException();
        }

        if (!$request->isMethod('POST')) {
            return $this->render('admin/time_slot/import.html.twig', ['centre' => $centre]);
        }

        if (!$this->isCsrfTokenValid('import_time_slots', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $file    = $request->files->get('json');
        $problem = $this->uploadLimits->fileProblem($file);
        if ($problem !== null) {
            $this->addFlash('error', $problem);

            return $this->render('admin/time_slot/import.html.twig', ['centre' => $centre]);
        }

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', $this->t('time_slot.import.error.no_file'));

            return $this->render('admin/time_slot/import.html.twig', ['centre' => $centre]);
        }

        $content = (string) file_get_contents($file->getPathname());
        $decoded = json_decode($content, true);

        if (!is_array($decoded)) {
            $this->addFlash('error', $this->t('time_slot.import.error.invalid_json'));

            return $this->render('admin/time_slot/import.html.twig', ['centre' => $centre]);
        }

        /** @var array<string, mixed> $decoded */
        $stats = $this->importer->import($decoded, $year, $request->request->has('replace_existing'));

        $this->addFlash('success', $this->translator->trans('time_slot.import.flash.summary', [
            '%count%' => $stats['time_slots'],
        ], 'admin'));
        if ($stats['kept'] > 0) {
            $this->addFlash('error', $this->translator->trans('time_slot.import.flash.kept', ['%count%' => $stats['kept']], 'admin'));
        }

        return $this->redirectToRoute('app_centre_time_slots_index', ['centreId' => $centreId]);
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
