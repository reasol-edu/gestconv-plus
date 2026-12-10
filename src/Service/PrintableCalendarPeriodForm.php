<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PrintableCalendar;
use App\Entity\PrintableCalendarPeriod;
use App\Entity\PrintableCalendarPeriodMode;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Los periodos del generador de calendarios fuera del PDF, como {@see PrintableCalendarSequenceForm} con las secuencias: las filas
 * del formulario (leer, validar, volver a mostrar), los datos de un calendario existente (duplicar, exportar), el JSON de
 * exportación e importación y guardarlos (crear o conciliar al editar).
 *
 * Un periodo va de una fecha a otra, o empieza (o acaba) en una fecha y dura unas horas repartidas por día de la semana: según
 * el modo, solo cuentan unos campos u otros.
 *
 * @phpstan-type PeriodRow array{id: string, description: string, color: string, showJourneySummary: string, compactJourneySummary: string, showHours: string, mode: string, startDate: string, endDate: string, totalHours: string, mondayHours: string, tuesdayHours: string, wednesdayHours: string, thursdayHours: string, fridayHours: string}
 * @phpstan-type ParsedPeriod array{id: ?string, description: string, color: string, showJourneySummary: bool, compactJourneySummary: bool, showHours: bool, mode: PrintableCalendarPeriodMode, startDate: ?\DateTimeImmutable, endDate: ?\DateTimeImmutable, totalHours: ?float, weekdayHours: array<int, ?float>}
 */
final class PrintableCalendarPeriodForm
{
    public const string DEFAULT_COLOR = '#c7d2fe';

    private const array NO_HOURS = [1 => null, 2 => null, 3 => null, 4 => null, 5 => null];

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {}

    /** @return PeriodRow */
    public function blankRow(): array
    {
        return [
            'id' => '', 'description' => '', 'color' => self::DEFAULT_COLOR, 'showJourneySummary' => '', 'compactJourneySummary' => '',
            'showHours' => '1', 'mode' => PrintableCalendarPeriodMode::DateRange->value, 'startDate' => '', 'endDate' => '',
            'totalHours' => '', 'mondayHours' => '', 'tuesdayHours' => '', 'wednesdayHours' => '', 'thursdayHours' => '', 'fridayHours' => '',
        ];
    }

    /** @return list<PeriodRow> */
    public function rowsFor(PrintableCalendar $calendar): array
    {
        $rows = [];
        foreach ($calendar->getPeriods() as $period) {
            $rows[] = [
                'id'                    => $period->getId()->toRfc4122(),
                'description'           => $period->getDescription(),
                'color'                 => $period->getColor(),
                'showJourneySummary'    => $period->isShowJourneySummary() ? '1' : '',
                'compactJourneySummary' => $period->isCompactJourneySummary() ? '1' : '',
                'showHours'             => $period->isShowHours() ? '1' : '',
                'mode'                  => $period->getMode()->value,
                'startDate'             => $period->getStartDate()?->format('Y-m-d') ?? '',
                'endDate'               => $period->getEndDate()?->format('Y-m-d') ?? '',
                'totalHours'            => PrintableCalendarInput::number($period->getTotalHours()),
                'mondayHours'           => PrintableCalendarInput::number($period->getMondayHours()),
                'tuesdayHours'          => PrintableCalendarInput::number($period->getTuesdayHours()),
                'wednesdayHours'        => PrintableCalendarInput::number($period->getWednesdayHours()),
                'thursdayHours'         => PrintableCalendarInput::number($period->getThursdayHours()),
                'fridayHours'           => PrintableCalendarInput::number($period->getFridayHours()),
            ];
        }

        return $rows;
    }

