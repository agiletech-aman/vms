@extends('layout.master')

@section('title', 'Create User')

@section('content')
@php
    $roleMeta = [
        'admin'             => ['label' => 'Admin',             'icon' => 'ri-user-settings-line', 'desc' => 'Full access to all regions and warehouses'],
        'region_officer'    => ['label' => 'Region Officer',    'icon' => 'ri-map-pin-2-line',     'desc' => 'Sees only the warehouses of one region'],
        'warehouse_officer' => ['label' => 'Warehouse Officer', 'icon' => 'ri-store-2-line',       'desc' => 'Sees only one warehouse, can act on alerts'],
    ];
    $selectedRoles = old('roles', []);
    $selectedPerms = old('permissions', []);
    $selRegion     = old('region_id');
    $selWarehouse  = old('warehouse_id');
@endphp

@include('admin.users._form_styles')

<div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-0">Create User</h4>
        <small class="text-muted">Add a new user and choose what they can access</small>
    </div>
    <a href="{{ route('users.index') }}" class="btn btn-light"><i class="ri-arrow-left-line me-1"></i> Back to users</a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        <i class="ri-error-warning-line me-1"></i> Please fix the highlighted fields below.
    </div>
@endif

<form method="POST" action="{{ route('users.store') }}" id="userForm" autocomplete="off" novalidate data-no-autorefresh>
    @csrf
    <div class="row g-3 align-items-start">

        {{-- ── LEFT: account details ── --}}
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header bg-transparent fw-semibold"><i class="ri-user-line me-1"></i> Account details</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Full name <span class="text-danger">*</span></label>
                        <input class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required placeholder="e.g. Rahul Sharma">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input class="form-control @error('email') is-invalid @enderror" name="email" type="email" value="{{ old('email') }}" required placeholder="name@example.com">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="text-muted">Used to log in. For officers it should match the manager email in NMS.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Mobile number <span class="text-muted small">(optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text">+91</span>
                            <input class="form-control @error('mobile') is-invalid @enderror" name="mobile" type="tel" inputmode="numeric"
                                   maxlength="10" pattern="[6-9][0-9]{9}" value="{{ old('mobile') }}" placeholder="10-digit mobile"
                                   oninput="this.value=this.value.replace(/\D/g,'').slice(-10)">
                            @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <small class="text-muted">10 digits, without +91 or 0.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-flex justify-content-between">
                            <span>Password <span class="text-danger">*</span></span>
                            <a href="#" class="small js-generate">Generate</a>
                        </label>
                        <div class="input-group">
                            <input class="form-control @error('password') is-invalid @enderror" name="password" id="password" type="password" required minlength="6" autocomplete="new-password">
                            <button type="button" class="btn btn-light border js-toggle-pw" title="Show / hide"><i class="ri-eye-off-line"></i></button>
                            <button type="button" class="btn btn-light border js-copy-pw" title="Copy"><i class="ri-file-copy-line"></i></button>
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="um-strength mt-2"><div id="pwStrength"></div></div>
                        <small class="text-muted" id="pwHint">At least 6 characters.</small>
                    </div>

                    <div class="mb-0">
                        <label class="form-label">Confirm password <span class="text-danger">*</span></label>
                        <input class="form-control" name="password_confirmation" id="password_confirmation" type="password" required autocomplete="new-password">
                        <div class="invalid-feedback">The two passwords do not match.</div>
                    </div>
                </div>
            </div>
            @include('admin.users._permissions')
        </div>

        {{-- ── RIGHT: role & access ── --}}
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header bg-transparent fw-semibold"><i class="ri-shield-user-line me-1"></i> Role <span class="text-danger">*</span></div>
                <div class="card-body">
                    <div class="row g-2">
                        @foreach($roles as $role)
                            @php $m = $roleMeta[$role->name] ?? ['label' => ucwords(str_replace('_', ' ', $role->name)), 'icon' => 'ri-user-line', 'desc' => '']; @endphp
                            <div class="col-md-4">
                                <input class="btn-check role-checkbox" type="checkbox" name="roles[]" value="{{ $role->name }}"
                                       id="role_{{ $role->id }}" @checked(in_array($role->name, $selectedRoles))>
                                <label class="um-role-card w-100" for="role_{{ $role->id }}">
                                    <i class="{{ $m['icon'] }} um-role-icon"></i>
                                    <span class="fw-semibold d-block">{{ $m['label'] }}</span>
                                    @if($m['desc'])<small class="text-muted">{{ $m['desc'] }}</small>@endif
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('roles')<div class="text-danger small mt-2"><i class="ri-error-warning-line"></i> {{ $message }}</div>@enderror
                </div>
            </div>

            @include('admin.users._assignment')

        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-3">
        <a href="{{ route('users.index') }}" class="btn btn-light">Cancel</a>
        <button class="btn btn-success px-4"><i class="ri-user-add-line me-1"></i> Create User</button>
    </div>
</form>

@include('admin.users._form_script')
@endsection
