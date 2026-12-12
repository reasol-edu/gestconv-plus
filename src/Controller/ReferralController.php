<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\CurrentCentre;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\Teacher;
use App\Repository\GuardPostRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\ReferralRoster;
use App\Service\TeacherYearRoles;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * El alumnado que se envía a los destinos de expulsión (aula de convivencia…): una pantalla por destino y día para quien lo atiende
 * y para la dirección. La lista y las anotaciones son del Live Component {@see \App\Twig\Components\ReferralPostComponent}.
 */
#[Route('/expulsiones')]
class ReferralController extends AbstractController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TeacherYearRoles $roles,
        private readonly GuardPostRepository $posts,
        private readonly ReferralRoster $roster,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('', name: 'app_referrals_index')]
    public function index(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        $year = $this->tenantContext->getViewYear($centre);
        if ($year === null) {
            return $this->render('referrals/index.html.twig', ['centre' => $centre, 'year' => null]);
        }

        $isManagement = $this->isGranted(EducationalCentreVoter::SECTION, $centre);
        if (!$isManagement && !$this->roles->guardsAnyTimeSlot($user, $year)) {
            throw $this->createAccessDeniedException();
        }

        $today = $this->clock->now()->setTime(0, 0, 0);
        $date  = self::parseDate($request->query->getString('date')) ?? $today;

        // Los destinos que el usuario puede ver ese día: todos para la dirección; para el resto, los que tiene asignados.
        $destinations = array_values(array_filter(
            $this->posts->findActiveReferralTargets($centre),
            fn (GuardPost $post): bool => $isManagement || $this->roster->canView($user, $post, $date),
        ));

        $selected = null;
        $wanted   = $request->query->getString('destino');
        foreach ($destinations as $post) {
            if ($post->getId()->toRfc4122() === $wanted) {
                $selected = $post;
                break;
            }
        }
        $selected ??= $destinations[0] ?? null;

        return $this->render('referrals/index.html.twig', [
            'centre'       => $centre,
            'year'         => $year,
            'date'         => $date,
            'isToday'      => $date->format('Y-m-d') === $today->format('Y-m-d'),
            'isManagement' => $isManagement,
            'destinations' => $destinations,
            'selected'     => $selected,
            'prevDate'     => self::skipWeekend($date, -1)->format('Y-m-d'),
            'nextDate'     => self::skipWeekend($date, 1)->format('Y-m-d'),
        ]);
    }

    private static function skipWeekend(\DateTimeImmutable $date, int $direction): \DateTimeImmutable
    {
        do {
            $date = $date->modify($direction < 0 ? '-1 day' : '+1 day');
        } while ((int) $date->format('N') >= 6);

        return $date;
    }

    private static function parseDate(string $raw): ?\DateTimeImmutable
    {
        if ($raw === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return $date instanceof \DateTimeImmutable ? $date : null;
    }
}
