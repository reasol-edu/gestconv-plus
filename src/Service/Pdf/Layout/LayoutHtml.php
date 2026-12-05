<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/**
 * Lee el HTML de un encabezado o un pie (ya saneado, ver «app.doc_layout») como párrafos y tablas sobre una cuadrícula, y lo vuelve a
 * escribir como HTML que entiende la biblioteca de PDF (mPDF): las celdas combinadas se resuelven aquí una vez, los logotipos se
 * dibujan del tamaño que cabe en su celda y el número de página y el total pasan a ser los campos de mPDF.
 */
final class LayoutHtml
{
    /** Los elementos que forman un bloque propio (lo que no está en uno se reúne en un párrafo). */
    private const array BLOCKS = ['table', 'p', 'ul', 'ol', 'h2', 'blockquote'];

    private const int MAX_COLUMNS = 12;
    private const int MAX_ROWS    = 30;

    /** Los marcadores que no son texto: los dibuja quien hace el fichero (mPDF), no se sustituyen antes. */
    private const array FIELDS = ['{page}' => Run::PAGE, '{pages}' => Run::PAGES, '{logo}' => Run::LOGO, '{logo2}' => Run::LOGO2];

    /**
     * @return list<Paragraph|Table>
     */
    public function parse(string $html): array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        $dom      = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $dom->getElementsByTagName('body')->item(0);

