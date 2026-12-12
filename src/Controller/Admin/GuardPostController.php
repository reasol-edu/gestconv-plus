<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Admin\Catalog\AbstractCatalogController;
use App\Entity\Catalog\CatalogEntryInterface;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Repository\EducationalCentreRepository;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardPostRepository;
use App\Service\ActivityLogService;
use App\Service\EntityChangeTracker;
use App\Service\GuardPostExporter;
use App\Service\GuardPostImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Catálogo de los puestos rotatorios de las guardias (Aula de convivencia, Biblioteca…). */
#[Route('/centro/{centreId}/puestos-guardia')]
class GuardPostController extends AbstractCatalogController
{
    /** @var list<string> */
    private const LOGGED_FIELDS = ['name', 'active', 'peopleNeeded', 'acceptsReferrals'];

    public function __construct(
        EntityManagerInterface $em,
        EducationalCentreRepository $centres,
        TranslatorInterface $translator,
        ActivityLogService $activityLog,
        private readonly GuardPostRepository $posts,
        private readonly GuardCoverageRepository $coverages,
        private readonly GuardPostExporter $exporterService,
        private readonly GuardPostImporter $importerService,
        private readonly EntityChangeTracker $changeTracker,
    ) {
        parent::__construct($em, $centres, $translator, $activityLog);
    }

    protected function catalogKey(): string
    {
        return 'guard_post';
    }

    protected function logEventPrefix(): string
    {
        return 'guard_post';
    }

    protected function indexRoute(): string
    {
        return 'app_centre_guard_posts_index';
    }

    protected function exportFilenamePrefix(): string
    {
        return 'puestos-guardia';
    }

    protected function exporter(): GuardPostExporter
    {
        return $this->exporterService;
    }

    protected function importer(): GuardPostImporter
    {
        return $this->importerService;
    }

    protected function importTemplate(): string
    {
        return 'admin/guard_post/import.html.twig';
    }

    protected function importFlashParams(array $stats): array
    {
        return ['%posts%' => $stats['posts']];
    }

    protected function findEntity(string $id): ?CatalogEntryInterface
    {
        return $this->posts->findById($id);
    }

    protected function siblingsOf(CatalogEntryInterface $entity, EducationalCentre $centre): array
    {
        return $this->posts->findByCentreOrdered($centre);
    }

    protected function deletionBlocked(CatalogEntryInterface $entity): bool
    {
        assert($entity instanceof GuardPost);

        return $this->coverages->countByPost($entity) > 0 || $this->posts->isUsedAsReferralTarget($entity);
    }

    #[Route('', name: 'app_centre_guard_posts_index')]
    public function index(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->render('admin/guard_post/index.html.twig', [
            'centre' => $centre,
            'posts'  => $this->posts->findByCentreOrdered($centre),
        ]);
    }

    #[Route('/export', name: 'app_centre_guard_posts_export', methods: ['GET'])]
    public function export(string $centreId): JsonResponse
    {
        return parent::export($centreId);
    }

    #[Route('/import', name: 'app_centre_guard_posts_import')]
    public function import(string $centreId, Request $request): Response
    {
        return parent::import($centreId, $request);
    }

    #[Route('/nuevo', name: 'app_centre_guard_posts_create', methods: ['POST'])]
    public function create(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);
        $this->checkCsrf($request, 'new_guard_post_' . $centreId);

        $name = trim($request->request->getString('name'));
        if ($name === '') {
            $this->addFlash('error', $this->t('guard_post.flash.invalid'));

            return $this->redirectToRoute('app_centre_guard_posts_index', ['centreId' => $centreId]);
        }

        $post = (new GuardPost())
            ->setEducationalCentre($centre)
            ->setName($name)
            ->setPeopleNeeded($request->request->has('people_needed') ? $request->request->getInt('people_needed') : 1)
            ->setAcceptsReferrals($request->request->getBoolean('accepts_referrals'))
            ->setPosition($this->posts->countByCentre($centre))
            ->setActive(true);

        $this->em->persist($post);
        $this->em->flush();

        $this->activityLog->log('guard_post.created', [
            'entityId' => $post->getId()->toRfc4122(),
            'name'     => $post->getName(),
        ]);

        $this->addFlash('success', $this->t('guard_post.flash.created'));

        return $this->redirectToRoute('app_centre_guard_posts_index', ['centreId' => $centreId]);
    }

    #[Route('/{id}/editar', name: 'app_centre_guard_posts_edit', methods: ['GET', 'POST'])]
    public function edit(string $centreId, string $id, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        $post = $this->posts->findById($id);
        if ($post === null || $post->getEducationalCentre() !== $centre) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            $this->checkCsrf($request, 'edit_guard_post_' . $id);

            $name             = trim($request->request->getString('name'));
            $active           = $request->request->getBoolean('active');
            $acceptsReferrals = $request->request->has('accepts_referrals')
                ? $request->request->getBoolean('accepts_referrals')
                : $post->acceptsReferrals();

            if ($name !== '') {
                $before = $this->changeTracker->snapshot($post, self::LOGGED_FIELDS);

                // Dejar de admitir expulsados mientras una medida de sanción apunte al puesto la dejaría sin destino a medias.
                if (!$acceptsReferrals && $post->acceptsReferrals() && $this->posts->isUsedByMeasures($post)) {
                    $acceptsReferrals = true;
                    $this->addFlash('error', $this->t('guard_post.flash.referral_in_use_by_measures'));
                }

                $post->setName($name)
                    ->setActive($active)
                    ->setPeopleNeeded($request->request->getInt('people_needed', 1))
                    ->setAcceptsReferrals($acceptsReferrals);
                $this->em->flush();

                $changes = $this->changeTracker->diff($before, $post, self::LOGGED_FIELDS);
                if ($changes !== []) {
                    $this->activityLog->log('guard_post.updated', [
                        'entityId' => $post->getId()->toRfc4122(),
                        'changes'  => $changes,
                    ]);
                }

                $this->addFlash('success', $this->t('guard_post.flash.updated'));
            } else {
                $this->addFlash('error', $this->t('guard_post.flash.invalid'));
            }

            return $this->redirectToRoute('app_centre_guard_posts_index', ['centreId' => $centreId]);
        }

        return $this->render('admin/guard_post/edit.html.twig', [
            'centre' => $centre,
            'post'   => $post,
        ]);
    }

    #[Route('/{id}/eliminar', name: 'app_centre_guard_posts_delete', methods: ['POST'])]
    public function delete(string $centreId, string $id, Request $request): Response
    {
        return parent::delete($centreId, $id, $request);
    }

    #[Route('/{id}/subir', name: 'app_centre_guard_posts_move_up', methods: ['POST'])]
    public function moveUp(string $centreId, string $id, Request $request): Response
    {
        return parent::moveUp($centreId, $id, $request);
    }

    #[Route('/{id}/bajar', name: 'app_centre_guard_posts_move_down', methods: ['POST'])]
    public function moveDown(string $centreId, string $id, Request $request): Response
    {
        return parent::moveDown($centreId, $id, $request);
    }

    #[Route('/{id}/activar', name: 'app_centre_guard_posts_toggle_active', methods: ['POST'])]
    public function toggleActive(string $centreId, string $id, Request $request): Response
    {
        return parent::toggleActive($centreId, $id, $request);
    }
}
