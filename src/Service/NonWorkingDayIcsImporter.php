<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\NonWorkingDay;
use App\Repository\NonWorkingDayRepository;
use Doctrine\ORM\EntityManagerInterface;
use ICal\Event;
use ICal\ICal;

class NonWorkingDayIcsImporter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NonWorkingDayRepository $nonWorkingDays,
    ) {}

    /** @return array{new: int, existing: int} */
    public function import(string $filePath, AcademicYear $year): array
    {
        $iCal = new ICal($filePath);

        $new      = 0;
        $existing = 0;
        $seen     = [];

        foreach ($iCal->events() as $event) {
            if (!$event instanceof Event || ($start = self::text($event->dtstart)) === null) {
                continue;
            }

            $description = trim(self::text($event->description) ?? self::text($event->summary) ?? '');

            foreach ($this->daysOf($iCal, $start, self::text($event->dtend)) as $date) {
                $dateKey = $date->format('Y-m-d');
                if (isset($seen[$dateKey]) || $this->nonWorkingDays->findByAcademicYearAndDate($year, $date) !== null) {
                    $existing++;
                    continue;
                }

                $seen[$dateKey] = true;

                $nonWorkingDay = (new NonWorkingDay())
                    ->setDate($date)
                    ->setDescription($description !== '' ? $description : null)
                    ->setAcademicYear($year);

                $this->em->persist($nonWorkingDay);
                $new++;
            }
        }

        $this->em->flush();

        return ['new' => $new, 'existing' => $existing];
    }

    /** La biblioteca declara como cadenas todos los campos de un evento, pero los que no trae el fichero están a nulo. */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Los días que ocupa un evento. En iCalendar el final no se incluye: «del 23 al 7» termina el día 8 (o a medianoche). De uno de
     * varios días no se guardan los fines de semana, que ya son no lectivos.
     *
     * @return list<\DateTimeImmutable>
     */
    private function daysOf(ICal $iCal, string $start, ?string $end): array
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());
        $read     = static function (string $value) use ($iCal, $timezone): \DateTimeImmutable {
            $date = $iCal->iCalDateToDateTime($value, true);
            if ($date === false) {
                throw new \UnexpectedValueException('Invalid iCal date format.');
            }

            // Un día sin hora no es un instante: no se cambia de zona.
            return preg_match('/\d{8}T\d{6}/', $value) === 1
                ? $date->setTimezone($timezone)
                : new \DateTimeImmutable($date->format('Y-m-d'), $timezone);
        };

        $startsAt = $read($start);
        $first    = $startsAt->setTime(0, 0);
        $endsAt   = $end !== null ? $read($end) : $startsAt;
        $last     = $endsAt > $startsAt ? $endsAt->modify('-1 second')->setTime(0, 0) : $first;

        // Un curso no tiene más de un año: un evento mal cerrado no llena la base de datos.
        $last = min($last, $first->modify('+1 year'));

        $days = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            if ($first == $last || (int) $day->format('N') < 6) {
                $days[] = $day;
            }
        }

        return $days;
    }
}
