<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Entity\IssuePriority;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Prioridades de incidencia por defecto de un centro nuevo, como los demás catálogos: las de config/issue_priorities.yaml (nombre,
 * color y plazo máximo de resolución en días lectivos, 0 = no procede), en ese orden. Los centros que ya existían las recibieron en
 * la migración que creó el módulo.
 */
final class IssuePrioritySeeder
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    public function seedForCentre(EducationalCentre $centre): void
    {
        foreach ($this->defaults() as $position => ['name' => $name, 'color' => $color, 'max_days' => $maxDays]) {
            $this->em->persist(
                (new IssuePriority())
                    ->setEducationalCentre($centre)
                    ->setName($name)
                    ->setColor($color)
                    ->setPosition($position)
                    ->setRecommendedDays(0)
                    ->setMaxDays($maxDays),
            );
        }
    }

    /** @return list<array{name: string, color: string, max_days: int}> las prioridades del fichero, las que estén completas */
    public function defaults(): array
    {
        $config = Yaml::parseFile($this->projectDir . '/config/issue_priorities.yaml');
        $raw    = \is_array($config) && \is_array($config['priorities'] ?? null) ? $config['priorities'] : [];

        $priorities = [];
        foreach ($raw as $item) {
            if (!\is_array($item) || !\is_string($item['name'] ?? null) || trim($item['name']) === ''
                || !\is_string($item['color'] ?? null) || preg_match('/^#[0-9a-fA-F]{6}$/', $item['color']) !== 1) {
                continue;
            }
            $priorities[] = ['name' => trim($item['name']), 'color' => $item['color'], 'max_days' => max(0, \is_int($item['max_days'] ?? null) ? $item['max_days'] : 0)];
        }

        return $priorities;
    }
}
