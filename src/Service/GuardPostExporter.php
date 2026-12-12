<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Catalog\CatalogEntryInterface;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Repository\GuardPostRepository;
use App\Service\Catalog\AbstractCatalogExporter;
use Symfony\Component\Clock\ClockInterface;

class GuardPostExporter extends AbstractCatalogExporter
{
    public function __construct(
        private readonly GuardPostRepository $posts,
        ClockInterface $clock,
    ) {
        parent::__construct($clock);
    }

    protected function itemsKey(): string
    {
        return 'posts';
    }

    protected function hasCategories(): bool
    {
        return false;
    }

    protected function itemsForCentre(EducationalCentre $centre): iterable
    {
        return $this->posts->findByCentreOrdered($centre);
    }

    protected function itemExtra(CatalogEntryInterface $item): array
    {
        assert($item instanceof GuardPost);

        return [
            'people_needed'     => $item->getPeopleNeeded(),
            'accepts_referrals' => $item->acceptsReferrals(),
        ];
    }
}
