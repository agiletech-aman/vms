{{--
    Region / warehouse assignment block for the create / edit user forms.
    Needs: $regions, $warehouses, $selRegion, $selWarehouse
--}}
<div class="card mb-3">
    <div class="card-header bg-transparent fw-semibold"><i class="ri-map-2-line me-1"></i> Access scope</div>
    <div class="card-body">

        {{-- Shown when no officer role is selected --}}
        <div id="assign-none" class="um-assign-empty text-center text-muted py-3 small">
            <i class="ri-global-line d-block mb-1" style="font-size:22px"></i>
            <span id="assign-none-text">Select a role first.</span>
        </div>

        {{-- Region --}}
        <div class="mb-3" id="region-container" style="display:none">
            <label class="form-label">
                <span id="region-label">Region</span>
                <span class="text-danger" id="region-required">*</span>
            </label>
            <select class="form-select @error('region_id') is-invalid @enderror" name="region_id" id="region_id">
                <option value="">-- Select region --</option>
                @foreach($regions as $region)
                    <option value="{{ $region->id }}" @selected((string) $selRegion === (string) $region->id)>{{ $region->name }}</option>
                @endforeach
            </select>
            @error('region_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <small class="text-muted" id="region-help"></small>
        </div>

        {{-- Warehouse --}}
        <div class="mb-0" id="warehouse-container" style="display:none">
            <label class="form-label">Warehouse <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm mb-2" id="warehouse_search" placeholder="Type to search warehouses…">
            <select class="form-select @error('warehouse_id') is-invalid @enderror" name="warehouse_id" id="warehouse_id" size="6">
                @foreach($warehouses as $warehouse)
                    @php $isLinked = empty($linkedWarehouseIds) || in_array((int) $warehouse->id, $linkedWarehouseIds, true); @endphp
                    <option value="{{ $warehouse->id }}"
                            data-region="{{ $warehouse->region_id }}"
                            data-linked="{{ $isLinked ? '1' : '0' }}"
                            data-label="{{ strtolower(($warehouse->warehouse ?? '') . ' ' . ($warehouse->region->name ?? '')) }}"
                            @selected((string) $selWarehouse === (string) $warehouse->id)>
                        {{ $warehouse->warehouse ?? $warehouse->name ?? 'Unknown' }} — {{ $warehouse->region->name ?? 'No region' }}{{ $isLinked ? '' : '  ⚠ not linked to NMS' }}
                    </option>
                @endforeach
            </select>
            @error('warehouse_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <div class="alert alert-warning py-2 px-3 small mt-2 mb-1" id="warehouse-unlinked" style="display:none">
                <i class="ri-link-unlink me-1"></i>
                This warehouse is not linked to NMS (no match in <code>warehouse_id_maps</code>).
                The officer will be placed by their email instead until it is linked.
            </div>
            <small class="text-muted"><span id="warehouse-count"></span> Pick a region above to narrow the list.</small>
        </div>
    </div>
</div>
