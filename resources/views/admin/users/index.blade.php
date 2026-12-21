@extends('layout.master')

@section('title', 'User Management')

@php
    $roleMeta = [
        'superadmin'        => ['label' => 'SuperAdmin',        'class' => 'bg-danger',            'icon' => 'ri-shield-star-line'],
        'admin'             => ['label' => 'Admin',             'class' => 'bg-warning text-dark', 'icon' => 'ri-user-settings-line'],
        'region_officer'    => ['label' => 'Region Officer',    'class' => 'um-bg-purple',         'icon' => 'ri-map-pin-2-line'],
        'warehouse_officer' => ['label' => 'Warehouse Officer', 'class' => 'bg-info',              'icon' => 'ri-store-2-line'],
    ];
    $roleInfo = fn ($name) => $roleMeta[$name] ?? [
        'label' => ucwords(str_replace('_', ' ', $name)), 'class' => 'bg-secondary', 'icon' => 'ri-user-line',
    ];
@endphp

@section('content')
<style>
    .um-bg-purple { background-color: #6f42c1 !important; color: #fff; }
    .um-stat { cursor: pointer; transition: transform .15s ease, box-shadow .15s ease; border: 1px solid rgba(0,0,0,.06); border-radius: 12px; }
    .um-stat:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.08); }
    .um-stat.active { border-color: var(--bs-primary); box-shadow: 0 0 0 2px rgba(85,110,230,.15); }
    .um-stat .card-body { padding: 14px 16px; }
    .um-stat .um-icon { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 19px; color: #fff; flex-shrink: 0; }
    .um-stat h5 { font-size: 20px; font-weight: 700; }
    .um-avatar { width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 13px; color: #fff; flex-shrink: 0; }

    .um-filterbar { border-radius: 12px; border: 1px solid rgba(0,0,0,.06); }
    .um-filterbar .form-label { font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; color: #74788d; font-weight: 600; margin-bottom: 4px; }
    .um-filterbar .form-select, .um-filterbar .form-control { text-transform: none; font-size: 14px; }
    .um-search .input-group-text { background: #fff; border-right: 0; color: #74788d; }
    .um-search .form-control { border-left: 0; }
    .um-chip { display: inline-flex; align-items: center; gap: 6px; background: rgba(85,110,230,.1); color: #556ee6; border-radius: 50px; padding: 3px 6px 3px 12px; font-size: 12.5px; font-weight: 600; text-decoration: none; }
    .um-chip:hover { background: rgba(85,110,230,.18); color: #556ee6; }
    .um-chip i { font-size: 14px; width: 18px; height: 18px; border-radius: 50%; display: grid; place-items: center; background: rgba(85,110,230,.15); }

    .um-table-wrap { max-height: 70vh; overflow: auto; }
    .um-table { margin: 0; }
    .um-table thead th { position: sticky; top: 0; z-index: 2; background: #f8f9fa; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #74788d; font-weight: 600; white-space: nowrap; border-bottom: 1px solid #e9ecef; }
    .um-table td, .um-table th { vertical-align: middle; padding: 10px 14px; }
    .um-table tbody tr { border-bottom: 1px solid #f1f3f5; }
    .um-table tbody tr:hover { background: rgba(85,110,230,.035); }
    .um-table .um-email { font-size: 12.5px; color: #74788d; }
    .um-wh { font-weight: 600; font-size: 13.5px; }
    .um-region { font-size: 11.5px; color: #74788d; text-transform: uppercase; letter-spacing: .03em; }
    .um-act { width: 32px; height: 32px; padding: 0; display: inline-grid; place-items: center; border-radius: 8px; }
    .um-sortlink { color: inherit; text-decoration: none; }
    .um-sortlink:hover { color: #556ee6; }
</style>

<div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-0">User Management</h4>
        <small class="text-muted">Create users, assign roles, regions and warehouses</small>
    </div>
    <a href="{{ route('users.create') }}" class="btn btn-primary">
        <i class="ri-user-add-line me-1"></i> Create User
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">
        <i class="ri-checkbox-circle-line me-1"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show">
        @foreach ($errors->all() as $error)<div><i class="ri-error-warning-line me-1"></i>{{ $error }}</div>@endforeach
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@php
    // Current filters minus one key, for links that change or drop a single filter
    $keep = function (array $without = [], array $with = []) use ($filters) {
        $p = array_merge(array_diff_key($filters, array_flip($without)), $with);
        if (($p['sort'] ?? 'name') === 'name') unset($p['sort']);          // defaults stay out of the URL
        if ((int) ($p['per_page'] ?? 15) === 15) unset($p['per_page']);
        return route('users.index', array_filter($p, fn ($v) => $v !== null && $v !== ''));
    };

    $statCards = [['', 'All Users', $totalUsers, 'bg-primary', 'ri-team-line']];
    foreach ($roleCounts as $name => $count) {
        $ri = $roleInfo($name);
        $statCards[] = [$name, $ri['label'], $count, $ri['class'], $ri['icon']];
    }
    $statCards[] = ['none', 'No Role', $noRoleCount, 'bg-secondary', 'ri-user-unfollow-line'];

    $regionName    = $regions->firstWhere('id', (int) $filters['region_id'])->name ?? null;
    $warehouseName = $warehouses->firstWhere('id', (int) $filters['warehouse_id'])->warehouse ?? null;
    $statusLabels  = ['assigned' => 'Assigned', 'unassigned' => 'No warehouse / region'];
    $sortLabels    = ['name' => 'Name A–Z', 'name_desc' => 'Name Z–A', 'newest' => 'Newest first', 'oldest' => 'Oldest first', 'warehouse' => 'Warehouse'];

    $chips = array_filter([
        'q'            => $filters['q'] !== '' ? 'Search: "' . $filters['q'] . '"' : null,
        'role'         => $filters['role'] ? 'Role: ' . ($filters['role'] === 'none' ? 'No role' : $roleInfo($filters['role'])['label']) : null,
        'region_id'    => $regionName ? 'Region: ' . $regionName : null,
        'warehouse_id' => $warehouseName ? 'Warehouse: ' . $warehouseName : null,
        'status'       => $statusLabels[$filters['status']] ?? null,
    ]);
@endphp

{{-- ── Summary cards (click to filter by role) ── --}}
<div class="row g-3 mb-3">
    @foreach($statCards as [$key, $label, $count, $class, $icon])
        <div class="col-6 col-md-4 col-xl">
            <a href="{{ $keep(['role'], $key !== '' ? ['role' => $key] : []) }}" class="text-reset text-decoration-none">
                <div class="card um-stat mb-0 {{ (string) $filters['role'] === $key ? 'active' : '' }}">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="um-icon {{ $class }}"><i class="{{ $icon }}"></i></div>
                        <div>
                            <div class="text-muted small">{{ $label }}</div>
                            <h5 class="mb-0">{{ $count }}</h5>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

{{-- ── Filters (apply automatically) ── --}}
<div class="card um-filterbar mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('users.index') }}" id="umFilters" class="row g-2 align-items-end">
            <div class="col-lg-4 col-md-12">
                <label class="form-label">Search</label>
                <div class="input-group um-search">
                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Name, email or warehouse" autocomplete="off">
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <label class="form-label">Role</label>
                <select name="role" class="form-select">
                    <option value="">All roles</option>
                    @foreach($roleNames as $name)
                        <option value="{{ $name }}" @selected($filters['role'] === $name)>{{ $roleInfo($name)['label'] }}</option>
                    @endforeach
                    <option value="none" @selected($filters['role'] === 'none')>No role</option>
                </select>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <label class="form-label">Region</label>
                <select name="region_id" class="form-select" id="umRegion">
                    <option value="">All regions</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->id }}" @selected((string) $filters['region_id'] === (string) $region->id)>{{ $region->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <label class="form-label">Warehouse</label>
                <select name="warehouse_id" class="form-select" id="umWarehouse">
                    <option value="">All warehouses</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" data-region="{{ $wh->region_id }}" @selected((string) $filters['warehouse_id'] === (string) $wh->id)>{{ $wh->warehouse }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">Any status</option>
                    @foreach($statusLabels as $v => $l)
                        <option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
            <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
            <noscript><div class="col-12"><button class="btn btn-primary">Apply</button></div></noscript>
        </form>

        @if($chips)
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                <small class="text-muted me-1">Active filters:</small>
                @foreach($chips as $key => $label)
                    <a href="{{ $keep($key === 'region_id' ? ['region_id', 'warehouse_id'] : [$key]) }}" class="um-chip" title="Remove">{{ $label }} <i class="ri-close-line"></i></a>
                @endforeach
                <a href="{{ route('users.index') }}" class="small text-danger ms-1">Clear all</a>
            </div>
        @endif
    </div>
</div>

{{-- ── Results bar: count, sort, per page ── --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="text-muted small">
        <strong class="text-body">{{ $users->total() }}</strong> {{ Str::plural('user', $users->total()) }} found
    </div>
    <div class="d-flex align-items-center gap-2">
        <label class="small text-muted mb-0" for="umSort">Sort</label>
        <select id="umSort" class="form-select form-select-sm" style="width:auto">
            @foreach($sortLabels as $v => $l)
                <option value="{{ $v }}" @selected($filters['sort'] === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <label class="small text-muted mb-0 ms-2" for="umPer">Show</label>
        <select id="umPer" class="form-select form-select-sm" style="width:auto">
            @foreach([15, 25, 50, 100] as $n)
                <option value="{{ $n }}" @selected((int) $filters['per_page'] === $n)>{{ $n }}</option>
            @endforeach
        </select>
    </div>
</div>

{{-- ── Users table ── --}}
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive um-table-wrap">
            <table class="table um-table mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Roles</th>
                        <th>Assignment</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        @php
                            $isSuper = $user->hasRole('superadmin');
                            $isMe    = auth()->id() === $user->id;
                            $palette = ['#0d6efd', '#6f42c1', '#d63384', '#fd7e14', '#198754', '#20c997', '#0dcaf0', '#6610f2'];
                            $color   = $palette[$user->id % count($palette)];
                            $initials = collect(explode(' ', trim($user->name)))->filter()->take(2)
                                ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                        @endphp
                        <tr>
                            {{-- User --}}
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="um-avatar" style="background: {{ $color }}">{{ $initials ?: '?' }}</span>
                                    <div>
                                        <div class="fw-semibold">
                                            {{ $user->name }}
                                            @if($isMe)<span class="badge bg-light text-dark border ms-1">You</span>@endif
                                        </div>
                                        <div class="um-email">{{ $user->email }}</div>
                                    </div>
                                </div>
                            </td>

                            {{-- Roles --}}
                            <td>
                                @forelse($user->roles as $role)
                                    @php $ri = $roleInfo($role->name); @endphp
                                    <span class="badge {{ $ri['class'] }} mb-1"><i class="{{ $ri['icon'] }} me-1"></i>{{ $ri['label'] }}</span>
                                @empty
                                    <span class="badge bg-light text-muted border">No role</span>
                                @endforelse
                            </td>

                            {{-- Assignment: saved value first, then the email-based lookup --}}
                            <td>
                                @if($user->hasRole('warehouse_officer'))
                                    @php
                                        $whName = $user->warehouse->warehouse ?? null;
                                        $rgName = $user->warehouse->region->name ?? null;
                                        $auto   = false;
                                        $unlinked = $whName && !empty($linkedWarehouseIds)
                                            && !in_array((int) $user->warehouse_id, $linkedWarehouseIds, true);
                                        if (!$whName) {
                                            $c = \Illuminate\Support\Facades\Cache::get('wo_ids_' . str_replace(' ', '', strtolower(trim($user->email))));
                                            $whName = $c['warehouse_name'] ?? null;
                                            $rgName = $c['region_name'] ?? null;
                                            $auto   = (bool) $whName;
                                        }
                                    @endphp
                                    @if($whName)
                                        <div class="um-wh"><i class="ri-store-2-line text-info me-1"></i>{{ $whName }}</div>
                                        @if($rgName)<div class="um-region"><i class="ri-map-pin-line me-1"></i>{{ $rgName }}</div>@endif
                                        @if($auto)<span class="badge bg-light text-muted border ms-1" title="Found from the user's email at login, not set here">auto</span>@endif
                                        @if($unlinked)
                                            <div><span class="badge bg-warning text-dark mt-1" title="This warehouse has no row in warehouse_id_maps, so the officer is placed by their email instead">
                                                <i class="ri-link-unlink me-1"></i>Not linked to NMS</span></div>
                                        @endif
                                    @else
                                        <span class="badge bg-warning text-dark"><i class="ri-alert-line me-1"></i>No warehouse</span>
                                    @endif
                                @elseif($user->hasRole('region_officer'))
                                    @php
                                        $rgName = $user->region->name ?? null;
                                        $auto   = false;
                                        if (!$rgName) {
                                            $c = \Illuminate\Support\Facades\Cache::get('ro_ids_' . md5(strtolower(trim($user->email))));
                                            $rgName = $c['region_name'] ?? null;
                                            $auto   = (bool) $rgName;
                                        }
                                    @endphp
                                    @if($rgName)
                                        <div><i class="ri-map-pin-2-line me-1" style="color:#6f42c1"></i><strong>{{ $rgName }}</strong></div>
                                        @if($auto)<span class="badge bg-light text-muted border" title="Found from the user's email at login, not set here">auto</span>@endif
                                    @else
                                        <span class="badge bg-warning text-dark"><i class="ri-alert-line me-1"></i>No region</span>
                                    @endif
                                @else
                                    <span class="text-muted small">All warehouses</span>
                                @endif
                            </td>

                            {{-- Created --}}
                            <td>
                                <small class="text-muted">{{ optional($user->created_at)->format('d M Y') ?? '—' }}</small>
                            </td>

                            {{-- Actions --}}
                            <td class="text-end text-nowrap">
                                @if($isSuper)
                                    <span class="badge bg-secondary"><i class="ri-lock-line me-1"></i>Protected</span>
                                @else
                                    <a href="{{ route('users.edit', $user->id) }}" class="btn btn-sm btn-outline-primary um-act" title="Edit" data-bs-toggle="tooltip">
                                        <i class="ri-pencil-line"></i>
                                    </a>
                                    @unless($isMe)
                                        <button type="button" class="btn btn-sm btn-outline-danger ms-1 um-act js-delete"
                                                data-action="{{ route('users.destroy', $user->id) }}"
                                                data-name="{{ $user->name }}" data-email="{{ $user->email }}" title="Delete">
                                            <i class="ri-delete-bin-line"></i>
                                        </button>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">
                                <i class="ri-user-search-line d-block mb-2" style="font-size:32px"></i>
                                No users match these filters.
                                <div class="mt-2"><a href="{{ route('users.index') }}" class="btn btn-sm btn-light">Clear filters</a></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($users->hasPages() || $users->total())
        <div class="card-footer bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">
                Showing {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} of {{ $users->total() }} users
            </small>
            {{ $users->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>

{{-- ── Delete confirmation modal ── --}}
<div class="modal fade" id="deleteUserModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="deleteUserForm" class="modal-content">
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title"><i class="ri-delete-bin-line text-danger me-1"></i> Delete user</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">Are you sure you want to delete <strong id="deleteUserName"></strong>?</p>
                <small class="text-muted" id="deleteUserEmail"></small>
                <div class="alert alert-warning mt-3 mb-0 py-2 small">
                    <i class="ri-alert-line me-1"></i> This cannot be undone. The user will no longer be able to log in.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete user</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // ── Filters apply on change; search waits until typing stops ──
    var form = document.getElementById('umFilters');
    var submit = function () {
        syncWarehouses(); // a warehouse from another region is dropped
        // keep the URL clean: drop empty fields and defaults
        form.querySelectorAll('input[name], select[name]').forEach(function (el) {
            var empty = el.value === '' || (el.name === 'sort' && el.value === 'name') || (el.name === 'per_page' && el.value === '15');
            el.disabled = empty;
        });
        form.submit();
    };
    form.querySelectorAll('select').forEach(function (s) { s.addEventListener('change', submit); });
    var q = form.querySelector('input[name="q"]'), t;
    q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(submit, 500); });
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(t); submit(); } });
    q.addEventListener('search', function () { if (q.value === '') submit(); }); // the field's ✕ button

    // ── Warehouse list follows the chosen region ──
    var region = document.getElementById('umRegion'), wh = document.getElementById('umWarehouse');
    var syncWarehouses = function () {
        Array.prototype.forEach.call(wh.options, function (o) {
            if (!o.value) return;
            var show = !region.value || o.dataset.region === region.value;
            o.hidden = !show; o.disabled = !show;
        });
        if (wh.selectedOptions[0] && wh.selectedOptions[0].disabled) wh.value = '';
    };
    syncWarehouses();

    // ── Sort and page size live outside the form; copy them in and submit ──
    [['umSort', 'sort'], ['umPer', 'per_page']].forEach(function (pair) {
        document.getElementById(pair[0]).addEventListener('change', function (e) {
            form.querySelector('input[name="' + pair[1] + '"]').value = e.target.value;
            submit();
        });
    });

    if (window.bootstrap && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) { new bootstrap.Tooltip(el); });
    }

    var modalEl = document.getElementById('deleteUserModal');
    var modal   = new bootstrap.Modal(modalEl);
    document.querySelectorAll('.js-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('deleteUserForm').action = btn.dataset.action;
            document.getElementById('deleteUserName').textContent = btn.dataset.name;
            document.getElementById('deleteUserEmail').textContent = btn.dataset.email;
            modal.show();
        });
    });
});
</script>
@endsection
