<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Activity;
use App\Entity\EducationalCentre;
use App\Entity\TimeSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Activity>
 */
class ActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Activity::class);
    }

    public function findById(string $id): ?Activity
    {
        $result = $this->createQueryBuilder('a')
            ->where('a.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Activity ? $result : null;
    }

    /**
     * Las tareas de las ausencias de un día; las de ausencias con docente sustituto/a no cuentan.
     *
     * @return Activity[]
     */
    public function findByAcademicYearAndDate(AcademicYear $year, \DateTimeImmutable $date): array
    {
        return $this->createQueryBuilder('act')
            ->join('act.absence', 'ab')
            ->join('ab.teacher', 't')
            ->addSelect('ab', 't')
            ->leftJoin('act.subjects', 's')
            ->addSelect('s')
            ->where('ab.academicYear = :year')
            ->andWhere('ab.hasSubstitute = false')
            ->andWhere('act.date = :date')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('t.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('t.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Las tareas que los docentes ausentes dejaron para un tramo un día (las de ausencias con sustituto/a no cuentan).
     *
     * @return list<Activity>
     */
    public function findByTimeSlotAndDate(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        /** @var list<Activity> $result */
        $result = $this->createQueryBuilder('act')
            ->join('act.absence', 'ab')
            ->join('ab.teacher', 't')
            ->addSelect('ab', 't')
            ->leftJoin('act.subjects', 's')
            ->addSelect('s')
            ->where('act.timeSlot = :slot')
            ->andWhere('ab.hasSubstitute = false')
            ->andWhere('act.date = :date')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('t.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('t.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** @return Activity[] */
    public function findWithAttachmentsOlderThan(EducationalCentre $centre, \DateTimeImmutable $cutoff): array
    {
        return $this->createQueryBuilder('act')
            ->join('act.absence', 'ab')
            ->join('ab.academicYear', 'y')
            ->join('act.attachments', 'att')
            ->addSelect('att')
            ->where('y.educationalCentre = :centre')
            ->andWhere('act.date < :cutoff')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();
    }
}
