<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\EducationalCentre;
use App\Entity\IncidentReport;
use App\Repository\CommunicationRepository;
use App\Repository\IncidentReportObservationRepository;
use App\Service\AppSettingsInterface;
use App\Service\PdfHeaderBuilder;
use App\Service\PdfRenderer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El PDF de un parte, el mismo para la descarga desde la ficha y para el adjunto de los correos: encabezado y texto final del
 * centro, observaciones e historial de comunicaciones, y la marca «BORRADOR» mientras no se ha notificado a la familia (si el
 * centro la tiene activada).
 */
final class IncidentReportPdf
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly PdfHeaderBuilder $headers,
        private readonly IncidentReportObservationRepository $observations,
        private readonly CommunicationRepository $communications,
        private readonly AppSettingsInterface $settings,
        private readonly TranslatorInterface $translator,
    ) {}

    public function render(IncidentReport $report, EducationalCentre $centre): Response
    {
        $placeholders = [
            'title'         => $this->translator->trans('pdf.incident_report.title', [], 'admin'),
            'report_nr'     => $report->getNumber(),
            'student_name'  => $report->getStudent()->getName()->full(),
            'group_name'    => $report->getGroup()->getName(),
            'centre_name'   => $centre->getName(),
            'academic_year' => $report->getAcademicYear()->getName(),
        ];

        return $this->renderer->render(
            'pdf/incident_report.html.twig',
            [
                'centre'       => $centre,
                'report'       => $report,
                'observations' => $this->observations->findByIncidentReport($report),
                'history'      => $this->communications->findByIncidentReport($report),
                'footerHtml'   => $this->headers->closing($centre, $placeholders),
            ],
            $this->translator->trans('incident.show_ref', ['%number%' => $report->getNumber()], 'admin'),
            $this->filename($report),
            header: $this->headers->build($centre, $placeholders),
            draftWatermark: !$report->isNotified() && $this->settings->getForCentre('reports.draft_watermark_enabled', $centre) === true,
            centre: $centre,
            reportType: 'incident',
        );
    }

    public function filename(IncidentReport $report): string
    {
        return sprintf('parte-%d.pdf', $report->getNumber());
    }
}
