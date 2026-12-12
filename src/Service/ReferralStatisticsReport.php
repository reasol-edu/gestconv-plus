<?php

declare(strict_types=1);

namespace App\Service;

/**
 * El informe de ocupación de los destinos de expulsión en un rango de fechas, a partir de las visitas que quien atiende anotó: cuántos
 * alumnos pasaron por cada destino, cuántos no se presentaron, cuánto tiempo estuvieron y quiénes repiten más.
 */
final readonly class ReferralStatisticsReport
{
    /**
     * @param list<array{post: string, attended: int, students: int, noShows: int, averageMinutes: ?int, peak: int}> $byPost por destino, por nombre
     * @param list<string>                                       $months       meses con visitas, «Y-m», del más antiguo al más reciente
     * @param array<string, array<string, int>>                  $byPostMonth  destino → mes → alumnos que asistieron
     * @param list<array{name: string, attended: int, noShows: int}> $topStudents los que más han pasado, con un mínimo de dos visitas
     * @param list<array{date: string, post: string, attended: int, students: int, noShows: int}> $byDay por día y destino
     */
    public function __construct(
        public int $attended,
        public int $students,
        public int $noShows,
        public ?int $averageMinutes,
        public array $byPost,
        public array $months,
        public array $byPostMonth,
        public array $topStudents,
        public array $byDay,
    ) {}

    public function isEmpty(): bool
    {
        return $this->attended === 0 && $this->noShows === 0;
    }

    /** El porcentaje de alumnos esperados y anotados que no se presentaron (0 si no hay ninguno). */
    public function noShowPercent(): int
    {
        $total = $this->attended + $this->noShows;

        return $total === 0 ? 0 : (int) round(100 * $this->noShows / $total);
    }
}
