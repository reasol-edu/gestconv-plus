<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\IncidentReport;
use App\Repository\IncidentReportRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * La alerta de reincidencia: avisa cuando, al registrar un parte, el estudiante llega al número de partes que fija el centro
 * («notifications.repeat_reports_threshold») dentro de los últimos días que fija también («notifications.repeat_reports_days»).
 * Cuentan los partes no prescritos del curso, estén o no notificados a la familia. Salta una sola vez, al llegar justo al
 * umbral (de N-1 a N), no con cada parte siguiente. Un umbral de 0 la desactiva. Quién recibe el aviso y cómo es cosa de
 * {@see IncidentEmailNotifier}.
 */
final class ReportRepetitionAlert
{
    public function __construct(
        private readonly IncidentReportRepository $reports,
        private readonly AppSettingsInterface $settings,
        private readonly IncidentEmailNotifier $notifier,
        private readonly ClockInterface $clock,
    ) {}

    public function check(IncidentReport $report): void
    {
        $centre    = $report->getGroup()->getAcademicYear()->getEducationalCentre();
        $threshold = $this->settings->getForCentre('notifications.repeat_reports_threshold', $centre);
        $days      = $this->settings->getForCentre('notifications.repeat_reports_days', $centre);
        if (!is_int($threshold) || $threshold <= 0 || !is_int($days) || $days <= 0) {
            return;
        }

        $reports = $this->reports->findActiveForStudentSince(
            $report->getStudent(),
            $report->getAcademicYear(),
            $this->clock->now()->modify('-' . $days . ' days'),
        );

        if (count($reports) !== $threshold) {
            return;
        }

        $this->notifier->reportRepetition($report->getStudent(), $report->getGroup(), $reports, $days);
    }
}
