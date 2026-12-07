<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RoomController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Rooms: listing/show for any authenticated user; mutations admin-only.
    Route::get('rooms', [RoomController::class, 'index'])->middleware('ability:reservations:read,rooms:manage');
    Route::get('rooms/{room}', [RoomController::class, 'show'])->middleware('ability:reservations:read,rooms:manage');
    Route::get('rooms/{room}/availability', [RoomController::class, 'availability'])->middleware('ability:reservations:read,rooms:manage');
    Route::post('rooms', [RoomController::class, 'store'])->middleware('ability:rooms:manage', 'can:manage-rooms');
    Route::put('rooms/{room}', [RoomController::class, 'update'])->middleware('ability:rooms:manage', 'can:manage-rooms');
    Route::patch('rooms/{room}', [RoomController::class, 'update'])->middleware('ability:rooms:manage', 'can:manage-rooms');
    Route::delete('rooms/{room}', [RoomController::class, 'destroy'])->middleware('ability:rooms:manage', 'can:manage-rooms');

    // Reservations: protected by policy checks in controller + sanctum auth/abilities.
    Route::apiResource('reservations', ReservationController::class)
        ->middlewareFor('index', 'ability:reservations:read,reservations:write,rooms:manage')
        ->middlewareFor('show', 'ability:reservations:read,reservations:write,rooms:manage')
        ->middlewareFor('store', 'ability:reservations:write,rooms:manage')
        ->middlewareFor('update', 'ability:reservations:write,rooms:manage')
        ->middlewareFor('destroy', 'ability:reservations:write,rooms:manage');
});
