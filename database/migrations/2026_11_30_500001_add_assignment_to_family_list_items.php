<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_list_items', function (Blueprint $table) {
            $table->foreignId('assigned_member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->date('due_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('family_list_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_member_id');
            $table->dropColumn('due_on');
        });
    }
};
