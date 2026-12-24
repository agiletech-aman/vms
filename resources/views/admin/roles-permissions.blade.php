@extends('layout.master')

@section('title', 'Roles & Permissions')

@section('content')
@php
    $roleMeta = [
        'admin'             => ['Admin',             'ri-admin-line',         '#2563eb'],
        'region_officer'    => ['Regional Manager',    'ri-map-pin-user-line',  '#d97706'],
        'warehouse_officer' => ['Warehouse Manager', 'ri-building-4-line',    '#059669'],
        'user'              => ['User',              'ri-user-line',          '#64748b'],
    ];
    $moduleIcons = [
        'dashboard' => 'ri-dashboard-3-line', 'users' => 'ri-user-settings-line', 'regions' => 'ri-map-2-line',
        'warehouses' => 'ri-building-2-line', 'alert_management' => 'ri-alarm-warning-line', 'alert_mail' => 'ri-mail-settings-line',
        'legacy_alerts' => 'ri-fire-line', 'iot' => 'ri-sensor-line', 'ai' => 'ri-robot-line', 'cctv' => 'ri-live-line',
        'sms' => 'ri-message-2-line', 'profile' => 'ri-account-circle-line',
    ];
    $total = collect($modules)->sum(fn ($m) => count($m['permissions']));
    $activeName = $roles->firstWhere('name', $activeRole)?->name ?? $roles->first()?->name;
    $palette = ['#0891b2', '#db2777', '#7c3aed', '#ea580c', '#16a34a', '#4f46e5'];
@endphp

