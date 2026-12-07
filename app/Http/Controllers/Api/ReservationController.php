<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Mail\ReservationConfirmed;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Mail;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $service)
    {
    }

    /**
     * List reservations. Admin sees all; regular user sees only their own.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Reservation::class);

        $perPage = min((int) $request->query('per_page', 15), 50);

        $query = Reservation::query()->with(['room', 'user']);

        // A regular user only sees their own reservations.
        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        // Filters
        if ($request->filled('date')) {
            $date = $request->query('date');
            $query->whereDate('start_at', '<=', $date)
                  ->whereDate('end_at', '>=', $date);
        }

        if ($request->filled('room_id')) {
            $query->where('room_id', $request->query('room_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $reservations = $query->orderBy('start_at')->paginate($perPage);

        return ReservationResource::collection($reservations);
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $this->authorize('create', Reservation::class);

        $data = $request->validated();
        // Rule 8: user_id comes from the authenticated user, NEVER from the request body.
        $data['user_id'] = $request->user()->id;
        // Regular users can never self-confirm: status is not validated for them,
        // so default it here (the DB column also defaults to pending).
        $data['status'] ??= ReservationStatus::Pending;

        $this->service->ensureCanBeReserved($data);

        $reservation = Reservation::create($data);
        $reservation->load(['room', 'user']);

        // Send confirmation email (queued via ShouldQueue on the mailable).
        Mail::to($reservation->user->email)->queue(new ReservationConfirmed($reservation));

        return (new ReservationResource($reservation))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Reservation $reservation): ReservationResource
    {
        $this->authorize('view', $reservation);

        $reservation->load(['room', 'user']);

        return new ReservationResource($reservation);
    }

    public function update(UpdateReservationRequest $request, Reservation $reservation): ReservationResource
    {
        $this->authorize('update', $reservation);

        $data = $request->validated();
        // Never allow changing ownership via request.
        unset($data['user_id']);

        $this->service->ensureCanBeReserved($data, $reservation);

        $reservation->update($data);
        $reservation->load(['room', 'user']);

        return new ReservationResource($reservation);
    }

    public function destroy(Reservation $reservation): JsonResponse
    {
        $this->authorize('delete', $reservation);

        $reservation->delete();

        return response()->json(null, 204);
    }
}
