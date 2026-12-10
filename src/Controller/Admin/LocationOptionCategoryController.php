<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Admin\Catalog\AbstractCatalogCategoryController;
use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\LocationOptionCategory;
use App\Entity\LocationScope;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use App\Repository\EducationalCentreRepository;
use App\Repository\LocationOptionCategoryRepository;
use App\Service\ActivityLogService;
use App\Service\EntityChangeTracker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Categorías de las ubicaciones, con su ámbito.
 *
 * @extends AbstractCatalogCategoryController<LocationOptionCategory>
 */
#[Route('/centro/{centreId}/ubicaciones/categorias')]
class LocationOptionCategoryController extends AbstractCatalogCategoryController
{
    public function __construct(
        EntityManagerInterface $em,
        EducationalCentreRepository $centres,
        TranslatorInterface $translator,
        ActivityLogService $activityLog,
        EntityChangeTracker $changeTracker,
        private readonly LocationOptionCategoryRepository $categories,
    ) {
        parent::__construct($em, $centres, $translator, $activityLog, $changeTracker);
    }

    #[Route('/nueva', name: 'app_centre_location_option_categories_create', methods: ['GET', 'POST'])]
    public function create(string $centreId, Request $request): Response
    {
        return $this->handleCreate($centreId, $request);
    }

    #[Route('/{id}/editar', name: 'app_centre_location_option_categories_edit', methods: ['GET', 'POST'])]
    public function edit(string $centreId, string $id, Request $request): Response
    {
        return $this->handleEdit($centreId, $id, $request);
    }

    #[Route('/{id}/eliminar', name: 'app_centre_location_option_categories_delete', methods: ['POST'])]
    public function delete(string $centreId, string $id, Request $request): Response
    {
        return $this->handleDelete($centreId, $id, $request);
    }

    #[Route('/{id}/subir', name: 'app_centre_location_option_categories_move_up', methods: ['POST'])]
    public function moveUp(string $centreId, string $id, Request $request): Response
    {
        return $this->handleMove($centreId, $id, $request, -1);
    }

    #[Route('/{id}/bajar', name: 'app_centre_location_option_categories_move_down', methods: ['POST'])]
    public function moveDown(string $centreId, string $id, Request $request): Response
    {
        return $this->handleMove($centreId, $id, $request, 1);
    }

    protected function categories(): AbstractCatalogCategoryRepository
    {
        return $this->categories;
    }

    protected function newCategory(): CatalogCategoryInterface
    {
        return new LocationOptionCategory();
    }

    protected function key(): string
    {
        return 'location_category';
    }

    protected function logEventPrefix(): string
    {
        return 'location_option_category';
    }

    protected function indexRoute(): string
    {
        return 'app_centre_location_options_index';
    }

    protected function template(): string
    {
        return 'admin/location_option_category/edit.html.twig';
    }

    protected function loggedFields(): array
    {
        return ['name', 'scope'];
    }

    /** Una categoría nueva sin ámbito válido es para todos; al editar, un ámbito no válido deja el que tenía. */
    protected function applyExtraFields(CatalogCategoryInterface $category, Request $request, bool $isNew): void
    {
        $scope = LocationScope::tryFrom($request->request->getString('scope'));
        if ($scope !== null || $isNew) {
            $category->setScope($scope ?? LocationScope::All);
        }
    }
}
