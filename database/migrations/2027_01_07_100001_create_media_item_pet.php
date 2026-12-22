<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_item_pet', function (Blueprint $table) {
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['pet_id', 'media_item_id']);
            $table->index('media_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_item_pet');
    }
};
