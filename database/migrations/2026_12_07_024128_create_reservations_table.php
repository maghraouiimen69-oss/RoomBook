<?php

use App\Enums\ReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            // Foreign keys: a reservation belongs to a room and to a user.
            // constrained() enforces referential integrity; cascade deletes remove
            // reservations when their parent is removed (room deletion is also guarded
            // by business rule in the controller/service).
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('purpose');
            $table->string('status')->default(ReservationStatus::Pending->value);
            $table->timestamps();

            // Index to speed up overlap checks and room/date filtering:
            // the overlap query filters by room_id then compares start_at/end_at.
            $table->index(['room_id', 'start_at', 'end_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
