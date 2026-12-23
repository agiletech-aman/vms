<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alert remark permissions reworked (config/permissions.php):
 *   close_camera_alerts   -> auto_close_camera_alerts
 *   close_sensor_alerts   -> auto_close_sensor_alerts
 *   ro_bulk_remark_alerts -> bulk_remark_camera_alerts
 *   ro_remark_alerts      -> merged into remark_camera_alerts + act_sensor_alerts
 * Roles / users keep what they had under the new names.
 */
return new class extends Migration
{
    private const RENAME = [
        'close_camera_alerts'   => 'auto_close_camera_alerts',
        'close_sensor_alerts'   => 'auto_close_sensor_alerts',
        'ro_bulk_remark_alerts' => 'bulk_remark_camera_alerts',
    ];

    public function up(): void
    {
        $tables = config('permission.table_names');
        $perms  = $tables['permissions'] ?? 'permissions';
        $rolePerm = $tables['role_has_permissions'] ?? 'role_has_permissions';
        $modelPerm = $tables['model_has_permissions'] ?? 'model_has_permissions';
        $id = fn ($name) => DB::table($perms)->where('name', $name)->where('guard_name', 'web')->value('id');
        $ensure = fn ($name) => $id($name) ?? DB::table($perms)->insertGetId([
            'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::RENAME as $old => $new) {
            $oldId = $id($old);
            if (!$oldId) {
                continue;
            }
            if ($id($new)) {
                $this->moveGrants($oldId, $id($new), $rolePerm, $modelPerm);
                DB::table($perms)->where('id', $oldId)->delete();
            } else {
                DB::table($perms)->where('id', $oldId)->update(['name' => $new]);
            }
        }

        if ($roId = $id('ro_remark_alerts')) {
            foreach (['remark_camera_alerts', 'act_sensor_alerts'] as $target) {
                $this->copyGrants($roId, $ensure($target), $rolePerm, $modelPerm);
            }
            DB::table($rolePerm)->where('permission_id', $roId)->delete();
            DB::table($modelPerm)->where('permission_id', $roId)->delete();
            DB::table($perms)->where('id', $roId)->delete();
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function copyGrants(int $from, int $to, string $rolePerm, string $modelPerm): void
    {
        foreach (DB::table($rolePerm)->where('permission_id', $from)->pluck('role_id') as $roleId) {
            DB::table($rolePerm)->insertOrIgnore(['permission_id' => $to, 'role_id' => $roleId]);
        }
        foreach (DB::table($modelPerm)->where('permission_id', $from)->get() as $row) {
            DB::table($modelPerm)->insertOrIgnore(['permission_id' => $to, 'model_type' => $row->model_type, 'model_id' => $row->model_id]);
        }
    }

    private function moveGrants(int $from, int $to, string $rolePerm, string $modelPerm): void
    {
        $this->copyGrants($from, $to, $rolePerm, $modelPerm);
        DB::table($rolePerm)->where('permission_id', $from)->delete();
        DB::table($modelPerm)->where('permission_id', $from)->delete();
    }

    public function down(): void
    {
        // Not reversed: re-run RolePermissionSeeder or set roles on the Roles & Permissions page.
    }
};
