<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Additive on purpose: never overwrites roles the family has customised. */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $grants = [
            'admin' => ['view', 'create', 'edit', 'delete'],
            'parent' => ['view', 'create', 'edit', 'delete'],
            'child' => ['view', 'create'],
        ];

        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            Permission::firstOrCreate(['name' => "gallery.$action"]);
        }
        foreach ($grants as $roleName => $actions) {
            $role = Role::where('name', $roleName)->first();
            $role?->givePermissionTo(array_map(fn ($a) => "gallery.$a", $actions));
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['gallery.view', 'gallery.create', 'gallery.edit', 'gallery.delete'])->delete();
    }
};
