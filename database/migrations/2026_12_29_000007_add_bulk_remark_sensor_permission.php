<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** New permission: RO remark on many CO2 / PH3 alerts at once. Given to nobody; switch it on in Roles & Permissions. */
return new class extends Migration
{
    public function up(): void
    {
        $perms = config('permission.table_names.permissions', 'permissions');
        if (!DB::table($perms)->where('name', 'bulk_remark_sensor_alerts')->where('guard_name', 'web')->exists()) {
            DB::table($perms)->insert(['name' => 'bulk_remark_sensor_alerts', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.permissions', 'permissions'))->where('name', 'bulk_remark_sensor_alerts')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
