<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GuardCompensation;
use App\Entity\TimeSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<GuardCompensation>
 */
class GuardCompensationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuardCompensation::class);
    }

    /**
     * Las compensaciones sin anular de un tramo, de la más reciente a la más antigua.
     *
     * @return list<GuardCompensation>
     */
    public function findActiveForSlot(TimeSlot $slot): array
    {
        /** @var list<GuardCompensation> $result */
        $result = $this->createQueryBuilder('c')
            ->addSelect('t')
            ->join('c.teacher', 't')
            ->where('c.timeSlot = :slot')
            ->andWhere('c.cancelledAt IS NULL')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->orderBy('c.date', \SortDirection::Descending)
            ->addOrderBy('c.createdAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findActiveForSlotAndId(TimeSlot $slot, string $id): ?GuardCompensation
    {
        return Uuid::isValid($id) ? $this->findOneBy(['id' => Uuid::fromString($id), 'timeSlot' => $slot, 'cancelledAt' => null]) : null;
    }
}
