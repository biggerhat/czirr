<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_documents', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->after('family_member_id')->constrained()->nullOnDelete();
            // true = the stored file is encrypted with the app key (older uploads are converted by documents:secure).
            $table->boolean('encrypted')->default(false)->after('size');
        });

        Schema::create('document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the family owner
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('family_document_id')->nullable(); // no FK: the trail outlives the document
            $table->string('title', 160); // snapshot, for the same reason
            $table->string('action', 20); // opened | added | replaced | edited | deleted
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_access_logs');
        Schema::table('family_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_id');
            $table->dropColumn('encrypted');
        });
    }
};
