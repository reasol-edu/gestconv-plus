<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\CentreSettingValue;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\SettingType;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\ReportRepetitionAlert;
use App\Tests\Integration\RepositoryTestCase;
use Symfony\Component\Clock\ClockInterface;

class ReportRepetitionAlertTest extends RepositoryTestCase
{
    private ReportRepetitionAlert $alert;
    private ClockInterface $clock;
    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private Student $student;
    private Teacher $registrar;
    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var ReportRepetitionAlert $alert */
        $alert       = self::getContainer()->get(ReportRepetitionAlert::class);
        $this->alert = $alert;
        /** @var ClockInterface $clock */
        $clock       = self::getContainer()->get(ClockInterface::class);
        $this->clock = $clock;

        $this->centre    = (new EducationalCentre())->setCode('41000777')->setName('IES')->setCity('Sevilla');
        $this->year      = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $course          = (new Course())->setName('DAW')->setAcademicYear($this->year);
        $this->group     = (new Group())->setName('1ºA')->setCourse($course);
        $this->student   = (new Student(new PersonName('Ana', 'García')))->setStudentId('nie-rep');
        $this->registrar = (new Teacher(new PersonName('Reg', 'Istra')))->setUsername('registra')->setEmail('registra@ejemplo.local');
        $tutor           = (new Teacher(new PersonName('Tu', 'Tor')))->setUsername('tutor')->setEmail('tutor@ejemplo.local');
        $this->persist($this->centre, $this->year, $course, $this->group, $this->student, $this->registrar, $tutor);
        $this->group->addTutor($tutor);
        $this->flush();

        $this->setting('notifications.repeat_reports_threshold', SettingType::Integer, '0', '3');
        $this->setting('notifications.repeat_reports_days', SettingType::Integer, '30', '30');
        $this->setting('notifications.email_repeat_reports', SettingType::Choice, 'none', 'group_tutor', 'none,group_tutor,admin,both');
    }

    public function testAlertsOnlyWhenTheThresholdIsReached(): void
    {
        foreach ([1, 2] as $daysAgo) {
            $this->alert->check($this->report($daysAgo));
        }
        self::assertEmailCount(0);

        $this->alert->check($this->report(0));
        self::assertEmailCount(1);

        // Los siguientes ya no avisan: solo salta al llegar justo al umbral.
        $this->alert->check($this->report(0));
        self::assertEmailCount(1);
    }

    public function testDisabledWhenTheThresholdIsZero(): void
    {
        $this->setCentreValue('notifications.repeat_reports_threshold', '0');

        foreach ([0, 0, 0, 0] as $daysAgo) {
            $this->alert->check($this->report($daysAgo));
        }

        self::assertEmailCount(0);
    }

    public function testPrescribedAndOldReportsDoNotCount(): void
    {
        $prescribed = $this->report(1);
        $prescribed->setPrescribedAt($this->clock->now());
        $this->flush();
        $this->report(40);
        $this->report(2);

        $this->alert->check($this->report(0));
        self::assertEmailCount(0);

        // Con el tercero que sí cuenta (hoy, hace 2 días y este) llega al umbral.
        $this->alert->check($this->report(0));
        self::assertEmailCount(1);
    }

    public function testNobodyIsWarnedWhenTheRecipientSettingIsNone(): void
    {
        $this->setCentreValue('notifications.email_repeat_reports', 'none');

        foreach ([2, 1, 0] as $daysAgo) {
            $this->alert->check($this->report($daysAgo));
        }

        self::assertEmailCount(0);
    }

    public function testTheEmailListsTheReportsThatCount(): void
    {
        foreach ([2, 1, 0] as $daysAgo) {
            $this->alert->check($this->report($daysAgo));
        }

        $sent = array_values(array_filter(self::getMailerEvents(), static fn ($event) => !$event->isQueued()));
        self::assertCount(1, $sent);
        self::assertEmailAddressContains($sent[0]->getMessage(), 'To', 'tutor@ejemplo.local');
        self::assertEmailHtmlBodyContains($sent[0]->getMessage(), 'Parte nº 1');
        self::assertEmailHtmlBodyContains($sent[0]->getMessage(), 'Parte nº 3');
    }

    private function report(int $daysAgo): IncidentReport
    {
        $report = (new IncidentReport())
            ->setAcademicYear($this->year)
            ->setNumber(++$this->number)
            ->setStudent($this->student)
            ->setGroup($this->group)
            ->setRegisteredBy($this->registrar)
            ->setOccurredAt($this->clock->now()->modify("-$daysAgo days"))
            ->setDescription('Incidente de prueba')
            ->setExpelledFromClass(false);
        $this->persist($report);
        $this->flush();

        return $report;
    }

    private function setting(string $key, SettingType $type, string $default, string $value, ?string $choices = null): void
    {
        $definition = (new SettingDefinition())
            ->setKey($key)
            ->setType($type)
            ->setDefaultValue($default)
            ->setGlobalScope(true)
            ->setCentreScope(true)
            ->setChoices($choices);
        $this->persist($definition);
        $this->persist((new CentreSettingValue())->setDefinition($definition)->setCentre($this->centre)->setValue($value));
        $this->flush();
    }

    private function setCentreValue(string $key, string $value): void
    {
        $definition = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => $key]);
        self::assertNotNull($definition);
        $row = $this->em->getRepository(CentreSettingValue::class)->findOneBy(['definition' => $definition, 'centre' => $this->centre]);
        self::assertNotNull($row);
        $row->setValue($value);
        $this->flush();
    }
}
