<?php

declare(strict_types=1);

namespace App\HtmlSanitizer;

use Dom\Element;
use Dom\HTMLDocument;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Los textos guardados con Quill, el editor anterior, llevan las listas con viñetas como `<ol><li data-list="bullet">`: sin ese atributo,
 * que el saneador descarta, saldrían numeradas. Aquí se convierten en `<ul>`/`<ol>` de verdad antes de sanear, con lo que quedan bien en
 * páginas, PDF y correos sin tocar lo guardado. Es lo mismo que hace `legacyHtml()` (assets/utils/rich_text_editor.js) al editarlos.
 *
 * El resultado pasa siempre por el saneador: la conversión nunca es lo último que toca el HTML.
 */
#[AsDecorator('html_sanitizer.sanitizer.app.rich_text')]
final readonly class LegacyListSanitizer implements HtmlSanitizerInterface
{
    public function __construct(
        #[AutowireDecorated]
        private HtmlSanitizerInterface $inner,
    ) {}

    public function sanitize(string $input): string
    {
        return $this->inner->sanitize($this->convert($input));
    }

    public function sanitizeFor(string $element, string $input): string
    {
        return $this->inner->sanitizeFor($element, $this->convert($input));
    }

    private function convert(string $html): string
    {
        if (!str_contains($html, 'data-list')) {
            return $html;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, \LIBXML_NOERROR, 'UTF-8');
        foreach ($document->querySelectorAll('ol, ul') as $list) {
            $this->convertList($document, $list);
        }

        return $document->body->innerHTML ?? $html;
    }

    /** Una lista de Quill puede mezclar viñetas y números: se parte en tantas listas como tramos seguidos del mismo tipo tenga. */
    private function convertList(HTMLDocument $document, Element $list): void
    {
        $items = [];
        $isOld = false;
        foreach ($list->childNodes as $item) {
            if ($item instanceof Element) {
                $items[] = $item;
                $isOld   = $isOld || $item->hasAttribute('data-list');
            }
        }
        if (!$isOld) {
            return;
        }

        $runs    = [];
        $current = null;
        $type    = null;
        foreach ($items as $item) {
            $tag = $item->getAttribute('data-list') === 'ordered' ? 'ol' : 'ul';
            if ($current === null || $type !== $tag) {
                $current = $document->createElement($tag);
                $type    = $tag;
                $runs[]  = $current;
            }
            $current->append($item);
        }
        $list->replaceWith(...$runs);
    }
}
