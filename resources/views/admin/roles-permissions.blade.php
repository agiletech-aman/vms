@extends('layout.master')

@section('title', 'Roles & Permissions')

@section('content')
@php
    $roleLabels = [
        'admin' => 'Admin', 'region_officer' => 'Region Officer',
        'warehouse_officer' => 'Warehouse Officer', 'user' => 'User',
    ];
@endphp
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0"><i class="ri-shield-keyhole-line"></i> Roles &amp; Permissions</h4>
            <small class="text-muted">Tick what each role can do. Super Admin always has every permission.</small>
        </div>
        <input type="text" class="form-control" id="rpSearch" placeholder="Search action…" style="max-width:260px">
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('roles-permissions.update') }}">
        @csrf
        <div class="card">
            <div class="table-responsive rp-wrap">
                <table class="table table-sm align-middle mb-0 rp-table">
                    <thead>
                        <tr>
                            <th style="min-width:320px">Action</th>
                            @foreach($roles as $role)
                                <th class="text-center" style="min-width:140px">
                                    {{ $roleLabels[$role->name] ?? ucfirst(str_replace('_', ' ', $role->name)) }}
                                    <div><input type="checkbox" class="form-check-input rp-col-all" data-role="{{ $role->name }}" title="Select all for this role"></div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($modules as $key => $module)
                            <tr class="rp-module" data-module="{{ $key }}">
                                <td colspan="{{ 1 + $roles->count() }}">
                                    <strong>{{ $module['label'] }}</strong>
                                    <span class="text-muted small">({{ count($module['permissions']) }} actions)</span>
                                </td>
                            </tr>
                            @foreach($module['permissions'] as $name => [$label])
                                <tr class="rp-row" data-module="{{ $key }}" data-search="{{ strtolower($module['label'] . ' ' . $label . ' ' . $name) }}">
                                    <td>
                                        {{ $label }}
                                        <div class="text-muted small font-monospace">{{ $name }}</div>
                                    </td>
                                    @foreach($roles as $role)
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input rp-box" data-role="{{ $role->name }}"
                                                   name="perms[{{ $role->name }}][]" value="{{ $name }}"
                                                   @checked(in_array($name, $granted[$role->name] ?? []))>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center rp-footer">
                <small class="text-muted">Warehouse / Region Officers stay limited to their own warehouse / region even with extra permissions.</small>
                <button class="btn btn-primary"><i class="ri-save-line"></i> Save Permissions</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<style>
.rp-wrap { max-height: calc(100vh - 260px); overflow: auto; }
.rp-table thead th { position: sticky; top: 0; background: #f8fafc; z-index: 2; font-size: 12px; }
.rp-module td { background: #eef2ff; position: sticky; left: 0; }
.rp-row:hover { background: #f9fafb; }
.rp-footer { position: sticky; bottom: 0; background: #fff; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.rp-col-all').forEach(all => {
        const boxes = () => [...document.querySelectorAll(`.rp-box[data-role="${all.dataset.role}"]`)]
            .filter(b => b.closest('tr').style.display !== 'none');
        const sync = () => { const b = boxes(); all.checked = b.length && b.every(x => x.checked); };
        all.addEventListener('change', () => boxes().forEach(b => b.checked = all.checked));
        document.addEventListener('change', e => { if (e.target.dataset.role === all.dataset.role && e.target.classList.contains('rp-box')) sync(); });
        sync();
    });

    document.getElementById('rpSearch').addEventListener('input', function () {
        const q = this.value.toLowerCase().trim();
        const visible = new Set();
        document.querySelectorAll('.rp-row').forEach(tr => {
            const show = !q || tr.dataset.search.includes(q);
            tr.style.display = show ? '' : 'none';
            if (show) visible.add(tr.dataset.module);
        });
        document.querySelectorAll('.rp-module').forEach(tr => tr.style.display = visible.has(tr.dataset.module) ? '' : 'none');
    });
});
</script>
@endpush
