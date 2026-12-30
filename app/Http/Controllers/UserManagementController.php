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
    /** Choices of the "Show N entries" dropdown ("all" is offered as well) */
    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];
    private const DEFAULT_PER_PAGE = 15;

    /**
     * List users with search, filters and pagination
     */
    public function index(Request $request)
    {
        $this->authorizeSuperAdmin();

        $roleNames = Role::orderBy('name')->pluck('name');

        $search   = trim((string) $request->get('q', ''));
        $role     = $request->get('role');
        $regionId = $request->get('region_id');

        $warehouses = Warehouse::orderBy('warehouse')->get(['id', 'warehouse', 'region_id']);
        $warehouse  = $warehouses->firstWhere('id', (int) $request->get('warehouse_id'));
        if ($warehouse && $regionId && (string) $warehouse->region_id !== (string) $regionId) {
            $warehouse = null; // warehouse of another region: the region filter wins
        }

        // Remember the choice, so a refresh or coming back to the page keeps it
        $perPage = $request->get('per_page') ?? session('users_per_page');
        if ($perPage !== 'all') {
            $perPage = in_array((int) $perPage, self::PER_PAGE_OPTIONS, true) ? (int) $perPage : self::DEFAULT_PER_PAGE;
        }
        session(['users_per_page' => $perPage]);

        $query = $this->filteredUsers($search, $role, $roleNames, $warehouse, $regionId);

        // Counts per role for the summary cards
        $roleCounts = [];
        foreach ($roleNames as $name) {
            $roleCounts[$name] = User::role($name)->count();
        }

        return view('admin.users.index', [
            'users'      => $query->paginate($perPage === 'all' ? max(1, $query->count()) : $perPage)->withQueryString(),
            'totalUsers' => User::count(),
            'roleCounts' => $roleCounts,
            'roleNames'  => $roleNames,
            'regions'    => Region::orderBy('name')->get(),
            'filters'    => ['q' => $search, 'role' => $role, 'region_id' => $regionId, 'warehouse_id' => $warehouse?->id],
            // The same warehouse can be stored twice: offer it once, but keep the selected row
            'warehouses' => $warehouses->sortBy(fn ($w) => $w->id === $warehouse?->id ? 0 : 1)
                ->unique(fn ($w) => $this->warehouseKey($w->warehouse) . '|' . $w->region_id)
                ->sortBy('warehouse', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'perPage'    => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'linkedWarehouseIds' => $this->linkedWarehouseIds(),
        ]);
    }

    /** Users list with the page filters (search, role, region, warehouse). */
    private function filteredUsers(string $search, ?string $role, $roleNames, $warehouse, $regionId)
    {
        $query = User::with('roles', 'region', 'warehouse.region')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        if ($role && $roleNames->contains($role)) {
            $query->role($role);
        }

        if ($warehouse) {
            $query->whereIn('id', $this->userIdsShownInWarehouse($warehouse->warehouse, $regionId));
        } elseif ($regionId) {
            $query->where(function ($q) use ($regionId) {
                $q->where('region_id', $regionId)
                  ->orWhereHas('warehouse', fn ($w) => $w->where('region_id', $regionId));
            });
        }

        return $query;
    }

    /**
     * Excel of the users shown with the current filters: one sheet per role.
     * A user with two roles is on both sheets. No passwords.
     */
    public function export(Request $request)
    {
        $this->authorizeSuperAdmin();

        $roleNames = Role::orderBy('name')->pluck('name');
        $regionId  = $request->get('region_id');
        $warehouse = Warehouse::find((int) $request->get('warehouse_id'));
        if ($warehouse && $regionId && (string) $warehouse->region_id !== (string) $regionId) {
            $warehouse = null;
        }
        $users = $this->filteredUsers(trim((string) $request->get('q', '')), $request->get('role'), $roleNames, $warehouse, $regionId)->get();

        $labels = \App\Http\Controllers\ScheduleController::ROLE_NAMES ?? [];
        $label  = fn ($r) => $labels[$r] ?? ucwords(str_replace('_', ' ', $r));

        $groups = [];
        foreach ($users as $u) {
            $names = $u->roles->pluck('name')->all() ?: ['no_role'];
            foreach ($names as $r) {
                $groups[$r][] = $u;
            }
        }
        ksort($groups);

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->removeSheetByIndex(0);
        $used = [];
        foreach ($groups as $r => $list) {
            $title = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $r === 'no_role' ? 'No role' : $label($r)), 0, 31);
            while (isset($used[strtolower($title)])) {
                $title = mb_substr($title, 0, 28) . ' ' . count($used);
            }
            $used[strtolower($title)] = true;

            $sheet = $book->createSheet()->setTitle($title);
            $rows = [['#', 'Name', 'Email', 'Mobile', 'Role', 'Warehouse', 'Region', 'Created']];
            foreach ($list as $i => $u) {
                $wh = $u->warehouse->warehouse ?? null;
                $rg = $u->warehouse->region->name ?? $u->region->name ?? null;
                $rows[] = [
                    $i + 1, $u->name, $u->email, (string) ($u->mobile ?? ''),
                    $u->roles->pluck('name')->map($label)->implode(', ') ?: 'No role',
                    $wh ?? ($u->hasRole('warehouse_officer') ? '' : ($rg ? '' : 'All warehouses')),
                    $rg ?? '',
                    $u->created_at?->timezone('Asia/Kolkata')->format('d M Y'),
                ];
            }
            $sheet->fromArray($rows, null, 'A1', true);
            $sheet->getStyle('D2:D' . count($rows))->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
            foreach (range('A', 'H') as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }
        }
        if ($book->getSheetCount() === 0) {
            $book->createSheet()->setTitle('Users')->fromArray([['No users for these filters']]);
        }
        $book->setActiveSheetIndex(0);

        $file = 'users-' . now('Asia/Kolkata')->format('Y-m-d') . '.xlsx';
        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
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
            'mobile'        => ['nullable', 'regex:/^[6-9]\d{9}$/'],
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
            'mobile'       => $data['mobile'] ?? null,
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
            'mobile'        => ['nullable', 'regex:/^[6-9]\d{9}$/'],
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
            'mobile'       => $data['mobile'] ?? null,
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
        // Access is checked by the route's permission middleware (Roles & Permissions module).
    }

    /**
     * Warehouse officers whose Assignment column shows the given warehouse:
     * the saved warehouse first, then the email lookup ("auto" badge). Matched
     * by name, because the same warehouse can exist under more than one id.
     */
    private function userIdsShownInWarehouse(?string $warehouseName, $regionId): array
    {
        $wanted = $this->warehouseKey($warehouseName);

        return User::role('warehouse_officer')->with('warehouse')->get(['id', 'email', 'warehouse_id'])
            ->filter(function ($user) use ($wanted, $regionId) {
                if ($user->warehouse?->warehouse) {
                    return $this->warehouseKey($user->warehouse->warehouse) === $wanted
                        && (!$regionId || (string) $user->warehouse->region_id === (string) $regionId);
                }
                $cached = Cache::get('wo_ids_' . str_replace(' ', '', strtolower(trim($user->email))));
                return !empty($cached['warehouse_name'])
                    && $this->warehouseKey($cached['warehouse_name']) === $wanted;
            })
            ->pluck('id')->all();
    }

    /** Warehouse name without case and spacing differences */
    private function warehouseKey(?string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', '', (string) $name));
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

        // Each role says where it works (roles.scope): warehouse, region, or everything.
        $scopes = Role::whereIn('name', $roles)->pluck('scope')->filter()->unique();
        $isRO = $scopes->contains('region');
        $isWO = $scopes->contains('warehouse');

        if ($isRO && $isWO) {
            throw ValidationException::withMessages([
                'roles' => 'A user cannot have both a region-level and a warehouse-level role.',
            ]);
        }

        if ($isRO) {
            if (!$regionId) {
                throw ValidationException::withMessages(['region_id' => 'This role must be assigned to a region.']);
            }
            return ['region_id' => $regionId, 'warehouse_id' => null];
        }

        if ($isWO) {
            if (!$warehouseId) {
                throw ValidationException::withMessages(['warehouse_id' => 'This role must be assigned to a warehouse.']);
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
            'mobile.regex'       => 'Enter a valid 10-digit mobile number (starts with 6, 7, 8 or 9).',
        ];
    }
}
