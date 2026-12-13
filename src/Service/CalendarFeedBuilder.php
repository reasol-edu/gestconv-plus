<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardShift;
use App\Entity\SchoolEvent;
use App\Entity\Teacher;
use App\Repository\GuardShiftRepository;
use App\Repository\SchoolEventRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * La agenda de un docente como documento iCalendar (RFC 5545), para suscribir una aplicación de calendario: las actividades del
 * centro que ve en la aplicación (generales o de sus grupos) y sus guardias asignadas. Sale de las mismas consultas que el
 * calendario y el parte de guardias, así que no puede discrepar de ellos. El UID de cada evento es estable, de modo que al
 * refrescar la suscripción se actualizan los eventos en vez de duplicarse. Las horas van en UTC: no hace falta declarar zona.
 */
final class CalendarFeedBuilder
{
    /** Las guardias de las dos últimas semanas siguen apareciendo: quien consulta el calendario mira también hacia atrás. */
    private const string GUARD_LOOKBACK = '-14 days';

    public function __construct(
        private readonly SchoolEventRepository $events,
        private readonly GuardShiftRepository $guardShifts,
        private readonly FeatureToggle $features,
        private readonly ClockInterface $clock,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {}

    public function build(Teacher $teacher, EducationalCentre $centre): string
    {
        $stamp = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//GestConv+//Calendario personal//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escape($this->translator->trans('feed.name', ['%centre%' => $centre->getName()], 'calendar')),
            'X-WR-TIMEZONE:' . date_default_timezone_get(),
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
            'X-PUBLISHED-TTL:PT6H',
        ];

        $year = $centre->getActiveAcademicYear();
        if ($year !== null) {
            if ($this->features->isEnabledForCentre(Feature::Events, $centre)) {
                foreach ($this->events->findVisibleForTeacherInAcademicYear($teacher, $year) as $event) {
                    $lines = [...$lines, ...$this->eventLines($event, $stamp)];
                }
            }

            $from = $this->clock->now()->modify(self::GUARD_LOOKBACK)->setTime(0, 0);
            foreach ($this->guardShifts->findForTeacherBetween($teacher, $year, $from, $year->getEndDate()) as $shift) {
                $lines = [...$lines, ...$this->guardLines($shift, $stamp)];
            }
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map($this->fold(...), $lines)) . "\r\n";
    }

    /** @return list<string> */
    private function eventLines(SchoolEvent $event, string $stamp): array
    {
        $details = [];
        if ($event->getType() !== null) {
            $details[] = $event->getType()->getName();
        }
        if ($event->getOrganizingDepartment() !== null && $event->getOrganizingDepartment() !== '') {
            $details[] = $this->translator->trans('feed.event.department', ['%name%' => $event->getOrganizingDepartment()], 'calendar');
        }
        if ($event->getCoordinator() !== null) {
            $details[] = $this->translator->trans('feed.event.coordinator', ['%name%' => $event->getCoordinator()->getName()->full()], 'calendar');
        }
        $groups = array_map(static fn ($group): string => $group->getName(), $event->getGroups()->toArray());
        if ($groups !== []) {
            $details[] = $this->translator->trans('feed.event.groups', ['%groups%' => implode(', ', $groups)], 'calendar');
        }
        $text = $this->plainText($event->getDescription());
        if ($text !== '') {
            $details[] = $text;
        }

        return $this->event(
            'event-' . $event->getId()->toRfc4122(),
            $stamp,
            $this->at($event->getDate(), $event->getStartTime()),
            $this->at($event->getDate(), $event->getEndTime()),
            $event->getName(),
            implode("\n", $details),
            $event->getLocation(),
            $this->urlGenerator->generate('app_calendar_day', ['date' => $event->getDate()->format('Y-m-d')], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    /** @return list<string> */
    private function guardLines(GuardShift $shift, string $stamp): array
    {
        $coverage = $shift->getCoverage();
        $slot     = $coverage->getTimeSlot();

        if ($coverage->getKind() === GuardCoverageKind::Post) {
            $what = $coverage->getGuardPost()?->getName() ?? '';
        } else {
            $what = $coverage->getGroupsLabel() ?? '';
        }
        $summary = $what !== ''
            ? $this->translator->trans('feed.guard.summary', ['%what%' => $what], 'calendar')
            : $this->translator->trans('feed.guard.summary_plain', [], 'calendar');

        $details = [$this->translator->trans('feed.guard.slot', ['%slot%' => $slot->getName(), '%minutes%' => $shift->getMinutes()], 'calendar')];
        if ($shift->isReinforcement()) {
            $details[] = $this->translator->trans('feed.guard.reinforcement', [], 'calendar');
        }
        $absent = $coverage->getAbsentLabel() ?? $coverage->getAbsentTeacher()?->getName()->full();
        if ($absent !== null && $absent !== '') {
            $details[] = $this->translator->trans('feed.guard.absent', ['%name%' => $absent], 'calendar');
        }
        if ($coverage->getNote() !== null && $coverage->getNote() !== '') {
            $details[] = $coverage->getNote();
        }

        return $this->event(
            'guard-' . $shift->getId()->toRfc4122(),
            $stamp,
            $this->at($coverage->getDate(), $slot->getStartTime()),
            $this->at($coverage->getDate(), $slot->getEndTime()),
            $summary,
            implode("\n", $details),
            $coverage->getClassroom(),
            $this->urlGenerator->generate('app_calendar_day', ['date' => $coverage->getDate()->format('Y-m-d')], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    /** El instante (en UTC) de una hora del reloj de pared de la aplicación en una fecha. */
    private function at(\DateTimeImmutable $date, \DateTimeImmutable $time): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($date->format('Y-m-d') . ' ' . $time->format('H:i:s'), new \DateTimeZone(date_default_timezone_get())))
            ->setTimezone(new \DateTimeZone('UTC'));
    }

    /** Las descripciones se escriben con el editor de texto enriquecido: aquí solo interesa el texto. */
    private function plainText(?string $html): string
    {
        if ($html === null) {
            return '';
        }

        $withBreaks = preg_replace('#<(br\s*/?|/p|/li|/h[1-6])>#i', "\n", $html) ?? $html;

        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($withBreaks), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }

    /**
     * @return list<string>
     */
    private function event(string $uid, string $stamp, \DateTimeImmutable $start, \DateTimeImmutable $end, string $summary, string $description, ?string $location, string $url): array
    {
        $lines = [
            'BEGIN:VEVENT',
            'UID:' . $uid . '@gestconv-plus',
            'DTSTAMP:' . $stamp,
            'DTSTART:' . $start->format('Ymd\THis\Z'),
            'DTEND:' . ($end > $start ? $end : $start->modify('+1 hour'))->format('Ymd\THis\Z'),
            'SUMMARY:' . $this->escape($summary),
        ];
        if ($description !== '') {
            $lines[] = 'DESCRIPTION:' . $this->escape($description);
        }
        if ($location !== null && $location !== '') {
            $lines[] = 'LOCATION:' . $this->escape($location);
        }
        $lines[] = 'URL:' . $url;
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** Las líneas de contenido miden como mucho 75 octetos; el resto sigue en la línea siguiente tras un espacio (nunca dentro de un carácter UTF-8). */
    private function fold(string $line): string
    {
        if (\strlen($line) <= 75) {
            return $line;
        }

        $out   = '';
        $chunk = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (\strlen($chunk) + \strlen($char) > $limit) {
                $out .= $chunk . "\r\n ";
                $chunk = '';
                $limit = 74;
            }
            $chunk .= $char;
        }

        return $out . $chunk;
    }
}
