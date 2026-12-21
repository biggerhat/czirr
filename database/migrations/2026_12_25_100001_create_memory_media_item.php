<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gallery photos/videos attached to a memory (the files stay in the gallery).
        Schema::create('memory_media_item', function (Blueprint $table) {
            $table->foreignId('memory_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['memory_id', 'media_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_media_item');
    }
};
