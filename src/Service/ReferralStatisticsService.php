<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\ReferralStatus;
use App\Repository\StudentReferralRepository;

use function Symfony\Component\String\u;

/** Construye el informe de ocupación de los destinos de expulsión ({@see ReferralStatisticsReport}) a partir de las visitas anotadas. */
final class ReferralStatisticsService
{
    /** Cuántos alumnos salen en la lista de los que más pasan. */
    private const int TOP = 10;

    public function __construct(private readonly StudentReferralRepository $visits) {}

    public function build(AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): ReferralStatisticsReport
    {
        /** @var array<string, array{attended: int, noShows: int, students: array<string, true>, minutes: int, timed: int, perDay: array<string, int>}> $posts */
        $posts = [];
        /** @var array<string, array<string, int>> $byPostMonth */
        $byPostMonth = [];
        /** @var array<string, array{date: string, post: string, attended: int, students: array<string, true>, noShows: int}> $days */
        $days = [];
        /** @var array<string, array{name: string, attended: int, noShows: int}> $people */
        $people   = [];
        $students = [];
        $attended = $noShows = $minutes = $timed = 0;
        $months   = [];

        foreach ($this->visits->findInRange($year, $from, $to) as $visit) {
            $post    = $visit->getReferralPost()->getName();
            $student = $visit->getStudent();
            $sid     = $student->getId()->toRfc4122();
            $date    = $visit->getDate()->format('Y-m-d');
            $month   = substr($date, 0, 7);
            $absent  = $visit->getStatus() === ReferralStatus::NoShow;

            $posts[$post] ??= ['attended' => 0, 'noShows' => 0, 'students' => [], 'minutes' => 0, 'timed' => 0, 'perDay' => []];
            $days[$date . '|' . $post] ??= ['date' => $date, 'post' => $post, 'attended' => 0, 'students' => [], 'noShows' => 0];
            $people[$sid] ??= ['name' => $student->getName()->sortable(), 'attended' => 0, 'noShows' => 0];

            if ($absent) {
                ++$posts[$post]['noShows'];
                ++$days[$date . '|' . $post]['noShows'];
                ++$people[$sid]['noShows'];
                ++$noShows;
                continue;
            }

            $months[$month] = true;
            ++$posts[$post]['attended'];
            $posts[$post]['students'][$sid]             = true;
            $posts[$post]['perDay'][$date]              = ($posts[$post]['perDay'][$date] ?? 0) + 1;
            $byPostMonth[$post][$month]                 = ($byPostMonth[$post][$month] ?? 0) + 1;
            ++$days[$date . '|' . $post]['attended'];
            $days[$date . '|' . $post]['students'][$sid] = true;
            ++$people[$sid]['attended'];
            ++$attended;
            $students[$sid] = true;

            $arrived = $visit->getArrivedAt();
            $left    = $visit->getLeftAt();
            if ($arrived !== null && $left !== null && $left >= $arrived) {
                $span = intdiv($left->getTimestamp() - $arrived->getTimestamp(), 60);
                $posts[$post]['minutes'] += $span;
                ++$posts[$post]['timed'];
                $minutes += $span;
                ++$timed;
            }
        }

        ksort($posts);
        $byPost = [];
        foreach ($posts as $name => $data) {
            $byPost[] = [
                'post'           => $name,
                'attended'       => $data['attended'],
                'students'       => count($data['students']),
                'noShows'        => $data['noShows'],
                'averageMinutes' => $data['timed'] > 0 ? (int) round($data['minutes'] / $data['timed']) : null,
                'peak'           => $data['perDay'] === [] ? 0 : max($data['perDay']),
            ];
        }

        $months = array_keys($months);
        sort($months);

        $top = array_values(array_filter($people, static fn (array $p): bool => $p['attended'] + $p['noShows'] >= 2));
        usort($top, static fn (array $a, array $b): int => [$b['attended'], $b['noShows'], u($a['name'])->ascii()->lower()->toString()] <=> [$a['attended'], $a['noShows'], u($b['name'])->ascii()->lower()->toString()]);

        ksort($days);
        $byDay = array_values(array_map(static fn (array $d): array => [
            'date'     => $d['date'],
            'post'     => $d['post'],
            'attended' => $d['attended'],
            'students' => count($d['students']),
            'noShows'  => $d['noShows'],
        ], $days));

        return new ReferralStatisticsReport(
            $attended,
            count($students),
            $noShows,
            $timed > 0 ? (int) round($minutes / $timed) : null,
            $byPost,
            $months,
            $byPostMonth,
            array_slice($top, 0, self::TOP),
            $byDay,
        );
    }
}
