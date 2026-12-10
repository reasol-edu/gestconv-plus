<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PrintableCalendar;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Las fechas destacadas del generador de calendarios fuera del PDF, como {@see PrintableCalendarSequenceForm} con las secuencias:
 * las filas del formulario (leer, validar, volver a mostrar), los datos de un calendario existente (duplicar, exportar), el JSON
 * de exportación e importación y guardarlas (crear o conciliar al editar).
 *
 * @phpstan-type DateRow array{id: string, date: string, color: string, description: string}
 * @phpstan-type ParsedDate array{id: ?string, date: \DateTimeImmutable, color: string, description: string}
 */
final class PrintableCalendarDateForm
{
    public const string DEFAULT_COLOR = '#a7f3d0';

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {}

    /** @return DateRow */
    public function blankRow(): array
    {
        return ['id' => '', 'date' => '', 'color' => self::DEFAULT_COLOR, 'description' => ''];
    }

    /** @return list<DateRow> */
    public function rowsFor(PrintableCalendar $calendar): array
    {
        $rows = [];
        foreach ($calendar->getDates() as $date) {
            $rows[] = [
                'id'          => $date->getId()->toRfc4122(),
                'date'        => $date->getDate()->format('Y-m-d'),
                'color'       => $date->getColor(),
                'description' => $date->getDescription(),
            ];
        }

        return $rows;
    }

    /**
     * Las filas enviadas: las que se vuelven a mostrar, las válidas ya convertidas y el error (uno para todas). Una fecha repetida
     * en varias filas comparte un solo color de fondo: el de la primera.
     *
     * @param array<array-key, mixed> $raw
     * @return array{0: list<DateRow>, 1: list<ParsedDate>, 2: array<string, string>}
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
            $row = [
                'id'          => \is_string($entry['id'] ?? null) ? $entry['id'] : '',
                'date'        => \is_string($entry['date'] ?? null) ? $entry['date'] : '',
                'color'       => \is_string($entry['color'] ?? null) ? $entry['color'] : '',
                'description' => \is_string($entry['description'] ?? null) ? trim($entry['description']) : '',
            ];
            if (($entry['remove'] ?? '') === '1' || ($row['date'] === '' && $row['description'] === '')) {
                continue;
            }
            $rows[] = $row;
            $date   = PrintableCalendarInput::parseDate($row['date']);
            if ($date === null || $row['description'] === '' || !PrintableCalendarInput::validColor($row['color'])) {
                $errors['dates'] = $this->translator->trans('form.error.dates', [], 'utilities');

                continue;
            }
            $parsed[] = ['id' => $row['id'] !== '' ? $row['id'] : null, 'date' => $date, 'color' => $row['color'], 'description' => $row['description']];
        }

        $colorByDate = [];
        foreach ($parsed as $entry) {
            $colorByDate[$entry['date']->format('Y-m-d')] ??= $entry['color'];
        }
        foreach ($parsed as &$entry) {
            $entry['color'] = $colorByDate[$entry['date']->format('Y-m-d')];
        }
        unset($entry);
        foreach ($rows as &$row) {
            if ($row['date'] !== '' && isset($colorByDate[$row['date']])) {
                $row['color'] = $colorByDate[$row['date']];
            }
        }
        unset($row);

        return [$rows, $parsed, $errors];
    }

    /** @return list<ParsedDate> */
    public function dataFromCalendar(PrintableCalendar $calendar): array
    {
        $dates = [];
        foreach ($calendar->getDates() as $date) {
            $dates[] = ['id' => null, 'date' => $date->getDate(), 'color' => $date->getColor(), 'description' => $date->getDescription()];
        }

        return $dates;
    }

    /**
     * @param list<ParsedDate> $dates
     * @return list<array{date: string, color: string, description: string}>
     */
    public function exportPayload(array $dates): array
    {
        return array_map(static fn (array $d): array => [
            'date'        => $d['date']->format('Y-m-d'),
            'color'       => $d['color'],
            'description' => $d['description'],
        ], $dates);
    }

    /**
     * Las fechas de un fichero importado, validadas desde cero; null si alguna no es válida.
     *
     * @return list<ParsedDate>|null
     */
    public function parseImport(mixed $raw): ?array
    {
        $dates = [];
        foreach (\is_array($raw) ? $raw : [] as $entry) {
            if (!\is_array($entry)) {
                return null;
            }
            $date  = PrintableCalendarInput::importDate($entry['date'] ?? null);
            $color = PrintableCalendarInput::importColor($entry['color'] ?? null);
            $desc  = \is_string($entry['description'] ?? null) ? trim($entry['description']) : '';
            if (!$date instanceof \DateTimeImmutable || !\is_string($color) || $desc === '' || mb_strlen($desc) > 255) {
                return null;
            }
            $dates[] = ['id' => null, 'date' => $date, 'color' => $color, 'description' => $desc];
        }

        return $dates;
    }

    /** @param list<ParsedDate> $dates */
    public function apply(PrintableCalendar $calendar, array $dates): void
    {
        foreach ($dates as $entry) {
            $calendar->addDate($entry['date'], $entry['color'], $entry['description']);
        }
    }

    /**
     * Al editar: actualiza las fechas que siguen (por id), añade las nuevas y quita las que ya no están.
     *
     * @param list<ParsedDate> $dates
     */
    public function reconcile(PrintableCalendar $calendar, array $dates): void
    {
        $existing = [];
        foreach ($calendar->getDates() as $date) {
            $existing[$date->getId()->toRfc4122()] = $date;
        }
        $kept = [];
        foreach ($dates as $entry) {
            if ($entry['id'] !== null && isset($existing[$entry['id']])) {
                $existing[$entry['id']]->setDate($entry['date'])->setColor($entry['color'])->setDescription($entry['description']);
                $kept[$entry['id']] = true;
            } else {
                $calendar->addDate($entry['date'], $entry['color'], $entry['description']);
            }
        }
        foreach ($existing as $id => $row) {
            if (!isset($kept[$id])) {
                $calendar->removeDate($row);
            }
        }
    }
}