<div class="rp">
    {{-- Header --}}
    <div class="rp-head">
        <div class="rp-title">
            <div class="rp-title-icon"><i class="ri-shield-keyhole-line"></i></div>
            <div>
                <h4>Roles &amp; Permissions</h4>
                <p>Choose a role, then switch on what it can do. Super Admin always has every permission.</p>
            </div>
        </div>
        <div class="rp-search">
            <i class="ri-search-line"></i>
            <input type="text" id="rpSearch" placeholder="Search actions…">
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2"><i class="ri-checkbox-circle-line me-1"></i> {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('roles-permissions.update') }}" id="rpForm">
        @csrf
        <input type="hidden" name="active_role" id="rpActiveRole" value="{{ $activeName }}">
        <div class="rp-layout">

            {{-- Role list --}}
            <aside class="rp-roles">
                <div class="rp-roles-label d-flex justify-content-between align-items-center">
                    <span>Roles</span>
                    <button type="button" class="rp-add-btn" data-bs-toggle="modal" data-bs-target="#rpAddRole"><i class="ri-add-line"></i> Add Role</button>
                </div>
                @foreach($roles as $i => $role)
                    @php
                        [$rLabel, $rIcon, $rColor] = $roleMeta[$role->name]
                            ?? [\Illuminate\Support\Str::headline($role->name), 'ri-user-star-line', $palette[$role->id % count($palette)]];
                        $custom = !in_array($role->name, $systemRoles, true);
                    @endphp
                    <div class="rp-role-wrap">
                        <button type="button" class="rp-role {{ $role->name === $activeName ? 'is-active' : '' }}" data-role="{{ $role->name }}" style="--rc: {{ $rColor }}">
                            <span class="rp-role-icon"><i class="{{ $rIcon }}"></i></span>
                            <span class="rp-role-text">
                                <strong>{{ $rLabel }}</strong>
                                <small><span class="js-role-count" data-role="{{ $role->name }}">{{ count($granted[$role->name] ?? []) }}</span> / {{ $total }} permissions
                                    &middot; {{ $role->users_count }} user{{ $role->users_count === 1 ? '' : 's' }}</small>
                                <span class="rp-scope-tag">{{ ['warehouse' => 'Warehouse level', 'region' => 'Region level'][$role->scope] ?? 'All warehouses' }}</span>
                            </span>
                        </button>
                        @if($custom)
                            <button type="button" class="rp-role-del" title="Delete role" form="rpDel{{ $role->id }}"
                                    data-name="{{ $rLabel }}" data-users="{{ $role->users_count }}"><i class="ri-delete-bin-6-line"></i></button>
                        @endif
                    </div>
                @endforeach
                <div class="rp-role rp-role-fixed">
                    <span class="rp-role-icon" style="--rc:#7c3aed"><i class="ri-shield-star-line"></i></span>
                    <span class="rp-role-text"><strong>Super Admin</strong><small>All {{ $total }} · fixed</small></span>
                </div>
            </aside>

            {{-- Permissions for the selected role (one pane per role; all are submitted) --}}
            <section class="rp-main">
                @foreach($roles as $i => $role)
                    <div class="rp-pane {{ $role->name === $activeName ? '' : 'd-none' }}" data-role="{{ $role->name }}">
                        <div class="rp-modules">
                            @foreach($modules as $key => $module)
                                @php $on = count(array_intersect(array_keys($module['permissions']), $granted[$role->name] ?? [])); @endphp
                                <div class="rp-card" data-module="{{ $key }}">
                                    <div class="rp-card-head">
                                        <div class="rp-card-title">
                                            <i class="{{ $moduleIcons[$key] ?? 'ri-apps-line' }}"></i>
                                            <span>{{ $module['label'] }}</span>
                                            <span class="rp-pill js-mod-count">{{ $on }}/{{ count($module['permissions']) }}</span>
                                        </div>
                                        <label class="rp-all" title="Turn all on / off">
                                            <input type="checkbox" class="js-mod-all"> All
                                        </label>
                                    </div>
                                    <div class="rp-card-body">
                                        @foreach($module['permissions'] as $name => [$label])
                                            <label class="rp-item" data-search="{{ strtolower($module['label'] . ' ' . $label . ' ' . $name) }}">
                                                <span class="rp-item-text">
                                                    {{ $label }}
                                                    <code>{{ $name }}</code>
                                                </span>
                                                <span class="form-check form-switch m-0">
                                                    <input class="form-check-input js-perm" type="checkbox" role="switch"
                                                           name="perms[{{ $role->name }}][]" value="{{ $name }}"
                                                           @checked(in_array($name, $granted[$role->name] ?? []))>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="rp-empty d-none" id="rpEmpty"><i class="ri-search-eye-line"></i> No action matches your search.</div>
            </section>
        </div>

        {{-- Save bar --}}
        <div class="rp-save">
            <span class="rp-save-note" id="rpDirty"><i class="ri-information-line"></i> Warehouse / Regional Managers stay limited to their own warehouse / region.</span>
            <button type="button" class="btn btn-light" onclick="location.reload()">Discard</button>
            <button class="btn btn-primary"><i class="ri-save-3-line me-1"></i> Save Permissions</button>
        </div>
    </form>

    {{-- Delete forms live outside the main form (forms cannot be nested) --}}
    @foreach($roles as $role)
        @unless(in_array($role->name, $systemRoles, true))
            <form method="POST" action="{{ route('roles-permissions.roles.destroy', $role) }}" id="rpDel{{ $role->id }}" class="d-none rp-del-form">
                @csrf @method('DELETE')
            </form>
        @endunless
    @endforeach

    {{-- Add Role --}}
    <div class="modal fade" id="rpAddRole" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('roles-permissions.roles.store') }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-user-add-line me-1"></i> Add Role</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold" for="rpRoleName">Role name</label>
                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="rpRoleName" name="name"
                           value="{{ old('name') }}" maxlength="50" placeholder="e.g. Warehouse Manager" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Saved as <code id="rpSlug">—</code></div>

                    <label class="form-label fw-semibold mt-3">Works at</label>
                    <div class="rp-scope-pick">
                        @foreach(['warehouse' => ['ri-building-4-line', 'One warehouse', 'User is assigned a warehouse'],
                                  'region'    => ['ri-map-pin-user-line', 'One region', 'User is assigned a region'],
                                  ''          => ['ri-global-line', 'All', 'No warehouse / region to assign']] as $val => [$ic, $t, $d])
                            <label class="rp-scope-opt">
                                <input type="radio" name="scope" value="{{ $val }}" @checked((string) old('scope', 'warehouse') === $val)>
                                <span><i class="{{ $ic }}"></i><strong>{{ $t }}</strong><small>{{ $d }}</small></span>
                            </label>
                        @endforeach
                    </div>

                    <label class="form-label fw-semibold mt-3" for="rpCopy">Start with permissions of</label>
                    <select class="form-select" id="rpCopy" name="copy_from">
                        <option value="">None (no permissions)</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->name }}" @selected(old('copy_from') === $role->name)>{{ $roleMeta[$role->name][0] ?? \Illuminate\Support\Str::headline($role->name) }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">You can change its permissions after adding it.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary"><i class="ri-add-line me-1"></i> Add Role</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<style>
