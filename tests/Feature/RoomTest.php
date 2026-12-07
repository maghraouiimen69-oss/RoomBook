<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_normal_user_cannot_create_room(): void
    {
        $user = User::factory()->create(); // regular user
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $response = $this->postJson('/api/rooms', [
            'name' => 'Room A',
            'capacity' => 10,
            'location' => 'Building A',
        ]);

        $response->assertStatus(403)->assertJson(['message' => 'Forbidden.']);
    }

    public function test_normal_user_cannot_update_or_delete_room(): void
    {
        $user = User::factory()->create(); // regular user
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $room = Room::factory()->active()->create();

        $this->putJson("/api/rooms/{$room->id}", ['name' => 'Hacked room'])
            ->assertStatus(403)
            ->assertJson(['message' => 'Forbidden.']);

        $this->deleteJson("/api/rooms/{$room->id}")
            ->assertStatus(403)
            ->assertJson(['message' => 'Forbidden.']);

        $this->assertDatabaseHas('rooms', [
            'id' => $room->id,
            'name' => $room->name,
        ]);
    }

    public function test_admin_can_create_update_and_delete_room(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin, ['reservations:read', 'reservations:write', 'rooms:manage']);

        // create
        $create = $this->postJson('/api/rooms', [
            'name' => 'Lab 1',
            'capacity' => 20,
            'location' => 'Building B',
            'equipment' => ['projector'],
            'is_active' => true,
        ]);
        $create->assertCreated()->assertJsonPath('data.name', 'Lab 1');
        $roomId = $create->json('data.id');

        // update
        $this->putJson("/api/rooms/{$roomId}", ['name' => 'Lab 1 Updated', 'capacity' => 25])
            ->assertOk()
            ->assertJsonPath('data.name', 'Lab 1 Updated')
            ->assertJsonPath('data.capacity', 25);

        // delete (no future reservations)
        $this->deleteJson("/api/rooms/{$roomId}")
            ->assertNoContent();

        $this->assertSoftDeleted('rooms', ['id' => $roomId]);
    }

    public function test_rooms_list_is_paginated_and_filterable(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['reservations:read']);

        Room::factory()->count(20)->create(['location' => 'Building X', 'capacity' => 10, 'is_active' => true]);
        Room::factory()->create(['name' => 'Special Lab', 'location' => 'Building Z', 'capacity' => 50, 'is_active' => true]);

        // pagination structure
        $response = $this->getJson('/api/rooms?per_page=5');
        $response->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'per_page', 'total']]);

        // filter by search
        $search = $this->getJson('/api/rooms?search=Special');
        $search->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Special Lab');

        // filter by min_capacity
        $cap = $this->getJson('/api/rooms?min_capacity=40');
        $cap->assertOk();
        $this->assertTrue(collect($cap->json('data'))->every(fn ($r) => $r['capacity'] >= 40));
    }

    public function test_deleting_room_with_future_reservations_returns_409(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin, ['reservations:read', 'reservations:write', 'rooms:manage']);

        $room = Room::factory()->active()->create();
        $otherUser = User::factory()->create();

        Reservation::factory()->create([
            'room_id' => $room->id,
            'user_id' => $otherUser->id,
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(2),
            'status' => 'confirmed',
        ]);

        $this->deleteJson("/api/rooms/{$room->id}")
            ->assertStatus(409)
            ->assertJson(['message' => 'Room cannot be deleted because it has future reservations.']);

        $this->assertDatabaseHas('rooms', ['id' => $room->id]);
    }
}

