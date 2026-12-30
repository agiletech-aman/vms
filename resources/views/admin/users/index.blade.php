@extends('layout.master')

@section('title', 'User Management')

@php
    $roleMeta = [
        'superadmin'        => ['label' => 'SuperAdmin',        'class' => 'bg-danger',            'icon' => 'ri-shield-star-line'],
        'admin'             => ['label' => 'Admin',             'class' => 'bg-warning text-dark', 'icon' => 'ri-user-settings-line'],
        'region_officer'    => ['label' => 'Regional Manager',  'class' => 'um-bg-purple',         'icon' => 'ri-map-pin-2-line'],
        'warehouse_officer' => ['label' => 'Warehouse Manager', 'class' => 'bg-info',              'icon' => 'ri-store-2-line'],
    ];
    $roleInfo = fn ($name) => $roleMeta[$name] ?? [
        'label' => ucwords(str_replace('_', ' ', $name)), 'class' => 'bg-secondary', 'icon' => 'ri-user-line',
    ];
@endphp

@push('scripts')
    <script src="{{ asset('backends/assets/libs/select2/js/select2.min.js') }}"></script>
@endpush

@section('content')
<link href="{{ asset('backends/assets/libs/select2/css/select2.min.css') }}" rel="stylesheet">
<style>
    /* Searchable dropdowns: same look as .form-select */
    .um-filters .select2-container .select2-selection--single { height: calc(1.5em + .94rem + 2px); border: 1px solid var(--bs-border-color, #ced4da); border-radius: .25rem; display: flex; align-items: center; }
    .um-filters .select2-container .select2-selection--single .select2-selection__rendered { flex: 1; min-width: 0; padding-left: .75rem; padding-right: 28px; line-height: 1.5; color: inherit; }
    .um-filters .select2-container .select2-selection--single .select2-selection__arrow { height: 100%; top: 0; right: 6px; }
    .um-bg-purple { background-color: #6f42c1 !important; color: #fff; }
    .um-stat { cursor: pointer; transition: transform .15s ease, box-shadow .15s ease; border: 1px solid transparent; }
    .um-stat:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.08); }
    .um-stat.active { border-color: var(--bs-primary); }
    .um-sum-total { border-right: 1px solid var(--bs-border-color, #e5e7eb); }
    .um-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid var(--bs-border-color, #e5e7eb); border-radius: 999px; font-size: 13px; color: inherit; text-decoration: none; background: #fff; transition: .15s; }
    .um-chip b { background: #f1f5f9; border-radius: 999px; padding: 0 8px; font-weight: 600; }
    .um-chip:hover { border-color: var(--bs-primary); color: var(--bs-primary); }
    .um-chip.active { background: var(--bs-primary); border-color: var(--bs-primary); color: #fff; }
    .um-chip.active b { background: rgba(255,255,255,.25); }
    .um-icon, .um-stat .um-icon { width: 42px; height: 42px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff; }
    .um-avatar { width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; color: #fff; flex-shrink: 0; }
    .um-table td, .um-table th { vertical-align: middle; }
    .um-table tbody tr:hover { background: rgba(0,0,0,.02); }
    .um-filters .form-select { text-transform: none; }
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

{{-- ── Summary: one card, role chips filter the list ── --}}
@php $keep = array_filter(['q' => $filters['q'], 'region_id' => $filters['region_id'], 'warehouse_id' => $filters['warehouse_id'], 'per_page' => $perPage]); @endphp
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
        <div class="d-flex align-items-center gap-3 pe-3 um-sum-total">
            <div class="um-icon bg-primary"><i class="ri-team-line"></i></div>
            <div><div class="text-muted small">Total users</div><h4 class="mb-0">{{ $totalUsers }}</h4></div>
        </div>
        <div class="d-flex flex-wrap gap-2 flex-grow-1">
            <a href="{{ route('users.index', $keep) }}" class="um-chip {{ !$filters['role'] ? 'active' : '' }}">All <b>{{ $totalUsers }}</b></a>
            @foreach($roleCounts as $name => $count)
                @php $ri = $roleInfo($name); @endphp
                <a href="{{ route('users.index', $keep + ['role' => $name]) }}" class="um-chip {{ $filters['role'] === $name ? 'active' : '' }}">
                    <i class="{{ $ri['icon'] }}"></i> {{ $ri['label'] }} <b>{{ $count }}</b>
                </a>
            @endforeach
        </div>
    </div>
</div>

{{-- ── Filters ── --}}
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" id="umFilterForm" action="{{ route('users.index') }}" class="row g-2 align-items-end um-filters">
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Search</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                    <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Name, email or mobile">
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Role</label>
                <select name="role" id="umRole" autocomplete="off" class="form-select">
                    <option value="">All roles</option>
                    @foreach($roleNames as $name)
                        <option value="{{ $name }}" @selected($filters['role'] === $name)>{{ $roleInfo($name)['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Region</label>
                <select name="region_id" id="umRegion" autocomplete="off" class="form-select">
                    <option value="">All regions</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->id }}" @selected((string) $filters['region_id'] === (string) $region->id)>{{ $region->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Warehouse</label>
                <select name="warehouse_id" id="umWarehouse" autocomplete="off" class="form-select">
                    <option value="">All warehouses</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" data-region="{{ $wh->region_id }}" @selected((string) $filters['warehouse_id'] === (string) $wh->id)>{{ $wh->warehouse }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary flex-fill"><i class="ri-filter-3-line"></i> Filter</button>
                <a href="{{ route('users.export', array_filter($filters)) }}" class="btn btn-success" title="Export to Excel, one sheet per role"><i class="ri-file-excel-2-line"></i> Export</a>
                @if($filters['q'] || $filters['role'] || $filters['region_id'] || $filters['warehouse_id'])
                    <a href="{{ route('users.index') }}" class="btn btn-light" title="Clear filters"><i class="ri-close-line"></i></a>
                @endif
            </div>
        </form>
    </div>
</div>

{{-- ── Users table ── --}}
<div class="card">
    <div class="card-header bg-transparent d-flex align-items-center gap-2">
        <label for="umPerPage" class="small text-muted mb-0">Show</label>
        <select name="per_page" id="umPerPage" form="umFilterForm" autocomplete="off" class="form-select form-select-sm w-auto">
            @foreach($perPageOptions as $n)
                <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
            @endforeach
            <option value="all" @selected($perPage === 'all')>All</option>
        </select>
        <span class="small text-muted">entries</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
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
                                        <small class="text-muted">{{ $user->email }}</small>
                                        <div class="small text-muted"><i class="ri-phone-line"></i> {{ $user->mobile ?: '—' }}</div>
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
                                        <div><i class="ri-store-2-line text-info me-1"></i><strong>{{ $whName }}</strong></div>
                                        @if($rgName)<small class="text-muted">{{ $rgName }}</small>@endif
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
                                    <a href="{{ route('users.edit', $user->id) }}" class="btn btn-sm btn-outline-primary" title="Edit">
                                        <i class="ri-pencil-line"></i> Edit
                                    </a>
                                    @unless($isMe)
                                        <button type="button" class="btn btn-sm btn-outline-danger ms-1 js-delete"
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
    // "Show N entries": reload with the current filters, from page 1
    function applyFilters() { document.getElementById('umFilterForm').submit(); }
    document.getElementById('umPerPage').addEventListener('change', applyFilters);
    document.getElementById('umRole').addEventListener('change', applyFilters);

    // Only offer warehouses of the selected region
    var regionSel = document.getElementById('umRegion');
    var whSel     = document.getElementById('umWarehouse');
    var whOptions = Array.from(whSel.options);
    function syncWarehouses() {
        var region = regionSel.value, current = whSel.value;
        whSel.replaceChildren.apply(whSel, whOptions.filter(function (o) {
            return !o.value || !region || o.dataset.region === region;
        }));
        whSel.value = current;
        if (whSel.selectedIndex < 0) whSel.value = '';
    }
    syncWarehouses();

    // Type-to-search on region and warehouse (plain dropdowns if Select2 is missing)
    if (window.jQuery && jQuery.fn.select2) {
        var $both = jQuery([regionSel, whSel]);
        $both.select2({ width: '100%' });
        $both.on('select2:open', function () {
            // jQuery 3.6+ does not focus the search box by itself
            setTimeout(function () {
                var box = document.querySelector('.select2-container--open .select2-search__field');
                if (box) { box.placeholder = 'Type to search...'; box.focus(); }
            }, 0);
        });
        // Select2 fires jQuery events only, so listen through jQuery
        jQuery(regionSel).on('change', function () {
            syncWarehouses();
            applyFilters();
        });
        jQuery(whSel).on('change', applyFilters);
    } else {
        regionSel.addEventListener('change', function () { syncWarehouses(); applyFilters(); });
        whSel.addEventListener('change', applyFilters);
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
