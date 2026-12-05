<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Service\Pdf\Layout\LayoutHtml;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Mpdf\WatermarkText;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * @phpstan-type ReportType 'incident'|'sanction'|'group_stats'|'exit_stats'|'issue_stats'|'analytics'|'guard_duty'|'school_event'|'issue'|'student'|'printable_calendar'
 */
class PdfRenderer
{
    /** Clave de fontdata de mPDF: minúsculas y sin espacios, como sus fuentes incluidas (dejavusans…). */
    private const string FONT_NAME = 'sourcesanspro';

    /** Márgenes de la página (mm): a los lados, y del borde del papel al encabezado y al pie. */
    private const int MARGIN_SIDE = 15;
    private const int MARGIN_EDGE = 8;

    public function __construct(
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly PdfTemplateResolver $templateResolver,
        private readonly LayoutHtml $layout,
        #[Autowire('%kernel.project_dir%/config/pdf/fonts')]
        private readonly string $fontDir,
    ) {}

    /** Lo que ocupa en vertical (mm) un trozo de HTML dibujado con el ancho del texto de la página: el alto de un encabezado o un pie. */
    public function heightMm(string $html, string $orientation): float
    {
        $mpdf = new Mpdf($this->fontConfig() + [
            'format' => 'A4', 'orientation' => $orientation, 'margin_left' => self::MARGIN_SIDE, 'margin_right' => self::MARGIN_SIDE,
            'margin_top' => 0, 'margin_bottom' => 0, 'tempDir' => sys_get_temp_dir(),
        ]);
        $mpdf->AddPage();
        $mpdf->WriteHTML($html);

        $y = $mpdf->y;

        return \is_float($y) || \is_int($y) ? (float) $y : 0.0;
    }

