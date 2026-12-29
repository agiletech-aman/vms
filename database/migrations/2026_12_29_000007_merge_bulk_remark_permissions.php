<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One permission for bulk remark on every alert page: bulk_remark_alerts.
 * Roles that had any of the old ones (camera / device / sensor) get it; the old ones are removed.
 */
return new class extends Migration
{
    private const OLD = ['bulk_remark_camera_alerts', 'bulk_remark_device_alerts', 'bulk_remark_sensor_alerts'];

    public function up(): void
    {
        $perms = config('permission.table_names.permissions', 'permissions');
        $pivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $users = config('permission.table_names.model_has_permissions', 'model_has_permissions');

        if (!DB::table($perms)->where('name', 'bulk_remark_alerts')->where('guard_name', 'web')->exists()) {
            DB::table($perms)->insert(['name' => 'bulk_remark_alerts', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        $newId  = DB::table($perms)->where('name', 'bulk_remark_alerts')->where('guard_name', 'web')->value('id');
        $oldIds = DB::table($perms)->where('guard_name', 'web')->whereIn('name', self::OLD)->pluck('id');

        foreach (DB::table($pivot)->whereIn('permission_id', $oldIds)->distinct()->pluck('role_id') as $roleId) {
            DB::table($pivot)->insertOrIgnore(['permission_id' => $newId, 'role_id' => $roleId]);
        }
        foreach (DB::table($users)->whereIn('permission_id', $oldIds)->get(['model_type', 'model_id'])->unique(fn ($r) => $r->model_type . $r->model_id) as $m) {
            DB::table($users)->insertOrIgnore(['permission_id' => $newId, 'model_type' => $m->model_type, 'model_id' => $m->model_id]);
        }
        DB::table($pivot)->whereIn('permission_id', $oldIds)->delete();
        DB::table($users)->whereIn('permission_id', $oldIds)->delete();
        DB::table($perms)->whereIn('id', $oldIds)->delete();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Not split back: the old roles cannot be told apart any more.
    }
};
