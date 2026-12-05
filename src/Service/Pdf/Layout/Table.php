<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/** Una tabla de un encabezado o un pie como cuadrícula: la parte del ancho de cada columna y las celdas (cada una en su fila y columna). */
final readonly class Table
{
    /**
     * @param list<float> $widths la parte del ancho de cada columna (suman 1)
     * @param list<Cell>  $cells  en orden de lectura
     */
    public function __construct(
        public array $widths,
        public int $rows,
        public array $cells,
    ) {}
}
