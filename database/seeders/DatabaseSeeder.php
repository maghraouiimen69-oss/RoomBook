<?php

namespace Database\Seeders;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with deterministic, non-overlapping data.
     */
    public function run(): void
    {
        // 1 admin (documented in README) + a few regular users
        $admin = User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => 'password', // cast 'hashed' on the model hashes this
        ]);

        $users = User::factory()->count(4)->create(); // regular users (role defaults to user)
        $allUsers = $users->prepend($admin);

        // 10 rooms (all active so seeded reservations are valid)
        $rooms = Room::factory()->count(10)->active()->create();

        // 30 non-overlapping reservations spread across rooms.
        // Strategy: for each room, place reservations sequentially in time so they
        // never overlap (each starts exactly when/after the previous ends).
        $base = Carbon::tomorrow()->setTime(8, 0, 0); // start tomorrow 08:00 (never in the past)
        $created = 0;
        $roomIndex = 0;

        while ($created < 30) {
            $room = $rooms[$roomIndex % $rooms->count()];
            // slot index for this room = how many we've already placed on it
            $slot = intdiv($created, $rooms->count()); // 0,0,...,1,1,...
            $start = $base->copy()->addDays($slot)->addHours(($roomIndex % 3) * 3);
            $end = $start->copy()->addHours(2);

            Reservation::create([
                'room_id' => $room->id,
                'user_id' => $allUsers[$created % $allUsers->count()]->id,
                'start_at' => $start,
                'end_at' => $end,
                'purpose' => fake()->sentence(4),
                'status' => $created % 5 === 0 ? ReservationStatus::Pending : ReservationStatus::Confirmed,
            ]);

            $created++;
            $roomIndex++;
        }
    }
}
