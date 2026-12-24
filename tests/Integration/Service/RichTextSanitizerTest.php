<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Twig\Environment;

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

    /** @return iterable<string, array{string, string}> */
    public static function legacyHtml(): iterable
    {
        $marker = '<span class="ql-ui" contenteditable="false"></span>';

        yield 'viñetas' => [
            "<p>Antes</p><ol><li data-list=\"bullet\">{$marker}Uno</li><li data-list=\"bullet\">{$marker}<strong>Dos</strong></li></ol><p>Después</p>",
            '<p>Antes</p><ul><li>Uno</li><li><strong>Dos</strong></li></ul><p>Después</p>',
        ];
        yield 'números' => ['<ol><li data-list="ordered">Uno</li><li data-list="ordered">Dos</li></ol>', '<ol><li>Uno</li><li>Dos</li></ol>'];
        yield 'viñetas y números en la misma lista' => [
            '<ol><li data-list="bullet">a</li><li data-list="ordered">b</li><li data-list="ordered">c</li><li data-list="bullet">d</li></ol>',
            '<ul><li>a</li></ul><ol><li>b</li><li>c</li></ol><ul><li>d</li></ul>',
        ];
        yield 'dos listas, solo una antigua' => [
            '<ol><li data-list="bullet">a</li></ol><ol start="3"><li><p>b</p></li></ol>',
            '<ul><li>a</li></ul><ol start="3"><li><p>b</p></li></ol>',
        ];
        yield 'tildes y símbolos' => ['<ol><li data-list="bullet">Año &lt;b&gt; &amp; ñ €</li></ol>', '<ul><li>Año &lt;b&gt; &amp; ñ €</li></ul>'];
        yield 'el texto «data-list» no es una lista' => ['<p>El atributo data-list</p>', '<p>El atributo data-list</p>'];
        yield 'HTML peligroso en una lista antigua' => [
            '<ol onclick="a()"><li data-list="bullet" style="position:fixed" onmouseover="a()">a<script>alert(1)</script><img src="x" onerror="a()"><a href="javascript:a()">b</a></li></ol>',
            '<ul><li>a<a rel="noopener noreferrer">b</a></li></ul>',
        ];
    }

    /** Por el filtro de Twig, que es como lo usan las páginas, los PDF y los correos. */
    #[DataProvider('legacyHtml')]
    public function testListsWrittenWithTheFormerEditorKeepTheirBullets(string $input, string $expected): void
    {
        $twig = self::getContainer()->get('twig');
        \assert($twig instanceof Environment);

        self::assertSame($expected, $twig->createTemplate("{{ html|sanitize_html('app.rich_text') }}")->render(['html' => $input]));
    }
}
