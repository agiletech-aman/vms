<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Region;
use App\Models\Warehouse;
use App\Services\WarehouseResolverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class UserManagementController extends Controller
{
    /**
     * List users with search, filters and pagination
     */
    public function index(Request $request)
    {
        $this->authorizeSuperAdmin();

        $roleNames = Role::orderBy('name')->pluck('name');

        $search      = trim((string) $request->get('q', ''));
        $role        = $request->get('role');
        $regionId    = $request->get('region_id');
        $warehouseId = $request->get('warehouse_id');
        $status      = $request->get('status');
        $sort        = $request->get('sort', 'name');
        $perPage     = in_array((int) $request->get('per_page'), [15, 25, 50, 100], true) ? (int) $request->get('per_page') : 15;

        $query = User::with('roles', 'region', 'warehouse.region');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhereHas('warehouse', fn ($w) => $w->where('warehouse', 'like', "%{$search}%"));
            });
        }

        if ($role === 'none') {
            $query->doesntHave('roles');
        } elseif ($role && $roleNames->contains($role)) {
            $query->role($role);
        }

        if ($regionId) {
            $query->where(function ($q) use ($regionId) {
                $q->where('region_id', $regionId)
                  ->orWhereHas('warehouse', fn ($w) => $w->where('region_id', $regionId));
            });
        }

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        // Assignment status: warehouse officers need a warehouse, region officers a region
        if ($status === 'assigned') {
            $query->where(function ($q) {
                $q->where(fn ($w) => $w->role('warehouse_officer')->whereNotNull('warehouse_id'))
                  ->orWhere(fn ($r) => $r->role('region_officer')->whereNotNull('region_id'));
            });
        } elseif ($status === 'unassigned') {
            $query->where(function ($q) {
                $q->where(fn ($w) => $w->role('warehouse_officer')->whereNull('warehouse_id'))
                  ->orWhere(fn ($r) => $r->role('region_officer')->whereNull('region_id'));
            });
        }

        match ($sort) {
            'name_desc' => $query->orderByDesc('name'),
            'newest'    => $query->orderByDesc('created_at')->orderBy('name'),
            'oldest'    => $query->orderBy('created_at')->orderBy('name'),
            'warehouse' => $query->orderByRaw('(SELECT warehouse FROM warehouses WHERE warehouses.id = users.warehouse_id) IS NULL')
                                 ->orderBy(Warehouse::select('warehouse')->whereColumn('warehouses.id', 'users.warehouse_id'))
                                 ->orderBy('name'),
            default     => $query->orderBy('name'),
        };

        // Counts per role for the summary cards
        $roleCounts = [];
        foreach ($roleNames as $name) {
            $roleCounts[$name] = User::role($name)->count();
        }

        return view('admin.users.index', [
            'users'      => $query->paginate($perPage)->withQueryString(),
            'totalUsers' => User::count(),
            'noRoleCount' => User::doesntHave('roles')->count(),
            'roleCounts' => $roleCounts,
            'roleNames'  => $roleNames,
            'regions'    => Region::orderBy('name')->get(),
            'warehouses' => Warehouse::orderBy('warehouse')->get(['id', 'warehouse', 'region_id']),
            'filters'    => [
                'q' => $search, 'role' => $role, 'region_id' => $regionId, 'warehouse_id' => $warehouseId,
                'status' => $status, 'sort' => $sort, 'per_page' => $perPage,
            ],
            'linkedWarehouseIds' => $this->linkedWarehouseIds(),
        ]);
    }

    /**
     * Show create user form
     */
    public function create()
    {
        $this->authorizeSuperAdmin();

        return view('admin.users.create', $this->formData());
    }

    /**
     * Store new user
     */
    public function store(Request $request)
    {
        $this->authorizeSuperAdmin();

        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => 'required|email|max:255|unique:users,email',
            'password'      => 'required|string|min:6|confirmed',
            'roles'         => 'required|array|min:1',
            'roles.*'       => 'string|exists:roles,name',
            'permissions'   => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
            'region_id'     => 'nullable|exists:regions,id',
            'warehouse_id'  => 'nullable|exists:warehouses,id',
        ], $this->messages());

        $assignment = $this->resolveAssignment($request);

        $user = User::create([
            'name'         => $data['name'],
            'email'        => strtolower(trim($data['email'])),
            'password'     => Hash::make($data['password']),
            'region_id'    => $assignment['region_id'],
            'warehouse_id' => $assignment['warehouse_id'],
        ]);

        $user->syncRoles($data['roles']);
        $user->syncPermissions($data['permissions'] ?? []);

        return redirect()
            ->route('users.index')
            ->with('success', "User \"{$user->name}\" created successfully.");
    }

    /**
     * Edit user
     */
    public function edit(User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->hasRole('superadmin')) {
            abort(403, 'SuperAdmin cannot be modified.');
        }

        return view('admin.users.edit', array_merge($this->formData(), [
            'user' => $user->load('roles', 'permissions', 'region', 'warehouse.region'),
        ]));
    }

    /**
     * Update user details, roles, assignment & permissions
     */
    public function update(Request $request, User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->hasRole('superadmin')) {
            abort(403, 'SuperAdmin cannot be modified.');
        }

        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'      => 'nullable|string|min:6|confirmed',
            'roles'         => 'required|array|min:1',
            'roles.*'       => 'string|exists:roles,name',
            'permissions'   => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
            'region_id'     => 'nullable|exists:regions,id',
            'warehouse_id'  => 'nullable|exists:warehouses,id',
        ], $this->messages());

        $assignment = $this->resolveAssignment($request);
        $oldEmail   = $user->email;

        $update = [
            'name'         => $data['name'],
            'email'        => strtolower(trim($data['email'])),
            'region_id'    => $assignment['region_id'],
            'warehouse_id' => $assignment['warehouse_id'],
        ];

        if (!empty($data['password'])) {
            $update['password'] = Hash::make($data['password']);
        }

        $user->update($update);
        $user->syncRoles($data['roles']);
        $user->syncPermissions($data['permissions'] ?? []);

        // Drop cached region/warehouse lookups so the change is picked up
        $this->clearAssignmentCache($oldEmail);
        $this->clearAssignmentCache($user->email);

        return redirect()
            ->route('users.index')
            ->with('success', "User \"{$user->name}\" updated successfully."
                . (!empty($data['password']) ? ' Password was changed.' : ''));
    }

    /**
     * Delete user safely
     */
    public function destroy(User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->hasRole('superadmin')) {
            return back()->withErrors(['error' => 'SuperAdmin cannot be deleted.']);
        }

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot delete yourself.']);
        }

        $name = $user->name;
        $this->clearAssignmentCache($user->email);
        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', "User \"{$name}\" deleted successfully.");
    }

    /* ------------------------------------------------------------------ */

    private function authorizeSuperAdmin()
    {
        if (!auth()->user()->hasRole('superadmin')) {
            abort(403, 'Only SuperAdmin can access this section.');
        }
    }

    /**
     * Data shared by the create and edit forms
     */
    private function formData(): array
    {
        return [
            'roles'       => Role::where('name', '!=', 'superadmin')->orderBy('name')->get(),
            'permissions' => Permission::orderBy('name')->get(),
            'regions'     => Region::orderBy('name')->get(),
            'warehouses'  => Warehouse::with('region')->orderBy('warehouse')->get(),
            'linkedWarehouseIds' => $this->linkedWarehouseIds(),
        ];
    }

    /**
     * Local warehouses that are linked to an NMS warehouse (warehouse_id_maps).
     * Officers assigned to an unlinked warehouse fall back to the email lookup.
     */
    private function linkedWarehouseIds(): array
    {
        try {
            return app(WarehouseResolverService::class)->linkedLocalWarehouseIds();
        } catch (\Throwable $e) {
            return []; // never break the page over this
        }
    }

    /**
     * Validate the region/warehouse assignment for the chosen roles and
     * return the values to save. Throws a validation error (shown next to
     * the field) when something is wrong.
     */
    private function resolveAssignment(Request $request): array
    {
        $roles       = (array) $request->roles;
        $regionId    = $request->region_id ?: null;
        $warehouseId = $request->warehouse_id ?: null;

        if (in_array('superadmin', $roles, true)) {
            throw ValidationException::withMessages(['roles' => 'You cannot assign the SuperAdmin role.']);
        }

        $isRO = in_array('region_officer', $roles, true);
        $isWO = in_array('warehouse_officer', $roles, true);

        if ($isRO && $isWO) {
            throw ValidationException::withMessages([
                'roles' => 'A user cannot be both Region Officer and Warehouse Officer.',
            ]);
        }

        if ($isRO) {
            if (!$regionId) {
                throw ValidationException::withMessages(['region_id' => 'Region Officer must be assigned to a region.']);
            }
            return ['region_id' => $regionId, 'warehouse_id' => null];
        }

        if ($isWO) {
            if (!$warehouseId) {
                throw ValidationException::withMessages(['warehouse_id' => 'Warehouse Officer must be assigned to a warehouse.']);
            }
            $warehouse = Warehouse::find($warehouseId);
            if ($regionId && $warehouse && (string) $warehouse->region_id !== (string) $regionId) {
                throw ValidationException::withMessages(['warehouse_id' => 'Selected warehouse does not belong to the selected region.']);
            }
            // Region always follows the warehouse
            return ['region_id' => $warehouse?->region_id, 'warehouse_id' => $warehouseId];
        }

        // Other roles (admin etc.) have no assignment
        return ['region_id' => null, 'warehouse_id' => null];
    }

    /**
     * Forget the cached lookups used by the resolvers/middleware
     */
    private function clearAssignmentCache(?string $email): void
    {
        if (!$email) return;

        $clean = strtolower(trim($email));
        Cache::forget('ro_ids_' . md5($clean));
        Cache::forget('wo_ids_' . str_replace(' ', '', $clean));
        Cache::forget('wh_map_email_' . md5($clean));
    }

    private function messages(): array
    {
        return [
            'roles.required'     => 'Select at least one role.',
            'password.confirmed' => 'The two passwords do not match.',
            'email.unique'       => 'A user with this email already exists.',
        ];
    }
}
