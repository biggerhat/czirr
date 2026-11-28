<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->foreignId('recipe_id')->nullable()->constrained('recipes')->nullOnDelete();
            $table->index(['user_id', 'fingerprint']);
        });

        Schema::create('gallery_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // family owner
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('album_id')->nullable()->constrained('gallery_albums')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('allow_download')->default(true);
            $table->unsignedInteger('view_count')->default(0);
            $table->dateTime('last_viewed_at')->nullable();
            $table->timestamps();
        });

        // Shares of hand-picked items (when album_id is null).
        Schema::create('gallery_share_media_item', function (Blueprint $table) {
            $table->foreignId('gallery_share_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['gallery_share_id', 'media_item_id']);
        });

        Schema::create('media_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('body', 1000);
            $table->timestamps();
            $table->index(['media_item_id', 'created_at']);
        });

        Schema::create('media_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reactor_id')->constrained('users')->cascadeOnDelete();
            $table->string('emoji', 16);
            $table->timestamps();
            $table->unique(['media_item_id', 'reactor_id', 'emoji']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_reactions');
        Schema::dropIfExists('media_comments');
        Schema::dropIfExists('gallery_share_media_item');
        Schema::dropIfExists('gallery_shares');
        Schema::table('media_items', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropForeign(['recipe_id']);
            $table->dropIndex(['user_id', 'fingerprint']);
            $table->dropColumn(['latitude', 'longitude', 'fingerprint', 'event_id', 'recipe_id']);
        });
    }
};
