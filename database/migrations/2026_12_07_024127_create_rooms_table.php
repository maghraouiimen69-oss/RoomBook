<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // room names must be unique (e.g. "Lab A")
            $table->unsignedInteger('capacity');
            $table->string('location');
            $table->json('equipment')->nullable(); // e.g. ["projector","whiteboard"]
            $table->boolean('is_active')->default(true); // inactive rooms cannot be reserved
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
