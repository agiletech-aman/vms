<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alert Management → FRS Alerts: new permission view_am_frs.
 * Every role / user that can view fire alerts (view_am_fire) gets it, so nothing has to be
 * re-assigned by hand; change it later on the Roles & Permissions page.
 */
return new class extends Migration
{
    public function up(): void
    {
        $t = config('permission.table_names');
        $perms = $t['permissions'] ?? 'permissions';
        $rolePerm = $t['role_has_permissions'] ?? 'role_has_permissions';
        $modelPerm = $t['model_has_permissions'] ?? 'model_has_permissions';

        $newId = DB::table($perms)->where('name', 'view_am_frs')->where('guard_name', 'web')->value('id')
            ?? DB::table($perms)->insertGetId(['name' => 'view_am_frs', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        if ($fireId = DB::table($perms)->where('name', 'view_am_fire')->where('guard_name', 'web')->value('id')) {
            foreach (DB::table($rolePerm)->where('permission_id', $fireId)->pluck('role_id') as $roleId) {
                DB::table($rolePerm)->insertOrIgnore(['permission_id' => $newId, 'role_id' => $roleId]);
            }
            foreach (DB::table($modelPerm)->where('permission_id', $fireId)->get(['model_type', 'model_id']) as $m) {
                DB::table($modelPerm)->insertOrIgnore(['permission_id' => $newId, 'model_type' => $m->model_type, 'model_id' => $m->model_id]);
            }
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $perms = config('permission.table_names.permissions', 'permissions');
        DB::table($perms)->where('name', 'view_am_frs')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
