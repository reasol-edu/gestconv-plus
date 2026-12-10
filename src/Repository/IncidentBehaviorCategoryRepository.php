<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\IncidentBehaviorCategory;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractCatalogCategoryRepository<IncidentBehaviorCategory>
 */
class IncidentBehaviorCategoryRepository extends AbstractCatalogCategoryRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IncidentBehaviorCategory::class);
    }
}
