<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Activity;
use App\Entity\GuardCoverage;
use App\Entity\GuardPost;
use App\Entity\TimeSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<GuardCoverage>
 */
class GuardCoverageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuardCoverage::class);
    }

    public function findById(string $id): ?GuardCoverage
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $result = $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardCoverage ? $result : null;
    }

    /**
     * Todo lo que se cubre en un tramo un día, con sus asignaciones, en el orden en que se dio de alta.
     *
     * @return list<GuardCoverage>
     */
    public function findForSlotAndDate(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        /** @var list<GuardCoverage> $result */
        $result = $this->createQueryBuilder('c')
            ->leftJoin('c.shifts', 's')->addSelect('s')
            ->leftJoin('s.teacher', 't')->addSelect('t')
            ->where('c.timeSlot = :slot')
            ->andWhere('c.date = :date')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('c.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findPostCoverage(TimeSlot $slot, \DateTimeImmutable $date, GuardPost $post): ?GuardCoverage
    {
        $result = $this->createQueryBuilder('c')
            ->where('c.timeSlot = :slot')
            ->andWhere('c.date = :date')
            ->andWhere('c.guardPost = :post')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->setParameter('post', $post->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardCoverage ? $result : null;
    }

    public function findByActivity(Activity $activity): ?GuardCoverage
    {
        $result = $this->createQueryBuilder('c')
            ->where('c.activity = :activity')
            ->setParameter('activity', $activity->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardCoverage ? $result : null;
    }

    /**
     * Las coberturas de varias actividades, con sus asignaciones: quién cubrió cada clase que dejó un docente ausente.
     *
     * @param list<Activity> $activities
     * @return array<string, GuardCoverage> por id (RFC 4122) de la actividad
     */
    public function findByActivities(array $activities): array
    {
        if ($activities === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('c')
            ->leftJoin('c.shifts', 's')->addSelect('s')
            ->leftJoin('s.teacher', 't')->addSelect('t');
        $placeholders = [];
        foreach ($activities as $i => $activity) {
            $placeholders[] = ":act$i";
            $qb->setParameter("act$i", $activity->getId(), 'uuid');
        }
        /** @var list<GuardCoverage> $found */
        $found = $qb->where('c.activity IN (' . implode(', ', $placeholders) . ')')->getQuery()->getResult();

        $result = [];
        foreach ($found as $coverage) {
            $activity = $coverage->getActivity();
            if ($activity !== null) {
                $result[$activity->getId()->toRfc4122()] = $coverage;
            }
        }

        return $result;
    }

    /** Cuántas coberturas (con o sin asignaciones) tiene un puesto: si es más de 0, no se puede borrar. */
    public function countByPost(GuardPost $post): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.guardPost = :post')
            ->setParameter('post', $post->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
