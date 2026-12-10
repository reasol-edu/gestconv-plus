<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Admin\Catalog\AbstractCatalogCategoryController;
use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\SanctionMeasureCategory;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use App\Repository\EducationalCentreRepository;
use App\Repository\SanctionMeasureCategoryRepository;
use App\Service\ActivityLogService;
use App\Service\EntityChangeTracker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Categorías de las medidas de sanción.
 *
 * @extends AbstractCatalogCategoryController<SanctionMeasureCategory>
 */
#[Route('/centro/{centreId}/sanciones/categorias')]
class SanctionMeasureCategoryController extends AbstractCatalogCategoryController
{
    public function __construct(
        EntityManagerInterface $em,
        EducationalCentreRepository $centres,
        TranslatorInterface $translator,
        ActivityLogService $activityLog,
        EntityChangeTracker $changeTracker,
        private readonly SanctionMeasureCategoryRepository $categories,
    ) {
        parent::__construct($em, $centres, $translator, $activityLog, $changeTracker);
    }

    #[Route('/nueva', name: 'app_centre_sanction_measure_categories_create', methods: ['GET', 'POST'])]
    public function create(string $centreId, Request $request): Response
    {
        return $this->handleCreate($centreId, $request);
    }

    #[Route('/{id}/editar', name: 'app_centre_sanction_measure_categories_edit', methods: ['GET', 'POST'])]
    public function edit(string $centreId, string $id, Request $request): Response
    {
        return $this->handleEdit($centreId, $id, $request);
    }

    #[Route('/{id}/eliminar', name: 'app_centre_sanction_measure_categories_delete', methods: ['POST'])]
    public function delete(string $centreId, string $id, Request $request): Response
    {
        return $this->handleDelete($centreId, $id, $request);
    }

    #[Route('/{id}/subir', name: 'app_centre_sanction_measure_categories_move_up', methods: ['POST'])]
    public function moveUp(string $centreId, string $id, Request $request): Response
    {
        return $this->handleMove($centreId, $id, $request, -1);
    }

    #[Route('/{id}/bajar', name: 'app_centre_sanction_measure_categories_move_down', methods: ['POST'])]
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
        return new SanctionMeasureCategory();
    }

    protected function key(): string
    {
        return 'sanction_category';
    }

    protected function logEventPrefix(): string
    {
        return 'sanction_measure_category';
    }

    protected function indexRoute(): string
    {
        return 'app_centre_sanction_measures_index';
    }

    protected function template(): string
    {
        return 'admin/sanction_measure_category/edit.html.twig';
    }
}
