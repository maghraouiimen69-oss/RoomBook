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
        // 1 admin + 1 documented regular user + a few random regular users
        $admin = User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => 'password', // cast 'hashed' on the model hashes this
        ]);

        $demoUser = User::factory()->create([
            'name' => 'Demo User',
            'email' => 'user@example.com',
            'password' => 'password',
        ]);

        $users = User::factory()->count(3)->create(); // random regular users
        $allUsers = $users->prepend($demoUser)->prepend($admin);

        // 10 active rooms with readable names used in the demo.
        $rooms = collect([
            ['name' => 'Main Auditorium', 'capacity' => 200, 'location' => 'Building A - Ground Floor', 'equipment' => ['projector', 'microphones', 'speakers']],
            ['name' => 'Conference Room A', 'capacity' => 40, 'location' => 'Building A - 1st Floor', 'equipment' => ['projector', 'video conferencing', 'whiteboard']],
            ['name' => 'Conference Room B', 'capacity' => 25, 'location' => 'Building A - 1st Floor', 'equipment' => ['TV', 'whiteboard']],
            ['name' => 'Computer Lab 1', 'capacity' => 30, 'location' => 'Building B - Ground Floor', 'equipment' => ['computers', 'projector']],
            ['name' => 'Computer Lab 2', 'capacity' => 30, 'location' => 'Building B - Ground Floor', 'equipment' => ['computers', 'whiteboard']],
            ['name' => 'Meeting Room 1', 'capacity' => 12, 'location' => 'Building B - 1st Floor', 'equipment' => ['TV', 'video conferencing']],
            ['name' => 'Meeting Room 2', 'capacity' => 10, 'location' => 'Building B - 1st Floor', 'equipment' => ['whiteboard']],
            ['name' => 'Training Room', 'capacity' => 20, 'location' => 'Building C - Ground Floor', 'equipment' => ['projector', 'whiteboard', 'speakers']],
            ['name' => 'Study Room', 'capacity' => 8, 'location' => 'Library - 2nd Floor', 'equipment' => ['whiteboard']],
            ['name' => 'Multimedia Studio', 'capacity' => 15, 'location' => 'Building C - 2nd Floor', 'equipment' => ['computers', 'microphones', 'speakers']],
        ])->map(fn (array $room) => Room::create($room + ['is_active' => true]));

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
