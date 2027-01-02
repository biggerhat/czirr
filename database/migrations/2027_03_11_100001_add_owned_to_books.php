<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whether there is a copy in the house, whoever has or hasn't read it.
        Schema::table('books', function (Blueprint $table) {
            $table->boolean('owned')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('owned');
        });
    }
};
