<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\Catalog\CatalogEntryInterface;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Service\Catalog\AbstractCatalogSeeder;

final class GuardPostSeeder extends AbstractCatalogSeeder
{
    protected function configFile(): string
    {
        return 'guard_posts.yaml';
    }

    protected function hasCategories(): bool
    {
        return false;
    }

    protected function itemsKey(): string
    {
        return 'posts';
    }

    protected function createItem(
        EducationalCentre $centre,
        ?CatalogCategoryInterface $category,
        string $name,
        int $position,
    ): CatalogEntryInterface {
        return (new GuardPost())
            ->setEducationalCentre($centre)
            ->setName($name)
            ->setPosition($position);
    }
}
