<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A vet item's "next due" date shows on the family calendar; the event is deleted with its record.
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('pet_record_id')->nullable()->constrained('pet_records')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pet_record_id');
        });
    }
};
