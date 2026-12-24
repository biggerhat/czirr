<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A ledger of points a parent has approved for finished homework, forms and reading. One award per item or
        // log (unique). The rows outlive the item (nullOnDelete): deleting a finished assignment must not take the
        // points a child already earned, and may already have spent, away.
        Schema::create('school_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_item_id')->nullable()->unique()->constrained('school_items')->nullOnDelete();
            $table->foreignId('reading_log_id')->nullable()->unique()->constrained('reading_logs')->nullOnDelete();
            $table->unsignedSmallInteger('points');
            $table->string('reason', 150);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('awarded_at');
            $table->timestamps();

            $table->index(['user_id', 'family_member_id', 'awarded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_points');
    }
};
