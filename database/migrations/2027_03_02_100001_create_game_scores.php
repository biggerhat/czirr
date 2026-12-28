<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per finished game: the family leaderboard keeps each player's best per game and level (see config/games.php).
        Schema::create('game_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('family_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('game', 30);
            $table->string('level', 30);
            $table->unsignedInteger('score');
            $table->date('played_on');
            $table->timestamps();

            $table->index(['user_id', 'game', 'level', 'score']);
            $table->index(['player_id', 'game', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_scores');
    }
};
