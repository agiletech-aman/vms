@extends('layout.master')

@section('title', $config['title'])

@section('content')
{{-- $canAct, $canRoRemark, $canBulk, $remarkStyle come from AlertManagementController::remarkFlags() --}}

@include('alert-management._styles')

<div class="am-wrap">

    {{-- Header --}}
    <div class="am-header">
        <div class="am-title">
            <div class="am-icon"><i class="{{ $config['icon'] }}"></i></div>
            <div>
                <h4>{{ $config['title'] }}</h4>
                <div class="subtitle">Alert Management &middot; {{ $config['source'] }} alerts{{ \App\Http\Controllers\AlertManagementController::seesOnlyOverdue() ? ' · No action for 24+ hours' : '' }}</div>
            </div>
        </div>
        @include('alert-management._header-tools')
    </div>

    {{-- Stats --}}
    {{-- Clickable: Total = all, Pending / Closed = that status; other filters are kept, page resets. --}}
    @php
        $amKeep = request()->except(['status', 'page']);
        $amCardUrl = fn ($st) => url()->current() . (($q = http_build_query($st ? $amKeep + ['status' => $st] : $amKeep)) ? '?' . $q : '');
        $amCards = [
            ['Total Alerts', $stats['total'],   '',             null,      ''],
            ['Pending',      $stats['pending'], 'text-danger',  'Pending', 'amPendingCount'],
            ['Closed',       $stats['closed'],  'text-success', 'Closed',  'amAckCount'],
        ];
    @endphp
    <div class="am-stats">
        @foreach($amCards as [$label, $count, $color, $st, $id])
            @php $on = $filters['status'] === $st; @endphp
            <a href="{{ $amCardUrl($on && $st ? null : $st) }}" class="am-stat am-stat-link {{ $on ? 'is-active' : '' }}" title="{{ $st ? 'Show ' . strtolower($label) . ' alerts' : 'Show all alerts' }}">
                <div class="label">{{ $label }}</div><div class="value {{ $color }}" @if($id) id="{{ $id }}" @endif>{{ $count }}</div>
            </a>
        @endforeach
    </div>

    {{-- Table --}}
    <div class="am-table-card">
        <div class="am-table-card-header">
            <h5><i class="{{ $config['icon'] }}"></i> {{ $config['title'] }} List</h5>
            <input type="text" class="am-search" id="amSearch" placeholder="Search this page…">
        </div>
        <form method="GET" class="am-filter-bar" id="amFilterForm">
            <label class="am-filter-label">Show
                <select name="per_page" class="am-filter" onchange="this.form.submit()">
                    @foreach(\App\Http\Controllers\AlertManagementController::PER_PAGE_OPTIONS as $n)
                        <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                    @endforeach
                </select> entries
            </label>
            @if(!empty($deviceOptions))
            <select name="device" class="am-filter" onchange="this.form.submit()" aria-label="Device type">
                <option value="">All devices</option>
                @foreach($deviceOptions as $key => $label)
                    <option value="{{ $key }}" @selected($filters['device'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @endif
            <select name="status" class="am-filter" onchange="this.form.submit()" aria-label="Status">
                <option value="">All status</option>
                <option value="Pending" @selected($filters['status'] === 'Pending')>Pending</option>
                <option value="Closed" @selected($filters['status'] === 'Closed')>Closed</option>
            </select>
            @if($showRegionFilter)
            <select name="region" class="am-filter" onchange="if (this.form.elements['warehouse']) this.form.elements['warehouse'].value = ''; this.form.submit()" aria-label="Region">
                <option value="">All regions</option>
                @foreach($regions as $regionName)
                    <option value="{{ $regionName }}" @selected($filters['region'] === $regionName)>{{ $regionName }}</option>
                @endforeach
            </select>
            @endif
            @if($warehouses->isNotEmpty())
            <select name="warehouse" class="am-filter" onchange="this.form.submit()" aria-label="Warehouse">
                <option value="">All warehouses</option>
                @foreach($warehouses as $code => $name)
                    <option value="{{ $code }}" @selected($filters['warehouse'] === $code)>{{ $name ?: $code }}</option>
                @endforeach
            </select>
            @endif
            <select name="remark" class="am-filter" onchange="this.form.submit()" aria-label="Remark">
                <option value="">Remarks</option>
                {{-- RM / RO / CO roles never see alerts with a WM remark --}}
                @unless(\App\Http\Controllers\AlertManagementController::seesOnlyOverdue())
                <option value="wo" @selected($filters['remark'] === 'wo')>WM Remarks</option>
                @endunless
                <option value="ro" @selected($filters['remark'] === 'ro')>RO Remarks</option>
                <option value="none" @selected($filters['remark'] === 'none')>No Remarks</option>
            </select>
            <label class="am-filter-label">From <input type="date" name="from" class="am-filter" value="{{ $filters['from'] }}" onchange="this.form.submit()"></label>
            <label class="am-filter-label">To <input type="date" name="to" class="am-filter" value="{{ $filters['to'] }}" onchange="this.form.submit()"></label>
            @if(array_filter($filters))
                <a href="{{ url()->current() }}?per_page={{ $perPage }}" class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Reset</a>
            @endif
            <span class="am-sub ms-auto">
                @if($alerts->total())Showing {{ $alerts->firstItem() }}–{{ $alerts->lastItem() }} of {{ $alerts->total() }}@else No matching alerts @endif
            </span>
        </form>
        <div class="table-responsive">
            <table class="am-table" id="amTable">
                <thead>
                    <tr>
                        @if($canBulk)<th><input type="checkbox" class="form-check-input" id="amRoCheckAll" title="Select all"></th>@endif
                        <th>#</th>
                        <th>Date / Time</th>
                        <th>Warehouse</th>
                        <th>{{ $config['source'] }}</th>
                        @if($hasSnap = $config['source'] === 'Camera')<th>Snapshot</th>@endif
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($alerts as $i => $alert)
                    <tr data-id="{{ $alert['id'] }}"
                        @if($canAct)
                        data-ack-url="{{ route('alert.management.acknowledge', $alert['db_id']) }}"
                        data-remark-url="{{ route('alert.management.remark', $alert['db_id']) }}"
                        data-close-url="{{ route('alert.management.close', $alert['db_id']) }}"
                        @endif
                        data-remark='@json($alert['remark'])'
                        data-ro-remark='@json($alert['ro_remark'])'>
                        @if($canRoRemark || $canAct)
                        <td @class(['d-none' => !$canBulk])><input type="checkbox" class="form-check-input js-ro-check" value="{{ $alert['db_id'] }}"
                            @disabled($alert['status'] === 'Closed' || ($remarkStyle === 'ro' ? $alert['ro_remark'] : $alert['remark']))></td>
                        @endif
                        <td>{{ $alerts->firstItem() + $i }}</td>
                        <td class="am-mono">
                            {{ $alert['datetime'] }}
                            @if($alert['occurrences'] > 1)
                                <div class="am-sub">since {{ $alert['first_seen'] }} &middot; {{ $alert['occurrences'] }} {{ $hasSnap ?? true ? 'detections' : 'checks' }}</div>
                            @endif
                        </td>
                        <td>{{ $alert['warehouse'] }}</td>
                        @if(!empty($deviceOptions))<td title="{{ $alert['device'] }}">{{ \App\Http\Controllers\AlertManagementController::DEVICE_LABELS[$alert['type']] ?? strtoupper($alert['type']) }}@if(in_array($alert['type'], ['co2_sensor', 'ph3_sensor'], true) && $alert['device'])<div class="am-sub">{{ $alert['device'] }}</div>@endif</td>@else<td class="am-mono am-wrap-cell">{{ $alert['device'] }}</td>@endif
                        @if($hasSnap)
                        <td>
                            @if($alert['snapshot'])
                                <img src="{{ $alert['snapshot'] }}" class="am-snap js-snap" loading="lazy" alt="Snapshot"
                                     data-gallery-url="{{ route('alert.management.detections', $alert['db_id']) }}"
                                     data-alert-id="{{ $alert['id'] }}" title="View all detection images"
                                     onerror="this.onerror=null; this.classList.add('am-snap-missing'); this.removeAttribute('src'); this.alt='Images';">
                            @else
                                <span class="am-sub">—</span>
                            @endif
                        </td>
                        @endif
                        <td><span class="am-badge am-st-{{ $alert['status'] }} js-status">{{ $alert['status'] }}</span></td>
                        <td>
                            @php $hasRemark = $alert['remark'] || $alert['ro_remark']; @endphp
                            <div class="am-actions">
                                @if($canRoRemark && !$alert['ro_remark'] && $alert['status'] !== 'Closed')
                                    <button type="button" class="am-btn am-btn-remark js-ro-one">
                                        <i class="ri-chat-3-line"></i> RO Remark
                                    </button>
                                @endif
                                @if($hasRemark)
                                    <button type="button" class="am-btn am-btn-view js-view-btn">
                                        <i class="ri-eye-line"></i> View
                                    </button>
                                @endif
                                {{-- WO: the remark itself closes the alert (also after an RO remark) --}}
                                @if($canAct && $alert['status'] !== 'Closed' && !$alert['remark'])
                                    <button type="button" class="am-btn am-btn-remark js-remark-btn">
                                        <i class="ri-chat-3-line"></i> Remark
                                    </button>
                                @endif
                                @if(!$hasRemark && !$canAct && !$canRoRemark)
                                    <span class="am-sub">—</span>
                                @endif
                            </div>
                            @if($alert['closed_at'])<div class="am-sub">Closed {{ $alert['closed_at'] }}</div>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ 6 + ($hasSnap ? 1 : 0) + ($canBulk ? 1 : 0) }}" class="am-empty">No alerts yet. New alerts will appear here as they are detected.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($alerts->hasPages())
            <div class="am-pagination">{{ $alerts->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</div>

{{-- Remark Modal --}}
<div class="modal fade am-modal" id="amRemarkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Remark<span class="d-none" id="amRemarkAlertId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="amRemarkOption" class="form-label fw-semibold">Action Taken</label>
                <select id="amRemarkOption" class="form-select mb-3">
                    <option value="">Select remark…</option>
                    @foreach(\App\Http\Controllers\AlertManagementController::REMARK_OPTIONS[$config['type']] as $opt)
                    <option value="{{ $opt }}">{{ $opt }}</option>
                    @endforeach
                </select>
                <div class="d-none" id="amRemarkDetails">
                    <label for="amRemarkText" class="form-label fw-semibold">Details <span class="am-sub" id="amRemarkHint">(mandatory)</span></label>
                    <textarea id="amRemarkText" class="form-control" rows="4" placeholder="Enter your remark message (max 100 words)…"></textarea>
                    <div class="invalid-feedback" id="amRemarkError">Please enter a remark.</div>
                    <div class="am-sub text-end mt-1"><span id="amWordCount">0</span> / 100 words</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="am-btn-save" id="amRemarkSave">Save Remark</button>
            </div>
        </div>
    </div>
</div>

{{-- Detection Images Gallery --}}
<div class="modal fade am-modal" id="amSnapModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detection Images<span class="d-none" id="amGalleryAlertId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3 d-none" id="amGalleryViewer">
                    <img id="amSnapImg" src="" alt="Detection" class="img-fluid rounded" style="max-height:60vh">
                    <div class="am-sub mt-1" id="amGalleryCaption"></div>
                </div>
                <div class="am-gallery" id="amGalleryGrid"></div>
                <div class="text-center am-sub py-3" id="amGalleryStatus"></div>
                <div class="text-center">
                    <button type="button" class="btn btn-light d-none" id="amGalleryMore">Load more</button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- View Remarks Modal --}}
