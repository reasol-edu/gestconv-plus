<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\UploadLimits;
use Twig\Attribute\AsTwigFunction;

/** Expone a las plantillas los límites de subida reales (los de la aplicación acotados por los de PHP). */
final class UploadLimitsExtension
{
    public function __construct(
        private readonly UploadLimits $limits,
    ) {}

    #[AsTwigFunction('upload_limits')]
    public function limits(): UploadLimits
    {
        return $this->limits;
    }
}
