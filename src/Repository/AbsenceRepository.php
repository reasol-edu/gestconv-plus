<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Absence;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Service\DateInput;
use App\Service\SubstitutionStacks;
use App\Service\UncoveredAbsence;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Absence>
 */
class AbsenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Absence::class);
    }

    public function findById(string $id): ?Absence
    {
        $result = $this->createQueryBuilder('a')
            ->where('a.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Absence ? $result : null;
    }

    /**
     * Las ausencias del curso para el calendario: los días en que no hay quien sustituya al docente.
     *
     * @return list<UncoveredAbsence>
     */
    public function findWithDatesForAcademicYear(AcademicYear $year): array
    {
        /** @var list<Absence> $result */
        $result = $this->createQueryBuilder('a')
            ->addSelect('t')
            ->join('a.teacher', 't')
            ->where('a.academicYear = :year')
            ->andWhere('a.hasSubstitute = false')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('a.startDate', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
        $substitutions = $this->substitutionsOf($year);

        return array_merge(...array_map(static fn (Absence $a): array => SubstitutionStacks::uncovered($substitutions, $a), $result));
    }

    /**
     * Lo mismo que {@see findTeachersAbsentOn()} para varios días a la vez, con dos consultas en total en vez de tres
     * por día. La clave de cada entrada es el día en formato Y-m-d; los días sin ausencias llevan una lista vacía.
     *
     * @param list<\DateTimeImmutable> $days
     *
     * @return array<string, list<Teacher>>
     */
    public function findTeachersAbsentOnDays(AcademicYear $year, array $days): array
    {
        $result = [];
        foreach ($days as $day) {
            $result[$day->format('Y-m-d')] = [];
        }
        if ($days === []) {
            return $result;
        }

        $first = min($days);
        $last  = max($days);

        // Las ausencias del rango con su docente cargado, ya ordenadas por nombre.
        /** @var list<Absence> $absences */
        $absences = $this->createQueryBuilder('a')
            ->addSelect('t')
            ->join('a.teacher', 't')
            ->where('a.academicYear = :year')
            ->andWhere('a.hasSubstitute = false')
            ->andWhere('a.startDate <= :last')
            ->andWhere('a.endDate >= :first')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('first', $first, Types::DATE_IMMUTABLE)
            ->setParameter('last', $last, Types::DATE_IMMUTABLE)
            ->orderBy('t.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('t.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $substitutions = $this->substitutionsOf($year);
        $seen          = [];
        foreach ($days as $day) {
            $seen[$day->format('Y-m-d')] = SubstitutionStacks::on($substitutions, $day)->absentIds();
        }
        foreach ($absences as $absence) {
            $teacher = $absence->getTeacher();
            foreach ($days as $day) {
                $key = $day->format('Y-m-d');
                if ($day >= $absence->getStartDate() && $day <= $absence->getEndDate() && !isset($seen[$key][$teacher->getId()->toRfc4122()])) {
                    $seen[$key][$teacher->getId()->toRfc4122()] = true;
                    $result[$key][]                              = $teacher;
                }
            }
        }

        return $result;
    }

    /**
     * El profesorado ausente un día, sin quienes tienen docente sustituto/a (porque lo dice su ausencia o porque hay una
     * sustitución en curso).
     *
     * @return list<Teacher>
     */
    public function findTeachersAbsentOn(AcademicYear $year, \DateTimeImmutable $date): array
    {
        $em = $this->getEntityManager();

        /** @var list<string> $teacherIds */
        $teacherIds = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.teacher)')
            ->where('a.academicYear = :year')
            ->andWhere('a.hasSubstitute = false')
            ->andWhere('a.startDate <= :date')
            ->andWhere('a.endDate >= :date')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleColumnResult();

        if ($teacherIds === []) {
            return [];
        }

        /** @var list<Teacher> $result */
        $result = $em->createQueryBuilder()
            ->select('t')
            ->from(Teacher::class, 't')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', array_unique($teacherIds))
            ->orderBy('t.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('t.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
        $substituted = SubstitutionStacks::on($this->substitutionsOf($year), $date)->absentIds();

        return array_values(array_filter($result, static fn (Teacher $t): bool => !isset($substituted[$t->getId()->toRfc4122()])));
    }

    /** @return list<TeacherSubstitution> */
    private function substitutionsOf(AcademicYear $year): array
    {
        return $this->getEntityManager()->getRepository(TeacherSubstitution::class)->findByAcademicYear($year);
    }

    /**
     * Quién tiene un día docente sustituto/a: porque lo dice su ausencia o porque hay una sustitución en curso
     * ({@see TeacherSubstitution}). Esas personas no hacen su guardia ese día.
     *
     * @return array<string, true> ids (RFC 4122) de los docentes
     */
    public function findSubstitutedTeacherIdsOn(AcademicYear $year, \DateTimeImmutable $date): array
    {
        // Se selecciona t.id (no IDENTITY): así el id llega ya como Uuid en cualquier plataforma.
        /** @var list<array{id: mixed}> $rows */
        $rows = $this->createQueryBuilder('a')
            ->select('t.id AS id')
            ->join('a.teacher', 't')
            ->where('a.academicYear = :year')
            ->andWhere('a.hasSubstitute = true')
            ->andWhere('a.startDate <= :date')
            ->andWhere('a.endDate >= :date')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $result = SubstitutionStacks::on($this->substitutionsOf($year), $date)->absentIds();
        foreach ($rows as $row) {
            if ($row['id'] instanceof \Symfony\Component\Uid\Uuid) {
                $result[$row['id']->toRfc4122()] = true;
            }
        }

        return $result;
    }

    /** @return Absence[] */
    public function findByTeacherAndYearOrderedByStartDate(Teacher $teacher, AcademicYear $year): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.teacher = :teacher')
            ->andWhere('a.academicYear = :year')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('a.startDate', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{
     *   dateFrom?: string,
     *   dateTo?: string,
     *   teacherId?: string,
     * } $filters
     * @return Query<null, Absence>
     */
    public function createFilteredQuery(AcademicYear $year, array $filters = []): Query
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('t')
            ->join('a.teacher', 't')
            ->where('a.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('a.endDate', \SortDirection::Descending);

        if (!empty($filters['teacherId'])) {
            $qb->andWhere('t.id = :teacher')->setParameter('teacher', $filters['teacherId'], 'uuid');
        }

        // Columnas de fecha (sin hora): se compara con el día escrito tal cual.
        $from = DateInput::parse($filters['dateFrom'] ?? null);
        if ($from !== null) {
            $qb->andWhere('a.endDate >= :dateFrom')->setParameter('dateFrom', $from, Types::DATE_IMMUTABLE);
        }

        $to = DateInput::parse($filters['dateTo'] ?? null);
        if ($to !== null) {
            $qb->andWhere('a.startDate <= :dateTo')->setParameter('dateTo', $to, Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery();
    }
}
