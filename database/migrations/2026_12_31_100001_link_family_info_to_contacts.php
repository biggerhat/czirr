<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_info_entries', function (Blueprint $table) {
            // Deleting the contact keeps the entry: `value` holds a text snapshot taken when it was linked.
            $table->foreignId('contact_id')->nullable()->after('user_id')->constrained('contacts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('family_info_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
        });
    }
};
