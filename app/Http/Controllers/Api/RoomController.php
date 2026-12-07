<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class RoomController extends Controller
{
    /**
     * List rooms (any authenticated user). Paginated + filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min((int) $request->query('per_page', 15), 50);

        $query = Room::query();

        // ?search= matches name or location
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($request->filled('min_capacity')) {
            $query->where('capacity', '>=', (int) $request->query('min_capacity'));
        }

        if ($location = $request->query('location')) {
            $query->where('location', 'like', "%{$location}%");
        }

        // ?available_from=&available_to= => rooms with no overlapping reservation
        $from = $request->query('available_from');
        $to = $request->query('available_to');
        if ($from && $to) {
            $query->availableBetween($from, $to);
        }

        $rooms = $query->orderBy('name')->paginate($perPage);

        return RoomResource::collection($rooms);
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        $room = Room::create($request->validated());

        return (new RoomResource($room))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Room $room): RoomResource
    {
        return new RoomResource($room);
    }

    public function update(UpdateRoomRequest $request, Room $room): RoomResource
    {
        $room->update($request->validated());

        return new RoomResource($room);
    }

    /**
     * Delete a room. Blocked (409) if it has future non-cancelled reservations.
     */
    public function destroy(Room $room): JsonResponse
    {
        $hasFutureReservations = $room->reservations()
            ->where('status', '!=', \App\Enums\ReservationStatus::Cancelled->value)
            ->where('start_at', '>=', now())
            ->exists();

        if ($hasFutureReservations) {
            return response()->json([
                'message' => 'Room cannot be deleted because it has future reservations.',
            ], 409);
        }

        $room->delete();

        return response()->json(null, 204);
    }

    /**
     * Return free time slots for a room on a given date.
     * Working hours: 08:00 - 18:00 (local app time). Slots are the gaps between
     * non-cancelled reservations.
     */
    public function availability(Request $request, Room $room): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $date = Carbon::parse($validated['date']);
        $dayStart = $date->copy()->setTime(8, 0);
        $dayEnd = $date->copy()->setTime(18, 0);

        $reservations = $room->reservations()
            ->where('status', '!=', \App\Enums\ReservationStatus::Cancelled->value)
            ->where('start_at', '<', $dayEnd)
            ->where('end_at', '>', $dayStart)
            ->orderBy('start_at')
            ->get(['start_at', 'end_at']);

        $slots = [];
        $cursor = $dayStart->copy();

        foreach ($reservations as $reservation) {
            $start = $reservation->start_at->greaterThan($dayStart) ? $reservation->start_at->copy() : $dayStart->copy();
            $end = $reservation->end_at->lessThan($dayEnd) ? $reservation->end_at->copy() : $dayEnd->copy();

            if ($start->greaterThan($cursor)) {
                $slots[] = [
                    'start_at' => $cursor->toDateTimeString(),
                    'end_at' => $start->toDateTimeString(),
                ];
            }

            if ($end->greaterThan($cursor)) {
                $cursor = $end->copy();
            }
        }

        if ($cursor->lessThan($dayEnd)) {
            $slots[] = [
                'start_at' => $cursor->toDateTimeString(),
                'end_at' => $dayEnd->toDateTimeString(),
            ];
        }

        return response()->json([
            'data' => [
                'room_id' => $room->id,
                'date' => $date->toDateString(),
                'working_hours' => [
                    'start' => $dayStart->format('H:i'),
                    'end' => $dayEnd->format('H:i'),
                ],
                'free_slots' => $slots,
            ],
        ]);
    }
}
