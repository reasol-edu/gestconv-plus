<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\Catalog\CatalogEntryInterface;
use App\Entity\EducationalCentre;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Repository\GuardPostRepository;
use App\Repository\SanctionMeasureCategoryRepository;
use App\Repository\SanctionMeasureRepository;
use App\Service\Catalog\AbstractCatalogImporter;
use Doctrine\ORM\EntityManagerInterface;

class SanctionMeasureImporter extends AbstractCatalogImporter
{
    public function __construct(
        EntityManagerInterface $em,
        private readonly SanctionMeasureCategoryRepository $categories,
        private readonly SanctionMeasureRepository $measures,
        private readonly GuardPostRepository $posts,
    ) {
        parent::__construct($em);
    }

    protected function hasCategories(): bool
    {
        return true;
    }

    protected function itemsKey(): string
    {
        return 'measures';
    }

    protected function findExistingCategories(EducationalCentre $centre): iterable
    {
        return $this->categories->findByCentreOrdered($centre);
    }

    protected function countExistingCategories(EducationalCentre $centre): int
    {
        return $this->categories->countByCentre($centre);
    }

    protected function createCategory(EducationalCentre $centre, string $name, int $position): CatalogCategoryInterface
    {
        return (new SanctionMeasureCategory())
            ->setEducationalCentre($centre)
            ->setName($name)
            ->setPosition($position);
    }

    protected function findExistingItemsForCategory(CatalogCategoryInterface $category): iterable
    {
        assert($category instanceof SanctionMeasureCategory);

        return $this->measures->findByCategoryOrdered($category);
    }

    protected function countExistingItemsForCategory(CatalogCategoryInterface $category): int
    {
        assert($category instanceof SanctionMeasureCategory);

        return $this->measures->countByCategory($category);
    }

    protected function createItem(
        EducationalCentre $centre,
        ?CatalogCategoryInterface $category,
        string $name,
        int $position,
    ): CatalogEntryInterface {
        assert($category instanceof SanctionMeasureCategory);

        return (new SanctionMeasure())
            ->setEducationalCentre($centre)
            ->setCategory($category)
            ->setName($name)
            ->setPosition($position);
    }

    protected function applyItemExtra(CatalogEntryInterface $item, array $itemData): void
    {
        assert($item instanceof SanctionMeasure);

        $item->setHasDateRange((bool) ($itemData['has_date_range'] ?? false));

        // El destino va por nombre: si el fichero no lo trae no se toca el que ya tuviera la medida; si el puesto no existe en el
        // centro (o ya no admite expulsados), la medida se queda sin destino. Conviene importar antes los puestos de guardia.
        if (array_key_exists('referral_post', $itemData)) {
            $name = $itemData['referral_post'];
            $post = is_string($name) && trim($name) !== ''
                ? $this->posts->findOneByCentreAndName($item->getEducationalCentre(), $name)
                : null;
            $item->setReferralPost($post !== null && $post->acceptsReferrals() ? $post : null);
        }
    }
}
