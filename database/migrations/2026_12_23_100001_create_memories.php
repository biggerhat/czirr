<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // Who said it (quotes) — the "age then" is worked out from their birth date.
            $table->foreignId('family_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12)->default('memory'); // quote | memory | milestone
            $table->string('title', 150)->nullable();
            $table->text('body');
            $table->date('happened_on');
            $table->timestamps();

            $table->index(['user_id', 'happened_on']);
        });

        // Everyone else who was part of it.
        Schema::create('memory_family_member', function (Blueprint $table) {
            $table->foreignId('memory_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->primary(['memory_id', 'family_member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_family_member');
        Schema::dropIfExists('memories');
    }
};
