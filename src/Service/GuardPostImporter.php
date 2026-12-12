<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\Catalog\CatalogEntryInterface;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardPostRepository;
use App\Service\Catalog\AbstractCatalogImporter;
use Doctrine\ORM\EntityManagerInterface;

class GuardPostImporter extends AbstractCatalogImporter
{
    public function __construct(
        EntityManagerInterface $em,
        private readonly GuardPostRepository $posts,
        private readonly GuardCoverageRepository $coverages,
    ) {
        parent::__construct($em);
    }

    protected function hasCategories(): bool
    {
        return false;
    }

    protected function itemsKey(): string
    {
        return 'posts';
    }

    protected function findExistingItemsForCentre(EducationalCentre $centre): iterable
    {
        return $this->posts->findByCentreOrdered($centre);
    }

    protected function countExistingItemsForCentre(EducationalCentre $centre): int
    {
        return $this->posts->countByCentre($centre);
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

    protected function canRemove(object $entity): bool
    {
        assert($entity instanceof GuardPost);

        return $this->coverages->countByPost($entity) === 0 && !$this->posts->isUsedAsReferralTarget($entity);
    }

    protected function applyItemExtra(CatalogEntryInterface $item, array $itemData): void
    {
        assert($item instanceof GuardPost);

        $needed = $itemData['people_needed'] ?? 1;
        $item->setPeopleNeeded(is_numeric($needed) ? (int) $needed : 1);

        // Un fichero anterior a los destinos de expulsión no dice nada: no se toca lo que el centro ya tenga.
        if (array_key_exists('accepts_referrals', $itemData)) {
            $item->setAcceptsReferrals((bool) $itemData['accepts_referrals']);
        }
    }
}
