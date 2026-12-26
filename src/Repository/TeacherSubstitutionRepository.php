<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TeacherSubstitution>
 */
class TeacherSubstitutionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeacherSubstitution::class);
    }

    /**
     * Las sustituciones del curso, terminadas o no, de la más reciente a la más antigua y con sus dos docentes.
     *
     * @return list<TeacherSubstitution>
     */
    public function findByAcademicYear(AcademicYear $year): array
    {
        /** @var list<TeacherSubstitution> $result */
        $result = $this->createQueryBuilder('s')
            ->addSelect('r', 't')
            ->join('s.replaced', 'r')
            ->join('s.substitute', 't')
            ->where('s.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.startsOn', \SortDirection::Descending)
            ->addOrderBy('s.createdAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** La sustitución en curso de un docente (quién le sustituye ahora), si la hay. */
    public function findOpenByReplaced(AcademicYear $year, Teacher $replaced): ?TeacherSubstitution
    {
        return $this->findOneBy(['academicYear' => $year, 'replaced' => $replaced, 'endedOn' => null]);
    }

    /**
     * Las sustituciones en curso que hace un docente (a quién sustituye ahora).
     *
     * @return list<TeacherSubstitution>
     */
    public function findOpenBySubstitute(AcademicYear $year, Teacher $substitute): array
    {
        return $this->findBy(['academicYear' => $year, 'substitute' => $substitute, 'endedOn' => null]);
    }
}