<div class="modal fade am-modal" id="amViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Remark<span class="d-none" id="amViewAlertId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="amViewList"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@include('alert-management._ro-remark', ['kind' => 'camera'])

@include('alert-management._confirm')

{{-- Toast --}}
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;">
    <div id="amToast" class="toast align-items-center text-white bg-success border-0" role="status" aria-live="polite" aria-atomic="true" data-bs-delay="3000">
        <div class="d-flex">
            <div class="toast-body"><i class="ri-checkbox-circle-line me-1"></i> <span id="amToastMsg"></span></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<style>
.am-by-tag { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 4px; background: #dbeafe; color: #1e40af; }
.am-by-ro { background: #fef3c7; color: #b45309; }
.am-btn-close-alert { color: #475569; }
.am-btn-close-alert:hover { background: #475569; color: #fff; border-color: #475569; }
.am-snap { width: 64px; height: 48px; object-fit: cover; border-radius: 6px; cursor: pointer; border: 1px solid #e5e7eb; }
.am-snap:hover { box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.am-snap-missing { display: inline-flex; align-items: center; justify-content: center; font-size: 11px; color: #2563eb; background: #eff6ff; }
.am-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 10px; }
.am-gallery-item { margin: 0; cursor: pointer; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; background: #f9fafb; }
.am-gallery-item:hover { box-shadow: 0 2px 10px rgba(0,0,0,.15); }
.am-gallery-item img { width: 100%; height: 110px; object-fit: cover; display: block; }
.am-gallery-item figcaption { font-size: 11px; color: #6b7280; padding: 4px 6px; }
</style>
<script>
(function () {
    const modalEl = document.getElementById('amSnapModal');
    const grid    = document.getElementById('amGalleryGrid');
    const status  = document.getElementById('amGalleryStatus');
    const more    = document.getElementById('amGalleryMore');
    const viewer  = document.getElementById('amGalleryViewer');
    const big     = document.getElementById('amSnapImg');
    const caption = document.getElementById('amGalleryCaption');
    let url = null, nextPage = null, count = 0, token = 0;

    function show(item) {
        big.src = item.image;
        caption.textContent = item.at + (item.confidence == null ? '' : ` · ${item.confidence}%`);
        viewer.classList.remove('d-none');
    }

    async function load() {
        const mine = token;
        more.classList.add('d-none');
        status.textContent = '';
        try {
            const res = await fetch(`${url}?page=${nextPage}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error();
            const data = await res.json();
            if (mine !== token) return; // another alert was opened meanwhile
            data.items.forEach(item => {
                const fig = document.createElement('figure');
                fig.className = 'am-gallery-item';
                const img = Object.assign(document.createElement('img'), { src: item.image, loading: 'lazy', alt: 'Detection' });
                const cap = document.createElement('figcaption');
                cap.textContent = item.at + (item.confidence == null ? '' : ` · ${item.confidence}%`);
                fig.append(img, cap);
                fig.addEventListener('click', () => show(item));
                grid.append(fig);
                if (count++ === 0) show(item);
            });
            nextPage = data.next_page;
            // Only the big image: no "N images loaded" line, and thumbnails only when the alert has several images.
            status.textContent = count === 0 && !nextPage ? 'No images found in the detection feed for this alert.' : '';
            grid.classList.toggle('d-none', count <= 1 && !nextPage);
            more.classList.toggle('d-none', !nextPage);
        } catch (e) {
            if (mine !== token) return;
            status.textContent = 'Could not load images. Please try again.';
            more.classList.toggle('d-none', !nextPage);
        }
    }

    more.addEventListener('click', load);

    document.addEventListener('click', function (e) {
        const thumb = e.target.closest('.js-snap');
        if (!thumb) return;
        token++;
        url = thumb.dataset.galleryUrl; nextPage = 1; count = 0;
        grid.replaceChildren();
        grid.classList.add('d-none');
        viewer.classList.add('d-none');
        document.getElementById('amGalleryAlertId').textContent = thumb.dataset.alertId;
        status.textContent = '';
        more.classList.add('d-none');
        // One image per alert: show the stored snapshot only. The feed is asked only when there is no snapshot.
        const hasSnap = !!thumb.getAttribute('src');
        if (hasSnap) show({ image: thumb.src, at: 'Latest snapshot', confidence: null });
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        if (!hasSnap) load();
    });
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table      = document.getElementById('amTable');
    const pendingEl  = document.getElementById('amPendingCount');
    const ackEl      = document.getElementById('amAckCount');
    const modalEl    = document.getElementById('amRemarkModal');
    const modal      = new bootstrap.Modal(modalEl);
    const textarea   = document.getElementById('amRemarkText');
    const optionEl   = document.getElementById('amRemarkOption');
    const hintEl     = document.getElementById('amRemarkHint');
    const OTHER      = @json(\App\Http\Controllers\AlertManagementController::REMARK_OTHER);
    const alertIdEl  = document.getElementById('amRemarkAlertId');
    const viewModal  = new bootstrap.Modal(document.getElementById('amViewModal'));
    const viewIdEl   = document.getElementById('amViewAlertId');
    const viewList   = document.getElementById('amViewList');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const toastEl    = document.getElementById('amToast');
    const toast      = new bootstrap.Toast(toastEl);
    const toastMsg   = document.getElementById('amToastMsg');
    let activeRow    = null;

    function showToast(msg, isError = false) {
        toastEl.classList.toggle('bg-danger', isError);
        toastEl.classList.toggle('bg-success', !isError);
        toastMsg.textContent = msg;
        toast.show();
    }

    const MAX_WORDS  = 100;
    const wordCount  = document.getElementById('amWordCount');
    const errorEl    = document.getElementById('amRemarkError');
    const countWords = text => text.trim() ? text.trim().split(/\s+/).length : 0;

    function showRemark(row) {
        const items = [
            ['Warehouse Manager Remark', JSON.parse(row.dataset.remark || 'null')],
            ['RO Remark', JSON.parse(row.dataset.roRemark || 'null')],
        ].filter(([, r]) => r).map(([title, r]) => {
            const item = document.createElement('div');
            item.className = 'am-remark-item mb-3';
            const h = Object.assign(document.createElement('div'), { className: 'fw-semibold mb-1', textContent: title });
            const p = Object.assign(document.createElement('p'), { className: 'mb-1', textContent: r.text });
            const meta = Object.assign(document.createElement('div'), { className: 'am-sub', textContent: `${r.by} · ${r.at}` });
            item.append(h, p, meta);
            return item;
        });
        if (!items.length) return;
        viewIdEl.textContent = row.dataset.id;
        viewList.replaceChildren(...items);
        viewModal.show();
    }

    async function closeAlert(row) {
        const btn = row.querySelector('.js-close');
        if (!(await window.amConfirm(`Are you sure you want to close ${row.dataset.id}?`))) return;
        btn.disabled = true;
        let data;
        try {
            data = await post(row.dataset.closeUrl);
        } catch (e) {
            btn.disabled = false;
            showToast(e.message, true);
            return;
        }
        const st = row.querySelector('.js-status');
        if (st.textContent.trim() === 'Pending') pendingEl.textContent = parseInt(pendingEl.textContent) - 1;
        st.textContent = 'Closed';
        st.className = 'am-badge am-st-Closed js-status';
        btn.remove();
        ackEl.textContent = parseInt(ackEl.textContent) + 1;
        showToast(`${row.dataset.id} closed`);
    }

    // Resolves with the JSON body; rejects with a message that is safe to show.
    async function post(url, body = {}) {
        let response;
        try {
            response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(body),
            });
        } catch (e) {
            throw new Error('Network error. Please try again.');
        }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'Could not save. Please refresh and try again.');
        return data;
    }

    async function acknowledge(row) {
        const status = row.querySelector('.js-status');
        if (status.textContent.trim() === 'Acknowledged') return;
        const btn = row.querySelector('.js-ack');
        btn.disabled = true;
        try {
            await post(row.dataset.ackUrl);
        } catch (e) {
            showToast(e.message, true);
            return;
        } finally {
            btn.disabled = false;
        }
        status.textContent = 'Acknowledged';
        status.className = 'am-badge am-st-Acknowledged js-status';
        btn.className = 'am-btn am-btn-remark js-remark-btn';
        btn.innerHTML = '<i class="ri-chat-3-line"></i> Remark';
        pendingEl.textContent = parseInt(pendingEl.textContent) - 1;
        showToast(`${row.dataset.id} acknowledged`);
    }

    table.addEventListener('click', function (e) {
        const row = e.target.closest('tr');
        if (!row) return;

        if (e.target.closest('.js-ack')) {
            acknowledge(row);
        } else if (e.target.closest('.js-close')) {
            closeAlert(row);
        } else if (e.target.closest('.js-view-btn')) {
            showRemark(row);
        } else if (e.target.closest('.js-remark-btn')) {
            activeRow = row;
            alertIdEl.textContent = row.dataset.id;
            textarea.value = '';
            optionEl.value = '';
            optionEl.classList.remove('is-invalid');
            document.getElementById('amRemarkDetails').classList.add('d-none');
            wordCount.textContent = 0;
            wordCount.parentElement.classList.remove('text-danger');
            textarea.classList.remove('is-invalid');
            modal.show();
        }
    });

    modalEl.addEventListener('shown.bs.modal', () => optionEl.focus());

    optionEl.addEventListener('change', function () {
        optionEl.classList.remove('is-invalid');
        const isOther = optionEl.value === OTHER;
        document.getElementById('amRemarkDetails').classList.toggle('d-none', !isOther);
        textarea.classList.remove('is-invalid');
        if (isOther) {
            textarea.focus();
        } else {
            textarea.value = '';
            wordCount.textContent = 0;
        }
    });

    textarea.addEventListener('input', function () {
        const n = countWords(textarea.value);
        wordCount.textContent = n;
        wordCount.parentElement.classList.toggle('text-danger', n > MAX_WORDS);
        if (n > 0 && n <= MAX_WORDS) textarea.classList.remove('is-invalid');
    });

    document.getElementById('amRemarkSave').addEventListener('click', async function () {
        const option = optionEl.value;
        const msg = textarea.value.trim();
        const n   = countWords(msg);
        textarea.classList.remove('is-invalid');
        if (!option) {
            optionEl.classList.add('is-invalid');
            optionEl.focus();
            return;
        }
        if ((option === OTHER && !n) || n > MAX_WORDS) {
            errorEl.textContent = n ? `Remark cannot exceed ${MAX_WORDS} words.` : 'Please enter a remark for "Other".';
            textarea.classList.add('is-invalid');
            return;
        }
        this.disabled = true;
        let remark;
        try {
            const res = await post(activeRow.dataset.remarkUrl, { option, remark: msg });
            remark = res.remark;
            var newStatus = res.status || 'Closed';
        } catch (e) {
            if (option !== OTHER) { showToast(e.message, true); return; } // details box is hidden
            errorEl.textContent = e.message;
            textarea.classList.add('is-invalid');
            return;
        } finally {
            this.disabled = false;
        }
        activeRow.dataset.remark = JSON.stringify(remark);
        const st = activeRow.querySelector('.js-status');
        if (st.textContent.trim() === 'Pending' && newStatus !== 'Pending') pendingEl.textContent = parseInt(pendingEl.textContent) - 1;
        st.textContent = newStatus;
        st.className = `am-badge am-st-${newStatus} js-status`;
        if (newStatus === 'Closed') ackEl.textContent = parseInt(ackEl.textContent) + 1;
        const btn = activeRow.querySelector('.js-remark-btn');
        if (activeRow.querySelector('.js-view-btn')) {
            btn.remove();
        } else {
            btn.className = 'am-btn am-btn-view js-view-btn';
            btn.innerHTML = '<i class="ri-eye-line"></i> View';
        }

        modal.hide();
        showToast(newStatus === 'Closed' ? `Remark saved, ${activeRow.dataset.id} closed` : `Remark saved for ${activeRow.dataset.id}`);
    });

    document.getElementById('amSearch').addEventListener('input', function () {
        const q = this.value.toLowerCase();
        table.querySelectorAll('tbody tr').forEach(tr => {
            tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
});
</script>
@endpush
