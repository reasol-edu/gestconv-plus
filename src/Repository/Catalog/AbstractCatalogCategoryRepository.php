<?php

declare(strict_types=1);

namespace App\Repository\Catalog;

use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\EducationalCentre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Consultas comunes a las categorías de los catálogos (conductas, medidas de sanción y ubicaciones): las de un centro en su
 * orden, una por id y cuántas tiene el centro (la posición de la siguiente).
 *
 * @template T of CatalogCategoryInterface
 * @extends ServiceEntityRepository<T>
 */
abstract class AbstractCatalogCategoryRepository extends ServiceEntityRepository
{
    /** @return list<T> */
    public function findByCentreOrdered(EducationalCentre $centre): array
    {
        /** @var list<T> $result */
        $result = $this->createQueryBuilder('c')
            ->where('c.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('c.position', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** @return T|null */
    public function findById(string $id): ?CatalogCategoryInterface
    {
        /** @var T|null $result */
        $result = $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result;
    }

    public function countByCentre(EducationalCentre $centre): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
