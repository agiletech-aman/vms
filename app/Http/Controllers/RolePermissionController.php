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

        $roles = Role::where('name', '!=', 'superadmin')->with('permissions:id,name')->withCount('users')->orderBy('name')->get();
        $granted = $roles->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->all()]);

        return view('admin.roles-permissions', [
            'modules' => config('permissions'),
            'roles'   => $roles,
            'granted' => $granted,
            'systemRoles' => self::SYSTEM_ROLES,
            'activeRole'  => request('role'),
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

        return redirect()->route('roles-permissions.index', array_filter(['role' => $request->input('active_role')]))
            ->with('success', 'Role permissions updated.');
    }

    /** Roles the app's own logic depends on: they cannot be deleted from this page. */
    public const SYSTEM_ROLES = ['superadmin', 'admin', 'region_officer', 'warehouse_officer', 'user'];

    /** Adds a role (name stored as snake_case), optionally copying another role's permissions. */
    public function storeRole(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:50|regex:/^[A-Za-z][A-Za-z0-9 _-]*$/',
            'copy_from' => 'nullable|string|exists:roles,name',
            'scope'     => 'nullable|in:warehouse,region',
        ], ['name.regex' => 'Use letters, numbers, spaces, - or _ (start with a letter).']);

        // "Warehouse Manager" / "WarehouseManager" -> warehouse_manager, "RO Business" -> ro_business
        $name = \Illuminate\Support\Str::slug(preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', trim($data['name'])), '_');
        if (Role::where('name', $name)->where('guard_name', 'web')->exists()) {
            return back()->withErrors(['name' => "Role \"$name\" already exists."])->withInput();
        }

        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->forceFill(['scope' => $data['scope'] ?? null])->save();
        if (!empty($data['copy_from']) && $data['copy_from'] !== 'superadmin') {
            $role->syncPermissions(Role::findByName($data['copy_from'], 'web')->permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles-permissions.index', ['role' => $name])
            ->with('success', 'Role "' . \Illuminate\Support\Str::headline($name) . '" added. Switch on its permissions and Save.');
    }

    /** Deletes a custom role that no user has. */
    public function destroyRole(Role $role)
    {
        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return back()->withErrors(['role' => 'Built-in roles cannot be deleted.']);
        }
        if ($count = $role->users()->count()) {
            return back()->withErrors(['role' => "Cannot delete: $count user(s) still have this role."]);
        }

        $label = \Illuminate\Support\Str::headline($role->name);
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles-permissions.index')->with('success', "Role \"$label\" deleted.");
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
