<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('board_posts', function (Blueprint $table) {
            $table->json('poll_options')->nullable(); // ["Pizza", "Tacos"] — a post with options is a poll
        });

        Schema::create('board_poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('option_index');
            $table->timestamps();

            $table->unique(['board_post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_poll_votes');
        Schema::table('board_posts', function (Blueprint $table) {
            $table->dropColumn('poll_options');
        });
    }
};
