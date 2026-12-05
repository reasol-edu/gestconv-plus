<?php

declare(strict_types=1);

namespace App\Service\Pdf\Layout;

/** Un logotipo que dibujar en un encabezado o un pie: los bytes de un PNG o un JPEG y su tamaño en píxeles. */
final readonly class Image
{
    /** El logotipo se dibuja como mucho así de alto y así de ancho (centímetros): lo que cabe en una fila de un encabezado. */
    public const float MAX_HEIGHT_CM = 1.6;
    public const float MAX_WIDTH_CM  = 5.0;

    public function __construct(
        public string $content,
        /** @var 'image/png'|'image/jpeg' */
        public string $mime,
        public int $width,
        public int $height,
    ) {}

    public static function fromBytes(string $content): ?self
    {
        $info = @getimagesizefromstring($content);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        return match ($info['mime']) {
            'image/png'  => new self($content, 'image/png', $info[0], $info[1]),
            'image/jpeg' => new self($content, 'image/jpeg', $info[0], $info[1]),
            default      => null,
        };
    }

    /**
     * El tamaño al que se dibuja, conservando sus proporciones dentro de los límites — y del sitio que tiene: un logotipo en una celda
     * estrecha se reduce al ancho de la celda en vez de salirse.
     *
     * @param ?float $availableCm el ancho de la celda (o de la página) en la que va, si se sabe
     *
     * @return array{0: float, 1: float} ancho y alto en centímetros
     */
    public function sizeCm(?float $availableCm = null): array
    {
        $maxWidth = $availableCm === null ? self::MAX_WIDTH_CM : max(0.3, min(self::MAX_WIDTH_CM, $availableCm));
        $scale    = min(self::MAX_HEIGHT_CM / $this->height, $maxWidth / $this->width);

        return [round($this->width * $scale, 3), round($this->height * $scale, 3)];
    }
}
