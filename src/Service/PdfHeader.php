<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Pdf\Layout\Image;
use App\Service\Pdf\Layout\Paragraph;
use App\Service\Pdf\Layout\Table;

/**
 * El encabezado y el pie de un PDF, ya con los marcadores de texto sustituidos (PdfHeaderBuilder): bloques de párrafos y tablas que
 * PdfRenderer dibuja con el ancho de la página (vertical o apaisada), con los logotipos y los campos de página de mPDF.
 *
 * `$minMarginTopMm` es el margen superior mínimo del contenido: el que fija el centro para que el texto no pise el membrete de su
 * plantilla PDF. Si el encabezado medido es más alto, el contenido empieza debajo de él.
 */
final readonly class PdfHeader
{
    /**
     * @param list<Paragraph|Table> $header
     * @param list<Paragraph|Table> $footer
     * @param array<string, Image>  $images los logotipos por marcador (`logo`, `logo2`)
     */
    public function __construct(
        public array $header,
        public array $footer,
        public array $images = [],
        public int $minMarginTopMm = 22,
    ) {}
}
