<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LocationOptionCategory;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractCatalogCategoryRepository<LocationOptionCategory>
 */
class LocationOptionCategoryRepository extends AbstractCatalogCategoryRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LocationOptionCategory::class);
    }
}
