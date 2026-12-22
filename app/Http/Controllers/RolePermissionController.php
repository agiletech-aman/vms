<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Superadmin: tick which permissions each role has, grouped by module (config/permissions.php). */
class RolePermissionController extends Controller
{
    public function index()
    {
        $this->syncCatalogue();

        $roles = Role::where('name', '!=', 'superadmin')->with('permissions:id,name')->orderBy('name')->get();
        $granted = $roles->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->all()]);

        return view('admin.roles-permissions', [
            'modules' => config('permissions'),
            'roles'   => $roles,
            'granted' => $granted,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'perms'     => 'nullable|array',
            'perms.*'   => 'array',
            'perms.*.*' => 'string|exists:permissions,name',
        ]);

        foreach (Role::where('name', '!=', 'superadmin')->get() as $role) {
            $role->syncPermissions($data['perms'][$role->name] ?? []);
        }
        Role::where('name', 'superadmin')->first()?->syncPermissions(Permission::all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles-permissions.index')->with('success', 'Role permissions updated.');
    }

    /** Makes sure every permission in the catalogue exists (new ones added to config later). */
    private function syncCatalogue(): void
    {
        foreach (config('permissions') as $module) {
            foreach (array_keys($module['permissions']) as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