    /**
     * Renders a Twig template to a PDF response via mPDF, with a shared running
     * header/footer (pdf/_header.html.twig, pdf/_footer.html.twig) — unless $showHeader/
     * $showFooter say to skip one, freeing up its margin for content instead.
     *
     * @param array<string, mixed>                                     $context        Must include 'centre' (EducationalCentre); merged into header/footer/content.
     * @param PdfHeader|null                                           $header         Custom header content and top margin; falls back to pdfTitle / centre name.
     * @param bool                                                     $draftWatermark Shows a diagonal "BORRADOR" watermark on every page; used while the report/sanction hasn't been notified to the family yet.
     * @param 'P'|'L'                                                  $orientation    'P' (portrait, default) or 'L' (landscape).
     * @param ReportType|null                                          $reportType     Together with $centre, resolves and stamps the configured PDF template as the background of every page (see PdfTemplateResolver).
     */
    public function render(
        string $template,
        array $context,
        string $title,
        string $filename,
        bool $inline = true,
        ?PdfHeader $header = null,
        bool $draftWatermark = false,
        string $orientation = 'P',
        ?EducationalCentre $centre = null,
        ?string $reportType = null,
        bool $showHeader = true,
        bool $showFooter = true,
    ): Response {
        $context += [
            'pdfTitle'       => $title,
            'pdfGeneratedAt' => $this->clock->now(),
        ];

        // El encabezado y el pie configurados (PdfHeaderBuilder): se dibujan con el ancho del texto de la página y se miden, para que
        // el contenido empiece debajo del encabezado (nunca por encima del margen mínimo del centro) y acabe encima del pie. Sin
        // ellos, el encabezado y el pie fijos de pdf/_header.html.twig y pdf/_footer.html.twig.
        $headerHtml = $footerHtml = null;
        $marginTop  = 22.0;
        $marginBot  = 18.0;
        if ($header !== null) {
            $contentCm  = (($orientation === 'L' ? 297 : 210) - 2 * self::MARGIN_SIDE) / 10;
            $headerHtml = $this->layout->toPdfHtml($header->header, 9, $header->images, $contentCm);
            $footerHtml = $this->layout->toPdfHtml($header->footer, 8, $header->images, $contentCm);
            $marginTop  = max((float) $header->minMarginTopMm, self::MARGIN_EDGE + $this->heightMm($headerHtml, $orientation) + 4);
            $marginBot  = max(18.0, self::MARGIN_EDGE + $this->heightMm($footerHtml, $orientation) + 3);
        }

        $mpdf = new Mpdf($this->fontConfig() + [
            'format'        => 'A4',
            'orientation'   => $orientation,
            'margin_left'   => self::MARGIN_SIDE,
            'margin_right'  => self::MARGIN_SIDE,
            'margin_top'    => $showHeader ? $marginTop : 12,
            'margin_bottom' => $showFooter ? $marginBot : 10,
            'margin_header' => self::MARGIN_EDGE,
            'margin_footer' => self::MARGIN_EDGE,
            'tempDir'       => sys_get_temp_dir(),
        ]);

        $templatePath = null;
        if ($centre !== null && $reportType !== null) {
            $templatePath = $this->applyDocTemplate($mpdf, $reportType, $orientation, $centre);
        }

        try {
            if ($draftWatermark) {
                $mpdf->SetWatermarkText(new WatermarkText(
                    mb_strtoupper($this->translator->trans('pdf.watermark.draft', [], 'admin')),
                    120,
                    45,
                    '#999999',
                    0.15,
                    self::FONT_NAME,
                ));
                $mpdf->showWatermarkText = true;
            }

            if ($showHeader) {
                $mpdf->SetHTMLHeader($headerHtml ?? $this->twig->render('pdf/_header.html.twig', $context));
            }
            if ($showFooter) {
                $mpdf->SetHTMLFooter($footerHtml ?? $this->twig->render('pdf/_footer.html.twig', $context));
            }
            $mpdf->WriteHTML($this->twig->render($template, $context));

            $content = $mpdf->Output('', Destination::STRING_RETURN);
        } finally {
            if ($templatePath !== null) {
                @unlink($templatePath);
            }
        }

        if (!is_string($content)) {
            throw new \RuntimeException('mPDF no devolvió el contenido del PDF esperado.');
        }

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
        ));

        return $response;
    }

    /**
     * Registra Source Sans Pro (config/pdf/fonts/) en mPDF y la fija como fuente por defecto del
     * documento, para que todos los PDF la usen aunque una plantilla no declare su font-family.
     *
     * @return array<string, mixed>
     */
    private function fontConfig(): array
    {
        $configDefaults = (new ConfigVariables())->getDefaults();
        $fontDefaults   = (new FontVariables())->getDefaults();

        $fontDirs = \is_array($configDefaults) && \is_array($configDefaults['fontDir'] ?? null) ? $configDefaults['fontDir'] : [];
        $fontData = \is_array($fontDefaults) && \is_array($fontDefaults['fontdata'] ?? null) ? $fontDefaults['fontdata'] : [];

        return [
            'fontDir'      => array_merge($fontDirs, [$this->fontDir]),
            'fontdata'     => $fontData + [
                self::FONT_NAME => [
                    'R'  => 'SourceSansPro-Regular.ttf',
                    'B'  => 'SourceSansPro-Bold.ttf',
                    'I'  => 'SourceSansPro-It.ttf',
                    'BI' => 'SourceSansPro-BoldIt.ttf',
                ],
            ],
            'default_font' => self::FONT_NAME,
        ];
    }

    /**
     * Resuelve la plantilla PDF aplicable, la escribe a un fichero temporal
     * (SetDocTemplate necesita una ruta real) y la fija como fondo de cada
     * página generada. Devuelve la ruta del temporal para su limpieza posterior,
     * o null si no hay ninguna plantilla configurada.
     *
     * @param ReportType $reportType
     */
    private function applyDocTemplate(Mpdf $mpdf, string $reportType, string $orientation, EducationalCentre $centre): ?string
    {
        $resolved = $this->templateResolver->resolve($reportType, $orientation, $centre);
        if ($resolved === null) {
            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'pdftpl_');
        if ($path === false) {
            return null;
        }

        file_put_contents($path, $resolved->file->getContent());
        $mpdf->SetDocTemplate($path, true);

        return $path;
    }
}