    /**
     * Las filas enviadas: las que se vuelven a mostrar, las válidas ya convertidas y el error (uno para todas).
     *
     * @param array<array-key, mixed> $raw
     * @return array{0: list<PeriodRow>, 1: list<ParsedPeriod>, 2: array<string, string>}
     */
    public function read(array $raw): array
    {
        $rows   = [];
        $parsed = [];
        $errors = [];
        foreach ($raw as $entry) {
            if (!\is_array($entry)) {
                continue;
            }
            $text = static fn (string $key, string $default = ''): string => \is_string($entry[$key] ?? null) ? $entry[$key] : $default;
            $flag = static fn (string $key): string => ($entry[$key] ?? '') === '1' ? '1' : '';
            $row  = [
                'id'                    => $text('id'),
                'description'           => trim($text('description')),
                'color'                 => $text('color', self::DEFAULT_COLOR),
                'showJourneySummary'    => $flag('showJourneySummary'),
                'compactJourneySummary' => $flag('compactJourneySummary'),
                'showHours'             => $flag('showHours'),
                'mode'                  => $text('mode'),
                'startDate'             => $text('startDate'),
                'endDate'               => $text('endDate'),
                'totalHours'            => $text('totalHours'),
                'mondayHours'           => $text('mondayHours'),
                'tuesdayHours'          => $text('tuesdayHours'),
                'wednesdayHours'        => $text('wednesdayHours'),
                'thursdayHours'         => $text('thursdayHours'),
                'fridayHours'           => $text('fridayHours'),
            ];
            if (($entry['remove'] ?? '') === '1' || ($row['description'] === '' && $row['id'] === '')) {
                continue;
            }
            $rows[] = $row;

            $mode         = PrintableCalendarPeriodMode::tryFrom($row['mode']);
            $weekdayHours = [];
            foreach (PrintableCalendarInput::WEEKDAY_KEYS as $iso => $key) {
                $weekdayHours[$iso] = PrintableCalendarInput::parseNumber($row[$key]);
            }
            $period = $mode === null || $row['description'] === '' || !PrintableCalendarInput::validColor($row['color'])
                ? null
                : $this->build(
                    $row['id'] !== '' ? $row['id'] : null,
                    $row['description'],
                    $row['color'],
                    $mode,
                    PrintableCalendarInput::parseDate($row['startDate']),
                    PrintableCalendarInput::parseDate($row['endDate']),
                    PrintableCalendarInput::parseNumber($row['totalHours']),
                    $weekdayHours,
                    $row['showJourneySummary'] === '1',
                    $row['showJourneySummary'] === '1' && $row['compactJourneySummary'] === '1',
                    $row['showHours'] === '1',
                );
            if ($period === null) {
                $errors['periods'] = $this->translator->trans('form.error.periods', [], 'utilities');

                continue;
            }
            $parsed[] = $period;
        }

        return [$rows, $parsed, $errors];
    }

    /** @return list<ParsedPeriod> */
    public function dataFromCalendar(PrintableCalendar $calendar): array
    {
        return array_values(array_map(static fn (PrintableCalendarPeriod $period): array => [
            'id'                    => null,
            'description'           => $period->getDescription(),
            'color'                 => $period->getColor(),
            'showJourneySummary'    => $period->isShowJourneySummary(),
            'compactJourneySummary' => $period->isCompactJourneySummary(),
            'showHours'             => $period->isShowHours(),
            'mode'                  => $period->getMode(),
            'startDate'             => $period->getStartDate(),
            'endDate'               => $period->getEndDate(),
            'totalHours'            => $period->getTotalHours(),
            'weekdayHours'          => $period->weekdayHours(),
        ], $calendar->getPeriods()->toArray()));
    }

    /**
     * @param list<ParsedPeriod> $periods
     * @return list<array<string, mixed>>
     */
    public function exportPayload(array $periods): array
    {
        return array_map(static function (array $p): array {
            $payload = [
                'description'           => $p['description'],
                'color'                 => $p['color'],
                'showJourneySummary'    => $p['showJourneySummary'],
                'compactJourneySummary' => $p['compactJourneySummary'],
                'showHours'             => $p['showHours'],
                'mode'                  => $p['mode']->value,
                'startDate'             => $p['startDate']?->format('Y-m-d'),
                'endDate'               => $p['endDate']?->format('Y-m-d'),
                'totalHours'            => $p['totalHours'],
            ];
            foreach (PrintableCalendarInput::WEEKDAY_KEYS as $iso => $key) {
                $payload[$key] = $p['weekdayHours'][$iso];
            }

            return $payload;
        }, $periods);
    }

    /**
     * Los periodos de un fichero importado, validados desde cero; null si alguno no es válido. `$defaultShowHours` es el antiguo
     * ajuste de «mostrar horas» de todo el calendario, que traen los ficheros exportados antes de que pasara a cada periodo.
     *
     * @return list<ParsedPeriod>|null
     */
    public function parseImport(mixed $raw, bool $defaultShowHours): ?array
    {
        $periods = [];
        foreach (\is_array($raw) ? $raw : [] as $entry) {
            if (!\is_array($entry)) {
                return null;
            }
            $desc  = \is_string($entry['description'] ?? null) ? trim($entry['description']) : '';
            $color = PrintableCalendarInput::importColor($entry['color'] ?? null);
            $mode  = \is_string($entry['mode'] ?? null) ? PrintableCalendarPeriodMode::tryFrom($entry['mode']) : null;
            if ($desc === '' || mb_strlen($desc) > 255 || !\is_string($color) || $mode === null) {
                return null;
            }
            foreach (['showJourneySummary', 'compactJourneySummary', 'showHours'] as $flag) {
                if (isset($entry[$flag]) && !\is_bool($entry[$flag])) {
                    return null;
                }
            }

            $start        = PrintableCalendarInput::importDate($entry['startDate'] ?? null);
            $end          = PrintableCalendarInput::importDate($entry['endDate'] ?? null);
            $totalHours   = PrintableCalendarInput::importNumber($entry['totalHours'] ?? null);
            $weekdayHours = [];
            foreach (PrintableCalendarInput::WEEKDAY_KEYS as $iso => $key) {
                $weekdayHours[$iso] = PrintableCalendarInput::importNumber($entry[$key] ?? null);
            }
            if ($start === false || $end === false || $totalHours === false || \in_array(false, $weekdayHours, true)) {
                return null;
            }
            /** @var array<int, ?float> $weekdayHours */

            $period = $this->build(
                null,
                $desc,
                $color,
                $mode,
                $start,
                $end,
                $totalHours,
                $weekdayHours,
                ($entry['showJourneySummary'] ?? false) === true,
                ($entry['compactJourneySummary'] ?? false) === true,
                ($entry['showHours'] ?? $defaultShowHours) === true,
            );
            if ($period === null) {
                return null;
            }
            $periods[] = $period;
        }

        return $periods;
    }

