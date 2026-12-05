<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/** Un párrafo de un encabezado o un pie: sus tramos de texto y su alineación. */
final readonly class Paragraph
{
    /** @param list<Run> $runs */
    public function __construct(
        public array $runs,
        /** @var 'left'|'center'|'right'|'justify' */
        public string $align = 'left',
    ) {}
}
