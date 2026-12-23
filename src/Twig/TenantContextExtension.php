<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Service\NonTeachingAccess;
use App\Service\TeacherYearRoles;
use App\Service\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final class TenantContextExtension
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Security $security,
        private readonly TeacherYearRoles $roles,
        private readonly NonTeachingAccess $nonTeaching,
    ) {}

    /** Personal no docente: solo accede a Incidencias (el menú y los accesos se limitan a ellas). */
    #[AsTwigFunction('is_non_teaching')]
    public function isNonTeaching(): bool
    {
        return $this->nonTeaching->isRestricted($this->security->getUser());
    }

    #[AsTwigFunction('active_centre')]
    public function getActiveCentre(): ?EducationalCentre
    {
        return $this->context->getSelectedCentre();
    }

    #[AsTwigFunction('can_switch_centre')]
    public function canSwitchCentre(): bool
    {
        $teacher = $this->teacher();

        return $teacher !== null && $this->context->canSwitchCentre($teacher);
    }

    #[AsTwigFunction('view_year')]
    public function getViewYear(): ?AcademicYear
    {
        $centre = $this->context->getSelectedCentre();

        return $centre === null ? null : $this->context->getViewYear($centre);
    }

    #[AsTwigFunction('can_switch_year')]
    public function canSwitchYear(): bool
    {
        return $this->isCentreAdmin();
    }

    #[AsTwigFunction('is_viewing_past_year')]
    public function isViewingPastYear(): bool
    {
        $centre = $this->context->getSelectedCentre();

        return $centre !== null && $this->context->isViewingNonActiveYear($centre);
    }

    #[AsTwigFunction('is_centre_admin')]
    public function isCentreAdmin(): bool
    {
        $centre  = $this->context->getSelectedCentre();
        $teacher = $this->teacher();

        return $centre !== null && $teacher !== null && ($teacher->isAdmin() || $centre->getAdmins()->contains($teacher));
    }

    #[AsTwigFunction('belongs_to_view_year')]
    public function belongsToViewYear(): bool
    {
        return $this->inViewYear($this->roles->belongsToYear(...));
    }

    #[AsTwigFunction('tutors_any_group')]
    public function tutorsAnyGroup(): bool
    {
        return $this->inViewYear($this->roles->tutorsAnyGroup(...));
    }

    #[AsTwigFunction('teaches_any_group')]
    public function teachesAnyGroup(): bool
    {
        return $this->inViewYear($this->roles->teachesAnyGroup(...));
    }

    #[AsTwigFunction('is_guard_any_time_slot')]
    public function isGuardAnyTimeSlot(): bool
    {
        return $this->inViewYear($this->roles->guardsAnyTimeSlot(...));
    }

    /**
     * Si el usuario actual cumple la condición en el curso que se está viendo; sin docente, centro o curso, no.
     *
     * @param \Closure(Teacher, AcademicYear): bool $check
     */
    private function inViewYear(\Closure $check): bool
    {
        $teacher = $this->teacher();
        $year    = $teacher === null ? null : $this->getViewYear();

        return $teacher !== null && $year !== null && $check($teacher, $year);
    }

    private function teacher(): ?Teacher
    {
        $user = $this->security->getUser();

        return $user instanceof Teacher ? $user : null;
    }
}
