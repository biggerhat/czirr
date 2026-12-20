<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Record keeping only: who the parents were and who we got the pet from. */
    public function up(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->string('sire_name', 120)->nullable()->after('microchip');
            $table->string('dam_name', 120)->nullable()->after('sire_name');
            $table->string('lineage_notes', 500)->nullable()->after('dam_name'); // registry #, litter, pedigree…
            $table->string('source_name', 120)->nullable()->after('lineage_notes');
            $table->string('source_business', 160)->nullable()->after('source_name');
            $table->string('source_phone', 40)->nullable()->after('source_business');
            $table->string('source_email', 160)->nullable()->after('source_phone');
            $table->string('source_address', 255)->nullable()->after('source_email');
            $table->string('source_notes', 500)->nullable()->after('source_address'); // contract, what was paid…
        });
    }

    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->dropColumn(['sire_name', 'dam_name', 'lineage_notes', 'source_name', 'source_business', 'source_phone', 'source_email', 'source_address', 'source_notes']);
        });
    }
};
