<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The family's weather location lives on the owner (like timezone-independent family settings).
        // Coordinates are stored rounded to ~1 km: enough for a forecast, no street address.
        Schema::table('users', function (Blueprint $table) {
            $table->string('weather_location', 120)->nullable();
            $table->decimal('weather_lat', 6, 2)->nullable();
            $table->decimal('weather_lon', 6, 2)->nullable();
            $table->string('weather_unit', 1)->default('f');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['weather_location', 'weather_lat', 'weather_lon', 'weather_unit']);
        });
    }
};
