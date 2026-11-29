<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);                       // "Soccer practice"
            $table->string('kind', 10)->default('pickup');      // dropoff | pickup
            $table->unsignedTinyInteger('day_of_week');          // 0 = Sunday
            $table->string('time', 5);                          // "15:30", owner's local time
            $table->foreignId('rider_member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->foreignId('driver_member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->string('place', 120)->nullable();
            $table->string('notes', 255)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        // "Dad takes this one" for a single date (driver null = deliberately nobody yet).
        Schema::create('ride_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('driver_member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ride_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_overrides');
        Schema::dropIfExists('rides');
    }
};
