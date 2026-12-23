<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\EducationalCentre;
use App\Service\Feature;
use App\Service\FeatureToggle;
use Twig\Attribute\AsTwigFunction;

/** `feature_enabled('exits'|'absences'|'daily_notes'|'sanction_tasks')`: oculta enlaces y bloques de las secciones desactivadas. */
final class FeatureExtension
{
    public function __construct(
        private readonly FeatureToggle $features,
    ) {}

    #[AsTwigFunction('feature_enabled')]
    public function isEnabled(string $feature): bool
    {
        return $this->features->isEnabled(Feature::from($feature));
    }

    /** Para pantallas de un centro que no tiene por qué ser el seleccionado (p. ej. el de un administrador global). */
    #[AsTwigFunction('feature_enabled_for')]
    public function isEnabledFor(string $feature, EducationalCentre $centre): bool
    {
        return $this->features->isEnabledForCentre(Feature::from($feature), $centre);
    }
}
