<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_members', function (Blueprint $table) {
            $table->date('birthdate')->nullable();
            $table->string('sex', 10)->nullable();
        });

        Schema::create('growth_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->date('measured_on');
            // Always stored metric; the UI converts to feet/inches and pounds.
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->decimal('head_cm', 4, 1)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['family_member_id', 'measured_on']);
        });

        // Additive: never overwrites roles the family has customised.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $grants = [
            'admin' => ['view', 'create', 'edit', 'delete'],
            'parent' => ['view', 'create', 'edit', 'delete'],
            'child' => ['view'],
        ];
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            Permission::firstOrCreate(['name' => "growth.$action"]);
        }
        foreach ($grants as $roleName => $actions) {
            Role::where('name', $roleName)->first()
                ?->givePermissionTo(array_map(fn ($a) => "growth.$a", $actions));
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_measurements');
        Schema::table('family_members', function (Blueprint $table) {
            $table->dropColumn(['birthdate', 'sex']);
        });
        Permission::whereIn('name', array_map(fn ($a) => "growth.$a", ['view', 'create', 'edit', 'delete']))->delete();
    }
};
