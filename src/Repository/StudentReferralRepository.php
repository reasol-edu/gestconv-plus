<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GuardPost;
use App\Entity\StudentReferral;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StudentReferral>
 */
class StudentReferralRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StudentReferral::class);
    }

    /** Cuántas visitas tiene un destino: si es más de 0, no se puede borrar. */
    public function countByPost(GuardPost $post): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.referralPost = :post')
            ->setParameter('post', $post->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
