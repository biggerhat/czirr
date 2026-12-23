<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vault_emergency', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete(); // the family owner
            $table->foreignId('grantee_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('wait_days');
            // The vault key locked under a long random emergency code (Argon2id), like a PIN copy in vault_keys.
            $table->string('salt', 64);
            $table->unsignedInteger('ops');
            $table->unsignedBigInteger('mem');
            $table->text('wrapped');
            // An open request: when it was made and when it may be used.
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_emergency');
    }
};
