<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GuardLogEntry;
use App\Entity\TimeSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GuardLogEntry>
 */
class GuardLogEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuardLogEntry::class);
    }

    /**
     * El historial de un tramo un día, del cambio más reciente al más antiguo.
     *
     * @return list<GuardLogEntry>
     */
    public function findForSlotAndDate(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        /** @var list<GuardLogEntry> $result */
        $result = $this->createQueryBuilder('l')
            ->where('l.timeSlot = :slot')
            ->andWhere('l.date = :date')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('l.createdAt', \SortDirection::Descending)
            ->addOrderBy('l.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $result;
    }
}
