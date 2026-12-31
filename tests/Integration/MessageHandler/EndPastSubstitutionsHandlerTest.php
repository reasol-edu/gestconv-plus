<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Message\EndPastSubstitutionsMessage;
use App\MessageHandler\EndPastSubstitutionsHandler;
use App\Tests\Integration\RepositoryTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class EndPastSubstitutionsHandlerTest extends RepositoryTestCase
{
    use ClockSensitiveTrait;

    private EducationalCentre $centre;
    private AcademicYear $past;
    private AcademicYear $active;
    private Teacher $old;
    private Teacher $new;

    protected function setUp(): void
    {
        self::mockTime('2026-09-15 01:20:00');
        parent::setUp();
        $this->centre = (new EducationalCentre())->setCode('48555555')->setName('IES')->setCity('Sevilla');
        $this->past   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $this->active = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->old    = (new Teacher(new PersonName('Ana', 'Antigua')))->setUsername('antigua');
        $this->new    = (new Teacher(new PersonName('Nico', 'Nuevo')))->setUsername('nuevo');
        $this->persist($this->centre, $this->past, $this->active, $this->old, $this->new);
        // Así quedaban hasta la 1.49.0: los perfiles copiados, y la sustitución abierta en un curso que ya no es el activo.
        foreach ([$this->old, $this->new] as $teacher) {
            $this->centre->addAdmin($teacher)->addCounselor($teacher);
        }
        $this->centre->setActiveAcademicYear($this->active);
        $this->flush();
    }

    public function testItEndsWhatWasLeftOpenInAPastYear(): void
    {
        $left = $this->open($this->past);

        $this->handle();

        self::assertSame('2026-09-15', $left->getEndedOn()?->format('Y-m-d'));
        self::assertFalse($this->centre->getAdmins()->contains($this->new));
        self::assertFalse($this->centre->getCounselors()->contains($this->new));
        self::assertTrue($this->centre->getAdmins()->contains($this->old));
    }

    public function testItLeavesTheActiveYearAndCentresWithoutOneAlone(): void
    {
        $current = $this->open($this->active);
        $this->handle();
        self::assertTrue($current->isOpen());

        $this->centre->setActiveAcademicYear(null);
        $this->flush();
        $this->handle();
        self::assertTrue($current->isOpen());
        self::assertTrue($this->centre->getAdmins()->contains($this->new));
    }

    public function testProfilesStillNeededInTheActiveYearAreKeptUntilThatReplacementEnds(): void
    {
        $left = $this->open($this->past);
        // Se volvió a registrar en el curso nuevo: como ya los tenía, no se anotó nada.
        $current = $this->open($this->active, []);

        $this->handle();

        self::assertFalse($left->isOpen());
        self::assertTrue($current->isOpen());
        self::assertTrue($this->centre->getCounselors()->contains($this->new));
        self::assertEqualsCanonicalizing(['profile:admin', 'profile:counselor'], $current->getInherited());
    }

    /** @param list<string> $inherited */
    private function open(AcademicYear $year, array $inherited = ['profile:admin', 'profile:counselor']): TeacherSubstitution
    {
        $substitution = (new TeacherSubstitution($year, $this->old, $this->new, new \DateTimeImmutable('2026-01-12')))->addInherited($inherited);
        $this->persist($substitution);

        return $substitution;
    }

    private function handle(): void
    {
        /** @var EndPastSubstitutionsHandler $handler */
        $handler = self::getContainer()->get(EndPastSubstitutionsHandler::class);
        $handler(new EndPastSubstitutionsMessage());
    }
}
