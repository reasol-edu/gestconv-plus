<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\EducationalCentre;
use App\Repository\GuardPostRepository;
use App\Service\GuardPostSeeder;
use App\Tests\Integration\RepositoryTestCase;

class GuardPostSeederTest extends RepositoryTestCase
{
    public function testSeedCreatesTheExamplePostsActiveAndNeedingOnePerson(): void
    {
        /** @var GuardPostSeeder $seeder */
        $seeder = self::getContainer()->get(GuardPostSeeder::class);
        /** @var GuardPostRepository $repo */
        $repo   = self::getContainer()->get(GuardPostRepository::class);

        $centre = (new EducationalCentre())->setCode('41200950')->setName('IES')->setCity('Sevilla');
        $other  = (new EducationalCentre())->setCode('41200951')->setName('IES 2')->setCity('Sevilla');
        $this->persist($centre, $other);

        $seeder->seedForCentre($centre);
        $this->flush();

        $posts = $repo->findByCentreOrdered($centre);
        self::assertSame(['Aula de convivencia', 'Biblioteca'], array_map(static fn ($p): string => $p->getName(), $posts));
        foreach ($posts as $post) {
            self::assertTrue($post->isActive());
            self::assertSame(1, $post->getPeopleNeeded());
        }
        self::assertCount(0, $repo->findByCentreOrdered($other));
    }

    public function testOnlyTheCoexistenceRoomIsSeededAsAReferralDestination(): void
    {
        /** @var GuardPostSeeder $seeder */
        $seeder = self::getContainer()->get(GuardPostSeeder::class);
        /** @var GuardPostRepository $repo */
        $repo   = self::getContainer()->get(GuardPostRepository::class);
        $centre = (new EducationalCentre())->setCode('41200952')->setName('IES')->setCity('Sevilla');
        $this->persist($centre);

        $seeder->seedForCentre($centre);
        $this->flush();

        $targets = $repo->findActiveReferralTargets($centre);
        self::assertSame(['Aula de convivencia'], array_map(static fn ($p): string => $p->getName(), $targets));
    }
}
