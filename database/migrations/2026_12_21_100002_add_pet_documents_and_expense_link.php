<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vet PDFs, vaccine certificates, insurance cards: private files on the gallery disk.
        Schema::create('pet_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('path');
            $table->string('original_name', 200)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });

        // A record's cost can also be booked as a budget expense; remember which one so edits don't duplicate it.
        Schema::table('pet_records', function (Blueprint $table) {
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pet_records', fn (Blueprint $t) => $t->dropConstrainedForeignId('expense_id'));
        Schema::dropIfExists('pet_documents');
    }
};
