<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who finished each of the day's shared puzzles (Today's puzzles page). One row per person, puzzle and day; the first
        // finish stands. Separate from game_scores, which keeps only clean runs and doesn't know which game was the daily one.
        Schema::create('daily_finishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('users')->cascadeOnDelete();
            $table->string('puzzle', 20);
            $table->date('played_on');
            // null = played but not solved (the word of the day)
            $table->unsignedInteger('score')->nullable();
            $table->boolean('helped')->default(false);
            $table->timestamps();

            $table->unique(['player_id', 'puzzle', 'played_on']);
            $table->index(['user_id', 'played_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_finishes');
    }
};
