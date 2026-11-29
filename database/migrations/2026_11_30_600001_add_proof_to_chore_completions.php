<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chore_completions', function (Blueprint $table) {
            // "Photo of the clean room" — stored on the gallery disk, only reachable through the app.
            $table->string('proof_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chore_completions', function (Blueprint $table) {
            $table->dropColumn('proof_path');
        });
    }
};
