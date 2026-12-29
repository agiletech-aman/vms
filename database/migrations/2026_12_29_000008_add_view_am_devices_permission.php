<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New permission view_am_devices: the "Device Alerts" page / menu item.
 * Given to every role that can see a device type now, so nothing disappears on deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        $perms = config('permission.table_names.permissions', 'permissions');
        $pivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        if (!DB::table($perms)->where('name', 'view_am_devices')->where('guard_name', 'web')->exists()) {
            DB::table($perms)->insert(['name' => 'view_am_devices', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        $newId = DB::table($perms)->where('name', 'view_am_devices')->where('guard_name', 'web')->value('id');
        $oldIds = DB::table($perms)->where('guard_name', 'web')
            ->whereIn('name', ['view_am_nvr', 'view_am_bts', 'view_am_workstation', 'view_am_co2_sensor', 'view_am_ph3_sensor'])->pluck('id');
        $roles = DB::table($pivot)->whereIn('permission_id', $oldIds)->distinct()->pluck('role_id');
        foreach ($roles as $roleId) {
            DB::table($pivot)->insertOrIgnore(['permission_id' => $newId, 'role_id' => $roleId]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.permissions', 'permissions'))->where('name', 'view_am_devices')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
