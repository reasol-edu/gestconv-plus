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

    /**
     * Las sustituciones en curso de un curso académico.
     *
     * @return list<TeacherSubstitution>
     */
    public function findOpenByAcademicYear(AcademicYear $year): array
    {
        // En memoria: la que se acaba de terminar sin guardar todavía consta como abierta en la base de datos.
        return array_values(array_filter($this->findByAcademicYear($year), static fn (TeacherSubstitution $s): bool => $s->isOpen()));
    }

    /** La sustitución en curso de un docente (quién le sustituye ahora), si la hay. */
    public function findOpenByReplaced(AcademicYear $year, Teacher $replaced): ?TeacherSubstitution
    {
        foreach ($this->findOpenByAcademicYear($year) as $substitution) {
            if ($substitution->getReplaced() === $replaced) {
                return $substitution;
            }
        }

        return null;
    }

    /**
     * Las sustituciones en curso que hace un docente (a quién sustituye ahora).
     *
     * @return list<TeacherSubstitution>
     */
    public function findOpenBySubstitute(AcademicYear $year, Teacher $substitute): array
    {
        return array_values(array_filter(
            $this->findOpenByAcademicYear($year),
            static fn (TeacherSubstitution $s): bool => $s->getSubstitute() === $substitute,
        ));
    }

    /**
     * Los cursos con sustituciones en curso aunque su centro ya tenga otro activo.
     *
     * @return list<AcademicYear>
     */
    public function findInactiveYearsWithOpen(): array
    {
        /** @var list<AcademicYear> $result */
        $result = $this->getEntityManager()->createQueryBuilder()
            ->select('y')
            ->from(AcademicYear::class, 'y')
            ->join('y.educationalCentre', 'c')
            ->where('c.activeAcademicYear IS NOT NULL')
            ->andWhere('c.activeAcademicYear != y')
            ->andWhere('EXISTS (SELECT s.id FROM ' . TeacherSubstitution::class . ' s WHERE s.academicYear = y AND s.endedOn IS NULL)')
            ->orderBy('y.id')
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Los cursos, de cualquier centro, con sustituciones en curso en que participa un docente, de un lado o del otro.
     *
     * Devuelve los cursos y no las sustituciones para poder bloquearlos antes de leerlas: las que ya estén en memoria no se
     * actualizan al volver a consultarlas, y otra persona puede terminarlas mientras se espera.
     *
     * @return list<AcademicYear> siempre en el mismo orden, para que dos peticiones no se bloqueen entre sí
     */
    public function findYearsWithOpenInvolving(Teacher $teacher): array
    {
        /** @var list<AcademicYear> $result */
        $result = $this->getEntityManager()->createQueryBuilder()
            ->select('y')
            ->from(AcademicYear::class, 'y')
            ->where('EXISTS (SELECT s.id FROM ' . TeacherSubstitution::class . ' s'
                . ' WHERE s.academicYear = y AND s.endedOn IS NULL AND (s.replaced = :teacher OR s.substitute = :teacher))')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->orderBy('y.id')
            ->getQuery()
            ->getResult();

        return $result;
    }
}
