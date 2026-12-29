<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** New permission view_my_dashboard (My Dashboard). Given to nobody: tick it on the Roles & Permissions page. */
return new class extends Migration
{
    public function up(): void
    {
        $perms = config('permission.table_names.permissions', 'permissions');
        if (!DB::table($perms)->where('name', 'view_my_dashboard')->where('guard_name', 'web')->exists()) {
            DB::table($perms)->insert(['name' => 'view_my_dashboard', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.permissions', 'permissions'))->where('name', 'view_my_dashboard')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
