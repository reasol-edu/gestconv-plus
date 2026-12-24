<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DailyNote;
use App\Entity\DailyNoteType;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\IncidentReport;
use App\Entity\Sanction;
use App\Entity\SanctionTask;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\Pdf\IncidentReportPdf;
use App\Service\Pdf\SanctionPdf;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Los avisos por correo de la convivencia: partes, sanciones, sus tareas y las notas que llegan al umbral de parte. Decide a
 * quién avisar según los ajustes del centro y con qué contenido; el envío (preferencias de cada docente, resumen diario,
 * registro) es de {@see EmailDelivery}. Las reservas y las incidencias tienen sus propios notificadores.
 */
final class IncidentEmailNotifier
{
    /** @var array<string, string> */
    private const REPORT_EVENT_SETTINGS = [
        'created'    => 'notifications.email_report_created',
        'notified'   => 'notifications.email_report_notified',
        'modified'   => 'notifications.email_report_modified',
        'deleted'    => 'notifications.email_report_deleted',
        'prescribed' => 'notifications.email_report_prescribed',
        'sanctioned' => 'notifications.email_report_sanctioned',
    ];

    public function __construct(
        private readonly EmailDelivery $delivery,
        private readonly AppSettingsInterface $settings,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly IncidentReportPdf $reportPdf,
        private readonly SanctionPdf $sanctionPdf,
        private readonly ClockInterface $clock,
    ) {}

