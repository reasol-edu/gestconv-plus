<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\GuardPost;
use App\Repository\TimeSlotRepository;
use Symfony\Component\Clock\ClockInterface;

class TimeSlotExporter
{
    public function __construct(
        private readonly TimeSlotRepository $timeSlots,
        private readonly ClockInterface $clock,
    ) {}

    /** @return array<string, mixed> */
    public function export(AcademicYear $year): array
    {
        $data = [
            'exported_at'   => $this->clock->now()->format(\DateTimeInterface::ATOM),
            'academic_year' => $year->getName(),
            'time_slots'    => [],
        ];

        foreach ($this->timeSlots->findByAcademicYearOrdered($year) as $timeSlot) {
            $row = [
                'name'        => $timeSlot->getName(),
                'day_of_week' => $timeSlot->getDayOfWeek(),
                'start_time'  => $timeSlot->getStartTime()->format('H:i'),
                'end_time'    => $timeSlot->getEndTime()->format('H:i'),
            ];

            // Los puestos de guardia habilitados, por nombre (al importar se buscan entre los del centro).
            $posts = array_map(static fn (GuardPost $post): string => $post->getName(), $timeSlot->getGuardPosts()->toArray());
            if ($posts !== []) {
                $row['posts'] = array_values($posts);
            }

            $data['time_slots'][] = $row;
        }

        return $data;
    }
}
