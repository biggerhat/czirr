<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('dose', 120)->nullable();
            $table->json('times'); // ["08:00","20:00"], the person's local time
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('medication_doses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medication_id')->constrained()->cascadeOnDelete();
            $table->date('scheduled_on');
            $table->string('time', 5);
            $table->timestamp('given_at');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['medication_id', 'scheduled_on', 'time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_doses');
        Schema::dropIfExists('medications');
    }
};
