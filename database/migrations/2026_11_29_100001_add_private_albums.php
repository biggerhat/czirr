<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Albums that only some family members can see (surprise-party planning, kids' own photos…). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gallery_albums', function (Blueprint $table) {
            $table->boolean('restricted')->default(false)->after('sort_order');
            $table->foreignId('created_by')->nullable()->after('restricted')->constrained('users')->nullOnDelete();
        });

        Schema::create('gallery_album_member', function (Blueprint $table) {
            $table->foreignId('gallery_album_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->primary(['gallery_album_id', 'family_member_id']);
            $table->index('family_member_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_album_member');
        Schema::table('gallery_albums', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('restricted');
        });
    }
};
