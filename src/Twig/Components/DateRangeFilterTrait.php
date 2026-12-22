<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\DateInput;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\TwigComponent\Attribute\PostMount;

/**
 * Filtro por fechas plegable de un listado (plantilla `components/_date_range_filter.html.twig`): oculto de entrada, y al
 * ocultarlo deja de filtrar. Nunca hay un filtro de fechas puesto con el panel cerrado.
 *
 * Quien lo usa necesita PaginatedListTrait y las propiedades $centre, $clock (ClockInterface) y $tenantContext (TenantContext).
 */
trait DateRangeFilterTrait
{
    #[LiveProp(writable: true, url: true)]
    public string $dateFrom = '';

    #[LiveProp(writable: true, url: true)]
    public string $dateTo = '';

    #[LiveProp]
    public bool $datesOpen = false;

    /** Un enlace con fechas abre el panel; las que no son válidas se descartan. */
    #[PostMount]
    public function openDatesFromUrl(): void
    {
        $this->dateFrom  = DateInput::parse($this->dateFrom)?->format('Y-m-d') ?? '';
        $this->dateTo    = DateInput::parse($this->dateTo)?->format('Y-m-d') ?? '';
        $this->datesOpen = $this->hasDateFilter();
    }

    #[LiveAction]
    public function toggleDates(): void
    {
        $this->datesOpen = !$this->datesOpen;
        $this->dateFrom  = '';
        $this->dateTo    = '';
        $this->page      = 1;
    }

    /** Los mismos plazos que en los informes. */
    #[LiveAction]
    public function quickRange(#[LiveArg] string $range): void
    {
        $days = ['last_week' => 7, 'last_month' => 30, 'last_three_months' => 90, 'last_six_months' => 180, 'last_year' => 365][$range] ?? null;

        if ($days !== null) {
            $to   = $this->clock->now();
            $from = $to->modify('-' . $days . ' days');
        } else {
            $year = $range === 'whole_year' ? $this->tenantContext->getViewYear($this->centre) : null;
            if ($year === null) {
                return;
            }
            $from = $year->getStartDate();
            $to   = $year->getEndDate();
        }

        $this->dateFrom  = $from->format('Y-m-d');
        $this->dateTo    = $to->format('Y-m-d');
        $this->datesOpen = true;
        $this->page      = 1;
    }

    private function hasDateFilter(): bool
    {
        return $this->dateFrom !== '' || $this->dateTo !== '';
    }
}
