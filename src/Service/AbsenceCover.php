<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Absence;
use App\Entity\TeacherSubstitution;
use App\Repository\TeacherSubstitutionRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

/** Si una ausencia está cubierta entera por un sustituto/a: lo dice ella misma o hay una sustitución todos sus días. */
#[AsDoctrineListener(event: Events::postFlush)]
final class AbsenceCover implements ResetInterface
{
    /** @var array<string, list<TeacherSubstitution>> sustituciones por curso, recordadas hasta el siguiente flush (los listados preguntan en cada fila) */
    private array $memo = [];

    public function __construct(private readonly TeacherSubstitutionRepository $substitutions) {}

    public function isCovered(Absence $absence): bool
    {
        if ($absence->hasSubstitute()) {
            return true;
        }
        $year = $absence->getAcademicYear();
        $all  = $this->memo[$year->getId()->toRfc4122()] ??= $this->substitutions->findByAcademicYear($year);

        return SubstitutionStacks::uncovered($all, $absence) === [];
    }

    public function postFlush(): void
    {
        $this->reset();
    }

    public function reset(): void
    {
        $this->memo = [];
    }
}
