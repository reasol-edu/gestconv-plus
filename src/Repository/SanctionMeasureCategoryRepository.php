<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SanctionMeasureCategory;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractCatalogCategoryRepository<SanctionMeasureCategory>
 */
class SanctionMeasureCategoryRepository extends AbstractCatalogCategoryRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SanctionMeasureCategory::class);
    }
}
