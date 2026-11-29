<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chores', function (Blueprint $table) {
            $table->boolean('rotates_weekly')->default(false);
            $table->boolean('rotation_paused')->default(false);
            $table->date('last_rotated_on')->nullable();
        });

        // The ordered pool a rotating chore moves through.
        Schema::create('chore_rotation_members', function (Blueprint $table) {
            $table->foreignId('chore_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['chore_id', 'family_member_id']);
        });

        // Who held an assignment before each rotation, so streaks can judge past days fairly.
        Schema::create('chore_assignment_holders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chore_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->date('held_until'); // held it on every date before this one
            $table->index(['chore_assignment_id', 'held_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chore_assignment_holders');
        Schema::dropIfExists('chore_rotation_members');
        Schema::table('chores', function (Blueprint $table) {
            $table->dropColumn(['rotates_weekly', 'rotation_paused', 'last_rotated_on']);
        });
    }
};
