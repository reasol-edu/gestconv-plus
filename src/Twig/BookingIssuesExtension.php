<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Issue;
use App\Entity\ResourceBooking;
use App\Service\BookingIssues;
use Twig\Attribute\AsTwigFunction;

/** `booking_issues(booking)`: las incidencias de una reserva que puede ver el usuario actual (para sus marcas). */
final class BookingIssuesExtension
{
    public function __construct(
        private readonly BookingIssues $bookingIssues,
    ) {}

    /** @return list<Issue> */
    #[AsTwigFunction('booking_issues')]
    public function visibleFor(ResourceBooking $booking): array
    {
        return $this->bookingIssues->visibleFor($booking);
    }

    #[AsTwigFunction('booking_has_open_issue')]
    public function hasOpen(ResourceBooking $booking): bool
    {
        return $this->bookingIssues->hasOpen($booking);
    }
}
