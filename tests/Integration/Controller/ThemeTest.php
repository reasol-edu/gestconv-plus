<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\Teacher;
use App\Entity\TeacherSettingValue;
use App\Tests\Integration\ControllerTestCase;

/** El tema de color: lo que se escribe en <html> según el ajuste «display.theme» de cada docente y de la plataforma. */
final class ThemeTest extends ControllerTestCase
{
    private EducationalCentre $centre;
    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('70' . substr(md5(uniqid('', true)), 0, 6))->setName('IES Tema')->setCity('Sevilla');
        $year         = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $this->centre->setActiveAcademicYear($year);
        $this->teacher = (new Teacher(new PersonName('Tema', 'Docente')))->setUsername('tema' . substr(md5(uniqid('', true)), 0, 6));
        $this->teacher->addAcademicYear($year);
        $this->persist($this->centre, $year, $this->teacher);
    }

    private function definition(): SettingDefinition
    {
        /** @var SettingDefinition $definition */
        $definition = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => 'display.theme']);

        return $definition;
    }

    private function themeOf(string $url): string
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('html')->attr('data-theme');
    }

    public function testWithoutAChoiceTheThemeFollowsTheDevice(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        self::assertSame('system', $this->themeOf('/calendario'));
    }

    public function testEveryPageLoadsTheThemeScriptInTheHead(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/calendario');

        self::assertCount(1, $crawler->filter('head script[src$="/static/theme.js"]'));
        self::assertFileExists(dirname(__DIR__, 3) . '/public/static/theme.js');
    }

    public function testATeachersChoiceWins(): void
    {
        $this->persist((new TeacherSettingValue())->setDefinition($this->definition())->setTeacher($this->teacher)->setValue('dark'));
        $this->loginAs($this->teacher, $this->centre);

        self::assertSame('dark', $this->themeOf('/calendario'));
    }

    public function testThePlatformDefaultAppliesToWhoHasNotChosenAndToTheLoginPage(): void
    {
        $this->persist((new GlobalSettingValue())->setDefinition($this->definition())->setValue('dark'));

        self::assertSame('dark', $this->themeOf('/login'));

        $this->loginAs($this->teacher, $this->centre);
        self::assertSame('dark', $this->themeOf('/calendario'));
    }

    public function testAnUnknownValueFallsBackToTheDevice(): void
    {
        $this->persist((new TeacherSettingValue())->setDefinition($this->definition())->setTeacher($this->teacher)->setValue('sepia'));
        $this->loginAs($this->teacher, $this->centre);

        self::assertSame('system', $this->themeOf('/calendario'));
    }

    public function testTheBoardKeepsItsOwnThemeWhateverThePersonChose(): void
    {
        $this->persist((new TeacherSettingValue())->setDefinition($this->definition())->setTeacher($this->teacher)->setValue('dark'));
        $this->centre->addAdmin($this->teacher);
        $this->persist($this->centre);
        $this->loginAs($this->teacher, $this->centre);

        self::assertSame('light', $this->themeOf('/calendario/tablon'));
    }
}
