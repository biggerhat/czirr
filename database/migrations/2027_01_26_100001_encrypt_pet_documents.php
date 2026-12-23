<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pet_documents', function (Blueprint $table) {
            // true = the stored file is encrypted with the app key (older uploads are converted by documents:secure).
            $table->boolean('encrypted')->default(false)->after('size');
        });
    }

    public function down(): void
    {
        Schema::table('pet_documents', fn (Blueprint $t) => $t->dropColumn('encrypted'));
    }
};
