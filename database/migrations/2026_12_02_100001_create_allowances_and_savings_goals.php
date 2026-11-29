<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('weekly_amount', 8, 2)->default(0);
            $table->decimal('per_point', 6, 3)->default(0); // dollars per chore point earned in the past week
            $table->unsignedTinyInteger('pay_day')->default(0); // 0 = Sunday … 6 = Saturday
            $table->date('last_paid_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('target', 10, 2);
            $table->timestamp('reached_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_goals');
        Schema::dropIfExists('allowances');
    }
};
