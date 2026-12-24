<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            // ISO weekdays (1 = Monday … 7 = Sunday) the item applies to; null = every day.
            $table->json('days')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'family_member_id']);
        });

        Schema::create('checklist_ticks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_item_id')->constrained()->cascadeOnDelete();
            $table->date('on');
            $table->timestamps();
            $table->unique(['checklist_item_id', 'on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_ticks');
        Schema::dropIfExists('checklist_items');
    }
};
