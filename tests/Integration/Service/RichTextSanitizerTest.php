<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/** Qué queda, al mostrarlo, del HTML de los textos con formato (partes, sanciones, tareas, incidencias…). */
final class RichTextSanitizerTest extends KernelTestCase
{
    #[DataProvider('html')]
    public function testSanitizer(string $input, string $expected): void
    {
        $sanitizer = self::getContainer()->get('html_sanitizer.sanitizer.app.rich_text');
        \assert($sanitizer instanceof HtmlSanitizerInterface);

        self::assertSame($expected, $sanitizer->sanitize($input));
    }

    /** @return iterable<string, array{string, string}> */
    public static function html(): iterable
    {
        $everything = '<h2>T</h2><p><strong>a</strong><b>b</b><em>c</em><i>d</i><u>e</u></p><blockquote><p>f</p></blockquote><ul><li><p>g</p></li></ul>';

        yield 'todo lo que ofrece la barra' => [$everything, $everything];
        yield 'lista numerada que no empieza en 1' => ['<ol start="3" type="a"><li><p>Uno</p></li></ol>', '<ol start="3" type="a"><li><p>Uno</p></li></ol>'];
        yield 'enlace' => ['<p><a href="https://example.com" class="x" style="color:red">x</a></p>', '<p><a href="https://example.com" rel="noopener noreferrer">x</a></p>'];
        yield 'enlace peligroso' => ['<a href="javascript:alert(1)">x</a>', '<a rel="noopener noreferrer">x</a>'];
        yield 'script' => ['<p>a<script>alert(1)</script></p>', '<p>a</p>'];

        foreach (['p', 'strong', 'b', 'em', 'i', 'u', 'ol', 'ul', 'li', 'h2', 'blockquote'] as $tag) {
            yield "estilo, clase e identificador en $tag" => [
                "<$tag style=\"position:fixed;background:url(https://example.com/x)\" class=\"fixed inset-0\" id=\"x\" title=\"y\">H</$tag>",
                "<$tag>H</$tag>",
            ];
        }
    }
}
