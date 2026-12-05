<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Service\Pdf\Layout\Image;
use App\Service\Pdf\Layout\LayoutHtml;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El encabezado y el pie de todos los informes PDF, y el texto que cierra algunos (la fecha y el lugar, «En {city} a …»): un solo
 * ajuste de cada, de centro y global.
 *
 * - Encabezado: «reports.document_header_logos» si el centro tiene algún logotipo (propio o de la plataforma), y
 *   «reports.document_header» si no tiene ninguno. Los dos son tablas que se editan en Ajustes.
 * - Pie: «reports.document_footer».
 * - Texto final: «reports.document_closing» (texto con formato), en los PDF de partes, sanciones, incidencias, actividades y el
 *   informe del alumnado.
 *
 * Marcadores: los de cada informe ({title}, {student_name}…) y, siempre, {centre_name}, {city}, {academic_year} (el curso del
 * documento o, si el informe no lo dice, el activo), {current_date}, {current_time}, {current_day}, {current_month_name} y
 * {current_year}. En el encabezado y el pie, además, {page}, {pages}, {logo} y {logo2}, que dibuja el PDF.
 */
final class PdfHeaderBuilder
{
    public const string HEADER_LOGOS = 'reports.document_header_logos';
    public const string HEADER       = 'reports.document_header';
    public const string FOOTER       = 'reports.document_footer';
    public const string MARGIN       = 'reports.document_header_margin';
    public const string CLOSING      = 'reports.document_closing';

    /** Los ajustes de los logotipos, por el marcador que los dibuja. */
    public const array LOGOS = ['logo' => 'centre.logo', 'logo2' => 'centre.education_authority_logo'];

    private const string CELL = 'border: 1px solid #555555; padding: 4px';

    public function __construct(
        private readonly AppSettingsInterface $settings,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.doc_layout')]
        private readonly HtmlSanitizerInterface $layoutSanitizer,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.rich_text')]
        private readonly HtmlSanitizerInterface $richTextSanitizer,
        private readonly LayoutHtml $layout,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        #[Autowire('%app.name%')]
        private readonly string $appName = 'GestConv+',
    ) {}

    /** @param array<string, string|int> $placeholders claves sin llaves, p. ej. 'title' => 'Informe…' */
    public function build(EducationalCentre $centre, array $placeholders): PdfHeader
    {
        $replacements = $this->replacements($centre, $placeholders);
        $images       = $this->logos($centre);

        $headerKey = $images === [] ? self::HEADER : self::HEADER_LOGOS;
        $header    = $this->layoutHtml($headerKey, $centre, $this->defaultFor($headerKey));
        $footer    = $this->layoutHtml(self::FOOTER, $centre, $this->defaultFor(self::FOOTER));
        $margin = $this->settings->getForCentre(self::MARGIN, $centre);

        return new PdfHeader(
            $this->layout->parse(strtr($header, $replacements)),
            $this->layout->parse(strtr($footer, $replacements)),
            $images,
            \is_int($margin) ? $margin : 22,
        );
    }

    /**
     * El texto que cierra el documento («En {city} a …»), saneado y con los marcadores sustituidos.
     *
     * @param array<string, string|int> $placeholders
     */
    public function closing(EducationalCentre $centre, array $placeholders): string
    {
        $raw = $this->settings->getForCentre(self::CLOSING, $centre);
        if (!\is_string($raw) || trim(strip_tags($raw)) === '') {
            return '';
        }

        // Se sanea antes de sustituir: los marcadores {x} sobreviven como texto y los valores llegan ya escapados, así que nunca entra
        // HTML no permitido.
        return strtr($this->richTextSanitizer->sanitize($raw), $this->replacements($centre, $placeholders));
    }

    /**
     * El encabezado o el pie de fábrica de un ajuste (el que se usa mientras nadie escriba otro, y al que vuelve «Restaurar» en el
     * editor). No se guarda en la base de datos: se compone aquí con los textos traducidos (translations/admin.*.yaml, «pdf.layout.*»).
     */
    public function defaultFor(string $key): string
    {
        return match ($key) {
            self::HEADER_LOGOS => $this->defaultHeaderWithLogos(),
            self::HEADER       => $this->defaultHeader(),
            self::FOOTER       => $this->defaultFooter(),
            default            => '',
        };
    }

