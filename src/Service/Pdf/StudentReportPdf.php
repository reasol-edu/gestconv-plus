<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\PdfHeaderBuilder;
use App\Service\PdfRenderer;
use App\Service\StudentConductReportBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El informe de convivencia de un estudiante en PDF, de un curso y, si se indica, de un rango de fechas. Incluye únicamente lo
 * que la ficha enseña a quien lo pide (`$viewer`). Lo usan la ficha del estudiante y la exportación de sus datos.
 */
final class StudentReportPdf
{
    public function __construct(
        private readonly StudentConductReportBuilder $reportBuilder,
        private readonly PdfRenderer $pdfRenderer,
        private readonly PdfHeaderBuilder $pdfHeaderBuilder,
        private readonly TranslatorInterface $translator,
    ) {}

    public function render(
        Teacher $viewer,
        EducationalCentre $centre,
        Student $student,
        AcademicYear $year,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
        bool $inline = true,
    ): Response {
        $data  = $this->reportBuilder->build($viewer, $centre, $student, $year, $from, $to);
        $title = $this->translator->trans('pdf.student_report.title', [], 'admin');

        // Marcadores del encabezado y del pie personalizables (Ajustes › Personalización de informes).
        $placeholders = [
            'title'         => $title,
            'student_name'  => $student->getName()->full(),
            'group_name'    => implode(', ', $data->groupNames),
            'centre_name'   => $centre->getName(),
            'academic_year' => $year->getName(),
            'date_from'     => $data->from?->format('d/m/Y') ?? '',
            'date_to'       => $data->to?->format('d/m/Y') ?? '',
        ];

        return $this->pdfRenderer->render(
            'pdf/student_report.html.twig',
            [
                'centre'     => $centre,
                'data'       => $data,
                'viewer'     => $viewer,
                'footerHtml' => $this->pdfHeaderBuilder->closing($centre, $placeholders),
            ],
            $title,
            $this->filename($student),
            inline: $inline,
            header: $this->pdfHeaderBuilder->build($centre, $placeholders),
            centre: $centre,
            reportType: 'student',
        );
    }

    public function filename(Student $student): string
    {
        return sprintf('informe-convivencia-%s.pdf', (new AsciiSlugger('es'))->slug($student->getName()->full())->lower());
    }
}
