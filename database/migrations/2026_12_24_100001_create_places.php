<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('category', 20)->default('park');
            $table->string('status', 10)->default('want'); // want | been
            $table->boolean('is_favorite')->default(false);
            $table->unsignedTinyInteger('rating')->nullable(); // 1-5, once you've been
            $table->string('address', 255)->nullable();
            $table->string('best_for', 200)->nullable();
            $table->json('amenities')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('cover_photo_id')->nullable(); // no FK: cleared by PlacePhoto::deleting
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('place_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('place_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('url', 500);
            $table->timestamps();
        });

        Schema::create('place_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->date('visited_on');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['place_id', 'visited_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_visits');
        Schema::dropIfExists('place_links');
        Schema::dropIfExists('place_photos');
        Schema::dropIfExists('places');
    }
};
