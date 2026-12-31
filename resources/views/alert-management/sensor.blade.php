@extends('layout.master')

@section('title', $config['title'])

@section('content')
{{-- $canAct, $canRoRemark, $canBulk, $remarkStyle come from AlertManagementController::remarkFlags() --}}

@include('alert-management._styles')

<style>
.am-sev-severe   { background: #ffedd5; color: #c2410c; }
.am-sev-critical { background: #fee2e2; color: #b91c1c; }
.am-st-open         { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.am-st-action_taken { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
.am-st-closed       { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
.am-compartment { display: inline-flex; margin-top: 6px; background: #f3e8ff; color: #7e22ce; }
.am-filter { height: 38px; border: 1.5px solid var(--am-border); border-radius: 8px; padding: 0 12px; font-size: 13px; background: #fff; }
.am-tools { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.am-by-tag { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 4px; background: #dbeafe; color: #1e40af; }
.am-by-ro { background: #fef3c7; color: #b45309; }
.am-btn-close-alert { color: #475569; }
.am-btn-close-alert:hover { background: #475569; color: #fff; border-color: #475569; }
.am-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 18px; }
.am-fact { background: #f9fafb; border: 1px solid var(--am-border); border-radius: 8px; padding: 10px 12px; }
.am-fact .label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--am-muted); }
.am-trend { border: 1px solid var(--am-border); border-radius: 8px; padding: 10px 12px 0; margin-bottom: 18px; }
.am-trend-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--am-muted); }
.am-trend #amTrendEmpty { padding: 8px 0 12px; }
.am-fact .value { font-size: 15px; font-weight: 700; color: var(--am-text); margin-top: 2px; }
.am-option { display: flex; gap: 10px; padding: 10px 12px; border: 1px solid var(--am-border); border-radius: 8px; margin-bottom: 8px; cursor: pointer; font-size: 14px; }
.am-option input { margin-top: 3px; flex-shrink: 0; }
.am-form-error { color: #b91c1c; font-size: 13px; margin-top: 8px; }
.am-history-title { font-size: 13px; font-weight: 700; margin: 18px 0 8px; }
</style>

@php
    $statusLabels = ['open' => 'Open', 'action_taken' => 'Action Taken', 'closed' => 'Closed'];
@endphp

<div class="am-wrap">

    <div class="am-header">
        <div class="am-title">
            <div class="am-icon"><i class="{{ $config['icon'] }}"></i></div>
            <div>
                <h4>{{ $config['title'] }}</h4>
                <div class="subtitle">Alert Management &middot; Severe and Critical readings{{ \App\Http\Controllers\AlertManagementController::seesOnlyOverdue() ? ' · No action for 24+ hours' : '' }}</div>
            </div>
        </div>
        @include('alert-management._header-tools')
    </div>

    <div class="am-stats">
        @php
            $cards = [
                ['Open', $stats['open'], 'text-danger', ['status' => 'open']],
                ['Closed', $stats['closed'], 'text-success', ['status' => 'closed']],
                ['Active Severe', $stats['severe'], '', ['status' => 'active', 'level' => 'severe']],
                ['Active Critical', $stats['critical'], '', ['status' => 'active', 'level' => 'critical']],
            ];
        @endphp
        @foreach($cards as [$label, $count, $color, $query])
            @php $isActive = $status === $query['status'] && ($query['level'] ?? $level) === $level; @endphp
            @php $keep = request()->except(['status', 'level', 'page']); $q = http_build_query($isActive ? $keep : $keep + $query); @endphp
            <a href="{{ url()->current() . ($q ? '?' . $q : '') }}"
               class="am-stat am-stat-link {{ $isActive ? 'is-active' : '' }}">
                <div class="label">{{ $label }}</div><div class="value {{ $color }}">{{ $count }}</div>
            </a>
        @endforeach
    </div>

    <div class="am-table-card">
        <div class="am-table-card-header">
            <h5><i class="{{ $config['icon'] }}"></i> {{ $config['title'] }} List</h5>
            <input type="text" class="am-search" id="amSearch" placeholder="Search this page…">
        </div>
        <form method="GET" class="am-filter-bar">
            <label class="am-filter-label">Show
                <select name="per_page" class="am-filter" onchange="this.form.submit()">
                    @foreach(\App\Http\Controllers\AlertManagementController::PER_PAGE_OPTIONS as $n)
                        <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                    @endforeach
                </select> entries
            </label>
            <select name="status" class="am-filter" onchange="this.form.submit()" aria-label="Status">
                <option value="">All status</option>
                <option value="open" @selected($status === 'open')>Open</option>
                <option value="action_taken" @selected($status === 'action_taken')>Action taken</option>
                <option value="closed" @selected($status === 'closed')>Closed</option>
                <option value="active" @selected($status === 'active')>Active now</option>
            </select>
            <select name="level" class="am-filter" aria-label="Filter by severity" onchange="this.form.submit()">
                <option value="">All severities</option>
                <option value="severe" @selected($level === 'severe')>Severe</option>
                <option value="critical" @selected($level === 'critical')>Critical</option>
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
            @if(array_filter($filters) || $status || $level)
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
                        <th>Sensor</th>
                        <th>Severity</th>
                        <th>Start Time</th>
                        <th>Max Reading</th>
                        <th>Last Reading</th>
                        <th>Status</th>
                        <th>Latest Action</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($alerts as $i => $alert)
                    <tr data-id="{{ $alert['id'] }}"
                        data-show-url="{{ route('alert.management.sensor.show', $alert['db_id']) }}"
                        @if($canAct)
                        data-action-url="{{ route('alert.management.sensor.actions', $alert['db_id']) }}"
                        data-close-url="{{ route('alert.management.sensor.close', $alert['db_id']) }}"
                        @endif
                        data-ro-remark='@json($alert['ro_remark'])'>
                        @if($canRoRemark)
                        <td @class(['d-none' => !$canBulk])><input type="checkbox" class="form-check-input js-ro-check" value="{{ $alert['db_id'] }}" @disabled($alert['ro_remark'])></td>
                        @endif
                        <td>{{ $alerts->firstItem() + $i }}</td>
                        <td>
                            <span class="am-mono">{{ $alert['device'] }}</span>
                            <div class="am-sub">{{ $alert['warehouse'] }}</div>
                        </td>
                        <td><span class="am-badge am-sev-{{ $alert['level'] }}">{{ ucfirst($alert['level']) }}</span></td>
                        <td class="am-mono">{{ $alert['start_time'] }}</td>
                        <td>
                            <strong>{{ $alert['max_reading'] }}</strong>
                            <div class="am-sub">{{ $alert['max_reading_at'] }}</div>
                        </td>
                        <td>
                            <strong>{{ $alert['last_reading'] }}</strong>
                            <div class="am-sub">{{ $alert['last_reading_at'] }}</div>
                        </td>
                        <td>
                            <span class="am-badge am-st-{{ $alert['status'] }}">{{ $statusLabels[$alert['status']] }}</span>
                            @if($alert['compartment_closed'])
                                <div><span class="am-badge am-compartment">Compartment closed</span></div>
                            @endif
                            @if($alert['closed_at'])
                                <div class="am-sub">{{ $alert['closed_at'] }}</div>
                                @if($alert['auto_closed'])
                                    <div class="am-sub">Reading returned to normal</div>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if($alert['latest_action'])
                                {{ implode(', ', $alert['latest_action']['labels']) }}
                                <div class="am-sub">{{ $alert['latest_action']['by'] }} &middot; {{ $alert['latest_action']['at'] }}</div>
                            @else
                                <span class="am-sub">—</span>
                            @endif
                        </td>
                        <td>
                            <div class="am-actions">
                                @if($canRoRemark && !$alert['ro_remark'])
                                    <button type="button" class="am-btn am-btn-remark js-ro-one">
                                        <i class="ri-chat-3-line"></i> RO Remark
                                    </button>
                                @endif
                                @if($alert['status'] === 'closed' || !$canAct || $alert['ro_remark'])
                                    <button type="button" class="am-btn am-btn-view js-open-form">
                                        <i class="ri-eye-line"></i> View
                                    </button>
                                    @if($canAct && $alert['status'] !== 'closed' && $alert['can_close'])
                                        <button type="button" class="am-btn am-btn-close-alert js-close">
                                            <i class="ri-close-circle-line"></i> Close
                                        </button>
                                    @endif
                                @else
                                    <button type="button" class="am-btn am-btn-remark js-open-form">
                                        <i class="ri-chat-3-line"></i> Remark
                                    </button>
                                    @if($alert['can_close'])
                                        <button type="button" class="am-btn am-btn-close-alert js-close">
                                            <i class="ri-close-circle-line"></i> Close
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ 9 + ($canBulk ? 1 : 0) }}" class="am-empty">No alerts yet. New alerts will appear here as they are detected.</td></tr>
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
<div class="modal fade am-modal" id="amActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span id="amActionTitle">Remark</span><span class="d-none" id="amActionAlertId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="am-facts" id="amFacts"></div>
                <div class="am-trend">
                    <div class="am-trend-title">Reading trend</div>
                    <div id="amTrendChart"></div>
                    <div class="am-sub d-none" id="amTrendEmpty">No readings to plot yet.</div>
                </div>
                <div id="amActionForm">
                    <label for="amOptions" class="form-label fw-semibold">Action taken</label>
                    <select id="amOptions" class="form-select"></select>
                    <div class="am-sub mt-1 d-none" id="amOptionHelp"></div>
                    <div class="d-none" id="amRemarksWrap">
                        <label for="amRemarks" class="form-label fw-semibold mt-2">Remarks <span id="amRemarksRequired" class="text-danger">*</span></label>
                        <textarea id="amRemarks" class="form-control" rows="3" maxlength="2000" placeholder="Describe the action taken"></textarea>
                    </div>
                </div>
                <div class="am-form-error d-none" id="amFormError" role="alert"></div>
                <div id="amHistory"></div>
                <div class="am-remark-item mt-3 d-none" id="amRoRemarkBox">
                    <div class="fw-semibold mb-1">RO Remark</div>
                    <p class="mb-1" id="amRoRemarkText"></p>
                    <div class="am-sub" id="amRoRemarkMeta"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="am-btn-save" id="amActionSave">Submit Action</button>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;">
    <div id="amToast" class="toast align-items-center text-white bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="5000">
        <div class="d-flex">
            <div class="toast-body" id="amToastMsg"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

@include('alert-management._ro-remark', ['kind' => 'sensor'])
@include('alert-management._confirm')

@endsection

@push('scripts')
<script src="{{ asset('backends/assets/libs/apexcharts/apexcharts.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table      = document.getElementById('amTable');
    const modal      = new bootstrap.Modal(document.getElementById('amActionModal'));
    const titleEl    = document.getElementById('amActionTitle');
    const alertIdEl  = document.getElementById('amActionAlertId');
    const factsEl    = document.getElementById('amFacts');
    const formEl     = document.getElementById('amActionForm');
    const optionsEl  = document.getElementById('amOptions');
    const remarksEl  = document.getElementById('amRemarks');
    const requiredEl = document.getElementById('amRemarksRequired');
    const errorEl    = document.getElementById('amFormError');
    const historyEl  = document.getElementById('amHistory');
    const saveBtn    = document.getElementById('amActionSave');
    const toast      = new bootstrap.Toast(document.getElementById('amToast'));
    const toastMsg   = document.getElementById('amToastMsg');
    const csrfToken  = document.querySelector('meta[name="csrf-token"]').content;
    const unit       = @json($config['unit']);
    const canAct     = @json($canAct);
    let activeRow    = null;

    function showToast(msg) {
        document.getElementById('amToast').classList.replace('bg-success', 'bg-danger');
        toastMsg.textContent = msg;
        toast.show();
    }

    function showFormError(msg) {
        errorEl.textContent = msg;
        errorEl.classList.toggle('d-none', !msg);
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    // Resolves with the JSON body; rejects with a message that is safe to show.
    async function request(url, options = {}) {
        let response;
        try {
            response = await fetch(url, {
                ...options,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            });
        } catch (e) {
            throw new Error('Network error. Please try again.');
        }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const errors = data.errors ? Object.values(data.errors).flat() : [];
            throw new Error(errors.join(' ') || data.message || 'Something went wrong. Please refresh and try again.');
        }
        return data;
    }

    function renderFacts(form) {
        const facts = [
            ['Start Time', form.start_time],
            ['Start Reading', form.start_reading == null ? '—' : `${form.start_reading}${unit}`, form.start_time],
            ['Max Reading', `${form.max_reading}${unit}`, form.max_reading_at],
            form.end_reading == null
                ? ['End Reading', 'Still open', 'Recorded when the alert is closed']
                : ['End Reading', `${form.end_reading}${unit}`, form.end_reading_at + (form.closed_at ? ` · closed ${form.closed_at}` : '')],
            ['Current Reading', `${form.current_reading}${unit}`, form.current_is_live ? form.current_reading_at : 'Last synced reading'],
        ];
        factsEl.replaceChildren(...facts.map(([label, value, note]) => {
            const fact = el('div', 'am-fact');
            fact.append(el('div', 'label', label), el('div', 'value', value));
            if (note) fact.append(el('div', 'am-sub', note));
            return fact;
        }));
    }

    // Dropdown like the other alert pages: one action; Remarks only for "Other".
    function updateRemarksRequired() {
        const opt = optionsEl.selectedOptions[0];
        const needs = !!opt && opt.dataset.requiresRemarks === '1';
        document.getElementById('amRemarksWrap').classList.toggle('d-none', !needs);
        if (!needs) remarksEl.value = '';
        const help = document.getElementById('amOptionHelp');
        help.textContent = opt?.dataset.help || '';
        help.classList.toggle('d-none', !help.textContent);
    }

    function renderOptions(options) {
        const first = el('option', '', 'Select action taken');
        first.value = '';
        optionsEl.replaceChildren(first, ...options.map(option => {
            const o = el('option', '', option.label);
            o.value = option.code;
            o.dataset.requiresRemarks = option.requires_remarks ? '1' : '0';
            o.dataset.help = option.helper_text || '';
            return o;
        }));
        optionsEl.value = '';
        updateRemarksRequired();
    }
    optionsEl.addEventListener('change', updateRemarksRequired);

    function renderHistory(history) {
        historyEl.replaceChildren();
        if (!history.length) return;
        historyEl.append(el('div', 'am-history-title', 'Action history'));
        history.forEach(entry => {
            const item = el('div', 'am-remark-item');
            item.append(el('p', '', entry.actions.join(', ') + (entry.remarks ? `\n${entry.remarks}` : '')));
            item.append(el('div', 'am-sub', `${entry.by} · ${entry.at}`));
            historyEl.append(item);
        });
    }

    let trendChart = null;
    function renderTrend(form) {
        const points = form.trend || [];
        if (trendChart) { trendChart.destroy(); trendChart = null; }
        const empty = points.length === 0;
        document.getElementById('amTrendEmpty').classList.toggle('d-none', !empty);
        if (empty || typeof ApexCharts === 'undefined') return;

        const max = Math.max(...points.map(p => p.v));

        // X axis on half-hour marks: from the half hour before the first reading to the one after the last.
        // Long alerts keep the 30-minute grid but label every Nth mark so at most ~12 labels show.
        const HALF_HOUR = 30 * 60 * 1000;
        const xMin  = Math.floor(points[0].t / HALF_HOUR) * HALF_HOUR;
        const xMax  = Math.max(Math.ceil(points[points.length - 1].t / HALF_HOUR) * HALF_HOUR, xMin + HALF_HOUR);
        const slots = Math.round((xMax - xMin) / HALF_HOUR);
        const step  = Math.ceil(slots / 12);
        const multiDay = new Date(xMin).toDateString() !== new Date(xMax).toDateString();
        const fmtTick = t => {
            const d = new Date(t);
            const time = d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', hour12: true });
            return multiDay ? `${d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short' })} ${time}` : time;
        };
        trendChart = new ApexCharts(document.getElementById('amTrendChart'), {
            chart: { type: 'area', height: 220, toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: false } },
            series: [{ name: 'Reading', data: points.map(p => [p.t, p.v]) }],
            colors: ['#dc2626'],
            stroke: { curve: 'straight', width: 2 },
            markers: { size: points.length > 40 ? 0 : 4 },
            fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
            dataLabels: { enabled: false },
            xaxis: {
                type: 'numeric', min: xMin, max: xMax, tickAmount: Math.ceil(slots / step),
                labels: { formatter: v => fmtTick(Math.round(v / HALF_HOUR) * HALF_HOUR), rotate: -30, hideOverlappingLabels: true },
                tooltip: { enabled: false },
            },
            yaxis: { labels: { formatter: v => Math.round(v) + unit } },
            tooltip: { x: { formatter: t => new Date(t).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true }) }, y: { formatter: v => v + unit } },
            annotations: { yaxis: [{ y: max, borderColor: '#9ca3af', strokeDashArray: 4,
                label: { text: 'Max ' + max + unit, style: { background: '#6b7280', color: '#fff' } } }] },
        });
        trendChart.render();
    }

    async function openForm(row) {
        activeRow = row;
        let form;
        try {
            form = await request(row.dataset.showUrl);
        } catch (e) {
            showToast(e.message);
            return;
        }
        // Read-only viewers (RO / corporate office) get the details and history, never the form.
        const closed = form.status === 'closed' || !canAct;
        titleEl.textContent = closed ? 'Alert Details' : 'Remark';
        alertIdEl.textContent = row.dataset.id;
        renderFacts(form);
        renderOptions(closed ? [] : form.options);
        remarksEl.value = '';
        showFormError('');
        renderHistory(form.history);
        const ro = JSON.parse(row.dataset.roRemark || 'null');
        document.getElementById('amRoRemarkBox').classList.toggle('d-none', !ro);
        if (ro) {
            document.getElementById('amRoRemarkText').textContent = ro.text;
            document.getElementById('amRoRemarkMeta').textContent = `${ro.by} · ${ro.at}`;
        }
        formEl.classList.toggle('d-none', closed);
        saveBtn.classList.toggle('d-none', closed);
        modal.show();
        // Render after the modal is visible so the chart can measure its width.
        document.getElementById('amActionModal').addEventListener('shown.bs.modal', () => renderTrend(form), { once: true });
    }

    saveBtn.addEventListener('click', async function () {
        const codes = optionsEl.value ? [optionsEl.value] : [];
        showFormError('');
        if (!codes.length) { showFormError('Select the action taken.'); return; }
        if (optionsEl.selectedOptions[0].dataset.requiresRemarks === '1' && !remarksEl.value.trim()) { showFormError('Please write the remarks for "Other".'); return; }
        saveBtn.disabled = true;
        try {
            await request(activeRow.dataset.actionUrl, {
                method: 'POST',
                body: JSON.stringify({ action_codes: codes, remarks: remarksEl.value.trim() || null }),
            });
            window.location.reload();
        } catch (e) {
            showFormError(e.message);
            saveBtn.disabled = false;
        }
    });

    table.addEventListener('click', async function (e) {
        const row = e.target.closest('tr');
        if (!row) return;

        if (e.target.closest('.js-open-form')) {
            openForm(row);
        } else if (e.target.closest('.js-close')) {
            if (!(await window.amConfirm(`Are you sure you want to close ${row.dataset.id}?`))) return;
            try {
                await request(row.dataset.closeUrl, { method: 'POST', body: '{}' });
                window.location.reload();
            } catch (err) {
                showToast(err.message);
            }
        }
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
