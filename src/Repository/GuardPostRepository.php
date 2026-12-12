<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<GuardPost>
 */
class GuardPostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuardPost::class);
    }

    /** @return list<GuardPost> */
    public function findByCentreOrdered(EducationalCentre $centre): array
    {
        /** @var list<GuardPost> $result */
        $result = $this->createQueryBuilder('p')
            ->where('p.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('p.position', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** @return list<GuardPost> */
    public function findActiveByCentreOrdered(EducationalCentre $centre): array
    {
        /** @var list<GuardPost> $result */
        $result = $this->createQueryBuilder('p')
            ->where('p.educationalCentre = :centre')
            ->andWhere('p.active = true')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('p.position', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findById(string $id): ?GuardPost
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $result = $this->createQueryBuilder('p')
            ->where('p.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardPost ? $result : null;
    }

    /**
     * Los destinos de expulsión que se pueden elegir hoy: puestos activos del centro marcados como destino.
     *
     * @return list<GuardPost>
     */
    public function findActiveReferralTargets(EducationalCentre $centre): array
    {
        /** @var list<GuardPost> $result */
        $result = $this->createQueryBuilder('p')
            ->where('p.educationalCentre = :centre')
            ->andWhere('p.active = true')
            ->andWhere('p.acceptsReferrals = true')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('p.position', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** El puesto del centro con ese nombre (sin distinguir mayúsculas), p. ej. para enlazar una medida con su destino al importar. */
    public function findOneByCentreAndName(EducationalCentre $centre, string $name): ?GuardPost
    {
        $result = $this->createQueryBuilder('p')
            ->where('p.educationalCentre = :centre')
            ->andWhere('LOWER(p.name) = :name')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('name', mb_strtolower(trim($name)))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardPost ? $result : null;
    }

    /**
     * Si el puesto está en uso como destino de expulsión (una visita, un parte o una medida de sanción lo referencian): no se puede
     * borrar ni dejar de admitir expulsados sin dejar esos datos huérfanos.
     */
    public function isUsedAsReferralTarget(GuardPost $post): bool
    {
        $em = $this->getEntityManager();
        foreach (['App\Entity\StudentReferral', 'App\Entity\IncidentReport', 'App\Entity\SanctionMeasure'] as $entity) {
            $count = (int) $em->createQuery(sprintf('SELECT COUNT(e.id) FROM %s e WHERE e.referralPost = :post', $entity))
                ->setParameter('post', $post->getId(), 'uuid')
                ->getSingleScalarResult();
            if ($count > 0) {
                return true;
            }
        }

        return false;
    }

    /** Si alguna medida de sanción lleva a este puesto como destino (impide dejar de admitir expulsados). */
    public function isUsedByMeasures(GuardPost $post): bool
    {
        return (int) $this->getEntityManager()
            ->createQuery('SELECT COUNT(m.id) FROM App\Entity\SanctionMeasure m WHERE m.referralPost = :post')
            ->setParameter('post', $post->getId(), 'uuid')
            ->getSingleScalarResult() > 0;
    }

    public function countByCentre(EducationalCentre $centre): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
