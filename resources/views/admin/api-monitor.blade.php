@extends('layout.master')

@section('title', 'Monitor')

@section('content')
<style>
    .mon-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px; }
    .mon-head h4 { margin: 0; font-weight: 600; }
    .mon-live { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: #16a34a; font-weight: 600; }
    .mon-live i { width: 8px; height: 8px; border-radius: 50%; background: #16a34a; animation: monPulse 1.5s infinite; }
    .mon-live.paused { color: #94a3b8; } .mon-live.paused i { background: #94a3b8; animation: none; }
    .mon-live.err { color: #dc2626; } .mon-live.err i { background: #dc2626; }
    @keyframes monPulse { 0%,100% { opacity: 1 } 50% { opacity: .3 } }
    .mon-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .mon-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; display: flex; gap: 12px; align-items: center; min-width: 0; }
    .mon-card .ic { width: 40px; height: 40px; border-radius: 10px; display: grid; place-items: center; font-size: 19px; flex-shrink: 0; }
    .mon-card .v { font-size: 20px; font-weight: 700; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mon-card .l { font-size: 12px; color: #64748b; }
    .mon-card .sub { font-size: 11px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mon-panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; margin-bottom: 16px; }
    .mon-panel h6 { font-weight: 600; margin-bottom: 12px; }
    .mon-chart { position: relative; height: 240px; }
    .mon-table { font-size: 12.5px; }
    .mon-table th { font-size: 11px; text-transform: uppercase; letter-spacing: .03em; color: #64748b; font-weight: 600; white-space: nowrap; cursor: pointer; user-select: none; }
    .mon-table td { vertical-align: middle; }
    .mon-api { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all; }
    .mon-m { font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; background: #eef2ff; color: #4338ca; }
    .mon-st { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 20px; white-space: nowrap; }
    .mon-st-ok { background: #dcfce7; color: #166534; } .mon-st-slow { background: #fef3c7; color: #92400e; }
    .mon-st-bad { background: #ffedd5; color: #9a3412; } .mon-st-failed { background: #fee2e2; color: #991b1b; }
    .mon-st-timeout { background: #fce7f3; color: #9d174d; } .mon-st-none { background: #f1f5f9; color: #64748b; }
    .mon-tabs .nav-link { font-weight: 600; font-size: 13px; }
    .mon-tabs .badge { font-size: 10px; }
    .mon-tag { font-size: 10px; color: #64748b; background: #f1f5f9; border-radius: 4px; padding: 1px 5px; margin-left: 4px; }
    .mon-err { color: #b91c1c; font-size: 11.5px; }
    .mon-row-err { cursor: pointer; }
    .mon-empty { text-align: center; color: #94a3b8; padding: 24px; }
    .mon-num { font-variant-numeric: tabular-nums; text-align: right; }
    pre.mon-excerpt { white-space: pre-wrap; word-break: break-all; font-size: 11.5px; background: #f8fafc; padding: 10px; border-radius: 8px; max-height: 300px; overflow: auto; }
</style>

<div class="mon-head">
    <div>
        <h4><i class="ri-pulse-line text-success"></i> Monitor</h4>
        <div class="text-muted small">Real traffic only: server requests, third-party calls and browser errors. Updates every 3 seconds.</div>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <span class="mon-live" id="monLive"><i></i> <span>Live</span></span>
        <div class="btn-group btn-group-sm" role="group" aria-label="Range">
            @foreach (['15m' => '15 min', '1h' => '1 hr', '24h' => '24 hr'] as $k => $l)
                <button type="button" class="btn btn-outline-primary js-range {{ $k === '15m' ? 'active' : '' }}" data-range="{{ $k }}">{{ $l }}</button>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm btn-light" id="monPause" title="Pause auto refresh"><i class="ri-pause-line"></i></button>
    </div>
</div>

<div class="mon-cards">
    @foreach ([
        ['total', 'ri-exchange-line', 'primary', 'Total requests'],
        ['avg', 'ri-timer-line', 'info', 'Avg time'],
        ['errors', 'ri-error-warning-line', 'danger', 'API errors'],
        ['breaks', 'ri-bug-line', 'warning', 'Page breaks'],
        ['dash', 'ri-dashboard-3-line', 'success', 'Dashboard load time'],
        ['slowest', 'ri-turtle-line', 'secondary', 'Slowest API'],
    ] as [$id, $ic, $c, $l])
        <div class="mon-card">
            <div class="ic bg-{{ $c }} bg-opacity-10 text-{{ $c }}"><i class="{{ $ic }}"></i></div>
            <div style="min-width:0">
                <div class="v" id="mc-{{ $id }}">—</div>
                <div class="l">{{ $l }}</div>
                <div class="sub" id="mc-{{ $id }}-sub"></div>
            </div>
        </div>
    @endforeach
</div>

<div class="mon-panel">
    <h6>Response time trend <span class="text-muted small fw-normal">· avg and max per interval · dashed line = slow ({{ $slowMs }} ms)</span></h6>
    <div class="mon-chart"><canvas id="monChart"></canvas></div>
</div>

<div class="mon-panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <ul class="nav nav-tabs mon-tabs border-0" role="tablist">
            @foreach (['all' => 'All', 'dashboard' => 'Dashboard APIs', 'other' => 'Other APIs', 'third' => 'Third Party'] as $k => $l)
                <li class="nav-item"><button class="nav-link js-tab {{ $k === 'all' ? 'active' : '' }}" data-tab="{{ $k }}" type="button">{{ $l }} <span class="badge bg-light text-dark" id="tc-{{ $k }}">0</span></button></li>
            @endforeach
        </ul>
        <div class="d-flex gap-2">
            <select class="form-select form-select-sm" id="monState" style="width:auto">
                <option value="">All status</option>
                <option value="problem">Problems only</option>
                <option value="ok">OK</option><option value="slow">Slow</option><option value="bad">Bad response</option>
                <option value="failed">Failed</option><option value="timeout">Timeout</option><option value="none">No calls yet</option>
            </select>
            <input type="search" class="form-control form-control-sm" id="monSearch" placeholder="Search API…" style="width:200px">
            <button type="button" class="btn btn-sm btn-primary text-nowrap" id="monCallAll" title="Calls the APIs not called yet; when every API has been called, calls them all again"><i class="ri-play-list-2-line"></i> <span id="monCallAllT">Call all not called</span> <span class="badge bg-light text-dark" id="monCallAllN">0</span></button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mon-table mb-0">
            <thead><tr>
                <th data-sort="api">API</th><th data-sort="method">Method</th><th class="mon-num" data-sort="calls">Calls</th>
                <th class="mon-num" data-sort="avg_ms">Avg</th><th class="mon-num" data-sort="max_ms">Max</th><th class="mon-num" data-sort="errors">Errors</th>
                <th data-sort="last_status">Last status</th><th data-sort="last_called">Last called</th><th data-sort="state">Status</th><th></th>
            </tr></thead>
            <tbody id="monRows"><tr><td colspan="10" class="mon-empty">Loading…</td></tr></tbody>
        </table>
    </div>
</div>

<div class="mon-panel">
    <h6>Break log <span class="text-muted small fw-normal">· JS errors, unhandled promises and failed calls from users' browsers</span></h6>
    <div class="table-responsive">
        <table class="table table-sm mon-table mb-0">
            <thead><tr><th>Time</th><th>Page</th><th>Action</th><th>API</th><th>Status</th><th>Error message</th></tr></thead>
            <tbody id="monBreaks"><tr><td colspan="6" class="mon-empty">Loading…</td></tr></tbody>
        </table>
    </div>
</div>

{{-- Details of the last error of an API --}}
<div class="modal fade" id="monDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h6 class="modal-title mon-api" id="monDetailTitle"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body" id="monDetailBody"></div>
    </div></div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function () {
    const DATA_URL = @json(route('monitor.data'));
    const CALL_URL = @json(route('monitor.call'));
    const CSRF = @json(csrf_token());
    const calling = new Set(), results = {};
    let callAllRunning = false;
    const LABEL = { ok: 'OK', slow: 'Slow', bad: 'Bad response', failed: 'Failed', timeout: 'Timeout', none: 'No calls yet' };
    let range = '15m', tab = 'all', paused = false, busy = false, rows = [], sort = { key: null, dir: -1 }, chart = null, slowMs = {{ $slowMs }};
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const ms = v => v == null ? '—' : (v >= 1000 ? (v / 1000).toFixed(2) + ' s' : v + ' ms');
    const ago = iso => {
        if (!iso) return '—';
        const s = Math.max(0, Math.round((Date.now() - new Date(iso)) / 1000));
        return s < 60 ? s + 's ago' : s < 3600 ? Math.floor(s / 60) + 'm ago' : s < 86400 ? Math.floor(s / 3600) + 'h ago' : Math.floor(s / 86400) + 'd ago';
    };
    const time = iso => new Date(iso).toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit' });

    function inTab(r, t) {
        if (t === 'dashboard') return r.dashboard;
        if (t === 'third') return r.third;
        if (t === 'other') return !r.third && !r.dashboard;
        return true;
    }

    const keyOf = r => r.method + ' ' + r.api;
    function callCell(r) {
        if (!r.callable) return '';
        const k = keyOf(r), res = results[k];
        const btn = calling.has(k)
            ? '<button class="btn btn-xs btn-light py-0 px-2" disabled><span class="spinner-border spinner-border-sm"></span></button>'
            : `<button class="btn btn-xs btn-outline-primary py-0 px-2 js-call" data-k="${esc(k)}" title="Call this API now"><i class="ri-play-line"></i> Call</button>`;
        const out = res ? ` <span class="small ${res.ok ? 'text-success' : 'text-danger'}" title="${esc(res.message || '')}">${res.status ?? 'error'} · ${ms(res.ms)}</span>` : '';
        return btn + out;
    }
    function pendingList() {
        return rows.filter(r => r.callable && r.state === 'none' && inTab(r, tab));
    }
    // Not called ones first; when none is left, every callable API in this tab (call again).
    function callAllList() {
        const p = pendingList();
        return p.length ? p : rows.filter(r => r.callable && inTab(r, tab));
    }
    async function callApi(r) {
        const k = keyOf(r);
        if (calling.has(k)) return;
        calling.add(k); renderRows();
        try {
            const res = await fetch(CALL_URL, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ method: r.method, api: r.api }) });
            const d = await res.json().catch(() => ({}));
            results[k] = res.ok ? d : { ok: false, status: res.status, message: d.message || 'HTTP ' + res.status };
        } catch (e) {
            results[k] = { ok: false, status: null, message: e.message };
        } finally { calling.delete(k); renderRows(); }
    }

    function renderRows() {
        ['all', 'dashboard', 'other', 'third'].forEach(t => $('tc-' + t).textContent = rows.filter(r => inTab(r, t)).length);
        const toCall = callAllList();
        $('monCallAllT').textContent = pendingList().length ? 'Call all not called' : 'Call all again';
        $('monCallAllN').textContent = toCall.length;
        $('monCallAll').disabled = callAllRunning || !toCall.length;
        const q = $('monSearch').value.toLowerCase(), st = $('monState').value;
        let list = rows.filter(r => inTab(r, tab)
            && (!q || (r.api + ' ' + (r.service || '')).toLowerCase().includes(q))
            && (!st || (st === 'problem' ? ['slow', 'bad', 'failed', 'timeout'].includes(r.state) : r.state === st)));
        if (sort.key) {
            list = list.slice().sort((a, b) => {
                const x = a[sort.key] ?? -1, y = b[sort.key] ?? -1;
                return (x > y ? 1 : x < y ? -1 : 0) * sort.dir;
            });
        }
        $('monRows').innerHTML = list.length ? list.map((r, i) => `
            <tr class="${r.last_error || r.excerpt ? 'mon-row-err' : ''}" data-i="${rows.indexOf(r)}">
                <td><div class="mon-api">${esc(r.api)}${r.dashboard ? '<span class="mon-tag">dashboard</span>' : ''}${r.source === 'browser' ? '<span class="mon-tag">browser</span>' : r.source === 'console' ? '<span class="mon-tag">scheduler</span>' : r.source === 'monitor' ? '<span class="mon-tag">manual</span>' : ''}</div>
                    ${r.service ? `<div class="text-muted" style="font-size:11px">${esc(r.service)}</div>` : ''}
                    ${r.last_error ? `<div class="mon-err">${esc(r.last_error)}</div>` : ''}</td>
                <td><span class="mon-m">${esc(r.method)}</span></td>
                <td class="mon-num">${r.calls}</td>
                <td class="mon-num ${r.avg_ms > slowMs ? 'text-warning fw-bold' : ''}">${ms(r.avg_ms)}</td>
                <td class="mon-num">${ms(r.max_ms)}</td>
                <td class="mon-num ${r.errors ? 'text-danger fw-bold' : ''}">${r.errors}</td>
                <td>${r.last_status ?? (r.calls ? '<span class="text-danger">no response</span>' : '—')}</td>
                <td title="${r.last_called ? esc(time(r.last_called)) : ''}">${ago(r.last_called)}</td>
                <td><span class="mon-st mon-st-${r.state}">${LABEL[r.state]}</span></td>
                <td class="text-nowrap">${callCell(r)}</td>
            </tr>`).join('') : '<tr><td colspan="10" class="mon-empty">Nothing here for this filter.</td></tr>';
    }

    function renderBreaks(list) {
        $('monBreaks').innerHTML = list.length ? list.map(b => `
            <tr>
                <td class="text-nowrap">${esc(time(b.at))}</td>
                <td class="mon-api">${esc(b.page)}</td>
                <td>${esc(b.action || '—')}</td>
                <td class="mon-api">${esc(b.api || '—')}</td>
                <td>${b.status ?? '—'}</td>
                <td class="mon-err"><span class="mon-tag">${esc(b.type)}</span> ${esc(b.message)}</td>
            </tr>`).join('') : '<tr><td colspan="6" class="mon-empty">No page breaks in this range. 🎉</td></tr>';
    }

    function renderCards(c) {
        $('mc-total').textContent = c.total.toLocaleString('en-IN');
        $('mc-avg').textContent = ms(c.avg_ms);
        $('mc-avg').className = 'v' + (c.avg_ms > slowMs ? ' text-warning' : '');
        $('mc-errors').textContent = c.errors;
        $('mc-errors').className = 'v' + (c.errors ? ' text-danger' : '');
        $('mc-errors-sub').textContent = c.total ? ((c.errors / c.total) * 100).toFixed(1) + '% of requests' : '';
        $('mc-breaks').textContent = c.breaks;
        $('mc-breaks').className = 'v' + (c.breaks ? ' text-warning' : '');
        $('mc-dash').textContent = c.dash_load == null ? 'No data' : ms(c.dash_load);
        $('mc-dash-sub').textContent = c.dash_load == null ? 'open the dashboard once' : 'avg full page load';
        $('mc-slowest').textContent = c.slowest ? ms(c.slowest.avg_ms) : '—';
        $('mc-slowest-sub').textContent = c.slowest ? c.slowest.api : '';
        $('mc-slowest-sub').title = c.slowest ? c.slowest.api : '';
    }

    function renderChart(trend) {
        const labels = trend.map(p => new Date(p.t).toLocaleTimeString('en-IN', range === '24h' ? { hour: '2-digit', minute: '2-digit' } : { hour: '2-digit', minute: '2-digit', second: range === '15m' ? '2-digit' : undefined }));
        const avg = trend.map(p => p.avg), max = trend.map(p => p.max), slow = trend.map(() => slowMs);
        if (!chart) {
            chart = new Chart($('monChart'), {
                type: 'line',
                data: { labels, datasets: [
                    { label: 'Avg (ms)', data: avg, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,.08)', fill: true, tension: .3, pointRadius: 2 },
                    { label: 'Max (ms)', data: max, borderColor: '#f59e0b', borderWidth: 1.5, tension: .3, pointRadius: 0 },
                    { label: 'Slow (' + slowMs + ' ms)', data: slow, borderColor: '#dc2626', borderDash: [6, 4], borderWidth: 1.5, pointRadius: 0, fill: false },
                ] },
                options: { animation: false, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                    scales: { y: { beginAtZero: true, title: { display: true, text: 'ms' } }, x: { ticks: { maxTicksLimit: 12 } } },
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } } },
            });
        } else {
            chart.data.labels = labels;
            chart.data.datasets[0].data = avg; chart.data.datasets[1].data = max; chart.data.datasets[2].data = slow;
            chart.update('none');
        }
    }

    async function load() {
        if (busy || paused || document.hidden) return;
        busy = true;
        try {
            const res = await fetch(DATA_URL + '?range=' + range, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = await res.json();
            slowMs = d.slowMs; rows = d.rows;
            renderCards(d.cards); renderChart(d.trend); renderRows(); renderBreaks(d.breaks);
            $('monLive').className = 'mon-live'; $('monLive').lastElementChild.textContent = 'Live · ' + new Date().toLocaleTimeString('en-IN');
        } catch (e) {
            $('monLive').className = 'mon-live err'; $('monLive').lastElementChild.textContent = 'Update failed (' + e.message + ')';
        } finally { busy = false; }
    }

    document.querySelectorAll('.js-range').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('.js-range').forEach(x => x.classList.toggle('active', x === b));
        range = b.dataset.range;
        if (chart) { chart.destroy(); chart = null; }
        load();
    }));
    document.querySelectorAll('.js-tab').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('.js-tab').forEach(x => x.classList.toggle('active', x === b));
        tab = b.dataset.tab; renderRows();
    }));
    document.querySelectorAll('.mon-table th[data-sort]').forEach(th => th.addEventListener('click', () => {
        sort = { key: th.dataset.sort, dir: sort.key === th.dataset.sort ? -sort.dir : -1 }; renderRows();
    }));
    $('monSearch').addEventListener('input', renderRows);
    $('monState').addEventListener('change', renderRows);
    $('monPause').addEventListener('click', function () {
        paused = !paused;
        this.innerHTML = paused ? '<i class="ri-play-line"></i>' : '<i class="ri-pause-line"></i>';
        $('monLive').className = 'mon-live' + (paused ? ' paused' : '');
        $('monLive').lastElementChild.textContent = paused ? 'Paused' : 'Live';
        if (!paused) load();
    });
    $('monCallAll').addEventListener('click', async function () {
        const list = callAllList();
        if (!list.length || !confirm('Call ' + list.length + ' API(s) now? They run one by one (max 3 at a time).')) return;
        callAllRunning = true; renderRows();
        const queue = list.slice();
        const worker = async () => { while (queue.length) await callApi(queue.shift()); };
        await Promise.all([worker(), worker(), worker()]);
        callAllRunning = false; renderRows(); load();
    });
    $('monRows').addEventListener('click', e => {
        const b = e.target.closest('.js-call');
        if (b) {
            e.stopPropagation();
            const r = rows.find(x => keyOf(x) === b.dataset.k);
            if (r) callApi(r).then(load);
            return;
        }
        const tr = e.target.closest('tr.mon-row-err'); if (!tr) return;
        const r = rows[+tr.dataset.i];
        $('monDetailTitle').textContent = r.method + ' ' + r.api;
        $('monDetailBody').innerHTML = `<div class="mb-2"><b>Last status:</b> ${r.last_status ?? 'no response'} · <b>Called:</b> ${r.last_called ? esc(time(r.last_called)) : '—'}</div>`
            + (r.last_error ? `<div class="mon-err mb-2">${esc(r.last_error)}</div>` : '')
            + (r.excerpt ? `<div class="small text-muted mb-1">Response (masked, max 1000 characters)</div><pre class="mon-excerpt">${esc(r.excerpt)}</pre>` : '<div class="text-muted small">No response body saved (only failed responses keep an excerpt).</div>');
        bootstrap.Modal.getOrCreateInstance($('monDetail')).show();
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });

    load();
    setInterval(load, 3000);
})();
</script>
@endpush
