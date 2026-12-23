<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The family's vault key, one copy per person, each locked with that person's own PIN.
        Schema::create('vault_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the family owner
            $table->foreignId('member_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('salt', 64);
            $table->unsignedInteger('ops');
            $table->unsignedBigInteger('mem');
            $table->text('wrapped');
            $table->timestamps();
            $table->unique(['user_id', 'member_user_id']);
        });

        Schema::create('vault_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the family owner
            $table->longText('payload'); // title, username, password, url, notes: all sealed with the vault key
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_items');
        Schema::dropIfExists('vault_keys');
    }
};
