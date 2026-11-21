<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // family owner
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            $table->unsignedBigInteger('cover_item_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'sort_order']);
        });

        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // family owner
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('album_id')->nullable()->constrained('gallery_albums')->nullOnDelete();
            $table->string('type', 10); // image | video
            $table->string('path');
            $table->string('thumb_path')->nullable();
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration')->nullable(); // seconds
            $table->dateTime('taken_at')->nullable();
            $table->string('caption', 1000)->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 10)->default('pending'); // pending | ready
            $table->timestamps();
            $table->index(['user_id', 'status', 'taken_at']);
            $table->index(['user_id', 'album_id', 'sort_order']);
        });

        Schema::create('gallery_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('gallery_tag_media_item', function (Blueprint $table) {
            $table->foreignId('gallery_tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['gallery_tag_id', 'media_item_id']);
        });

        Schema::create('family_member_media_item', function (Blueprint $table) {
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['family_member_id', 'media_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_member_media_item');
        Schema::dropIfExists('gallery_tag_media_item');
        Schema::dropIfExists('gallery_tags');
        Schema::dropIfExists('media_items');
        Schema::dropIfExists('gallery_albums');
    }
};
