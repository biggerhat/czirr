<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80); // "Mom's van"
            $table->string('make', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('plate', 20)->nullable();
            $table->string('vin', 17)->nullable();
            $table->unsignedInteger('odometer')->nullable(); // latest known reading
            $table->string('notes', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vehicle_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100); // Oil change, Tires, Registration, Insurance…
            $table->date('occurred_on');
            $table->unsignedInteger('odometer')->nullable();
            $table->unsignedInteger('cost_cents')->nullable();
            $table->date('next_due_on')->nullable();
            $table->unsignedInteger('next_due_odometer')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'next_due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_records');
        Schema::dropIfExists('vehicles');
    }
};
