<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\EducationalCentre;
use App\Entity\IssuePriority;
use App\Repository\IssuePriorityRepository;
use App\Service\IssuePrioritySeeder;
use App\Tests\Integration\RepositoryTestCase;

/** Las prioridades de incidencia de un centro nuevo salen de config/issue_priorities.yaml, en su orden y con su color y plazo. */
class IssuePrioritySeederTest extends RepositoryTestCase
{
    public function testSeedCreatesThePrioritiesOfTheConfigFileInOrder(): void
    {
        $seeder = self::getContainer()->get(IssuePrioritySeeder::class);
        $repo   = self::getContainer()->get(IssuePriorityRepository::class);
        \assert($seeder instanceof IssuePrioritySeeder && $repo instanceof IssuePriorityRepository);

        $centre = (new EducationalCentre())->setCode('41200990')->setName('IES Prioridades')->setCity('Sevilla');
        $other  = (new EducationalCentre())->setCode('41200991')->setName('IES Otro')->setCity('Sevilla');
        $this->persist($centre, $other);

        $seeder->seedForCentre($centre);
        $this->flush();

        $priorities = $repo->findByCentreOrdered($centre);
        self::assertSame(
            [['Crítica', '#dc2626', 1], ['Alta', '#ea580c', 7], ['Media', '#ca8a04', 0], ['Baja', '#16a34a', 0]],
            array_map(static fn (IssuePriority $p): array => [$p->getName(), $p->getColor(), $p->getMaxDays()], $priorities),
        );
        self::assertSame([0, 1, 2, 3], array_map(static fn (IssuePriority $p): int => $p->getPosition(), $priorities));
        self::assertSame([], $repo->findByCentreOrdered($other), 'solo el centro sembrado');
    }
}
