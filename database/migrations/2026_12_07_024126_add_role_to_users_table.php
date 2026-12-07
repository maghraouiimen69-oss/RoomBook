<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the role column to users.
     * Kept as a separate migration (instead of editing the original) so history
     * stays clear and existing databases can migrate forward safely.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // String-backed enum; defaults to a regular 'user'. Stored after email for readability.
            $table->string('role')->default(UserRole::User->value)->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
