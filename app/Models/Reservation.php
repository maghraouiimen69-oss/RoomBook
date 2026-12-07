<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'room_id',
        'user_id',
        'start_at',
        'end_at',
        'purpose',
        'status',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope: reservations that OVERLAP a given [start, end) window.
     *
     * Why this condition:
     *   existing.start_at < new.end_at  AND  existing.end_at > new.start_at
     * Two intervals overlap iff each one starts before the other ends.
     * Using strict < / > means a reservation ending exactly when another starts
     * is NOT a conflict (back-to-back is allowed).
     *
     * Cancelled reservations are excluded (they free the room).
     * $ignoreId lets an update exclude the reservation being edited.
     * $roomId optionally narrows the check to a single room.
     */
    public function scopeOverlapping(
        Builder $query,
        Carbon|string $start,
        Carbon|string $end,
        ?int $roomId = null,
        ?int $ignoreId = null
    ): Builder {
        return $query
            ->when($roomId !== null, fn (Builder $q) => $q->where('room_id', $roomId))
            ->where('status', '!=', ReservationStatus::Cancelled->value)
            ->where('start_at', '<', $end)
            ->where('end_at', '>', $start)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId));
    }

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'status' => ReservationStatus::class,
        ];
    }
}
