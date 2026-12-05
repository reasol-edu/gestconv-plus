<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\EducationalCentre;
use App\Service\AppSettingsInterface;
use App\Service\PdfHeaderBuilder;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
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
        private readonly PdfHeaderBuilder $headers,
        private readonly TranslatorInterface $translator,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('doc_layout_sample', $this->sample(...)),
            // El encabezado o pie de fábrica de un ajuste, con los textos traducidos (no se guarda en la base de datos).
            new TwigFunction('doc_layout_default', $this->headers->defaultFor(...)),
        ];
    }

    /** @return array<string, string> marcador => texto; `logo` y `logo2` son la dirección de la imagen ('' si no hay) */
    public function sample(string $scope, ?EducationalCentre $centre = null): array
    {
        $now    = $this->clock->now();
        $centre = $scope === 'centre' ? $centre : null;

        $sample = [
            'title'         => $this->translator->trans('pdf.incident_report.title', [], 'admin'),
            'centre_name'   => $centre?->getName() ?? $this->translator->trans('layout.sample.centre_name', [], 'settings'),
            'city'          => $centre?->getCity() ?? $this->translator->trans('layout.sample.city', [], 'settings'),
            // Sin centro (los ajustes globales), el curso que va de septiembre a septiembre alrededor de hoy.
            'academic_year' => $centre?->getActiveAcademicYear()?->getName() ?? (static fn (int $y): string => $y . '-' . ($y + 1))((int) $now->format('Y') - ((int) $now->format('n') < 9 ? 1 : 0)),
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
