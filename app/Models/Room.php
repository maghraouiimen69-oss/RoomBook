<?php

namespace App\Models;

use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'capacity',
        'location',
        'equipment',
        'is_active',
    ];

    /**
     * A room can have many reservations.
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Scope: rooms that are free during [from, to).
     * A room is available when it has NO non-cancelled reservation overlapping
     * the requested window. "Overlapping" is delegated to Reservation::scopeOverlapping()
     * so the overlap condition lives in one place.
     */
    public function scopeAvailableBetween(Builder $query, Carbon|string $from, Carbon|string $to): Builder
    {
        return $query->whereDoesntHave('reservations', function (Builder $reservations) use ($from, $to) {
            $reservations->overlapping($from, $to);
        });
    }

    protected function casts(): array
    {
        return [
            'equipment' => 'array',   // JSON <-> PHP array
            'is_active' => 'boolean',
        ];
    }
}
