<?php

declare(strict_types=1);

namespace App\Controller\Admin\Catalog;

use App\Controller\TranslatorTrait;
use App\Entity\Catalog\CatalogCategoryInterface;
use App\Entity\EducationalCentre;
use App\Repository\Catalog\AbstractCatalogCategoryRepository;
use App\Repository\EducationalCentreRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\ActivityLogService;
use App\Service\EntityChangeTracker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Las categorías de los catálogos que las tienen (conductas, medidas de sanción y ubicaciones): crear, editar, eliminar y
 * reordenar. Cada controlador concreto pone el #[Route] en un método envoltorio que llama a `handle…()`, porque los nombres de
 * las rutas varían por catálogo, y añade con {@see applyExtraFields()} los campos propios (la gravedad, el ámbito).
 *
 * @template T of CatalogCategoryInterface
 */
abstract class AbstractCatalogCategoryController extends AbstractController
{
    use TranslatorTrait;

    public function __construct(
        protected readonly EntityManagerInterface $em,
        protected readonly EducationalCentreRepository $centres,
        private readonly TranslatorInterface $translator,
        protected readonly ActivityLogService $activityLog,
        protected readonly EntityChangeTracker $changeTracker,
    ) {}

    /** @return AbstractCatalogCategoryRepository<T> */
    abstract protected function categories(): AbstractCatalogCategoryRepository;

    /** @return T */
    abstract protected function newCategory(): CatalogCategoryInterface;

    /** Prefijo de los tokens CSRF y de las traducciones de avisos: 'category', 'sanction_category', 'location_category'. */
    abstract protected function key(): string;

    /** Prefijo de los eventos del registro de actividad, p. ej. 'incident_behavior_category'. */
    abstract protected function logEventPrefix(): string;

    /** La lista del catálogo, a la que se vuelve tras cada acción. */
    abstract protected function indexRoute(): string;

    abstract protected function template(): string;

    /** @return list<string> campos que el registro de actividad compara al editar */
    protected function loggedFields(): array
    {
        return ['name'];
    }

    /**
     * Los campos propios del catálogo, además del nombre.
     *
     * @param T $category
     */
    protected function applyExtraFields(CatalogCategoryInterface $category, Request $request, bool $isNew): void
    {
    }

    protected function handleCreate(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        if ($request->isMethod('POST')) {
            $this->requireCsrf('new_' . $this->key() . '_' . $centreId, $request);

            $name = trim($request->request->getString('name'));
            if ($name !== '') {
                $category = $this->newCategory()
                    ->setEducationalCentre($centre)
                    ->setName($name)
                    ->setPosition($this->categories()->countByCentre($centre));
                $this->applyExtraFields($category, $request, isNew: true);

                $this->em->persist($category);
                $this->em->flush();

                $this->activityLog->log($this->logEventPrefix() . '.created', [
                    'entityId' => $category->getId()->toRfc4122(),
                    'name'     => $category->getName(),
                ]);
                $this->addFlash('success', $this->t($this->key() . '.flash.created'));

                return $this->backToIndex($centreId);
            }
        }

        return $this->render($this->template(), ['centre' => $centre, 'category' => null]);
    }

    protected function handleEdit(string $centreId, string $id, Request $request): Response
    {
        $centre   = $this->requireCentre($centreId);
        $category = $this->requireCategory($id, $centre);

        if ($request->isMethod('POST')) {
            $this->requireCsrf('edit_' . $this->key() . '_' . $id, $request);

            $name = trim($request->request->getString('name'));
            if ($name !== '') {
                $before = $this->changeTracker->snapshot($category, $this->loggedFields());

                $category->setName($name);
                $this->applyExtraFields($category, $request, isNew: false);
                $this->em->flush();

                $changes = $this->changeTracker->diff($before, $category, $this->loggedFields());
                if ($changes !== []) {
                    $this->activityLog->log($this->logEventPrefix() . '.updated', [
                        'entityId' => $category->getId()->toRfc4122(),
                        'changes'  => $changes,
                    ]);
                }
                $this->addFlash('success', $this->t($this->key() . '.flash.updated'));
            }

            return $this->backToIndex($centreId);
        }

        return $this->render($this->template(), ['centre' => $centre, 'category' => $category]);
    }

    protected function handleDelete(string $centreId, string $id, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);
        $this->requireCsrf('delete_' . $this->key() . '_' . $id, $request);
        $category = $this->requireCategory($id, $centre);

        $entityId = $category->getId()->toRfc4122();
        $name     = $category->getName();

        $this->em->remove($category);
        $this->em->flush();

        // Las que quedan se renumeran sin huecos.
        foreach ($this->categories()->findByCentreOrdered($centre) as $position => $remaining) {
            $remaining->setPosition($position);
        }
        $this->em->flush();

        $this->activityLog->log($this->logEventPrefix() . '.deleted', ['entityId' => $entityId, 'name' => $name]);
        $this->addFlash('success', $this->t($this->key() . '.flash.deleted'));

        return $this->backToIndex($centreId);
    }

    /** Intercambia la categoría con la anterior (-1) o la siguiente (+1); en un extremo no hace nada. */
    protected function handleMove(string $centreId, string $id, Request $request, int $direction): Response
    {
        $centre = $this->requireCentre($centreId);
        $this->requireCsrf('move_' . $this->key() . '_' . $id, $request);

        $all = $this->categories()->findByCentreOrdered($centre);
        foreach ($all as $i => $category) {
            $other = $all[$i + $direction] ?? null;
            if ($category->getId()->toRfc4122() === $id && $other !== null) {
                $position = $category->getPosition();
                $category->setPosition($other->getPosition());
                $other->setPosition($position);
                $this->em->flush();
                break;
            }
        }

        $this->addFlash('success', $this->t($this->key() . '.flash.moved'));

        return $this->backToIndex($centreId);
    }

    private function requireCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findByIdWithActiveYear($centreId);
        if ($centre === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);

        return $centre;
    }

    /** @return T */
    private function requireCategory(string $id, EducationalCentre $centre): CatalogCategoryInterface
    {
        $category = $this->categories()->findById($id);
        if ($category === null || $category->getEducationalCentre() !== $centre) {
            throw $this->createNotFoundException();
        }

        return $category;
    }

    private function requireCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function backToIndex(string $centreId): Response
    {
        return $this->redirectToRoute($this->indexRoute(), ['centreId' => $centreId]);
    }
}
