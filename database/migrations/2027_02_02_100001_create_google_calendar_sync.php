<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_calendar_connections', function (Blueprint $table) {
            $table->id();
            // The family owner; one Google calendar per family.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('google_email')->nullable();
            $table->text('refresh_token');
            $table->string('calendar_id')->default('primary');
            $table->text('sync_token')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 250)->nullable();
            $table->timestamps();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('google_event_id')->nullable();
            $table->string('google_etag')->nullable();
            $table->timestamp('google_synced_at')->nullable();
            $table->index(['user_id', 'google_event_id']);
        });

        // Remembers what to delete on Google after an event is removed here.
        Schema::create('google_calendar_deletions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('google_event_id');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_calendar_deletions');
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'google_event_id']);
            $table->dropColumn(['google_event_id', 'google_etag', 'google_synced_at']);
        });
        Schema::dropIfExists('google_calendar_connections');
    }
};
