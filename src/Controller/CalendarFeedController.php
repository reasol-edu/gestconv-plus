<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\CurrentCentre;
use App\Entity\CalendarFeedToken;
use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Repository\CalendarFeedTokenRepository;
use App\Repository\EducationalCentreRepository;
use App\Service\CalendarFeedBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * La agenda personal de un docente como calendario iCal, para suscribirse desde Google Calendar, Apple Calendar o el móvil.
 * El calendario en sí es público (una aplicación de calendario no tiene sesión) y solo lo protege el token secreto de su
 * dirección; el resto (ver la dirección, generar una nueva, desactivarlo) exige sesión y solo toca el token del propio docente.
 */
class CalendarFeedController extends AbstractController
{
    public function __construct(
        private readonly CalendarFeedTokenRepository $tokens,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route('/calendario/suscripcion', name: 'app_calendar_subscription', methods: ['GET'])]
    public function subscription(#[CurrentCentre] EducationalCentre $centre): Response
    {
        $feed = $this->tokens->findFor($this->requireTeacher(), $centre);

        $httpsUrl = $feed !== null
            ? $this->generateUrl('app_public_calendar_feed', ['token' => $feed->getToken()], UrlGeneratorInterface::ABSOLUTE_URL)
            : null;

        return $this->render('calendar/subscription.html.twig', [
            'centre'    => $centre,
            'feed'      => $feed,
            'httpsUrl'  => $httpsUrl,
            'webcalUrl' => $httpsUrl !== null ? preg_replace('#^https?://#', 'webcal://', $httpsUrl) : null,
        ]);
    }

    /** Crea la dirección del calendario o la sustituye por una nueva (la anterior deja de funcionar). */
    #[Route('/calendario/suscripcion/generar', name: 'app_calendar_subscription_generate', methods: ['POST'])]
    public function generate(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $this->requireCsrf($request);
        $teacher = $this->requireTeacher();

        $feed = $this->tokens->findFor($teacher, $centre);
        if ($feed === null) {
            $this->em->persist(new CalendarFeedToken($teacher, $centre, $this->clock->now()));
            $this->addFlash('success', $this->translator->trans('feed.flash.created', [], 'calendar'));
        } else {
            $feed->regenerate($this->clock->now());
            $this->addFlash('success', $this->translator->trans('feed.flash.regenerated', [], 'calendar'));
        }
        $this->em->flush();

        return $this->redirectToRoute('app_calendar_subscription');
    }

    #[Route('/calendario/suscripcion/desactivar', name: 'app_calendar_subscription_disable', methods: ['POST'])]
    public function disable(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $this->requireCsrf($request);

        $feed = $this->tokens->findFor($this->requireTeacher(), $centre);
        if ($feed !== null) {
            $this->em->remove($feed);
            $this->em->flush();
            $this->addFlash('success', $this->translator->trans('feed.flash.disabled', [], 'calendar'));
        }

        return $this->redirectToRoute('app_calendar_subscription');
    }

    /**
     * Público: quien tenga el token lee la agenda de ese docente. Un token desconocido, revocado, de un docente inactivo o que
     * ya no tiene acceso al centro responde 404.
     */
    #[Route('/calendario/feed/{token}.ics', name: 'app_public_calendar_feed', requirements: ['token' => '[0-9a-f]{48}'], methods: ['GET'])]
    public function feed(string $token, CalendarFeedBuilder $builder, EducationalCentreRepository $centres): Response
    {
        $feed = $this->tokens->findByToken($token);
        if ($feed === null || !$feed->getTeacher()->isActive()) {
            throw $this->createNotFoundException();
        }

        $teacher = $feed->getTeacher();
        $centre  = $feed->getEducationalCentre();
        $allowed = array_filter(
            $centres->findAccessibleByTeacher($teacher),
            static fn (EducationalCentre $candidate): bool => $candidate->getId()->equals($centre->getId()),
        );
        if ($allowed === []) {
            throw $this->createNotFoundException();
        }

        $response = new Response($builder->build($teacher, $centre));
        $response->headers->set('Content-Type', 'text/calendar; charset=utf-8');
        $response->headers->set('Content-Disposition', 'inline; filename="calendario.ics"');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function requireTeacher(): Teacher
    {
        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function requireCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('calendar_feed', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
