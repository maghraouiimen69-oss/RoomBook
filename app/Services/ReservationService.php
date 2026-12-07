<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    /**
     * Validate business rules that go beyond simple field validation.
     * Throws ValidationException (422) with field-specific messages.
     *
     * @param array<string, mixed> $data
     */
    public function ensureCanBeReserved(array $data, ?Reservation $ignore = null): void
    {
        $roomId = $data['room_id'] ?? $ignore?->room_id;
        $start = $data['start_at'] ?? $ignore?->start_at;
        $end = $data['end_at'] ?? $ignore?->end_at;
        $status = $data['status'] ?? $ignore?->status ?? ReservationStatus::Pending;

        $room = Room::find($roomId);

        if (! $room) {
            throw ValidationException::withMessages(['room_id' => ['The selected room does not exist.']]);
        }

        // Rule 4: inactive room cannot be reserved (unless keeping an existing cancelled booking as-is)
        $isCancelled = $status === ReservationStatus::Cancelled || $status === ReservationStatus::Cancelled->value;
        if (! $room->is_active && ! $isCancelled) {
            throw ValidationException::withMessages([
                'room_id' => ['This room is inactive and cannot be reserved.'],
            ]);
        }

        // Rule 3: no overlap with other non-cancelled reservations on the same room.
        // We skip the overlap check if the reservation is being cancelled.
        if (! $isCancelled) {
            $conflict = Reservation::overlapping($start, $end, (int) $roomId, $ignore?->id)->exists();

            if ($conflict) {
                throw ValidationException::withMessages([
                    'start_at' => ['This room is already reserved for the selected time range.'],
                ]);
            }
        }
    }
}
