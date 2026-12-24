{{--
    Remark modal for one alert (RO) or many selected alerts (bulk, needs bulk_remark_camera_alerts).
    Region Officer → RO remark options; others → the alert type's WO remark options (fire / smoke / rodent).
--}}
@if($canRoRemark || $canBulk)
@php
    $AM = \App\Http\Controllers\AlertManagementController::class;
    $isRo = $remarkStyle === 'ro';
    $roOptions = $isRo ? $AM::RO_REMARK_OPTIONS : ($AM::REMARK_OPTIONS[$config['type']] ?? []);
    $roOther   = $isRo ? $AM::RO_REMARK_OTHER : $AM::REMARK_OTHER;
@endphp

<div class="am-ro-bar d-none" id="amRoBar">
    <span><strong id="amRoSelCount">0</strong> alert(s) selected</span>
    <button type="button" class="am-btn am-btn-remark" id="amRoOpen"><i class="ri-chat-3-line"></i> {{ $isRo ? 'Add RM Remark' : 'Add Remark' }}</button>
    <button type="button" class="btn btn-sm btn-light" id="amRoClear">Clear</button>
</div>

<div class="modal fade am-modal" id="amRoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $isRo ? 'RM Remark' : 'Remark' }} &middot; <span id="amRoModalCount"></span> alert(s)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="amRoOption" class="form-label fw-semibold">Remark</label>
                <select id="amRoOption" class="form-select mb-3">
                    <option value="">Select remark…</option>
                    @foreach($roOptions as $opt)
                        <option value="{{ $opt }}">{{ $opt }}</option>
                    @endforeach
                </select>
                <div class="d-none" id="amRoDetails">
                    <label for="amRoText" class="form-label fw-semibold">Details <span class="am-sub">(mandatory)</span></label>
                    <textarea id="amRoText" class="form-control" rows="3" placeholder="Max 100 words…"></textarea>
                </div>
                <div class="text-danger small mt-1 d-none" id="amRoError"></div>
                <div class="am-sub mt-2"><i class="ri-information-line"></i> A remark can be given only once and cannot be changed later.
                    @can($kind === 'camera' ? \App\Http\Controllers\AlertManagementController::permFor($config['type'], 'auto_close') : 'auto_close_sensor_alerts') The alert will be closed after the remark. @endcan</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="am-btn-save" id="amRoSave">Save Remark</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<style>
.am-ro-bar { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); z-index: 1050; display: flex; gap: 12px; align-items: center;
    background: #1e3a8a; color: #fff; padding: 10px 16px; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.3); white-space: nowrap; }
