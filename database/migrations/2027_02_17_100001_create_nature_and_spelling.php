<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Species the family has spotted (nature bingo). One row per species per family.
        Schema::create('nature_sightings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('taxon_id');
            $table->string('group', 20);
            $table->string('name', 120);
            $table->string('scientific', 120)->nullable();
            $table->string('photo_url', 300)->nullable();
            $table->foreignId('family_member_id')->nullable()->constrained()->nullOnDelete();
            $table->date('seen_on');
            $table->timestamps();
            $table->unique(['user_id', 'taxon_id']);
        });

        // A weekly spelling list for practice.
        Schema::create('spelling_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 80);
            $table->json('words');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spelling_lists');
        Schema::dropIfExists('nature_sightings');
    }
};
