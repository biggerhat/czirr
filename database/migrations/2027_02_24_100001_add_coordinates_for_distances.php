<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Coordinates come only from a checked address (US Census geocoder, "Check address"), never from a guess.
        Schema::table('places', function (Blueprint $table) {
            $table->decimal('lat', 9, 6)->nullable()->after('address');
            $table->decimal('lon', 9, 6)->nullable()->after('lat');
        });

        // The family's home, on the owner like the weather location. Used only to say how far a place is.
        Schema::table('users', function (Blueprint $table) {
            $table->string('home_address', 255)->nullable();
            $table->decimal('home_lat', 9, 6)->nullable();
            $table->decimal('home_lon', 9, 6)->nullable();
        });

        // A note a parent writes on a person's weekly report card.
        Schema::create('report_card_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->date('week_of'); // the Monday
            $table->string('body', 500);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['family_member_id', 'week_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_notes');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['home_address', 'home_lat', 'home_lon']));
        Schema::table('places', fn (Blueprint $t) => $t->dropColumn(['lat', 'lon']));
    }
};
