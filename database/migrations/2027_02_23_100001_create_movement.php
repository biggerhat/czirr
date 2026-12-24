<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "We moved" taps: minutes of activity per person per day. Deliberately no weights, calories or targets per person.
        Schema::create('movement_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->date('logged_on');
            $table->string('kind', 12);
            $table->unsignedSmallInteger('minutes');
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'logged_on']);
        });

        // A shared target: "500 active minutes by the end of the month".
        Schema::create('movement_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->unsignedInteger('target_minutes');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reward', 150)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ends_on']);
        });

        // One person's own weight log. `user_id` is the LOGIN that owns it (not the family owner) and nothing else in the
        // app reads this table: no family view, no search, no recap, no report card. The value is encrypted at rest.
        Schema::create('personal_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('weighed_on');
            $table->text('weight_kg'); // encrypted
            $table->timestamps();

            $table->unique(['user_id', 'weighed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_weights');
        Schema::dropIfExists('movement_challenges');
        Schema::dropIfExists('movement_logs');
    }
};
