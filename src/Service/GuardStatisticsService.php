<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Repository\GuardShiftRepository;

use function Symfony\Component\String\u;

/** Construye el informe de guardias realizadas ({@see GuardStatisticsReport}) a partir de los minutos anotados. */
final class GuardStatisticsService
{
    public function __construct(private readonly GuardShiftRepository $shifts) {}

    public function build(AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): GuardStatisticsReport
    {
        /** @var array<string, string> $postNames id del puesto → nombre */
        $postNames = [];
        /** @var array<string, array{name: string, total: int, byKind: array<string, int>, byMonth: array<string, int>, byMonthKind: array<string, array<string, int>>}> $teachers */
        $teachers = [];
        /** @var array<string, int> $byKind */
        $byKind = [];
        /** @var array<string, int> $byMonth */
        $byMonth = [];
        $total   = 0;

        foreach ($this->shifts->minutesByTeacherDayAndPost($year, $from, $to) as $row) {
            $kind  = $row['postId'] ?? GuardStatisticsReport::CLASS_KEY;
            $month = substr($row['date'], 0, 7);
            if ($row['postId'] !== null) {
                $postNames[$row['postId']] = (string) $row['postName'];
            }

            $teachers[$row['teacherId']] ??= ['name' => $row['lastName'] . ', ' . $row['firstName'], 'total' => 0, 'byKind' => [], 'byMonth' => [], 'byMonthKind' => []];
            $teachers[$row['teacherId']]['total'] += $row['minutes'];
            $teachers[$row['teacherId']]['byKind'][$kind] = ($teachers[$row['teacherId']]['byKind'][$kind] ?? 0) + $row['minutes'];
            $teachers[$row['teacherId']]['byMonth'][$month] = ($teachers[$row['teacherId']]['byMonth'][$month] ?? 0) + $row['minutes'];
            $teachers[$row['teacherId']]['byMonthKind'][$month][$kind] = ($teachers[$row['teacherId']]['byMonthKind'][$month][$kind] ?? 0) + $row['minutes'];

            $byKind[$kind]   = ($byKind[$kind] ?? 0) + $row['minutes'];
            $byMonth[$month] = ($byMonth[$month] ?? 0) + $row['minutes'];
            $total          += $row['minutes'];
        }

        // Columnas: primero las aulas y después los puestos que tienen minutos, por nombre.
        $kinds = [];
        if (isset($byKind[GuardStatisticsReport::CLASS_KEY])) {
            $kinds[] = ['key' => GuardStatisticsReport::CLASS_KEY, 'name' => null];
        }
        $posts = $postNames;
        asort($posts);
        foreach ($posts as $id => $name) {
            $kinds[] = ['key' => $id, 'name' => $name];
        }

        $months = array_keys($byMonth);
        sort($months);

        $stats = [];
        foreach ($teachers as $id => $data) {
            $stats[] = new GuardTeacherStats($id, $data['name'], $data['total'], $data['byKind'], $data['byMonth'], $data['byMonthKind']);
        }
        usort($stats, static fn (GuardTeacherStats $a, GuardTeacherStats $b): int => u($a->name)->ascii()->lower()->toString() <=> u($b->name)->ascii()->lower()->toString());

        return new GuardStatisticsReport($kinds, $months, $stats, $total, $byKind, $byMonth);
    }
}
