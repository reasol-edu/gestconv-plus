<?php

declare(strict_types=1);

namespace App\Twig\Components\Admin;

use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Pagination\Paginator;
use App\Repository\TeacherRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\SubstitutionStacks;
use App\Service\TenantContext;
use App\Twig\Components\PaginatedListTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class TeacherCentreListComponent extends AbstractController
{
    use DefaultActionTrait;
    use PaginatedListTrait;

    #[LiveProp]
    public EducationalCentre $centre;

    #[LiveProp(writable: true, url: true)]
    public string $search = '';

    public function __construct(
        private readonly TeacherRepository $teachers,
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly AppSettings $appSettings,
        private readonly TenantContext $tenantContext,
    ) {}

    public function mount(EducationalCentre $centre): void
    {
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);
        $this->centre = $centre;
    }

    /**
     * Las sustituciones en curso, para señalarlas en las filas: quién sustituye a cada docente y a quiénes sustituye cada uno.
     *
     * `orphans` son las de quienes ya no están en el curso: no tienen fila, así que se terminan desde la del sustituto/a.
     *
     * @return array{replaced: array<string, TeacherSubstitution>, substitutes: array<string, array<string, array{teacher: Teacher, since: \DateTimeImmutable}>>, orphans: array<string, array<string, array{teacher: Teacher, since: \DateTimeImmutable}>>} por id del docente
     */
    public function getSubstitutions(): array
    {
        $result = ['replaced' => [], 'substitutes' => [], 'orphans' => []];
        $year   = $this->tenantContext->getViewYear($this->centre);
        if ($year === null) {
            return $result;
        }

        $open   = $this->substitutions->findOpenByAcademicYear($year);
        $stacks = SubstitutionStacks::open($open);
        foreach ($open as $substitution) {
            $replaced     = $stacks->below($substitution);
            $replacedId   = $replaced->getId()->toRfc4122();
            $substituteId = $substitution->getSubstitute()->getId()->toRfc4122();
            // Si ocupa varias plazas de la misma persona (la suya y la de quien ella sustituía), se dice una vez.
            $result['replaced'][$replacedId] = $substitution;
            $entry = ['teacher' => $replaced, 'since' => $substitution->getStartsOn()];
            $result['substitutes'][$substituteId][$replacedId] = $entry;
            if (!$year->getTeachers()->contains($replaced)) {
                $result['orphans'][$substituteId][$replacedId] = $entry;
            }
        }

        return $result;
    }

    /** @return Paginator<Teacher> */
    public function getPagination(): Paginator
    {
        $year = $this->tenantContext->getViewYear($this->centre);
        if ($year === null) {
            return Paginator::fromQuery($this->teachers->findNoneQuery(), 1, $this->appSettings->getInt('page.size'));
        }

        return $this->paginate(
            $this->teachers->createByAcademicYearFilteredQuery(
                $year,
                trim($this->search),
            ),
        );
    }
}
