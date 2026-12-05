<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\TranslatorTrait;
use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\SettingDefinition;
use App\Entity\SettingFile;
use App\Entity\SettingType;
use App\Repository\CentreSettingValueRepository;
use App\Repository\EducationalCentreRepository;
use App\Repository\GlobalSettingValueRepository;
use App\Repository\SettingDefinitionRepository;
use App\Repository\SettingFileRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\SettingFileGarbageCollector;
use App\Service\SettingsManager;
use App\Service\UploadLimits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ajustes de tipo imagen (los logotipos de los documentos): subir, quitar y ver la imagen de un nivel — la plataforma
 * (`/admin/ajustes/imagenes/…`, administración) o un centro (`/centro/{id}/ajustes/imagenes/…`, su dirección; el centro va en la
 * dirección, no se toma del seleccionado en la sesión). Solo PNG y JPEG, reconocidos por su contenido y no por lo que diga el
 * navegador, y se sirven con un tipo que nunca se reinterpreta (nada de SVG: puede llevar scripts).
 */
class SettingImageController extends AbstractController
{
    use TranslatorTrait;

    public const int MAX_BYTES = 2 * 1024 * 1024;
    public const int MAX_SIDE  = 4000;

    private const array TYPES = ['image/png', 'image/jpeg'];

    public function __construct(
        protected readonly TranslatorInterface $translator,
        private readonly SettingDefinitionRepository $definitions,
        private readonly GlobalSettingValueRepository $globalValues,
        private readonly CentreSettingValueRepository $centreValues,
        private readonly SettingFileRepository $files,
        private readonly SettingFileGarbageCollector $garbageCollector,
        private readonly SettingsManager $settings,
        private readonly AppSettings $appSettings,
        private readonly EntityManagerInterface $em,
        private readonly UploadLimits $uploadLimits,
        private readonly EducationalCentreRepository $centres,
    ) {}

    // ── Plataforma ────────────────────────────────────────────────────────────

    #[Route('/admin/ajustes/imagenes/{key}/subir', name: 'app_admin_settings_image_upload', methods: ['POST'])]
    public function uploadGlobal(string $key, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->upload($this->requireDefinition($key, 'global'), null, $request);
    }

    #[Route('/admin/ajustes/imagenes/{key}/eliminar', name: 'app_admin_settings_image_delete', methods: ['POST'])]
    public function deleteGlobal(string $key, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->delete($this->requireDefinition($key, 'global'), null, $request);
    }

