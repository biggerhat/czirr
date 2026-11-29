<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Timed events: minutes before the start. All-day: whole days before, fired at 9:00 local.
            $table->unsignedInteger('reminder_minutes')->nullable();
            // Yearly birthday events generated from a family member's birth date.
            $table->foreignId('family_member_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('family_member_id');
            $table->dropColumn('reminder_minutes');
        });
    }
};
