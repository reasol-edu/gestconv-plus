<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\SettingFile;
use App\Service\AppSettingsInterface;
use App\Service\Pdf\Layout\LayoutHtml;
use App\Service\PdfHeader;
use App\Service\PdfHeaderBuilder;
use App\Service\ResolvedSettingFile;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El encabezado, el pie y el texto final de los PDF con los saneadores de verdad (config/packages/html_sanitizer.yaml): qué ajuste se
 * usa (con o sin logotipos), que los marcadores se sustituyen escapados, que lo no permitido se quita y que los campos de página llegan
 * a mPDF como sus campos, sin que quede ningún {page} literal.
 */
final class PdfHeaderBuilderTest extends KernelTestCase
{
    /** Un PNG de 1×1. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function testWithoutLogosTheHeaderWithoutLogosIsUsed(): void
    {
        $html = $this->headerHtml($this->builder()->build($this->centre(), ['title' => 'Informe de parte']));

        self::assertStringContainsString('IES Azahar - Sevilla', $html);
        self::assertStringContainsString('Informe de parte', $html);
        self::assertStringContainsString('2026-2027', $html);
        self::assertStringNotContainsString('Curso', $html);
        self::assertStringContainsString('04/12/2026', $html);
        self::assertStringNotContainsString('Fecha:', $html);
        self::assertStringContainsString('Página {PAGENO} de {nbpg}', $html);
        self::assertStringNotContainsString('{page}', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testWithALogoTheHeaderWithLogosIsUsedAndDrawsIt(): void
    {
        $builder = $this->builder(logos: ['centre.education_authority_logo' => base64_decode(self::PNG)]);
        $header  = $builder->build($this->centre(), ['title' => 'Informe']);

        self::assertArrayHasKey('logo2', $header->images);
        self::assertArrayNotHasKey('logo', $header->images, 'sin logotipo del centro: no ocupa sitio');
        $html = $this->headerHtml($header);
        self::assertSame(1, substr_count($html, '<img src="data:image/png;base64,'));
        self::assertStringNotContainsString('{logo', $html);
    }

    public function testValuesAreEscapedAndWhatIsNotAllowedIsDropped(): void
    {
        $builder = $this->builder(['reports.document_header' => '<script>alert(1)</script><table><tbody><tr><td onclick="x()" style="position: fixed; color: #ff0000"><p>{student_name}</p></td></tr></tbody></table>']);
        $html    = $this->headerHtml($builder->build($this->centre(), ['student_name' => 'Ana <b>&</b> Cía']));

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('alert(1)', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringContainsString('Ana &lt;b&gt;&amp;&lt;/b&gt; Cía', $html);
    }

    public function testTheCourseOfTheDocumentWinsOverTheActiveOne(): void
    {
        $html = $this->headerHtml($this->builder()->build($this->centre(), ['academic_year' => '2024-2025']));

        self::assertStringContainsString('2024-2025', $html);
        self::assertStringNotContainsString('2026-2027', $html);
    }

    public function testAnEmptyHeaderFallsBackToTheBuiltInOne(): void
    {
        $html = $this->headerHtml($this->builder(['reports.document_header' => '<p></p>'])->build($this->centre(), []));

        self::assertStringContainsString('IES Azahar - Sevilla', $html);
    }

    public function testTheMinimumMarginIsTheSetting(): void
    {
        self::assertSame(35, $this->builder(['reports.document_header_margin' => 35])->build($this->centre(), [])->minMarginTopMm);
        self::assertSame(22, $this->builder()->build($this->centre(), [])->minMarginTopMm);
    }

    public function testTheClosingTextIsSanitizedAndFilled(): void
    {
        $builder = $this->builder(['reports.document_closing' => '<p onclick="x()">En {city} a {current_day} de {current_month_name} de {current_year}, {student_name}</p>']);

        self::assertSame('<p>En Sevilla a 4 de diciembre de 2026, Ana &lt;b&gt;</p>', $builder->closing($this->centre(), ['student_name' => 'Ana <b>']));
        self::assertSame('', $this->builder(['reports.document_closing' => '<p> </p>'])->closing($this->centre(), []));
    }

    private function centre(): EducationalCentre
    {
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Azahar')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);

        return $centre->setActiveAcademicYear($year);
    }

    private function headerHtml(PdfHeader $header): string
    {
        $layout = self::getContainer()->get(LayoutHtml::class);
        \assert($layout instanceof LayoutHtml);

        return $layout->toPdfHtml($header->header, 9, $header->images);
    }

    /**
     * @param array<string, mixed>  $values valores por clave de ajuste (sin valor: el de fábrica)
     * @param array<string, string> $logos  bytes de imagen por clave de ajuste de logotipo
     */
    private function builder(array $values = [], array $logos = []): PdfHeaderBuilder
    {
        self::bootKernel();
        $container = self::getContainer();

        $defaults = [
            PdfHeaderBuilder::HEADER_LOGOS => PdfHeaderBuilder::defaultHeaderWithLogos(),
            PdfHeaderBuilder::HEADER       => PdfHeaderBuilder::defaultHeader(),
            PdfHeaderBuilder::FOOTER       => PdfHeaderBuilder::defaultFooter(),
            PdfHeaderBuilder::MARGIN       => 22,
            PdfHeaderBuilder::CLOSING      => '<p>En {city} a {current_day} de {current_month_name} de {current_year}</p>',
        ];
        $settings = $this->createStub(AppSettingsInterface::class);
        $settings->method('getForCentre')->willReturnCallback(static fn (string $key): mixed => \array_key_exists($key, $values) ? $values[$key] : ($defaults[$key] ?? null));
        $settings->method('getFileForCentre')->willReturnCallback(static fn (string $key): ?ResolvedSettingFile => isset($logos[$key])
            ? new ResolvedSettingFile(new SettingFile(hash('sha256', $logos[$key]), $logos[$key], 'image/png', \strlen($logos[$key])), 'logo.png')
            : null);

        $layoutSanitizer = $container->get('html_sanitizer.sanitizer.app.doc_layout');
        $richSanitizer   = $container->get('html_sanitizer.sanitizer.app.rich_text');
        $layout          = $container->get(LayoutHtml::class);
        $translator      = $container->get(TranslatorInterface::class);
        \assert($layoutSanitizer instanceof HtmlSanitizerInterface && $richSanitizer instanceof HtmlSanitizerInterface && $layout instanceof LayoutHtml && $translator instanceof TranslatorInterface);

        return new PdfHeaderBuilder($settings, $layoutSanitizer, $richSanitizer, $layout, $translator, new MockClock('2026-12-04 10:30:00'));
    }
}
