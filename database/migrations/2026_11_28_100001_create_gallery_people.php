<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Non-family people (friends, relatives, the neighbour's dog) that photos can be tagged with. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();
            $table->index(['user_id', 'name']);
        });

        Schema::create('gallery_person_media_item', function (Blueprint $table) {
            $table->foreignId('gallery_person_id')->constrained('gallery_people')->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['gallery_person_id', 'media_item_id']);
            $table->index('media_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_person_media_item');
        Schema::dropIfExists('gallery_people');
    }
};