.rp { padding: 20px 24px 80px; }
.rp-head { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
.rp-title { display: flex; align-items: center; gap: 14px; }
.rp-title-icon { width: 46px; height: 46px; border-radius: 12px; background: linear-gradient(135deg, #1e40af, #3b82f6); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 22px; box-shadow: 0 6px 16px rgba(37,99,235,.3); }
.rp-title h4 { margin: 0; font-weight: 700; }
.rp-title p { margin: 2px 0 0; color: #64748b; font-size: 13px; }
.rp-search { position: relative; }
.rp-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
.rp-search input { height: 40px; width: 280px; border: 1.5px solid #e2e8f0; border-radius: 10px; padding: 0 12px 0 34px; font-size: 14px; }
.rp-search input:focus { outline: none; border-color: #3b82f6; }

.rp-layout { display: grid; grid-template-columns: 260px 1fr; gap: 20px; align-items: start; }
/* Roles stay put; only the permission cards scroll (sticky fails inside the theme's overflow wrappers). */
.rp-roles { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.04);
    max-height: calc(100vh - 260px); overflow-y: auto; }
.rp-main { height: calc(100vh - 260px); overflow-y: auto; padding-right: 6px; scrollbar-width: thin; }
.rp-main::-webkit-scrollbar { width: 8px; }
.rp-main::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 6px; }
.rp-roles-label { font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: .6px; padding: 4px 8px 8px; }
.rp-role { width: 100%; display: flex; align-items: center; gap: 12px; padding: 10px; border: 1.5px solid transparent; border-radius: 10px; background: none; text-align: left; margin-bottom: 4px; cursor: pointer; transition: .15s; }
.rp-role:hover { background: #f8fafc; }
.rp-role.is-active { border-color: var(--rc); background: color-mix(in srgb, var(--rc) 8%, #fff); }
.rp-role-icon { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; color: var(--rc); background: color-mix(in srgb, var(--rc) 14%, #fff); flex-shrink: 0; }
.rp-role-text strong { display: block; font-size: 14px; color: #0f172a; }
.rp-role-text small { color: #64748b; font-size: 12px; }
.rp-add-btn { border: 1.5px dashed #93c5fd; background: #eff6ff; color: #1d4ed8; font-size: 11px; font-weight: 700; border-radius: 8px; padding: 3px 8px; text-transform: none; letter-spacing: 0; }
.rp-add-btn:hover { background: #dbeafe; }
.rp-role-wrap { position: relative; }
.rp-scope-tag { display: inline-block; margin-top: 3px; font-size: 10.5px; font-weight: 600; color: #475569; background: #f1f5f9; border-radius: 4px; padding: 1px 6px; }
.rp-scope-pick { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.rp-scope-opt { margin: 0; cursor: pointer; }
.rp-scope-opt input { display: none; }
.rp-scope-opt span { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 2px; padding: 10px 6px; border: 1.5px solid #e5e7eb; border-radius: 10px; height: 100%; }
.rp-scope-opt i { font-size: 20px; color: #64748b; }
.rp-scope-opt strong { font-size: 13px; }
.rp-scope-opt small { font-size: 11px; color: #94a3b8; line-height: 1.2; }
.rp-scope-opt input:checked + span { border-color: #2563eb; background: #eff6ff; }
.rp-scope-opt input:checked + span i { color: #2563eb; }
.rp-role-del { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: #cbd5e1; font-size: 16px; padding: 4px; border-radius: 6px; opacity: 0; transition: .15s; }
.rp-role-wrap:hover .rp-role-del { opacity: 1; }
.rp-role-del:hover { color: #dc2626; background: #fef2f2; }
.rp-role-fixed { cursor: default; opacity: .75; border-top: 1px dashed #e5e7eb; border-radius: 0; margin-top: 6px; padding-top: 14px; }
.rp-role-fixed:hover { background: none; }

.rp-modules { columns: 320px; column-gap: 16px; } /* masonry: each card only as tall as its list */
.rp-card { break-inside: avoid; display: inline-block; width: 100%; margin-bottom: 16px; vertical-align: top; background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
.rp-card-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #f8fafc; border-bottom: 1px solid #eef2f7; }
.rp-card-title { display: flex; align-items: center; gap: 8px; font-weight: 700; color: #0f172a; font-size: 14px; }
.rp-card-title i { color: #2563eb; font-size: 17px; }
.rp-pill { font-size: 11px; font-weight: 700; background: #e0e7ff; color: #3730a3; border-radius: 20px; padding: 2px 8px; }
.rp-all { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: #64748b; margin: 0; cursor: pointer; }
.rp-card-body { padding: 4px 0; }
.rp-item { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 9px 16px; margin: 0; cursor: pointer; border-bottom: 1px solid #f5f7fa; }
.rp-item:last-child { border-bottom: 0; }
.rp-item:hover { background: #fafbff; }
.rp-item-text { font-size: 13.5px; color: #1e293b; }
.rp-item-text code { display: block; font-size: 11px; color: #94a3b8; background: none; padding: 0; }
.rp-item .form-check-input { width: 2.4em; height: 1.25em; cursor: pointer; }
.rp-empty { text-align: center; color: #94a3b8; padding: 40px; }

.rp-save { position: fixed; bottom: 0; right: 0; left: 250px; z-index: 1000; display: flex; align-items: center; justify-content: flex-end; gap: 10px; padding: 12px 24px; background: rgba(255,255,255,.96); border-top: 1px solid #e5e7eb; box-shadow: 0 -4px 16px rgba(0,0,0,.05); }
.rp-save-note { margin-right: auto; color: #64748b; font-size: 13px; }
.rp-save-note.is-dirty { color: #b45309; font-weight: 600; }
body.vertical-collpsed .rp-save { left: 70px; }
@media (max-width: 991px) {
    .rp-layout { grid-template-columns: 1fr; }
    .rp-roles { display: flex; overflow-x: auto; gap: 6px; max-height: none; }
    .rp-main { height: auto; overflow: visible; padding-right: 0; }
    .rp-roles-label, .rp-role-fixed { display: none; }
    .rp-role { min-width: 200px; margin: 0; }
    .rp-save { left: 0; }
    .rp-search input { width: 100%; }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const panes = [...document.querySelectorAll('.rp-pane')];
    const activePane = () => panes.find(p => !p.classList.contains('d-none'));
    const dirtyEl = document.getElementById('rpDirty');

    function refreshCard(card) {
        const boxes = [...card.querySelectorAll('.js-perm')];
        const on = boxes.filter(b => b.checked).length;
        card.querySelector('.js-mod-count').textContent = `${on}/${boxes.length}`;
        const all = card.querySelector('.js-mod-all');
        all.checked = on === boxes.length;
        all.indeterminate = on > 0 && on < boxes.length;
    }
    function refreshRole(pane) {
        document.querySelector(`.js-role-count[data-role="${pane.dataset.role}"]`).textContent =
            pane.querySelectorAll('.js-perm:checked').length;
    }
    function markDirty() {
        dirtyEl.classList.add('is-dirty');
        dirtyEl.innerHTML = '<i class="ri-error-warning-line"></i> You have unsaved changes';
    }

    document.querySelectorAll('.rp-card').forEach(refreshCard);

    document.querySelectorAll('.rp-role[data-role]').forEach(btn => btn.addEventListener('click', () => {
        document.querySelectorAll('.rp-role').forEach(b => b.classList.toggle('is-active', b === btn));
        document.getElementById('rpActiveRole').value = btn.dataset.role;
        panes.forEach(p => p.classList.toggle('d-none', p.dataset.role !== btn.dataset.role));
        applySearch();
    }));

    document.addEventListener('change', e => {
        const card = e.target.closest('.rp-card');
        if (!card) return;
        if (e.target.classList.contains('js-mod-all')) {
            card.querySelectorAll('.rp-item:not(.d-none) .js-perm').forEach(b => b.checked = e.target.checked);
        }
        refreshCard(card);
        refreshRole(card.closest('.rp-pane'));
        markDirty();
    });

    const search = document.getElementById('rpSearch');
    function applySearch() {
        const q = search.value.toLowerCase().trim();
        let any = false;
        activePane().querySelectorAll('.rp-card').forEach(card => {
            let shown = 0;
            card.querySelectorAll('.rp-item').forEach(item => {
                const hit = !q || item.dataset.search.includes(q);
                item.classList.toggle('d-none', !hit);
                shown += hit;
            });
            card.classList.toggle('d-none', shown === 0);
            any = any || shown > 0;
        });
        document.getElementById('rpEmpty').classList.toggle('d-none', any);
    }
    search.addEventListener('input', applySearch);

    window.addEventListener('beforeunload', e => {
        if (dirtyEl.classList.contains('is-dirty') && !window.rpSubmitting) { e.preventDefault(); e.returnValue = ''; }
    });
    document.getElementById('rpForm').addEventListener('submit', () => window.rpSubmitting = true);

    // Delete a custom role (confirm modal from Alert Management is not on this page: use a small confirm modal here)
    document.querySelectorAll('.rp-role-del').forEach(btn => btn.addEventListener('click', e => {
        e.preventDefault();
        if (+btn.dataset.users > 0) {
            alert(`"${btn.dataset.name}" still has ${btn.dataset.users} user(s). Move them to another role first.`);
            return;
        }
        if (confirm(`Delete role "${btn.dataset.name}"? This cannot be undone.`)) {
            window.rpSubmitting = true;
            document.getElementById(btn.getAttribute('form')).submit();
        }
    }));

    // Show how the name will be saved
    const nameEl = document.getElementById('rpRoleName'), slugEl = document.getElementById('rpSlug');
    const slug = v => v.trim().replace(/[\s-]+/g, ' ').replace(/([a-z0-9])([A-Z])/g, '$1 $2').toLowerCase().replace(/\s+/g, '_') || '—';
    nameEl.addEventListener('input', () => slugEl.textContent = slug(nameEl.value));
    slugEl.textContent = slug(nameEl.value);
    @if($errors->has('name'))
        bootstrap.Modal.getOrCreateInstance(document.getElementById('rpAddRole')).show();
    @endif
});
</script>
@endpush
