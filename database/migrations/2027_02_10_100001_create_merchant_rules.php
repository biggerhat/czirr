<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Normalised merchant ("kroger"), see MerchantRule::keyFor.
            $table->string('merchant_key', 120);
            $table->foreignId('budget_category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'merchant_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_rules');
    }
};
