<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            // NHTSA campaign numbers we've already told the family about, so each recall alerts once.
            $table->json('recalls_seen')->nullable()->after('notes');
            $table->timestamp('recalls_checked_at')->nullable()->after('recalls_seen');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['recalls_seen', 'recalls_checked_at']);
        });
    }
};
