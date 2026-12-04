<?php

declare(strict_types=1);

namespace App\Twig\Components\Admin;

use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\Student;
use App\Pagination\Paginator;
use App\Repository\GroupRepository;
use App\Repository\StudentRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\TenantContext;
use App\Twig\Components\PaginatedListTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class StudentListComponent extends AbstractController
{
    use DefaultActionTrait;
    use PaginatedListTrait;

    #[LiveProp]
    public EducationalCentre $centre;

    #[LiveProp(writable: true, url: true)]
    public string $search = '';

    #[LiveProp(writable: true, url: true)]
    public string $groupId = '';

    #[LiveProp(writable: true, url: true)]
    public string $sort = '';

    #[LiveProp(writable: true, url: true)]
    public string $sortDir = 'asc';

    public function __construct(
        private readonly StudentRepository $students,
        private readonly GroupRepository $groups,
        private readonly AppSettings $appSettings,
        private readonly TenantContext $tenantContext,
    ) {}

    public function mount(EducationalCentre $centre): void
    {
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);
        $this->centre = $centre;
    }

    /** @return Group[] */
    public function getAvailableGroups(): array
    {
        return $this->groups->findByActiveYearOfCentreOrderedByName(
            $this->centre,
            $this->tenantContext->getViewYear($this->centre),
        );
    }

    /** @return Paginator<Student> */
    public function getPagination(): Paginator
    {
        $year = $this->tenantContext->getViewYear($this->centre);
        if ($year === null) {
            return Paginator::fromQuery($this->students->findNoneQuery(), 1, $this->appSettings->getInt('page.size'));
        }

        return $this->paginate(
            $this->students->createByCentreFilteredQuery(
                $this->centre,
                trim($this->search),
                trim($this->groupId),
                $this->sort,
                $this->sortDir,
                $year,
            ),
        );
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->groupId !== '';
    }

    #[LiveAction]
    public function sortBy(#[LiveArg] string $column): void
    {
        if ($this->sort === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->sortDir = 'asc';
        }
        $this->page = 1;
    }
}
