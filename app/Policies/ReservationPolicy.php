<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * Any authenticated user can list reservations (controller scopes the query).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Admins can view any; regular users only their own.
     */
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->isAdmin() || $reservation->user_id === $user->id;
    }

    /**
     * Any authenticated user can create a reservation for themselves.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Owner or admin can update.
     */
    public function update(User $user, Reservation $reservation): bool
    {
        return $user->isAdmin() || $reservation->user_id === $user->id;
    }

    /**
     * Owner or admin can delete.
     */
    public function delete(User $user, Reservation $reservation): bool
    {
        return $user->isAdmin() || $reservation->user_id === $user->id;
    }
}
