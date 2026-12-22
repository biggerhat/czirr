<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gatherings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('starts_at');
            $table->string('location', 200)->nullable();
            $table->string('host_name', 80)->nullable(); // shown to guests; nothing else about the family is
            $table->string('description', 1500)->nullable();
            $table->boolean('potluck')->default(false);
            $table->boolean('rsvp_open')->default(true);
            // The public RSVP link: looked up by hash, kept encrypted so the host can copy it again later.
            $table->string('rsvp_token_hash', 64)->unique();
            $table->text('rsvp_token_enc');
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'starts_at']);
        });

        Schema::create('gathering_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gathering_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('status', 8)->default('pending'); // pending | yes | no | maybe
            $table->unsignedTinyInteger('party_size')->default(1);
            $table->string('note', 200)->nullable();
            $table->string('source', 6)->default('host'); // host | link
            $table->timestamps();

            $table->index(['gathering_id', 'status']);
        });

        Schema::create('gathering_dishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gathering_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('category', 12)->nullable(); // main | side | dessert | drink | other
            $table->foreignId('guest_id')->nullable()->constrained('gathering_guests')->nullOnDelete();
            $table->string('brought_by', 80)->nullable(); // a host-assigned name when there's no guest row
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gathering_dishes');
        Schema::dropIfExists('gathering_guests');
        Schema::dropIfExists('gatherings');
    }
};
