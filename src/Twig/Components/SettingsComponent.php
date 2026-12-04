<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\EducationalCentre;
use App\Entity\SettingDefinition;
use App\Entity\Teacher;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\NonTeachingAccess;
use App\Service\SettingsManager;
use App\Service\SettingsSaveOutcome;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class SettingsComponent extends AbstractController
{
    use DefaultActionTrait;

    /** Categorías de ajustes personales que ve el personal no docente. */
    private const NON_TEACHING_CATEGORIES = [
        'settings.category.display',
        'settings.category.email',
        'settings.category.email_alerts',
        'settings.category.email_receive_issues',
        'settings.category.security',
    ];

    /** 'global' | 'centre' | 'teacher' */
    #[LiveProp]
    public string $scope = 'teacher';

    /**
     * Centro cuyos ajustes se editan con el ámbito 'centre': el de la URL (`/centro/{id}/ajustes`), nunca el seleccionado en la
     * sesión, que puede ser otro (quien administra varios centros, o quien es docente de uno y directiva de otro).
     */
    #[LiveProp]
    public ?EducationalCentre $centre = null;

    /** Key of the last saved/reset setting — used for inline feedback. */
    #[LiveProp]
    public string $lastSaved = '';

    /** Key of the setting that last failed validation — used for inline error feedback. */
    #[LiveProp]
    public string $lastError = '';

    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly TenantContext $tenant,
        private readonly Security $security,
        private readonly AppSettings $appSettings,
        private readonly NonTeachingAccess $nonTeaching,
    ) {}

    /**
     * Returns rows for the current scope, each row containing the definition,
     * the stored raw value (null = not set), the stored file (pdf-typed
     * settings only), lock state and parent-lock origin.
     *
     * @return list<array{definition: SettingDefinition, storedValue: ?string, storedFile: ?\App\Entity\SettingFile, effectiveValue: string, isLocked: bool, parentLock: ?string}>
     */
    public function getRows(): array
    {
        $this->denyUnlessAllowed();
        $rows =$this->settingsManager->getRows($this->scope, $this->centreForScope(), $this->teacherForScope());

        // El personal no docente solo configura lo que le afecta: el correo y los avisos de incidencias.
        if ($this->scope === 'teacher' && $this->nonTeaching->isRestricted($this->security->getUser())) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => \in_array($row['definition']->getCategory(), self::NON_TEACHING_CATEGORIES, true),
            ));
        }

        return $rows;
    }

    /**
     * Saves or resets a setting value for the current scope.
     * An empty string or '__default__' removes the stored value.
     */
    #[LiveAction]
    public function save(#[LiveArg] string $key, #[LiveArg] string $value): void
    {
        $this->denyUnlessAllowed();
        $outcome = $this->settingsManager->save(
            $this->scope,
            $key,
            $value,
            $this->centreForScope(),
            $this->teacherForScope(),
        );

        match ($outcome) {
            SettingsSaveOutcome::Saved => $this->onSaved($key),
            SettingsSaveOutcome::RejectedInvalid => $this->lastError = $key,
            SettingsSaveOutcome::RejectedLocked => null,
        };
    }

    #[LiveAction]
    public function toggleLock(#[LiveArg] string $key): void
    {
        $this->denyUnlessAllowed();
        $this->settingsManager->toggleLock($this->scope, $key, $this->centreForScope());
        $this->appSettings->invalidate();
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function onSaved(string $key): void
    {
        $this->lastError = '';
        $this->lastSaved = $key;
        $this->appSettings->invalidate();
    }

    /**
     * Cada acción comprueba que quien la hace puede tocar estos ajustes (no basta con que pudiera abrir la página: la petición
     * del componente es otra): los globales, la administración de la plataforma; los de un centro, su dirección.
     */
    private function denyUnlessAllowed(): void
    {
        match ($this->scope) {
            'global'  => $this->denyAccessUnlessGranted('ROLE_ADMIN'),
            'centre'  => $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $this->centre ?? throw $this->createAccessDeniedException()),
            'teacher' => $this->teacherForScope(),
            default   => throw $this->createAccessDeniedException(),
        };
    }

    /**
     * El ámbito 'centre' usa el centro de la página; el 'teacher', el seleccionado en la sesión, solo para heredar los
     * bloqueos del centro en el que se trabaja.
     */
    private function centreForScope(): ?EducationalCentre
    {
        if ($this->scope === 'centre') {
            return $this->centre ?? throw $this->createAccessDeniedException();
        }

        return $this->tenant->getSelectedCentre();
    }

    private function teacherForScope(): ?Teacher
    {
        if ($this->scope !== 'teacher') {
            return null;
        }

        $user = $this->security->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
