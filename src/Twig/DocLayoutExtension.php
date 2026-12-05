<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\EducationalCentre;
use App\Service\AppSettingsInterface;
use App\Service\PdfHeaderBuilder;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `doc_layout_sample()`: lo que dice cada marcador del encabezado o el pie en la vista previa del editor, según de quién son los
 * documentos que se configuran: los de la plataforma (`global`: un centro de ejemplo y sus logotipos) o los de un centro (`centre`: su
 * nombre, localidad, curso y logotipos — los suyos o, si no, los de la plataforma).
 */
final class DocLayoutExtension extends AbstractExtension
{
    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $clock,
    ) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('doc_layout_sample', $this->sample(...))];
    }

    /** @return array<string, string> marcador => texto; `logo` y `logo2` son la dirección de la imagen ('' si no hay) */
    public function sample(string $scope, ?EducationalCentre $centre = null): array
    {
        $now    = $this->clock->now();
        $centre = $scope === 'centre' ? $centre : null;

        $sample = [
            'title'         => 'Informe de parte de convivencia',
            'centre_name'   => $centre?->getName() ?? 'IES Nombre del centro',
            'city'          => $centre?->getCity() ?? 'Localidad',
            'academic_year' => $centre?->getActiveAcademicYear()?->getName() ?? '2026-2027',
            'current_date'  => $now->format('d/m/Y'),
            'current_time'  => $now->format('H:i'),
            'page'          => '1',
            'pages'         => '3',
        ];
        foreach (PdfHeaderBuilder::LOGOS as $token => $key) {
            $sample[$token] = $this->logoUrl($key, $centre);
        }

        return $sample;
    }

    /** La dirección del logotipo como lo verían los documentos, '' si no hay (mejor que una imagen rota). */
    private function logoUrl(string $key, ?EducationalCentre $centre): string
    {
        if ($centre === null) {
            $value = $this->settings->getGlobal($key);

            return \is_string($value) && $value !== '' ? $this->urls->generate('app_admin_settings_image_view', ['key' => $key]) : '';
        }

        return $this->settings->getFileForCentre($key, $centre) !== null
            ? $this->urls->generate('app_settings_image_effective', ['centreId' => $centre->getId()->toRfc4122(), 'key' => $key])
            : '';
    }
}
