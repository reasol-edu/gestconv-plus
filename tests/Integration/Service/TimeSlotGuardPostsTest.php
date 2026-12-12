<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\TimeSlot;
use App\Repository\TimeSlotRepository;
use App\Tests\Integration\RepositoryTestCase;

/** Los puestos habilitados en cada tramo se guardan y desaparecen del tramo al borrar el puesto. */
class TimeSlotGuardPostsTest extends RepositoryTestCase
{
    public function testEnabledPostsArePersistedPerSlotAndRemovedWithThePost(): void
    {
        $centre = (new EducationalCentre())->setCode('41200960')->setName('IES')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $library = (new GuardPost())->setEducationalCentre($centre)->setName('Biblioteca');
        $room    = (new GuardPost())->setEducationalCentre($centre)->setName('Aula de convivencia')->setPosition(1);
        $monday  = $this->slot($year, 'Lunes 3ª', 0);
        $tuesday = $this->slot($year, 'Martes 3ª', 1);
        $this->persist($centre, $year, $library, $room, $monday, $tuesday);

        $monday->addGuardPost($library)->addGuardPost($room);
        $tuesday->addGuardPost($library);
        $this->flush();
        $this->em->clear();

        /** @var TimeSlotRepository $repo */
        $repo = self::getContainer()->get(TimeSlotRepository::class);
        $slots = [];
        foreach ($repo->findByAcademicYearOrderedWithGuards($this->em->find(AcademicYear::class, $year->getId())) as $slot) {
            $slots[$slot->getName()] = array_map(static fn (GuardPost $p): string => $p->getName(), $slot->getGuardPosts()->toArray());
        }
        sort($slots['Lunes 3ª']);
        self::assertSame(['Aula de convivencia', 'Biblioteca'], $slots['Lunes 3ª']);
        self::assertSame(['Biblioteca'], $slots['Martes 3ª']);

        $this->em->remove($this->em->find(GuardPost::class, $library->getId()));
        $this->flush();
        $this->em->clear();

        $reloaded = $this->em->find(TimeSlot::class, $tuesday->getId());
        self::assertNotNull($reloaded);
        self::assertCount(0, $reloaded->getGuardPosts());
    }

    private function slot(AcademicYear $year, string $name, int $day): TimeSlot
    {
        return (new TimeSlot())
            ->setName($name)
            ->setDayOfWeek($day)
            ->setStartTime(new \DateTimeImmutable('10:15'))
            ->setEndTime(new \DateTimeImmutable('11:10'))
            ->setAcademicYear($year);
    }
}
