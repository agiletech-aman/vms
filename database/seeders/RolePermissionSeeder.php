<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission in config/permissions.php and gives each role its
 * default set. Superadmin always gets everything. Re-running resets roles to
 * the defaults (changes made on the Roles & Permissions page are overwritten).
 */
class RolePermissionSeeder extends Seeder
{
    public function run()
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $byRole = ['admin' => [], 'region_officer' => [], 'warehouse_officer' => [], 'user' => []];

        foreach (config('permissions') as $module) {
            foreach ($module['permissions'] as $name => [$label, $roles]) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                foreach ($roles as $role) {
                    $byRole[$role][] = $name;
                }
            }
        }

        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web'])->syncPermissions(Permission::all());

        foreach ($byRole as $role => $permissions) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web'])->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        echo "\n✓ " . Permission::count() . " permissions; roles reset to defaults from config/permissions.php\n\n";
    }
}