    #[Route('/admin/ajustes/imagenes/{key}/ver', name: 'app_admin_settings_image_view', methods: ['GET'])]
    public function viewGlobal(string $key): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->view($this->globalValues->findByDefinition($this->requireDefinition($key, 'global'))?->getFile());
    }

    // ── Centro ────────────────────────────────────────────────────────────────

    #[Route('/centro/{centreId}/ajustes/imagenes/{key}/subir', name: 'app_settings_image_upload', methods: ['POST'])]
    public function uploadCentre(string $centreId, string $key, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->upload($this->requireDefinition($key, 'centre'), $centre, $request);
    }

    #[Route('/centro/{centreId}/ajustes/imagenes/{key}/eliminar', name: 'app_settings_image_delete', methods: ['POST'])]
    public function deleteCentre(string $centreId, string $key, Request $request): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->delete($this->requireDefinition($key, 'centre'), $centre, $request);
    }

    #[Route('/centro/{centreId}/ajustes/imagenes/{key}/ver', name: 'app_settings_image_view', methods: ['GET'])]
    public function viewCentre(string $centreId, string $key): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->view($this->centreValues->findByDefinitionAndCentre($this->requireDefinition($key, 'centre'), $centre)?->getFile());
    }

    /** El logotipo con el que se quedan los documentos del centro: el suyo o, si no tiene, el de la plataforma (la vista previa). */
    #[Route('/centro/{centreId}/ajustes/imagenes/{key}/efectiva', name: 'app_settings_image_effective', methods: ['GET'])]
    public function effective(string $centreId, string $key): Response
    {
        $centre = $this->requireCentre($centreId);
        $this->requireDefinition($key, 'centre');

        return $this->view($this->appSettings->getFileForCentre($key, $centre)?->file);
    }

    // ── Comunes ───────────────────────────────────────────────────────────────

    private function upload(SettingDefinition $definition, ?EducationalCentre $centre, Request $request): Response
    {
        $key = $definition->getKey();
        if (!$this->isCsrfTokenValid('settings_image_' . $key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->settings->isLockedByParent($centre === null ? 'global' : 'centre', $key, $centre)) {
            throw $this->createAccessDeniedException();
        }

        $file    = $request->files->get('file');
        $problem = $this->uploadLimits->fileProblem($file);
        if ($problem !== null) {
            $this->addFlash('error', $problem);

            return $this->backToSettings($centre);
        }
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', $this->t('settings.image.error.no_file'));

            return $this->backToSettings($centre);
        }

        $content = (string) file_get_contents($file->getPathname());
        $error   = $this->problemWith($content);
        if ($error !== null) {
            $this->addFlash('error', $this->t($error));

            return $this->backToSettings($centre);
        }

        $this->store($definition, $centre, $content, $file->getClientOriginalName());
        $this->addFlash('success', $this->t('settings.image.flash.uploaded'));

        return $this->backToSettings($centre);
    }

    private function delete(SettingDefinition $definition, ?EducationalCentre $centre, Request $request): Response
    {
        $key = $definition->getKey();
        if (!$this->isCsrfTokenValid('settings_image_delete_' . $key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->settings->isLockedByParent($centre === null ? 'global' : 'centre', $key, $centre)) {
            throw $this->createAccessDeniedException();
        }

        $value = $centre === null ? $this->globalValues->findByDefinition($definition) : $this->centreValues->findByDefinitionAndCentre($definition, $centre);
        if ($value !== null) {
            $file = $value->getFile();
            $this->em->remove($value);
            $this->em->flush();
            if ($file !== null) {
                $this->garbageCollector->deleteIfOrphaned($file);
            }
            $this->appSettings->invalidate();
            $this->addFlash('success', $this->t('settings.image.flash.deleted'));
        }

        return $this->backToSettings($centre);
    }

    private function view(?SettingFile $file): Response
    {
        if ($file === null) {
            throw $this->createNotFoundException();
        }

        $response = new Response($file->getContent());
        $response->headers->set('Content-Type', $file->getMimeType());
        $response->headers->set('Content-Disposition', 'inline');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        // El contenido se identifica por su resumen: el navegador puede guardarlo un rato.
        $response->setPrivate();
        $response->setMaxAge(60);
        $response->setEtag($file->getHash());

        return $response;
    }

    private function requireCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findById($centreId) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);

        return $centre;
    }

    /** @param 'global'|'centre' $scope */
    private function requireDefinition(string $key, string $scope): SettingDefinition
    {
        $definition = $this->definitions->findOneBy(['key' => $key]);
        if ($definition === null || $definition->getType() !== SettingType::Image
            || ($scope === 'global' ? !$definition->isGlobalScope() : !$definition->isCentreScope())) {
            throw $this->createNotFoundException();
        }

        return $definition;
    }

    /** @return ?string la clave de traducción de lo que le pasa a la imagen */
    private function problemWith(string $content): ?string
    {
        if (\strlen($content) > self::MAX_BYTES) {
            return 'settings.image.error.too_large';
        }
        $info = @getimagesizefromstring($content);
        if ($info === false || !\in_array($info['mime'], self::TYPES, true)) {
            return 'settings.image.error.invalid_type';
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return 'settings.image.error.too_big_side';
        }

        return null;
    }

    private function store(SettingDefinition $definition, ?EducationalCentre $centre, string $content, string $filename): void
    {
        $info        = getimagesizefromstring($content);
        $mime        = $info === false ? 'image/png' : $info['mime'];
        $hash        = hash('sha256', $content);
        $settingFile = $this->files->findByHash($hash);
        if ($settingFile === null) {
            $settingFile = new SettingFile($hash, $content, $mime, \strlen($content));
            $this->em->persist($settingFile);
        }

        $name  = mb_substr($filename, 0, 200);
        $value = $centre === null ? $this->globalValues->findByDefinition($definition) : $this->centreValues->findByDefinitionAndCentre($definition, $centre);
        $old   = $value?->getFile();
        if ($value === null) {
            $value = $centre === null
                ? (new GlobalSettingValue())->setDefinition($definition)
                : (new CentreSettingValue())->setDefinition($definition)->setCentre($centre);
        }
        $value->setValue($name)->setFile($settingFile);
        $this->em->persist($value);
        $this->em->flush();

        if ($old !== null && $old !== $settingFile) {
            $this->garbageCollector->deleteIfOrphaned($old);
        }
        $this->appSettings->invalidate();
    }

    private function backToSettings(?EducationalCentre $centre): Response
    {
        return $centre === null
            ? $this->redirectToRoute('app_admin_settings')
            : $this->redirectToRoute('app_centre_settings', ['centreId' => $centre->getId()->toRfc4122()]);
    }

    private function translationDomain(): string
    {
        return 'settings';
    }
}
