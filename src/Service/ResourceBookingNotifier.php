<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ResourceBooking;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Avisos por correo de las reservas con validación: a quien valida cuando llega una solicitud (los responsables de la
 * categoría o, si no tiene, la dirección del centro) y al docente cuando se la aprueban o rechazan. Las reservas de
 * una misma serie se agrupan en un solo aviso. La campana y el panel de inicio se calculan aparte, a partir del estado
 * de las reservas.
 */
final class ResourceBookingNotifier
{
    public function __construct(
        private readonly EmailDelivery $delivery,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    /**
     * @param list<ResourceBooking> $bookings reservas recién pendientes de validar
     */
    public function requested(array $bookings, Teacher $requester): void
    {
        foreach ($this->grouped($bookings) as $group) {
            $category = $group[0]->getResource()->getCategory();

            /** @var array<string, Teacher> $recipients */
            $recipients = [];
            foreach ($category->getManagers() as $manager) {
                $recipients[$manager->getId()->toRfc4122()] = $manager;
            }
            if ($recipients === []) {
                foreach ($category->getEducationalCentre()->getAdmins() as $admin) {
                    $recipients[$admin->getId()->toRfc4122()] = $admin;
                }
            }
            unset($recipients[$requester->getId()->toRfc4122()]);

            foreach ($recipients as $recipient) {
                $this->delivery->dispatch($category->getEducationalCentre(), $recipient, 'booking_requested', [
                    '%requester%' => $requester->getName()->full(),
                    '%resource%'  => $group[0]->getResource()->getName(),
                    '%count%'     => count($group),
                ], 'email/booking_notice.html.twig', $this->context($group, null));
            }
        }
    }

    /**
     * @param list<ResourceBooking> $resolved reservas aprobadas o rechazadas en esta operación
     */
    public function resolved(array $resolved, Teacher $resolver): void
    {
        foreach ($this->grouped($resolved) as $group) {
            $first   = $group[0];
            $teacher = $first->getTeacher();
            if ($teacher->getId()->equals($resolver->getId())) {
                continue;
            }

            $approved = $first->isApproved();
            $this->delivery->dispatch($first->getResource()->getCategory()->getEducationalCentre(), $teacher, $approved ? 'booking_approved' : 'booking_rejected', [
                '%resolver%' => $resolver->getName()->full(),
                '%resource%' => $first->getResource()->getName(),
                '%count%'    => count($group),
            ], 'email/booking_notice.html.twig', $this->context($group, $approved ? null : $first->getRejectionReason()));
        }
    }

    /**
     * Agrupa por serie (o por reserva suelta) y por estado.
     *
     * @param list<ResourceBooking> $bookings
     * @return list<non-empty-list<ResourceBooking>>
     */
    private function grouped(array $bookings): array
    {
        $groups = [];
        foreach ($bookings as $booking) {
            $key = ($booking->getSeriesId()?->toRfc4122() ?? $booking->getId()->toRfc4122()) . '|' . $booking->getStatus()->value;
            $groups[$key][] = $booking;
        }

        return array_values($groups);
    }

    /**
     * Las fechas y tramos de las reservas del aviso, el motivo del rechazo y el enlace a «Mis reservas».
     *
     * @param list<ResourceBooking> $bookings
     * @return array<string, mixed>
     */
    private function context(array $bookings, ?string $reason): array
    {
        $rows = [];
        foreach ($bookings as $booking) {
            $rows[] = [
                'date'  => $booking->getDate(),
                'slots' => implode(', ', array_map(static fn (TimeSlot $slot): string => $slot->getName(), $booking->getTimeSlotsOrdered())),
            ];
        }

        return [
            'rows'        => $rows,
            'reason'      => $reason,
            'bookingsUrl' => $this->urlGenerator->generate('app_bookings_list', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }
}
