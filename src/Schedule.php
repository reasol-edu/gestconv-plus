<?php

declare(strict_types=1);

namespace App;

use App\Message\AutoPrescribeIncidentReportsMessage;
use App\Message\AutoPrescribeSanctionsMessage;
use App\Message\CloseFinishedReferralsMessage;
use App\Message\CloseForgottenExitsMessage;
use App\Message\CreateAutomaticBackupMessage;
use App\Message\DeactivateExpiredDailyNotesMessage;
use App\Message\EndPastSubstitutionsMessage;
use App\Message\HeartbeatMessage;
use App\Message\IssueOverdueReminderMessage;
use App\Message\NotifyLongExitsMessage;
use App\Message\PurgeActivityAttachmentsMessage;
use App\Message\PurgeActivityLogMessage;
use App\Message\PurgeEmailNotificationLogMessage;
use App\Message\PurgePendingImportsMessage;
use App\Message\PurgeSanctionTaskAttachmentsMessage;
use App\Message\SanctionTaskReminderMessage;
use App\Message\SendDailyEmailDigestsMessage;
use App\Message\WarnUpcomingReportPrescriptionsMessage;
use App\Message\WarnUpcomingSanctionPrescriptionsMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            ->add(
                // Antes de las purgas (03:00–06:30) para que la copia aún contenga lo que van a borrar. No hace nada si el
                // ajuste global backup.auto_policy está en «Desactivadas».
                RecurringMessage::cron('30 2 * * *', new CreateAutomaticBackupMessage()),
                // Señal de vida del worker, que Administración → Estado del sistema muestra.
                RecurringMessage::cron('*/5 * * * *', new HeartbeatMessage()),
                RecurringMessage::cron('0 1 * * *', new DeactivateExpiredDailyNotesMessage()),
                RecurringMessage::cron('10 1 * * *', new CloseForgottenExitsMessage()),
                RecurringMessage::cron('15 1 * * *', new CloseFinishedReferralsMessage()),
                RecurringMessage::cron('20 1 * * *', new EndPastSubstitutionsMessage()),
                RecurringMessage::cron('* * * * *', new NotifyLongExitsMessage()),
                RecurringMessage::cron('0 3 * * 0', new PurgeActivityLogMessage()),
                RecurringMessage::cron('30 3 * * 0', new PurgeEmailNotificationLogMessage()),
                RecurringMessage::cron('0 4 * * *', new AutoPrescribeIncidentReportsMessage()),
                RecurringMessage::cron('30 4 * * *', new WarnUpcomingReportPrescriptionsMessage()),
                RecurringMessage::cron('15 4 * * *', new AutoPrescribeSanctionsMessage()),
                RecurringMessage::cron('45 4 * * *', new WarnUpcomingSanctionPrescriptionsMessage()),
                RecurringMessage::cron('0 5 * * 0', new PurgeActivityAttachmentsMessage()),
                RecurringMessage::cron('30 5 * * 0', new PurgeSanctionTaskAttachmentsMessage()),
                RecurringMessage::cron('0 6 * * *', new SanctionTaskReminderMessage()),
                RecurringMessage::cron('30 6 * * 1-5', new IssueOverdueReminderMessage()),
                RecurringMessage::cron('0 * * * *', new SendDailyEmailDigestsMessage()),
                // Los ficheros de importación sin confirmar (datos personales) caducan a la hora: se borran sin esperar a otra importación.
                RecurringMessage::cron('*/15 * * * *', new PurgePendingImportsMessage()),
            )
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
        ;
    }
}