    /**
     * Encabezado con logotipos: cuatro columnas, como los documentos habituales de los centros — el logotipo del centro, el texto (dos
     * columnas en tres filas: centro y localidad, título, y curso y página) y el de la administración educativa, cada logotipo tan alto
     * como las tres filas.
     */
    public function defaultHeaderWithLogos(): string
    {
        $logo = static fn (string $token): string => '<td rowspan="3" data-colwidth="360" style="' . self::CELL . '; text-align: center; vertical-align: middle"><p style="text-align: center">' . $token . '</p></td>';

        return '<table style="width: 100%; border-collapse: collapse"><tbody>'
            . '<tr>' . $logo('{logo}')
            . '<td colspan="2" data-colwidth="492,492" style="' . self::CELL . '; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td>'
            . $logo('{logo2}') . '</tr>'
            . '<tr><td colspan="2" style="' . self::CELL . '; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr>'
            . '<tr>' . $this->bottomRow() . '</tr>'
            . '</tbody></table>';
    }

    /** Encabezado sin logotipos: las columnas centrales del anterior. */
    public function defaultHeader(): string
    {
        return '<table style="width: 100%; border-collapse: collapse"><tbody>'
            . '<tr><td colspan="2" data-colwidth="492,492" style="' . self::CELL . '; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td></tr>'
            . '<tr><td colspan="2" style="' . self::CELL . '; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr>'
            . '<tr>' . $this->bottomRow() . '</tr>'
            . '</tbody></table>';
    }

    public function defaultFooter(): string
    {
        return '<p><span style="color: #6b7280">' . $this->text('pdf.layout.generated', ['%app%' => $this->appName]) . '</span></p>';
    }

    /** El curso y la página (la fecha de generación ya la dice el pie). */
    private function bottomRow(): string
    {
        $cell = static fn (string $content): string => '<td style="' . self::CELL . '; text-align: center"><p style="text-align: center">' . $content . '</p></td>';

        return $cell($this->text('pdf.layout.course')) . $cell($this->text('pdf.layout.page'));
    }

    /**
     * Un texto traducido, escapado para ir dentro del HTML. Los marcadores entre llaves ({academic_year}, {page}…) son parte del
     * texto traducido: cada idioma los coloca donde le corresponde.
     *
     * @param array<string, string> $parameters
     */
    private function text(string $id, array $parameters = []): string
    {
        return htmlspecialchars($this->translator->trans($id, $parameters, 'admin'), ENT_QUOTES);
    }

    /** El HTML saneado de un encabezado o un pie: el del ajuste o, si se ha dejado vacío, el de fábrica. */
    private function layoutHtml(string $key, EducationalCentre $centre, string $fallback): string
    {
        $raw = $this->settings->getForCentre($key, $centre);
        $raw = \is_string($raw) ? $raw : '';
        if (trim(strip_tags($raw)) === '' && stripos($raw, '<table') === false && !str_contains($raw, '{logo')) {
            $raw = $fallback;
        }

        return $this->layoutSanitizer->sanitize($raw);
    }

    /** @return array<string, Image> los logotipos del centro (los suyos o, si no, los de la plataforma) */
    private function logos(EducationalCentre $centre): array
    {
        $images = [];
        foreach (self::LOGOS as $token => $key) {
            $file  = $this->settings->getFileForCentre($key, $centre);
            $image = $file !== null ? Image::fromBytes($file->file->getContent()) : null;
            if ($image !== null) {
                $images[$token] = $image;
            }
        }

        return $images;
    }

    /**
     * @param array<string, string|int> $placeholders
     *
     * @return array<string, string> «{marcador}» => valor escapado
     */
    private function replacements(EducationalCentre $centre, array $placeholders): array
    {
        $now = $this->clock->now();

        $placeholders += [
            'centre_name'        => $centre->getName(),
            'city'               => $centre->getCity(),
            'academic_year'      => $centre->getActiveAcademicYear()?->getName() ?? '',
            'current_date'       => $now->format('d/m/Y'),
            'current_time'       => $now->format('H:i'),
            'current_day'        => $now->format('j'),
            'current_month_name' => mb_strtolower($this->translator->trans('month.' . $now->format('n'), [], 'calendar')),
            'current_year'       => $now->format('Y'),
        ];

        $replacements = [];
        foreach ($placeholders as $key => $value) {
            $replacements['{' . $key . '}'] = htmlspecialchars((string) $value, ENT_QUOTES);
        }

        return $replacements;
    }
}
