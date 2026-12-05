<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/**
 * Un tramo de texto de un encabezado o un pie con un mismo formato, o una de las cosas que no son texto: un salto de línea, el número
 * de página ({page}), el total de páginas ({pages}) o un logotipo ({logo}, {logo2}).
 */
final readonly class Run
{
    public const string TEXT  = 'text';
    public const string BREAK = 'break';
    public const string PAGE  = 'page';
    public const string PAGES = 'pages';
    /** El logotipo del centro ({logo}) y el de la administración educativa ({logo2}): imágenes, dibujadas donde están. */
    public const string LOGO  = 'logo';
    public const string LOGO2 = 'logo2';

    public function __construct(
        public string $kind,
        public string $text = '',
        public bool $bold = false,
        public bool $italic = false,
        public bool $underline = false,
        /** @var ?string un color hexadecimal sin '#' */
        public ?string $color = null,
        /** @var ?float el tamaño en puntos; null es el del documento */
        public ?float $size = null,
    ) {}

    public function isImage(): bool
    {
        return $this->kind === self::LOGO || $this->kind === self::LOGO2;
    }
}
