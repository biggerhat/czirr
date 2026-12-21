<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Outside calendars (school, sports, holidays) subscribed by URL. Their events live in `events`
        // with source = 'subscription' and are replaced on every sync.
        Schema::create('calendar_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('url');
            $table->string('color', 20)->default('violet');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('calendar_subscription_id')->nullable()->constrained('calendar_subscriptions')->cascadeOnDelete();
            $table->string('external_uid', 255)->nullable();
            $table->index(['calendar_subscription_id', 'external_uid']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['calendar_subscription_id', 'external_uid']);
            $table->dropConstrainedForeignId('calendar_subscription_id');
            $table->dropColumn('external_uid');
        });
        Schema::dropIfExists('calendar_subscriptions');
    }
};
