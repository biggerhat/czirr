<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per book the family has put on anybody's shelf.
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('author', 150)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('isbn', 13)->nullable();
            // Open Library's cover number; the picture address is built from it, never stored.
            $table->unsignedBigInteger('cover_id')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'title']);
        });

        // One person's copy of that book: where they are with it and what they thought.
        Schema::create('shelf_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recommended_by')->nullable()->constrained('family_members')->nullOnDelete();
            $table->string('status', 10);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('review', 1000)->nullable();
            $table->date('finished_on')->nullable();
            $table->timestamps();

            $table->unique(['book_id', 'family_member_id']);
            $table->index(['user_id', 'family_member_id']);
        });

        Schema::create('reading_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('target');
            $table->timestamps();

            $table->unique(['family_member_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_goals');
        Schema::dropIfExists('shelf_entries');
        Schema::dropIfExists('books');
    }
};