    /** @param list<ParsedPeriod> $periods */
    public function apply(PrintableCalendar $calendar, array $periods): void
    {
        foreach ($periods as $entry) {
            $this->add($calendar, $entry);
        }
    }

    /**
     * Al editar: actualiza los periodos que siguen (por id), añade los nuevos, quita los que ya no están y deja el orden enviado.
     *
     * @param list<ParsedPeriod> $periods
     */
    public function reconcile(PrintableCalendar $calendar, array $periods): void
    {
        $existing = [];
        foreach ($calendar->getPeriods() as $period) {
            $existing[$period->getId()->toRfc4122()] = $period;
        }
        $kept = [];
        foreach ($periods as $position => $entry) {
            if ($entry['id'] !== null && isset($existing[$entry['id']])) {
                $period = $existing[$entry['id']];
                $period->setDescription($entry['description'])
                    ->setColor($entry['color'])
                    ->setShowJourneySummary($entry['showJourneySummary'])
                    ->setShowHours($entry['showHours'])
                    ->setCompactJourneySummary($entry['compactJourneySummary'])
                    ->setMode($entry['mode'])
                    ->setStartDate($entry['startDate'])
                    ->setEndDate($entry['endDate'])
                    ->setTotalHours($entry['totalHours'])
                    ->setMondayHours($entry['weekdayHours'][1])
                    ->setTuesdayHours($entry['weekdayHours'][2])
                    ->setWednesdayHours($entry['weekdayHours'][3])
                    ->setThursdayHours($entry['weekdayHours'][4])
                    ->setFridayHours($entry['weekdayHours'][5]);
                $kept[$entry['id']] = true;
            } else {
                $period = $this->add($calendar, $entry);
            }
            $period->setPosition($position);
        }
        foreach ($existing as $id => $period) {
            if (!isset($kept[$id])) {
                $calendar->removePeriod($period);
            }
        }
    }

    /**
     * Un periodo válido para su modo (de una fecha a otra; o desde/hasta una fecha con un total de horas y alguna hora en algún
     * día), con solo los campos que cuentan en ese modo; null si no lo es.
     *
     * @param array<int, ?float> $weekdayHours
     * @return ParsedPeriod|null
     */
    private function build(
        ?string $id,
        string $description,
        string $color,
        PrintableCalendarPeriodMode $mode,
        ?\DateTimeImmutable $start,
        ?\DateTimeImmutable $end,
        ?float $totalHours,
        array $weekdayHours,
        bool $showJourneySummary,
        bool $compactJourneySummary,
        bool $showHours,
    ): ?array {
        $hoursOk = $totalHours !== null && $totalHours > 0.0 && PrintableCalendarInput::hasPositiveHours($weekdayHours);
        $valid   = match ($mode) {
            PrintableCalendarPeriodMode::DateRange      => $start !== null && $end !== null && $end >= $start,
            PrintableCalendarPeriodMode::StartWithHours => $start !== null && $hoursOk,
            PrintableCalendarPeriodMode::EndWithHours   => $end !== null && $hoursOk,
        };
        if (!$valid) {
            return null;
        }

        return [
            'id'                    => $id,
            'description'           => $description,
            'color'                 => $color,
            'showJourneySummary'    => $showJourneySummary,
            'compactJourneySummary' => $compactJourneySummary,
            'showHours'             => $showHours,
            'mode'                  => $mode,
            'startDate'             => $mode === PrintableCalendarPeriodMode::EndWithHours ? null : $start,
            'endDate'               => $mode === PrintableCalendarPeriodMode::StartWithHours ? null : $end,
            'totalHours'            => $mode === PrintableCalendarPeriodMode::DateRange ? null : $totalHours,
            'weekdayHours'          => $mode === PrintableCalendarPeriodMode::DateRange ? self::NO_HOURS : $weekdayHours,
        ];
    }

    /** @param ParsedPeriod $entry */
    private function add(PrintableCalendar $calendar, array $entry): PrintableCalendarPeriod
    {
        return $calendar->addPeriod(
            $entry['description'],
            $entry['color'],
            $entry['showJourneySummary'],
            $entry['mode'],
            $entry['startDate'],
            $entry['endDate'],
            $entry['totalHours'],
            $entry['weekdayHours'][1],
            $entry['weekdayHours'][2],
            $entry['weekdayHours'][3],
            $entry['weekdayHours'][4],
            $entry['weekdayHours'][5],
            $entry['showHours'],
            $entry['compactJourneySummary'],
        );
    }
}