        return $body === null ? [] : $this->blocks($body);
    }

    /**
     * Los bloques como HTML para mPDF: tablas de anchos en porcentaje, estilos en línea (un encabezado se dibuja fuera de la hoja de
     * estilos del documento) y los campos de página como sus `{PAGENO}` y `{nbpg}`.
     *
     * @param list<Paragraph|Table> $blocks
     * @param array<string, Image>  $images los logotipos por marcador (`logo`, `logo2`), dibujados donde están
     * @param float                 $contentCm el ancho del texto de la página: el de los logotipos sale de la parte de él de su celda
     */
    public function toPdfHtml(array $blocks, float $baseSize, array $images = [], float $contentCm = 18.0): string
    {
        $out = '<div style="font-family: sourcesanspro, sans-serif; font-size: ' . $this->n($baseSize) . 'pt; color: #111827;">';
        foreach ($blocks as $block) {
            $out .= $block instanceof Table ? $this->pdfTable($block, $images, $contentCm) : $this->pdfParagraph($block, $images, $contentCm);
        }

        return $out . '</div>';
    }

    /**
     * @return list<Paragraph|Table>
     */
    private function blocks(\DOMNode $parent): array
    {
        $blocks = [];
        /** @var list<Run> $inline texto suelto entre los bloques, reunido en un párrafo */
        $inline = [];

        foreach ($parent->childNodes as $node) {
            $isBlock = $node instanceof \DOMElement && \in_array($node->tagName, self::BLOCKS, true);
            if ($isBlock && $inline !== []) {
                $blocks[] = new Paragraph($inline);
                $inline   = [];
            }
            if ($node instanceof \DOMElement && $node->tagName === 'table') {
                $table = $this->table($node);
                if ($table !== null) {
                    $blocks[] = $table;
                }
            } elseif ($node instanceof \DOMElement && $node->tagName === 'p') {
                $blocks[] = new Paragraph($this->runs($node, []), $this->align($node));
            } elseif ($node instanceof \DOMElement && ($node->tagName === 'ul' || $node->tagName === 'ol')) {
                $n = 0;
                foreach ($node->childNodes as $li) {
                    if ($li instanceof \DOMElement && $li->tagName === 'li') {
                        $marker   = $node->tagName === 'ol' ? (++$n) . '. ' : '• ';
                        $blocks[] = new Paragraph([new Run(Run::TEXT, $marker), ...$this->runs($li, [])]);
                    }
                }
            } elseif ($node instanceof \DOMElement && ($node->tagName === 'h2' || $node->tagName === 'blockquote')) {
                $blocks[] = new Paragraph($this->runs($node, $node->tagName === 'h2' ? ['bold' => true] : ['italic' => true]), $this->align($node));
            } else {
                array_push($inline, ...$this->runs($node, [], true));
            }
        }
        if ($inline !== []) {
            $blocks[] = new Paragraph($inline);
        }

        return $blocks;
    }

    private function table(\DOMElement $table): ?Table
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $rows[] = $tr;
        }
        $rows = \array_slice($rows, 0, self::MAX_ROWS);
        if ($rows === []) {
            return null;
        }

        /** @var array<int, array<int, true>> $taken las posiciones ya cubiertas por una celda */
        $taken   = [];
        $cells   = [];
        $columns = 0;
        foreach ($rows as $r => $tr) {
            $c = 0;
            foreach ($tr->childNodes as $td) {
                if (!$td instanceof \DOMElement || ($td->tagName !== 'td' && $td->tagName !== 'th')) {
                    continue;
                }
                while (isset($taken[$r][$c])) {
                    ++$c;
                }
                $colspan = max(1, min(self::MAX_COLUMNS, (int) $td->getAttribute('colspan')));
                $rowspan = max(1, min(self::MAX_ROWS, (int) $td->getAttribute('rowspan')));
                if ($c + $colspan > self::MAX_COLUMNS) {
                    continue;
                }
                for ($i = 0; $i < $rowspan; ++$i) {
                    for ($j = 0; $j < $colspan; ++$j) {
                        $taken[$r + $i][$c + $j] = true;
                    }
                }
                $style      = $this->style($td->getAttribute('style'));
                $paragraphs = array_values(array_filter($this->blocks($td), static fn ($b): bool => $b instanceof Paragraph));
                // Una celda alineada entera (text-align en la celda) alinea los párrafos que no dicen nada.
                $cellAlign = $style['text-align'] ?? 'left';
                if (\in_array($cellAlign, ['center', 'right', 'justify'], true)) {
                    $paragraphs = array_map(static fn (Paragraph $p): Paragraph => $p->align === 'left' ? new Paragraph($p->runs, $cellAlign) : $p, $paragraphs);
                }
                $cells[] = new Cell(
                    $r,
                    $c,
                    $colspan,
                    $rowspan,
                    $paragraphs === [] ? [new Paragraph([])] : $paragraphs,
                    $this->colour($style['background-color'] ?? null),
                    $this->hasBorder($style),
                    isset($style['vertical-align']) && \in_array($style['vertical-align'], ['top', 'middle', 'bottom'], true) ? $style['vertical-align'] : null,
                );
                $c      += $colspan;
                $columns = max($columns, $c);
            }
        }
        if ($cells === []) {
            return null;
        }

        // Una celda combinada hacia abajo más allá de la última fila dejaría filas vacías: la cuadrícula tiene las filas del HTML.
        $rowCount = \count($rows);
        $cells    = array_map(static fn (Cell $c): Cell => $c->row + $c->rowspan > $rowCount
            ? new Cell($c->row, $c->col, $c->colspan, $rowCount - $c->row, $c->paragraphs, $c->background, $c->border, $c->valign)
            : $c, $cells);

        return new Table($this->widths($table, $columns), $rowCount, $cells);
    }

    /**
     * La parte del ancho de cada columna: los anchos que recuerda el editor (`<col style="width: Npx">`, o el `data-colwidth` de las
     * celdas), o todas iguales.
     *
     * @return list<float>
     */
    private function widths(\DOMElement $table, int $columns): array
    {
        $px = [];
        foreach ($table->getElementsByTagName('col') as $col) {
            $style = $this->style($col->getAttribute('style'));
            $px[]  = isset($style['width']) ? (float) $style['width'] : 0.0;
        }
        if (\count($px) !== $columns || \in_array(0.0, $px, true)) {
            // Los anchos de la primera fila (una celda combinada da uno por cada columna que cubre).
            $px = [];
            $tr = $table->getElementsByTagName('tr')->item(0);
            if ($tr !== null) {
                foreach ($tr->childNodes as $td) {
                    if ($td instanceof \DOMElement && $td->hasAttribute('data-colwidth')) {
                        foreach (explode(',', $td->getAttribute('data-colwidth')) as $w) {
                            $px[] = (float) $w;
                        }
                    }
                }
            }
        }
        if (\count($px) !== $columns || \in_array(0.0, $px, true)) {
            return array_fill(0, $columns, 1 / $columns);
        }
        $sum = array_sum($px);

        return array_map(static fn (float $w): float => $w / $sum, $px);
    }

    /**
     * @param array{bold?: bool, italic?: bool, underline?: bool, color?: ?string, size?: ?float} $state
     *
     * @return list<Run>
     */
    private function runs(\DOMNode $node, array $state, bool $topLevel = false): array
    {
        if ($node instanceof \DOMText) {
            return $this->textRuns(preg_replace('/\s+/u', ' ', $node->textContent) ?? '', $state, $topLevel);
        }
        if (!$node instanceof \DOMElement) {
            return [];
        }
        if ($node->tagName === 'br') {
            return [new Run(Run::BREAK)];
        }
        if ($node->tagName === 'table') {
            // Una tabla dentro de un párrafo (el HTML los anida de forma rara): solo se toma su texto.
            return $this->textRuns(trim($node->textContent), $state, $topLevel);
        }

        $style              = $this->style($node->getAttribute('style'));
        $state['bold']      = ($state['bold'] ?? false) || \in_array($node->tagName, ['strong', 'b'], true) || ($style['font-weight'] ?? '') === 'bold';
        $state['italic']    = ($state['italic'] ?? false) || \in_array($node->tagName, ['em', 'i'], true) || ($style['font-style'] ?? '') === 'italic';
        $state['underline'] = ($state['underline'] ?? false) || $node->tagName === 'u';
        if (isset($style['color']) && $this->colour($style['color']) !== null) {
            $state['color'] = $this->colour($style['color']);
        }
        if (isset($style['font-size'])) {
            $state['size'] = $this->points($style['font-size']) ?? ($state['size'] ?? null);
        }

        $runs = [];
        foreach ($node->childNodes as $child) {
            array_push($runs, ...$this->runs($child, $state));
        }

        return $runs;
    }

    /**
     * @param array{bold?: bool, italic?: bool, underline?: bool, color?: ?string, size?: ?float} $state
     *
     * @return list<Run>
     */
    private function textRuns(string $text, array $state, bool $trim): array
    {
        if ($trim && trim($text) === '') {
            return [];
        }
        $runs = [];
        foreach (preg_split('/(\{page\}|\{pages\}|\{logo\}|\{logo2\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            $runs[] = new Run(self::FIELDS[$piece] ?? Run::TEXT, isset(self::FIELDS[$piece]) ? '' : $piece, $state['bold'] ?? false, $state['italic'] ?? false, $state['underline'] ?? false, $state['color'] ?? null, $state['size'] ?? null);
        }

        return $runs;
    }

    /** @return 'left'|'center'|'right'|'justify' */
    private function align(\DOMElement $p): string
    {
        return match ($this->style($p->getAttribute('style'))['text-align'] ?? 'left') {
            'center'  => 'center',
            'right'   => 'right',
            'justify' => 'justify',
            default   => 'left',
        };
    }

    /** @return array<string, string> */
    private function style(string $style): array
    {
        $map = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (\count($parts) === 2) {
                $map[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
        }

        return $map;
    }

    /** Un color CSS como seis cifras hexadecimales (sin '#'): #rgb, #rrggbb y rgb(r, g, b); null si es otra cosa. */
    private function colour(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{6})$/', $value, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m) === 1) {
            return $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/', $value, $m) === 1) {
            return \sprintf('%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
        }

        return null;
    }

    /** Un tamaño de letra en puntos (admite pt, px, em y %: los dos últimos sobre una base de 10 pt). */
    private function points(string $value): ?float
    {
        if (preg_match('/^(\d+(?:\.\d+)?)(pt|px|em|rem|%)$/', trim($value), $m) !== 1) {
            return null;
        }
        $n = (float) $m[1];

        return match ($m[2]) {
            'pt'        => $n,
            'px'        => $n * 0.75,
            'em', 'rem' => $n * 10,
            default     => $n / 10,
        };
    }

    /** @param array<string, string> $style una celda tiene líneas salvo que diga `border: none` */
    private function hasBorder(array $style): bool
    {
        $border = $style['border'] ?? ($style['border-top'] ?? '');

        return $border !== '' && !str_starts_with($border, 'none') && !str_starts_with($border, '0');
    }

    /** @param array<string, Image> $images */
    private function pdfTable(Table $table, array $images, float $contentCm): string
    {
        $rows = array_fill(0, $table->rows, '');
        foreach ($table->cells as $cell) {
            $style   = ['padding: 3px 5px'];
            $style[] = $cell->border ? 'border: 0.5pt solid #555555' : 'border: none';
            if ($cell->background !== null) {
                $style[] = 'background-color: #' . $cell->background;
            }
            $style[] = 'vertical-align: ' . ($cell->valign ?? 'middle');
            // El ancho de las columnas que cubre: mPDF mide una tabla por lo que tiene dentro salvo que cada celda diga cuánto mide (un
            // <col> no basta cuando hay celdas combinadas), así que las columnas de los logotipos conservan su ancho con o sin logotipo.
            $style[] = 'width: ' . $this->n(array_sum(\array_slice($table->widths, $cell->col, $cell->colspan)) * 100) . '%';
            // mPDF alinea el texto de una celda por la celda, no por sus párrafos: la del primer párrafo es la de la celda.
            $style[] = 'text-align: ' . ($cell->paragraphs[0]->align ?? 'left');
            $content = '';
            // Lo que tiene la celda para un logotipo: su parte del ancho, menos el relleno (5 px a cada lado).
            $room = array_sum(\array_slice($table->widths, $cell->col, $cell->colspan)) * $contentCm - 0.4;
            foreach ($cell->paragraphs as $p) {
                $content .= $this->pdfParagraph($p, $images, $room);
            }
            $rows[$cell->row] .= '<td' . ($cell->colspan > 1 ? ' colspan="' . $cell->colspan . '"' : '') . ($cell->rowspan > 1 ? ' rowspan="' . $cell->rowspan . '"' : '')
                . ' style="' . implode('; ', $style) . '">' . $content . '</td>';
        }

        $cols = '';
        foreach ($table->widths as $w) {
            // El atributo: mPDF no hace caso del ancho en el estilo de un <col>.
            $cols .= '<col width="' . $this->n($w * 100) . '%">';
        }
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>' . $row . '</tr>';
        }

        return '<table style="width: 100%; border-collapse: collapse; table-layout: fixed;">' . $cols . $body . '</table>';
    }

    /** @param array<string, Image> $images */
    private function pdfParagraph(Paragraph $p, array $images, float $roomCm): string
    {
        $html = '';
        foreach ($p->runs as $run) {
            $html .= $this->pdfRun($run, $images, $roomCm);
        }

        return '<p style="margin: 0; text-align: ' . $p->align . ';">' . ($html === '' ? '&nbsp;' : $html) . '</p>';
    }

    /** @param array<string, Image> $images */
    private function pdfRun(Run $run, array $images, float $roomCm): string
    {
        if ($run->kind === Run::BREAK) {
            return '<br>';
        }
        if ($run->isImage()) {
            $image = $images[$run->kind] ?? null;
            if ($image === null) {
                return '';
            }
            [$w, $h] = $image->sizeCm($roomCm);

            return '<img src="data:' . $image->mime . ';base64,' . base64_encode($image->content) . '" style="width: ' . $this->n($w * 10) . 'mm; height: ' . $this->n($h * 10) . 'mm;">';
        }
        $text = match ($run->kind) {
            Run::PAGE  => '{PAGENO}',
            Run::PAGES => '{nbpg}',
            default    => htmlspecialchars($run->text, ENT_QUOTES),
        };
        $style = [];
        if ($run->bold) {
            $style[] = 'font-weight: bold';
        }
        if ($run->italic) {
            $style[] = 'font-style: italic';
        }
        if ($run->underline) {
            $style[] = 'text-decoration: underline';
        }
        if ($run->color !== null) {
            $style[] = 'color: #' . $run->color;
        }
        if ($run->size !== null) {
            $style[] = 'font-size: ' . $this->n($run->size) . 'pt';
        }

        return $style === [] ? $text : '<span style="' . implode('; ', $style) . '">' . $text . '</span>';
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
