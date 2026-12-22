<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Either a family member or a free-text person (Grandma, a teacher…).
            $table->foreignId('family_member_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('recipient_name', 80)->nullable();
            $table->string('title', 150);
            $table->string('occasion', 60)->nullable();
            $table->date('occasion_on')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedInteger('price_cents')->nullable();
            $table->string('status', 10)->default('idea'); // idea | bought | wrapped | given
            $table->string('notes', 1000)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'occasion_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_ideas');
    }
};
