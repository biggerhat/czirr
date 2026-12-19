<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('species', 30)->default('dog');
            $table->string('breed', 80)->nullable();
            $table->string('color', 80)->nullable();
            $table->string('sex', 10)->nullable();
            $table->boolean('neutered')->default(false);
            $table->date('birthdate')->nullable();
            $table->date('adopted_on')->nullable();
            $table->string('microchip', 40)->nullable();
            $table->string('vet_name', 120)->nullable();
            $table->string('vet_phone', 40)->nullable();
            $table->string('insurance_provider', 120)->nullable();
            $table->string('insurance_policy', 80)->nullable();
            $table->string('food', 200)->nullable();
            $table->json('feeding_times')->nullable(); // ["07:30","18:00"], local time
            $table->string('allergies', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('passed_on')->nullable();
            $table->timestamps();
        });

        // Vet visits, vaccines, grooming, boarding, supplies, insurance… anything with a date (and maybe a cost / next due date).
        Schema::create('pet_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('title', 160);
            $table->date('occurred_on');
            $table->date('next_due_on')->nullable()->index();
            $table->string('provider', 120)->nullable();
            $table->unsignedInteger('cost_cents')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('pet_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('dose', 120)->nullable();
            $table->json('times'); // ["08:00","20:00"], local time
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pet_medication_doses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_medication_id')->constrained()->cascadeOnDelete();
            $table->date('scheduled_on');
            $table->string('time', 5);
            $table->timestamp('given_at');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pet_medication_id', 'scheduled_on', 'time']);
        });

        // Quick taps: fed, walked, potty, groomed… with who and when.
        Schema::create('pet_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->timestamp('logged_at');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pet_id', 'logged_at']);
        });

        Schema::create('pet_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->date('measured_on');
            $table->decimal('weight_kg', 6, 2); // always metric; the browser converts
            $table->timestamps();

            $table->unique(['pet_id', 'measured_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pet_weights');
        Schema::dropIfExists('pet_logs');
        Schema::dropIfExists('pet_medication_doses');
        Schema::dropIfExists('pet_medications');
        Schema::dropIfExists('pet_records');
        Schema::dropIfExists('pets');
    }
};
