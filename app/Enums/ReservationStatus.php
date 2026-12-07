<?php

namespace App\Enums;

/**
 * Reservation lifecycle status.
 * 'cancelled' reservations are ignored by the overlap rule.
 */
enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
}
