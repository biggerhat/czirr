<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Homework/projects and permission slips/forms: things with a deadline that somebody has to finish.
        Schema::create('school_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // assignment | form
            $table->string('title', 150);
            $table->string('subject', 60)->nullable();
            $table->date('due_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'done_at', 'due_on']);
        });

        Schema::create('reading_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->date('read_on');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_logs');
        Schema::dropIfExists('school_items');
    }
};
