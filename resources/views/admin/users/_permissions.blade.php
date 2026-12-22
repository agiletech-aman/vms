{{--
    Direct permissions block for the create / edit user forms.
    Needs: $permissions, $selectedPerms
--}}
<div class="card mb-0">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center"
         role="button" data-bs-toggle="collapse" data-bs-target="#permBox">
        <span class="fw-semibold"><i class="ri-key-2-line me-1"></i> Extra permissions <small class="text-muted fw-normal">(optional)</small></span>
        <span class="badge bg-primary" id="permCount">{{ count($selectedPerms) }} selected</span>
    </div>
    <div class="collapse {{ count($selectedPerms) || $errors->has('permissions') ? 'show' : '' }}" id="permBox">
        <div class="card-body">
            <p class="small text-muted mb-2">
                Roles already include their own permissions. Tick these only to give this one user something extra.
                Warehouse and Region Officers are limited to their fixed set of pages either way.
            </p>
            <div class="d-flex gap-2 mb-2">
                <input type="text" class="form-control form-control-sm" id="permSearch" placeholder="Search permissions…">
                <button type="button" class="btn btn-sm btn-light border text-nowrap" id="permAll">Select all</button>
                <button type="button" class="btn btn-sm btn-light border text-nowrap" id="permNone">Clear</button>
            </div>
            <div class="row um-perm-list">
                @php
                    // Group by module from config/permissions.php; anything not listed goes under "Other".
                    $byName = $permissions->keyBy('name');
                    $groups = [];
                    foreach (config('permissions') as $module) {
                        foreach ($module['permissions'] as $name => [$label]) {
                            if ($byName->has($name)) {
                                $groups[$module['label']][] = [$byName->pull($name), $label];
                            }
                        }
                    }
                    foreach ($byName as $p) {
                        $groups['Other'][] = [$p, ucfirst(str_replace('_', ' ', $p->name))];
                    }
                @endphp
                @forelse($groups as $groupLabel => $items)
                    <div class="col-12 perm-item mt-2" data-name="{{ strtolower($groupLabel) }}">
                        <div class="fw-semibold small text-primary border-bottom pb-1">{{ $groupLabel }}</div>
                    </div>
                    @foreach($items as [$permission, $label])
                        <div class="col-md-6 perm-item" data-name="{{ strtolower($groupLabel . ' ' . $label . ' ' . $permission->name) }}">
                            <div class="form-check">
                                <input class="form-check-input perm-checkbox" type="checkbox" name="permissions[]"
                                       value="{{ $permission->name }}" id="perm_{{ $permission->id }}"
                                       @checked(in_array($permission->name, $selectedPerms))>
                                <label class="form-check-label" for="perm_{{ $permission->id }}">{{ $label }}</label>
                            </div>
                        </div>
                    @endforeach
                @empty
                    <div class="col text-muted small">No permissions defined.</div>
                @endforelse
            </div>
            @error('permissions')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        </div>
    </div>
</div>
