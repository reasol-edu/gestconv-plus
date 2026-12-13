<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Ningún texto que ve una persona puede escribirse a mano en una plantilla: va a un fichero de traducciones (translations/*.yaml,
 * ver skills/i18n.md). Revisa de forma estática el texto entre etiquetas y los atributos que se leen (title, placeholder,
 * aria-label, alt) de todas las plantillas, y las cadenas con varias palabras dentro de `{{ }}`/`{% %}` que no pasan por `|trans`.
 *
 * Las excepciones son valores que no se traducen (marcas de teclado, un formato de ejemplo) y están en la lista de abajo; si una
 * plantilla nueva necesita otra, que sea porque de verdad no es un texto traducible.
 */
final class NoLiteralTextInTemplatesTest extends TestCase
{
    /** Texto que se queda tal cual: abreviaturas de teclas, el nombre de un formato de fichero, ejemplos de formato y el valor técnico «light» del tema. */
    private const array ALLOWED = ['PDF', 'Esc', 'XXXXX-XXXXX', 'https://…', 'light'];

    private const string TAG = '<[a-zA-Z\/!][^>"\']*(?:"[^"]*"[^>"\']*|\'[^\']*\'[^>"\']*)*>';

    public function testNoTemplateHardcodesVisibleText(): void
    {
        $root     = dirname(__DIR__, 3) . '/templates';
        $problems = [];
        $count    = 0;

        foreach ((new Finder())->files()->in($root)->name('*.twig') as $file) {
            ++$count;
            $name   = str_replace('\\', '/', $file->getRelativePathname());
            $source = (string) file_get_contents($file->getPathname());
            $source = (string) preg_replace(['/\{#.*?#\}/s', '/<script\b.*?<\/script>/is', '/<style\b.*?<\/style>/is'], '', $source);

            preg_match_all('/\{\{.*?\}\}|\{%.*?%\}/s', $source, $blocks);
            $withoutTwig = (string) preg_replace('/\{\{.*?\}\}|\{%.*?%\}/s', "\x00", $source);

            // Atributos que se leen o se anuncian.
            preg_match_all('/<[^<>]*?\s(?:title|placeholder|aria-label|alt)\s*=\s*"([^"]*)"/s', $withoutTwig, $attributes);
            foreach ($attributes[1] as $value) {
                $this->collect($problems, $name, 'atributo', $value);
            }

            // Texto entre etiquetas.
            $text = (string) preg_replace('/' . self::TAG . '/s', "\x01", $withoutTwig);
            foreach (preg_split('/[\x00\x01]+/', $text) ?: [] as $chunk) {
                $this->collect($problems, $name, 'texto', $chunk);
            }

            // Cadenas con varias palabras dentro de Twig que no se traducen (los nombres de clases CSS quedan fuera).
            foreach ($blocks[0] as $block) {
                preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/s', $block, $strings, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
                foreach ($strings as $match) {
                    $literal = $match[1][0] !== '' ? $match[1][0] : ($match[2][0] ?? '');
                    $after   = substr($block, $match[0][1] + strlen($match[0][0]), 12);
                    if (str_contains($after, '|trans') || preg_match('/(?:^|[\s(])(?:rounded|px-|py-|text-|bg-|border-|flex|grid|hover:|focus:|ring-|w-|h-|sm:|md:|lg:)/', $literal) === 1) {
                        continue;
                    }
                    if (preg_match('/\p{L}{3,}\s+\p{L}{2,}/u', $literal) === 1 && !str_contains($literal, ':') && !str_contains($literal, '-')) {
                        $this->collect($problems, $name, 'cadena de Twig', $literal);
                    }
                }
            }
        }

        self::assertGreaterThan(100, $count, 'No se encontraron plantillas que revisar.');
        self::assertSame([], $problems, "Texto literal en plantillas (muévelo a translations/*.yaml):\n" . implode("\n", $problems));
    }

    /** @param list<string> $problems */
    private function collect(array &$problems, string $template, string $kind, string $value): void
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($clean === '' || in_array($clean, self::ALLOWED, true) || preg_match('/\p{L}{2,}/u', $clean) !== 1) {
            return;
        }

        $problems[] = sprintf('%s (%s): «%s»', $template, $kind, $clean);
    }
}
