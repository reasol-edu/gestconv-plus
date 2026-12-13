<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\SettingDefinition;
use App\Entity\SettingType;
use App\Entity\Teacher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ControllerTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // With SQLite :memory: every kernel reboot opens a fresh connection → empty DB.
        // Disabling the reboot keeps the same kernel (and DBAL connection) across all
        // requests within a single test, so the schema created below survives.
        $this->client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em       = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em = $em;

        \App\Tests\Support\TestDatabase::create($this->em);

        $this->seedDefaultSettings();
    }

    protected function tearDown(): void
    {
        \App\Tests\Support\TestDatabase::drop($this->em);
        \App\Tests\Support\RestoreStateCleaner::clean(self::getContainer());

        parent::tearDown();
    }

    private function seedDefaultSettings(): void
    {
        // [key, type, default, globalScope, centreScope, teacherScope, minValue, maxValue, category, categoryOrder, position, choices]
        $defs = [
            ['page.size',                             SettingType::Integer, '20',   false, false, true,  5,    100,  'settings.category.display', 10, 10, null],
            ['display.theme',                         SettingType::Choice,  'system', true, false, true, null, null, 'settings.category.display', 10, 40, 'system,light,dark'],
            ['email.notifications',                   SettingType::Boolean, 'true', true,  true,  true,  null, null, 'settings.category.email',   20, 10, null],
            ['board.today_seconds',                    SettingType::Integer, '60',   true,  true,  false, 0,    3600, 'settings.category.board',   30, 5,  null],
            ['board.upcoming_seconds',                 SettingType::Integer, '10',   true,  true,  false, 0,    3600, 'settings.category.board',   30, 10, null],
            ['board.events_days_ahead',                SettingType::Integer, '15',   true,  true,  false, 0,    90,   'settings.category.board',   30, 20, null],
            ['board.theme',                            SettingType::Choice,  'light', true,  true,  false, null, null, 'settings.category.board',   30, 30, 'light,dark,system'],
            ['notifications.report_auto_prescribe_days', SettingType::Integer, '14',  true,  true,  false, 0,    365,  'settings.category.notifications', 40, 30, null],
            ['notifications.report_prescription_warning_days', SettingType::Integer, '7', true,  true,  true,  0,    365,  'settings.category.notifications', 40, 40, null],
            ['notifications.email_delivery',    SettingType::Choice,  'daily_digest', true, true, true, null, null, 'settings.category.email_alerts', 50, 1, 'immediate,daily_digest'],
            ['notifications.email_digest_hour', SettingType::Integer, '7',         true, true, true, 0,    23,   'settings.category.email_alerts', 50, 2, null],
            // «Recibir este aviso»: un ajuste por tipo de aviso, activado por defecto, en los tres niveles.
            ...array_map(
                static fn (string $event, int $i): array => ['notifications.receive_' . $event, SettingType::Boolean, 'true', true, true, true, null, null, 'settings.category.email_receive_reports', 52, ($i + 1) * 10, null],
                $events = [
                    'report_created', 'report_notified', 'report_modified', 'report_deleted', 'report_prescribed', 'report_auto_prescribed',
                    'report_sanctioned', 'report_sanctionable_committee', 'sanction_notified', 'sanction_prescribed', 'sanction_auto_prescribed',
                    'sanction_task_assigned', 'sanction_task_reminder', 'daily_note_threshold', 'report_prescription_warning',
                    'sanction_prescription_warning', 'repeat_reports', 'booking_requested', 'booking_approved', 'booking_rejected',
                    'issue_created', 'issue_assigned', 'issue_status', 'issue_priority', 'issue_observation', 'issue_changed', 'issue_overdue',
                ],
                array_keys($events),
            ),
            ['notifications.sanction_auto_prescribe_days', SettingType::Integer, '0',  true,  true,  false, 0,    365,  'settings.category.notifications', 40, 35, null],
            ['notifications.sanction_prescription_warning_days', SettingType::Integer, '7', true,  true,  true,  0,    365,  'settings.category.notifications', 40, 45, null],
            ['notifications.repeat_reports_threshold', SettingType::Integer, '0',  true, true, false, 0, 50,  'settings.category.notifications', 40, 70, null],
            ['notifications.repeat_reports_days',      SettingType::Integer, '30', true, true, false, 1, 365, 'settings.category.notifications', 40, 80, null],
            ['notifications.email_repeat_reports',     SettingType::Choice,  'none', true, true, false, null, null, 'settings.category.email_alerts', 50, 140, 'none,group_tutor,admin,both'],
            ['notifications.email_log_enabled',               SettingType::Boolean, 'true', true, true,  false, null, null, 'settings.category.notifications', 40, 50, null],
            ['notifications.log_retention_days',               SettingType::Integer, '90',   true, false, false, 0,    3650, 'settings.category.notifications', 40, 60, null],
            // El encabezado, el pie y el texto final de todos los PDF (migración 089), con los valores de fábrica de PdfHeaderBuilder.
            ['centre.logo',                     SettingType::Image,    '', true, true, false, null, 200,    'settings.category.reports', 60, 1, null],
            ['centre.education_authority_logo', SettingType::Image,    '', true, true, false, null, 200,    'settings.category.reports', 60, 2, null],
            // Encabezado y pie sin valor por defecto guardado (migración 090): el de fábrica lo compone PdfHeaderBuilder::defaultFor.
            ['reports.document_header_logos',   SettingType::Layout,   '', true, true, false, 0, 100000, 'settings.category.reports', 60, 3, null],
            ['reports.document_header',         SettingType::Layout,   '', true, true, false, 0, 100000, 'settings.category.reports', 60, 4, null],
            ['reports.document_footer',         SettingType::Layout,   '', true, true, false, 0, 100000, 'settings.category.reports', 60, 5, null],
            ['reports.document_header_margin',  SettingType::Integer,  '22', true, true, false, 10, 80, 'settings.category.reports', 60, 6, null],
            ['reports.document_closing',        SettingType::RichText, '<p>En {city} a {current_day} de {current_month_name} de {current_year}</p>', true, true, false, 0, 5000, 'settings.category.reports', 60, 7, null],
            ['notifications.email_report_attach_pdf',   SettingType::Boolean, 'false', true, true, false, null, null, 'settings.category.email_alerts', 50, 90,  null],
            ['notifications.email_sanction_attach_pdf', SettingType::Boolean, 'false', true, true, false, null, null, 'settings.category.email_alerts', 50, 100, null],
            ['reports.draft_watermark_enabled', SettingType::Boolean, 'false', true, true, false, null, null, 'settings.category.reports', 60, 70, null],
            ['reports.pdf_template_portrait',    SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 10, null],
            ['reports.pdf_template_landscape',   SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 20, null],
            ['reports.incident_pdf_template',    SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 30, null],
            ['reports.sanction_pdf_template',    SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 40, null],
            ['reports.group_stats_pdf_template', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 50, null],
            ['reports.guard_duty_pdf_template',  SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 60, null],
            ['reports.school_event_pdf_template', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 70, null],
            ['reports.issue_pdf_template', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 80, null],
            ['reports.student_pdf_template', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 130, null],
            ['updates.check_enabled', SettingType::Boolean, 'true', true, false, false, null, null, 'settings.category.maintenance', 5, 20, null],
            ['backup.auto_policy', SettingType::Choice, 'off', true, false, false, null, null, 'settings.category.backup', 7, 10, 'off,basic,recommended,extended'],
            ['backup.auto_max_size_mb', SettingType::Integer, '0', true, false, false, 0, 1048576, 'settings.category.backup', 7, 20, null],
            ['security.idle_timeout_minutes', SettingType::Integer, '120', true, false, true, 0, 1440, 'settings.category.security', 8, 10, null],
            ['reports.analytics_pdf_template',  SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 140, null],
            ['reports.exit_stats_pdf_template',  SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 90, null],
            ['reports.issue_stats_pdf_template', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 100, null],
            ['reports.printable_calendar_pdf_template_portrait',  SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 110, null],
            ['reports.printable_calendar_pdf_template_landscape', SettingType::Pdf, '', false, true, false, null, null, 'settings.category.report_templates', 65, 120, null],
            ['bookings.max_advance_days',       SettingType::Integer, '0',  true,  true,  false, 0, 365,  'settings.category.bookings', 37, 10, null],
            ['uploads.max_file_size_mb',         SettingType::Integer, '10', true, false, false, 1, 1024, 'settings.category.uploads', 90, 10, null],
            ['uploads.max_total_size_mb',        SettingType::Integer, '50', true, false, false, 1, 2048, 'settings.category.uploads', 90, 20, null],
        ];

        foreach ($defs as [$key, $type, $default, $global, $centre, $teacher, $min, $max, $category, $categoryOrder, $position, $choices]) {
            $def = (new SettingDefinition())
                ->setKey($key)
                ->setType($type)
                ->setDefaultValue($default)
                ->setGlobalScope($global)
                ->setCentreScope($centre)
                ->setTeacherScope($teacher)
                ->setMinValue($min)
                ->setMaxValue($max)
                ->setCategory($category)
                ->setCategoryOrder($categoryOrder)
                ->setPosition($position)
                ->setChoices($choices);
            $this->em->persist($def);
        }

        $this->em->flush();
    }

    protected function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
    }

    protected function flush(): void
    {
        $this->em->flush();
    }

    /**
     * Number of SQL queries a GET request to $url runs. The identity map is cleared first so every
     * association is read from the database, as it would be on a real request.
     */
    protected function countQueries(string $url): int
    {
        $this->em->clear();
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        self::assertNotFalse($profile);
        /** @var \Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector $db */
        $db = $profile->getCollector('db');

        return $db->getQueryCount();
    }

    /**
     * Returns the body of a StreamedResponse. KernelBrowser already consumes
     * the stream when filtering the response, so it must be read from the
     * BrowserKit internal response instead of sending the content again.
     */
    protected function getStreamedContent(): string
    {
        return $this->client->getInternalResponse()->getContent();
    }

    /**
     * Logs in as the given teacher. Makes one request to establish the
     * session, then optionally injects the tenant centre into that session.
     */
    protected function loginAs(Teacher $teacher, ?EducationalCentre $centre = null): void
    {
        $this->client->loginUser($teacher);
        // One request is needed to materialise the session file before we can
        // add keys to it. / is always accessible to an authenticated teacher.
        $this->client->request('GET', '/');

        if ($centre !== null) {
            $session = $this->client->getRequest()->getSession();
            $session->set('tenant.centre_id', $centre->getId()->toRfc4122());
            $session->save();
        }
    }

    /**
     * Simulates an admin switching to a past (non-active) academic year.
     * Must be called after loginAs() so the session already exists.
     */
    protected function viewPastYear(AcademicYear $year): void
    {
        $session = $this->client->getRequest()->getSession();
        $session->set('tenant.year_id', $year->getId()->toRfc4122());
        $session->save();
    }
}