    public function reportCreated(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'created', $actor);
    }

    public function reportNotified(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'notified', $actor);
        $this->notifySanctionableCommittee($report);
    }

    public function reportModified(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'modified', $actor);
    }

    public function reportDeleted(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'deleted', $actor, withLink: false);
    }

    public function reportPrescribed(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'prescribed', $actor);
    }

    /** Like {@see reportPrescribed()} but for automatic (cron-triggered) prescriptions, with no human actor. */
    public function reportAutoPrescribed(IncidentReport $report): void
    {
        $centre = $this->centreForGroup($report->getGroup());
        $choice = $this->choiceFor(self::REPORT_EVENT_SETTINGS['prescribed'], $centre);
        if ($choice === 'none') {
            return;
        }

        $recipients = $this->recipientsFor($choice, [$report->getRegisteredBy()], $report->getGroup()->getTutors());
        if ($recipients === []) {
            return;
        }

        $url = $this->urlGenerator->generate('app_incidents_show', ['id' => $report->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        $params = [
            '%number%'  => $report->getNumber(),
            '%student%' => $this->fullName($report->getStudent()),
            '%group%'   => $report->getGroup()->getName(),
        ];

        $attachment = $this->reportPdfAttachment($report, $centre);

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, 'report_auto_prescribed', $params, 'email/incident_report_notice.html.twig', [
                'report'    => $report,
                'reportUrl' => $url,
            ], $attachment);
        }
    }

    /**
     * Sends a single daily digest email to a teacher listing the reports nearing automatic
     * prescription. Eligibility and recipients are already resolved by the caller
     * ({@see \App\MessageHandler\WarnUpcomingReportPrescriptionsHandler}); this method only
     * formats and sends, unlike the per-event methods above which resolve their own choice setting.
     *
     * @param list<array{report: IncidentReport, daysRemaining: int}> $items
     */
    public function reportsNearingPrescription(Teacher $teacher, array $items): void
    {
        if ($items === []) {
            return;
        }

        $centre = $this->centreForGroup($items[0]['report']->getGroup());

        foreach ($items as $item) {
            $report = $item['report'];
            $this->delivery->queueDigestItem($centre, $teacher, 'report_prescription_warning', [
                '%number%'  => $report->getNumber(),
                '%student%' => $this->fullName($report->getStudent()),
                '%group%'   => $report->getGroup()->getName(),
                '%count%'   => max(0, $item['daysRemaining']),
            ], $this->urlGenerator->generate('app_incidents_show', ['id' => $report->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL));
        }
    }

    /**
     * Tells the sanction's registrant and/or the group's tutors (per "notifications.email_sanction_prescribed")
     * that an un-notified sanction has prescribed automatically. There is no human actor: the daily
     * cron job triggers it ({@see \App\MessageHandler\AutoPrescribeSanctionsHandler}).
     */
    public function sanctionAutoPrescribed(Sanction $sanction): void
    {
        $this->notifySanctionPrescribed($sanction, 'sanction_auto_prescribed', null);
    }

    /** Like {@see sanctionAutoPrescribed()} but when an administrator marks the sanction as prescribed by hand. */
    public function sanctionPrescribed(Sanction $sanction, Teacher $actor): void
    {
        $this->notifySanctionPrescribed($sanction, 'sanction_prescribed', $actor);
    }

    private function notifySanctionPrescribed(Sanction $sanction, string $eventKey, ?Teacher $actor): void
    {
        $centre = $this->centreForGroup($sanction->getGroup());
        $choice = $this->choiceFor('notifications.email_sanction_prescribed', $centre);
        if ($choice === 'none') {
            return;
        }

        $recipients = $this->recipientsFor($choice, [$sanction->getRegisteredBy()], $sanction->getGroup()->getTutors());
        if ($recipients === []) {
            return;
        }

        $url = $this->urlGenerator->generate(
            'app_sanctions_show',
            ['id' => $sanction->getId()->toRfc4122()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $params = [
            '%student%' => $this->fullName($sanction->getStudent()),
            '%group%'   => $sanction->getGroup()->getName(),
        ];
        if ($actor !== null) {
            $params['%actor%'] = $this->fullName($actor);
        }

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, $eventKey, $params, 'email/sanction_notice.html.twig', [
                'sanction'    => $sanction,
                'sanctionUrl' => $url,
            ]);
        }
    }

    /**
     * Daily digest for a teacher listing the sanctions nearing automatic prescription. Eligibility and
     * recipients are resolved by {@see \App\MessageHandler\WarnUpcomingSanctionPrescriptionsHandler}.
     *
     * @param list<array{sanction: Sanction, daysRemaining: int}> $items
     */
    public function sanctionsNearingPrescription(Teacher $teacher, array $items): void
    {
        if ($items === []) {
            return;
        }

        $centre = $this->centreForGroup($items[0]['sanction']->getGroup());

        foreach ($items as $item) {
            $sanction = $item['sanction'];
            $this->delivery->queueDigestItem($centre, $teacher, 'sanction_prescription_warning', [
                '%student%' => $this->fullName($sanction->getStudent()),
                '%group%'   => $sanction->getGroup()->getName(),
                '%count%'   => max(0, $item['daysRemaining']),
            ], $this->urlGenerator->generate('app_sanctions_show', ['id' => $sanction->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL));
        }
    }

    public function reportSanctioned(IncidentReport $report, Teacher $actor): void
    {
        $this->notifyReportEvent($report, 'sanctioned', $actor);
    }

    public function sanctionNotified(Sanction $sanction, Teacher $actor): void
    {
        $centre = $this->centreForGroup($sanction->getGroup());
        $choice = $this->choiceFor('notifications.email_sanction_notified', $centre);
        if ($choice === 'none') {
            return;
        }

        /** @var array<string, Teacher> $reportTeachers */
        $reportTeachers = [];
        foreach ($sanction->getReports() as $report) {
            $teacher                                            = $report->getRegisteredBy();
            $reportTeachers[$teacher->getId()->toRfc4122()] = $teacher;
        }

        $recipients = $this->recipientsFor($choice, $reportTeachers, $sanction->getGroup()->getTutors());
        if ($recipients === []) {
            return;
        }

        $url = $this->urlGenerator->generate(
            'app_sanctions_show',
            ['id' => $sanction->getId()->toRfc4122()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $params = [
            '%actor%'   => $this->fullName($actor),
            '%student%' => $this->fullName($sanction->getStudent()),
            '%group%'   => $sanction->getGroup()->getName(),
        ];

        $attachment = $this->sanctionPdfAttachment($sanction, $centre);

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, 'sanction_notified', $params, 'email/sanction_notice.html.twig', [
                'sanction'    => $sanction,
                'sanctionUrl' => $url,
            ], $attachment);
        }
    }

    /**
     * Sends one immediate email per teacher when new sanction tasks are assigned to them,
     * called from {@see \App\Service\SanctionTaskGenerator::generateFor()} right after
     * persisting a batch of new tasks. A teacher with several subjects in the group gets a
     * single email listing all of their pending subjects. Respects
     * notifications.email_sanction_task_assigned.
     *
     * @param list<SanctionTask> $tasks
     */
    public function sanctionTasksAssigned(Sanction $sanction, array $tasks): void
    {
        if ($tasks === []) {
            return;
        }

        $centre = $this->centreForGroup($sanction->getGroup());
        if ($this->settings->getForCentre('notifications.email_sanction_task_assigned', $centre) !== true) {
            return;
        }

        /** @var array<string, Teacher> $teachersById */
        $teachersById = [];
        /** @var array<string, list<SanctionTask>> $tasksByTeacher */
        $tasksByTeacher = [];
        foreach ($tasks as $task) {
            $teacher                     = $task->getGroupTeacher()->getTeacher();
            $teacherId                   = $teacher->getId()->toRfc4122();
            $teachersById[$teacherId]    = $teacher;
            $tasksByTeacher[$teacherId][] = $task;
        }

        $params = [
            '%student%' => $this->fullName($sanction->getStudent()),
            '%group%'   => $sanction->getGroup()->getName(),
        ];

        foreach ($tasksByTeacher as $teacherId => $teacherTasks) {
            if ($this->delivery->usesDigest($centre, $teachersById[$teacherId])) {
                foreach ($teacherTasks as $task) {
                    $this->delivery->queueDigestItem($centre, $teachersById[$teacherId], 'sanction_task_assigned', $params + [
                        '%subject%' => $task->getGroupTeacher()->getSubject(),
                    ], $this->urlGenerator->generate(
                        'app_sanction_tasks_edit',
                        ['id' => $sanction->getId()->toRfc4122(), 'taskId' => $task->getId()->toRfc4122()],
                        UrlGeneratorInterface::ABSOLUTE_URL,
                    ));
                }

                continue;
            }

            $rows = array_map(
                fn (SanctionTask $task): array => [
                    'subject' => $task->getGroupTeacher()->getSubject(),
                    'url'     => $this->urlGenerator->generate(
                        'app_sanction_tasks_edit',
                        ['id' => $sanction->getId()->toRfc4122(), 'taskId' => $task->getId()->toRfc4122()],
                        UrlGeneratorInterface::ABSOLUTE_URL,
                    ),
                ],
                $teacherTasks,
            );

            $this->delivery->dispatch(
                $centre,
                $teachersById[$teacherId],
                'sanction_task_assigned',
                $params + ['%count%' => count($teacherTasks)],
                'email/sanction_task_assigned.html.twig',
                ['rows' => $rows],
            );
        }
    }

    /**
     * Sends a single daily digest email to a teacher listing their pending sanction tasks
     * whose sanction is about to start. Eligibility (which teachers, which tasks) is already
     * resolved by the caller ({@see \App\MessageHandler\SanctionTaskReminderHandler}); this
     * method only formats and sends.
     *
     * @param list<SanctionTask> $items
     */
    public function sanctionTasksReminder(Teacher $teacher, array $items): void
    {
        if ($items === []) {
            return;
        }

        $centre = $this->centreForGroup($items[0]->getSanction()->getGroup());
        // Días de calendario, sin contar la hora: desde las siete de la mañana, mañana está a menos de 24 horas.
        $today  = new \DateTimeImmutable($this->clock->now()->format('Y-m-d'));

        foreach ($items as $task) {
            $effectiveFrom = $task->getSanction()->getEffectiveFrom();
            \assert($effectiveFrom !== null);

            $this->delivery->queueDigestItem($centre, $teacher, 'sanction_task_reminder', [
                '%subject%' => $task->getGroupTeacher()->getSubject(),
                '%student%' => $this->fullName($task->getSanction()->getStudent()),
                '%count%'   => (int) $today->diff($effectiveFrom)->days,
            ], $this->urlGenerator->generate(
                'app_sanction_tasks_edit',
                ['id' => $task->getSanction()->getId()->toRfc4122(), 'taskId' => $task->getId()->toRfc4122()],
                UrlGeneratorInterface::ABSOLUTE_URL,
            ));
        }
    }

    private function notifyReportEvent(IncidentReport $report, string $event, Teacher $actor, bool $withLink = true): void
    {
        $centre = $this->centreForGroup($report->getGroup());
        $choice = $this->choiceFor(self::REPORT_EVENT_SETTINGS[$event], $centre);
        if ($choice === 'none') {
            return;
        }

        $recipients = $this->recipientsFor($choice, [$report->getRegisteredBy()], $report->getGroup()->getTutors());
        if ($recipients === []) {
            return;
        }

        $url = $withLink
            ? $this->urlGenerator->generate('app_incidents_show', ['id' => $report->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL)
            : null;

        $params = [
            '%actor%'   => $this->fullName($actor),
            '%number%'  => $report->getNumber(),
            '%student%' => $this->fullName($report->getStudent()),
            '%group%'   => $report->getGroup()->getName(),
        ];

        $attachment = $this->reportPdfAttachment($report, $centre);

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, "report_$event", $params, 'email/incident_report_notice.html.twig', [
                'report'    => $report,
                'reportUrl' => $url,
            ], $attachment);
        }
    }

    private function notifySanctionableCommittee(IncidentReport $report): void
    {
        if ($report->isPrescribed() || $report->getSanction() !== null) {
            return;
        }

        $centre = $this->centreForGroup($report->getGroup());
        $choice = $this->choiceFor('notifications.email_report_sanctionable_committee', $centre);
        if ($choice !== 'committee') {
            return;
        }

        $url = $this->urlGenerator->generate('app_incidents_show', ['id' => $report->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        $params = [
            '%number%'  => $report->getNumber(),
            '%student%' => $this->fullName($report->getStudent()),
            '%group%'   => $report->getGroup()->getName(),
        ];

        $attachment = $this->reportPdfAttachment($report, $centre);

        foreach ($centre->getCommitteeMembers() as $member) {
            $this->delivery->dispatch($centre, $member, 'report_sanctionable_committee', $params, 'email/incident_report_notice.html.twig', [
                'report'    => $report,
                'reportUrl' => $url,
            ], $attachment);
        }
    }

    /**
     * Un estudiante ha alcanzado o superado, por primera vez, el número de ocurrencias de un tipo
     * de nota diaria activa que da lugar a un aviso de parte — avisa a quien indique el ajuste
     * "Nota que implica registro de parte" (nadie / tutor de grupo / equipo directivo / ambos),
     * con el detalle completo de las notas activas de ese tipo para ese estudiante.
     *
     * @param list<DailyNote> $notes
     */
    public function dailyNoteThresholdReached(DailyNoteType $type, Student $student, Group $group, array $notes): void
    {
        $centre = $group->getAcademicYear()->getEducationalCentre();
        $choice = $this->choiceFor('notifications.email_daily_note_threshold', $centre);
        if ($choice === 'none') {
            return;
        }

        $recipients = $this->tutorsAndAdmins($choice, $group, $centre);
        if ($recipients === []) {
            return;
        }

        $url = $this->urlGenerator->generate('app_students_show', ['id' => $student->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        $params = [
            '%student%' => $this->fullName($student),
            '%group%'   => $group->getName(),
            '%type%'    => $type->getName(),
            '%count%'   => $type->getOccurrencesForReport(),
        ];

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, 'daily_note_threshold', $params, 'email/daily_note_threshold.html.twig', [
                'student'    => $student,
                'studentUrl' => $url,
                'notes'      => $notes,
            ]);
        }
    }

    /**
     * Avisa (según «notifications.email_repeat_reports») de que un estudiante ha llegado al número de partes que el centro
     * considera reincidencia; `$reports` son los partes que cuentan, del más reciente al más antiguo.
     *
     * @param list<IncidentReport> $reports
     */
    public function reportRepetition(Student $student, Group $group, array $reports, int $days): void
    {
        $centre = $this->centreForGroup($group);
        $choice = $this->choiceFor('notifications.email_repeat_reports', $centre);
        if ($choice === 'none' || $reports === []) {
            return;
        }

        $recipients = $this->tutorsAndAdmins($choice, $group, $centre);
        if ($recipients === []) {
            return;
        }

        $url = $this->urlGenerator->generate('app_students_show', ['id' => $student->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        $params = [
            '%student%' => $this->fullName($student),
            '%group%'   => $group->getName(),
            '%count%'   => count($reports),
            '%days%'    => $days,
        ];

        $links = [];
        foreach ($reports as $report) {
            $links[] = [
                'report' => $report,
                'url'    => $this->urlGenerator->generate('app_incidents_show', ['id' => $report->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL),
            ];
        }

        foreach ($recipients as $teacher) {
            $this->delivery->dispatch($centre, $teacher, 'repeat_reports', $params, 'email/repeat_reports.html.twig', [
                'student'    => $student,
                'studentUrl' => $url,
                'reports'    => $links,
            ]);
        }
    }

    /**
     * Quién recibe un aviso con las opciones «nadie / tutoría / dirección / ambos»: los tutores del grupo, los administradores del
     * centro o los dos.
     *
     * @return list<Teacher>
     */
    private function tutorsAndAdmins(string $choice, Group $group, EducationalCentre $centre): array
    {
        /** @var array<string, Teacher> $recipients */
        $recipients = [];
        if ($choice === 'group_tutor' || $choice === 'both') {
            foreach ($group->getTutors() as $tutor) {
                $recipients[$tutor->getId()->toRfc4122()] = $tutor;
            }
        }
        if ($choice === 'admin' || $choice === 'both') {
            foreach ($centre->getAdmins() as $admin) {
                $recipients[$admin->getId()->toRfc4122()] = $admin;
            }
        }

        return array_values($recipients);
    }

    /**
     * @param iterable<Teacher> $reportTeachers
     * @param iterable<Teacher> $tutors
     * @return list<Teacher>
     */
    private function recipientsFor(string $choice, iterable $reportTeachers, iterable $tutors): array
    {
        /** @var array<string, Teacher> $recipients */
        $recipients = [];

        if ($choice === 'report_teacher' || $choice === 'both') {
            foreach ($reportTeachers as $teacher) {
                $recipients[$teacher->getId()->toRfc4122()] = $teacher;
            }
        }

        if ($choice === 'group_tutor' || $choice === 'both') {
            foreach ($tutors as $teacher) {
                $recipients[$teacher->getId()->toRfc4122()] = $teacher;
            }
        }

        return array_values($recipients);
    }

    /** Builds the report's PDF as an email attachment, or null if the setting is disabled. */
    private function reportPdfAttachment(IncidentReport $report, EducationalCentre $centre): ?DataPart
    {
        if ($this->settings->getForCentre('notifications.email_report_attach_pdf', $centre) !== true) {
            return null;
        }

        $content = $this->reportPdf->render($report, $centre)->getContent();
        \assert(is_string($content));

        return new DataPart($content, $this->reportPdf->filename($report), 'application/pdf');
    }

    /** Builds the sanction's PDF as an email attachment, or null if the setting is disabled. */
    private function sanctionPdfAttachment(Sanction $sanction, EducationalCentre $centre): ?DataPart
    {
        if ($this->settings->getForCentre('notifications.email_sanction_attach_pdf', $centre) !== true) {
            return null;
        }

        $content = $this->sanctionPdf->render($sanction, $centre)->getContent();
        \assert(is_string($content));

        return new DataPart($content, $this->sanctionPdf->filename($sanction), 'application/pdf');
    }

    private function choiceFor(string $key, EducationalCentre $centre): string
    {
        $value = $this->settings->getForCentre($key, $centre);

        return is_string($value) ? $value : 'none';
    }

    private function centreForGroup(Group $group): EducationalCentre
    {
        return $group->getAcademicYear()->getEducationalCentre();
    }

    private function fullName(Teacher|Student $person): string
    {
        return $person->getName()->full();
    }
}
