<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // vaccine | checkup | dental | vision | specialist | illness | other
            $table->string('title', 120);
            $table->date('occurred_on');
            $table->string('provider', 120)->nullable();
            $table->date('next_due_on')->nullable();
            $table->string('notes', 1500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'family_member_id', 'occurred_on']);
            $table->index(['user_id', 'next_due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_records');
    }
};
