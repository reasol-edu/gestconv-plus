<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Activity;
use App\Entity\EducationalCentre;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Service\SubstitutionStacks;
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
     * Trae también los adjuntos de cada una (las pantallas de guardias preguntan por ellos en cada tarea).
     *
     * @return Activity[]
     */
    public function findByAcademicYearAndDate(AcademicYear $year, \DateTimeImmutable $date): array
    {
        /** @var list<Activity> $activities */
        $activities = $this->createQueryBuilder('act')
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

        $activities = $this->withoutSubstituted($activities, $year, $date);
        $this->preloadAttachments($activities);

        return $activities;
    }

    /**
     * Rellena con dos consultas todo lo que enseña la ficha de una ausencia de cada tarea (tramo, asignaturas con su grupo y adjuntos),
     * en lugar de una consulta por tarea y por dato. Hidrata las entidades que ya están cargadas.
     *
     * @param list<Activity> $activities
     */
    public function preloadDetails(array $activities): void
    {
        if ($activities === []) {
            return;
        }

        $qb           = $this->createQueryBuilder('act')
            ->select('act', 'ts', 's', 'g')
            ->join('act.timeSlot', 'ts')
            ->leftJoin('act.subjects', 's')
            ->leftJoin('s.group', 'g');
        $placeholders = [];
        foreach ($activities as $i => $activity) {
            $placeholders[] = ":act{$i}";
            $qb->setParameter("act{$i}", $activity->getId(), 'uuid');
        }
        $qb->where('act.id IN (' . implode(', ', $placeholders) . ')')->getQuery()->getResult();

        $this->preloadAttachments($activities);
    }

    /**
     * Rellena los adjuntos de esas tareas con una sola consulta. La colección es EXTRA_LAZY: sin esto, cada `isEmpty()` o `length`
     * sobre ella es una consulta `COUNT` por tarea. Un segundo `JOIN` de colección en la consulta de la lista multiplicaría sus filas.
     *
     * @param list<Activity> $activities
     */
    public function preloadAttachments(array $activities): void
    {
        if ($activities === []) {
            return;
        }

        $qb           = $this->createQueryBuilder('act')->select('act', 'att')->leftJoin('act.attachments', 'att');
        $placeholders = [];
        foreach ($activities as $i => $activity) {
            $placeholders[] = ":act{$i}";
            $qb->setParameter("act{$i}", $activity->getId(), 'uuid');
        }
        $qb->where('act.id IN (' . implode(', ', $placeholders) . ')')->getQuery()->getResult();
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

        return $this->withoutSubstituted($result, $slot->getAcademicYear(), $date);
    }

    /**
     * Quita las de quienes ese día tienen una sustitución en curso: la clase la da el sustituto/a.
     *
     * @param list<Activity> $activities
     *
     * @return list<Activity>
     */
    private function withoutSubstituted(array $activities, AcademicYear $year, \DateTimeImmutable $date): array
    {
        if ($activities === []) {
            return [];
        }
        $substitutions = $this->getEntityManager()->getRepository(TeacherSubstitution::class)->findByAcademicYear($year);
        $substituted   = SubstitutionStacks::on($substitutions, $date)->absentIds();

        return array_values(array_filter($activities, static fn (Activity $a): bool => !isset($substituted[$a->getAbsence()->getTeacher()->getId()->toRfc4122()])));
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
