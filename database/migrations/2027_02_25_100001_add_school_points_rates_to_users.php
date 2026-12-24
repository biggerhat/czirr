<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The family's own point values for school work (on the owner). Null = the defaults in config/school.php.
        Schema::table('users', function (Blueprint $table) {
            $table->json('school_points')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('school_points'));
    }
};
