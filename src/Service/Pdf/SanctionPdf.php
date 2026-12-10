<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\EducationalCentre;
use App\Entity\Sanction;
use App\Repository\CommunicationRepository;
use App\Repository\IncidentReportObservationRepository;
use App\Repository\SanctionObservationRepository;
use App\Repository\SanctionRepository;
use App\Service\AppSettingsInterface;
use App\Service\PdfHeaderBuilder;
use App\Service\PdfRenderer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El PDF de una sanción, el mismo para la descarga desde la ficha y para el adjunto de los correos: encabezado y texto final del
 * centro, los partes que la motivan con sus observaciones y comunicaciones, y la marca «BORRADOR» mientras no se ha notificado
 * (si el centro la tiene activada).
 */
final class SanctionPdf
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly PdfHeaderBuilder $headers,
        private readonly SanctionRepository $sanctions,
        private readonly SanctionObservationRepository $sanctionObservations,
        private readonly IncidentReportObservationRepository $reportObservations,
        private readonly CommunicationRepository $communications,
        private readonly AppSettingsInterface $settings,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * @param string|null $tasksUrl      Enlace para que la familia entregue las tareas: solo en la descarga desde la ficha
     *                                   (el adjunto de los correos no lo lleva).
     * @param string|null $tasksShortUrl Dirección corta de entrada con código, que acompaña al enlace.
     */
    public function render(Sanction $sanction, EducationalCentre $centre, ?string $tasksUrl = null, ?string $tasksShortUrl = null): Response
    {
        $this->sanctions->preloadReportDetails($sanction);
        $reports = $sanction->getReports()->toArray();
        $student = $sanction->getStudent()->getName();

        $placeholders = [
            'title'         => $this->translator->trans('pdf.sanction.title', [], 'admin'),
            'student_name'  => $student->full(),
            'group_name'    => $sanction->getGroup()->getName(),
            'centre_name'   => $centre->getName(),
            'academic_year' => $sanction->getAcademicYear()->getName(),
        ];

        $context = [
            'centre'                 => $centre,
            'sanction'               => $sanction,
            'history'                => $this->communications->findBySanction($sanction),
            'observations'           => $this->sanctionObservations->findBySanction($sanction),
            'observationsByReport'   => $this->reportObservations->findByIncidentReports($reports),
            'communicationsByReport' => $this->communications->findByIncidentReports($reports),
            'footerHtml'             => $this->headers->closing($centre, $placeholders),
        ];
        if ($tasksUrl !== null) {
            $context['tasksUrl']      = $tasksUrl;
            $context['tasksShortUrl'] = $tasksShortUrl;
        }

        return $this->renderer->render(
            'pdf/sanction.html.twig',
            $context,
            $this->translator->trans('sanction.show_title', [], 'admin') . ' — ' . $student->sortable(),
            $this->filename($sanction),
            header: $this->headers->build($centre, $placeholders),
            draftWatermark: !$sanction->isNotified() && $this->settings->getForCentre('reports.draft_watermark_enabled', $centre) === true,
            centre: $centre,
            reportType: 'sanction',
        );
    }

    public function filename(Sanction $sanction): string
    {
        return sprintf('sancion-%s.pdf', substr($sanction->getId()->toRfc4122(), 0, 8));
    }
}