.am-ro-remark { font-size: 12px; max-width: 220px; white-space: normal; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table   = document.getElementById('amTable');
    const bar     = document.getElementById('amRoBar');
    const allBox  = document.getElementById('amRoCheckAll');
    const modal   = new bootstrap.Modal(document.getElementById('amRoModal'));
    const optEl   = document.getElementById('amRoOption');
    const textEl  = document.getElementById('amRoText');
    const errEl   = document.getElementById('amRoError');
    const OTHER   = @json($roOther);
    const IS_RO   = @json($isRo);
    const pendEl  = document.getElementById('amPendingCount'), closedEl = document.getElementById('amAckCount');
    const csrf    = document.querySelector('meta[name="csrf-token"]').content;

    document.body.appendChild(bar); // fixed at bottom of screen, always visible
    let targets = []; // checkboxes the modal will save for

    const boxes    = () => [...table.querySelectorAll('.js-ro-check:not(:disabled)')];
    const selected = () => boxes().filter(b => b.checked);

    function refresh() {
        const n = selected().length;
        document.getElementById('amRoSelCount').textContent = n;
        bar.classList.toggle('d-none', n === 0);
        const all = boxes();
        if (allBox) {
            allBox.checked = all.length > 0 && n === all.length;
            allBox.indeterminate = n > 0 && n < all.length;
        }
    }

    allBox?.addEventListener('change', () => { boxes().forEach(b => b.checked = allBox.checked); refresh(); });
    table.addEventListener('change', e => { if (e.target.classList.contains('js-ro-check')) refresh(); });
    document.getElementById('amRoClear').addEventListener('click', () => { boxes().forEach(b => b.checked = false); refresh(); });

    function openModal(list) {
        targets = list;
        document.getElementById('amRoModalCount').textContent = list.length;
        optEl.value = ''; textEl.value = ''; errEl.classList.add('d-none');
        document.getElementById('amRoDetails').classList.add('d-none');
        modal.show();
    }

    document.getElementById('amRoOpen').addEventListener('click', () => openModal(selected()));
    table.addEventListener('click', e => {
        const b = e.target.closest('.js-ro-one');
        if (b) openModal([b.closest('tr').querySelector('.js-ro-check')]);
    });

    optEl.addEventListener('change', () => {
        const isOther = optEl.value === OTHER;
        document.getElementById('amRoDetails').classList.toggle('d-none', !isOther);
        if (!isOther) textEl.value = '';
        else textEl.focus();
        errEl.classList.add('d-none');
    });

    function toast(msg, isError = false) {
        const tEl = document.getElementById('amToast');
        tEl.classList.toggle('bg-danger', isError); tEl.classList.toggle('bg-success', !isError);
        document.getElementById('amToastMsg').textContent = msg;
        bootstrap.Toast.getOrCreateInstance(tEl).show();
    }

    const fail = msg => { errEl.textContent = msg; errEl.classList.remove('d-none'); };

    document.getElementById('amRoSave').addEventListener('click', async function () {
        const option = optEl.value, remark = textEl.value.trim();
        const words  = remark ? remark.split(/\s+/).length : 0;
        if (!option) return fail('Please select a remark.');
        if (option === OTHER && !words) return fail('Please enter details for "Other".');
        if (words > 100) return fail('Remark cannot exceed 100 words.');

        const checked = targets;
        this.disabled = true;
        try {
            const res = await fetch(@json(route('alert.management.ro-remark')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ kind: @json($kind), type: @json($config['type']), ids: checked.map(b => +b.value), option, remark }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) return fail(data.message || 'Could not save. Please refresh and try again.');

            const statuses = data.statuses || {};
            checked.forEach(b => {
                const status = statuses[b.value];
                if (status === undefined) return; // skipped by the server
                const row = b.closest('tr');
                b.checked = false; b.disabled = true;
                row.querySelector('.js-ro-one')?.remove();
                row.querySelector('.js-remark-btn')?.remove();
                const cell = row.querySelector('.js-ro-cell');
                row.dataset[IS_RO ? 'roRemark' : 'remark'] = JSON.stringify(data.remark);
                if (@json($kind) === 'camera') {
                    // "Remark By" column + status + View button
                    cell.querySelector(':scope > .am-sub')?.remove();
                    const by = document.createElement('div');
                    by.innerHTML = IS_RO ? '<span class="am-by-tag am-by-ro">RM</span> ' : '<span class="am-by-tag">WM</span> ';
                    by.append(data.remark.by);
                    cell.append(by);
                    const st = row.querySelector('.js-status');
                    if (st && st.textContent.trim() !== status) {
                        if (st.textContent.trim() === 'Pending' && pendEl) pendEl.textContent = parseInt(pendEl.textContent) - 1;
                        if (status === 'Closed' && closedEl) closedEl.textContent = parseInt(closedEl.textContent) + 1;
                        st.textContent = status;
                        st.className = `am-badge am-st-${status} js-status`;
                    }
                    const actions = row.querySelector('.am-actions');
                    if (!actions.querySelector('.js-view-btn')) {
                        actions.insertAdjacentHTML('beforeend', '<button type="button" class="am-btn am-btn-view js-view-btn"><i class="ri-eye-line"></i> View</button>');
                    }
                } else {
                    // CO2 / PH3: "Remark By" column; the remark text shows in View
                    cell.querySelector(':scope > .am-sub')?.remove();
                    const by = document.createElement('div');
                    by.innerHTML = '<span class="am-by-tag am-by-ro">RM</span> ';
                    by.append(data.remark.by);
                    cell.append(by);
                }
            });
            refresh();
            modal.hide();
            toast(data.message);
        } catch (e) {
            fail('Network error. Please try again.');
        } finally {
            this.disabled = false;
        }
    });
});
</script>
@endpush
@endif
