<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/**
 * Una celda de una tabla de la cuadrícula: dónde empieza, cuántas columnas y filas ocupa y qué contiene. Las posiciones que cubre (a
 * su derecha y debajo) no son celdas propias.
 */
final readonly class Cell
{
    /** @param list<Paragraph> $paragraphs */
    public function __construct(
        public int $row,
        public int $col,
        public int $colspan,
        public int $rowspan,
        public array $paragraphs,
        /** @var ?string un color hexadecimal sin '#' */
        public ?string $background = null,
        public bool $border = true,
        /** @var ?string 'top'|'middle'|'bottom' */
        public ?string $valign = null,
    ) {}
}
