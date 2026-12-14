@extends('layout.master')
@section('title', 'NMS - ' . $region)
@section('content')
@include('nms.partials.styles')

<style>
@import url('https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600;700&display=swap');

/* Tokens shared with the NMS dashboard, regions, warehouses and warehouse-detail pages */
.nd {
    --navy:#123152; --navy-2:#1B4C7A; --navy-3:#0E3457;
    --paper:#F5F4F1; --paper-2:#ECEAE5; --line:#DCD8D0;
    --ok:#1FA75E;   --ok-soft:#DFF3E7;   --ok-ink:#155C34;
    --warn:#F0A63A; --warn-soft:#FDEDD3; --warn-ink:#8A5A0B;
    --bad:#E5484D;  --bad-soft:#FBE1E1;  --bad-ink:#96262A;
    --hazard:#FFB020;
    --hi:#14171C; --mid:#5B6470; --low:#8A9099;
    font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
    color:var(--hi);
}
.nd * { box-sizing:border-box; }
.nd .num { font-family:'IBM Plex Mono',monospace; font-variant-numeric:tabular-nums; }
.nd a { color:inherit; }
.nd a:focus-visible, .nd button:focus-visible, .nd input:focus-visible {
    outline:2px solid var(--hazard); outline-offset:2px; border-radius:6px;
}

/* Breadcrumb */
.nd-crumbs { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px; font-size:13px; }
.nd-crumbs nav { display:flex; align-items:center; gap:6px; color:var(--mid); }
.nd-crumbs nav a { color:var(--navy-2); font-weight:600; text-decoration:none; }
.nd-crumbs nav a:hover { text-decoration:underline; }
.nd-crumbs nav [aria-current] { color:var(--hi); font-weight:600; }
.nd-back { display:inline-flex; align-items:center; gap:5px; padding:6px 12px; border:1px solid var(--line); border-radius:8px;
    background:#fff; font-size:12.5px; font-weight:600; color:var(--mid); text-decoration:none; }
.nd-back:hover { border-color:#B9B3A8; color:var(--hi); }

/* ── Hero ───────────────────────────────────────────── */
.nd-hero {
    background:linear-gradient(135deg,var(--navy) 0%,var(--navy-2) 58%,var(--navy-3) 100%);
    border-radius:14px; color:#fff; padding:24px 26px 22px; margin-bottom:20px;
    box-shadow:0 10px 28px rgba(18,49,82,.25);
}
.nd-hero-top { display:flex; align-items:flex-end; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:22px; }
.nd .nd-title { font-family:'Oswald',sans-serif; font-weight:500; font-size:26px; line-height:1.1; margin:0; letter-spacing:.01em; color:#fff; }
.nd-meta { font-size:13px; color:rgba(255,255,255,.62); margin-top:6px; }
.nd-overall { display:flex; align-items:center; gap:14px; }
.nd-overall-pct { font-size:38px; font-weight:700; line-height:1; }
.nd-overall-lbl { font-size:12.5px; line-height:1.35; color:rgba(255,255,255,.7); max-width:120px; }
.nd-refresh {
    display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,.1);
    border:1px solid rgba(255,255,255,.22); color:#fff; border-radius:8px;
    padding:7px 12px; font-size:12.5px; font-weight:600; cursor:pointer;
}
.nd-refresh:hover { background:rgba(255,255,255,.18); }
.nd-refresh.is-busy i { animation:ndSpin 1s linear infinite; }
@keyframes ndSpin { to { transform:rotate(360deg); } }

.nd-reads { display:grid; grid-template-columns:repeat(5,1fr); gap:1px; background:rgba(255,255,255,.12);
    border-radius:10px; overflow:hidden; }
.nd-read { background:rgba(9,30,52,.55); padding:14px 16px 13px; }
.nd-read-name { display:flex; align-items:center; gap:7px; font-size:12.5px; font-weight:600; color:rgba(255,255,255,.78); }
.nd-read-name i { font-size:15px; color:var(--hazard); }
.nd-read-num { margin:9px 0 8px; display:flex; align-items:baseline; gap:6px; }
.nd-read-num b { font-size:25px; font-weight:700; line-height:1; }
.nd-read-num span { font-size:13px; color:rgba(255,255,255,.55); }
.nd-read-num .txt { font-family:'Inter',sans-serif; }
.nd-read-bar { display:flex; height:5px; border-radius:3px; background:rgba(255,255,255,.14); overflow:hidden; }
.nd-read-bar i { display:block; height:100%; transition:width .6s ease; }
.nd-read-foot { font-size:11.5px; margin-top:7px; color:rgba(255,255,255,.6); }
.nd-read-foot b { color:#FF9EA1; font-weight:600; }
.nd-hero-err { background:rgba(229,72,77,.18); border:1px solid rgba(229,72,77,.45); border-radius:8px;
    padding:10px 14px; font-size:13px; margin-top:14px; display:none; }

/* ── Warehouse table ───────────────────────────────── */
.nd-panel { min-width:0; background:#fff; border:1px solid var(--line); border-radius:10px; overflow:hidden; margin-bottom:18px; }
.nd-panel-h { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
    padding:14px 18px; border-bottom:1px solid var(--paper-2); }
.nd .nd-h { font-family:'Oswald',sans-serif; font-weight:500; font-size:17px; margin:0; letter-spacing:.01em; color:var(--hi); }
.nd-h small { font-family:'Inter',sans-serif; font-size:12.5px; font-weight:500; color:var(--low); margin-left:8px; }
.nd-tools { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.nd-chip { display:inline-flex; align-items:center; gap:6px; border:1px solid var(--line); background:#fff; color:var(--mid);
    border-radius:999px; padding:5px 11px; font-size:12px; font-weight:600; cursor:pointer; }
.nd-chip:hover { border-color:#B9B3A8; }
.nd-chip[aria-pressed="true"] { background:var(--navy); border-color:var(--navy); color:#fff; }
.nd-chip .cnt { font-variant-numeric:tabular-nums; opacity:.75; }
.nd-chip .dot { width:8px; height:8px; border-radius:50%; }
.nd-search { border:1px solid var(--line); border-radius:8px; padding:6px 10px; font-size:12.5px; background:#fff; color:var(--hi); width:200px; }

.nd-wrap { overflow-x:auto; }
.nd-tbl { width:100%; min-width:980px; border-collapse:collapse; font-size:13px; }
.nd-tbl th { background:#FAF9F6; text-align:left; font-size:11.5px; font-weight:600; color:var(--mid);
    padding:0; border-bottom:1px solid var(--line); white-space:nowrap; }
.nd-tbl th > span { display:block; padding:9px 16px; }
.nd-tbl th.r, .nd-tbl td.r { text-align:right; }
.nd-sort { all:unset; box-sizing:border-box; display:flex; align-items:center; gap:4px; width:100%; padding:9px 16px; cursor:pointer; }
.nd-tbl th.r .nd-sort { justify-content:flex-end; }
.nd-sort:hover { color:var(--hi); }
.nd-sort i { font-size:13px; opacity:.35; }
.nd-sort[data-active] i { opacity:1; color:var(--navy-2); }
.nd-sort:focus-visible { outline:2px solid var(--hazard); outline-offset:-2px; }
.nd-tbl td { padding:12px 16px; border-bottom:1px solid var(--paper-2); vertical-align:middle; }
.nd-tbl tbody tr { cursor:pointer; }
.nd-tbl tbody tr:hover { background:#FAF9F6; }
.nd-tbl tbody tr:last-child td { border-bottom:none; }
.nd-wh-name { font-weight:600; font-size:14px; text-decoration:none; }
.nd-wh-name:hover { text-decoration:underline; }

.nd-dev { display:inline-flex; align-items:center; gap:6px; font-size:12.5px; white-space:nowrap; }
.nd-dev::before { content:''; width:8px; height:8px; border-radius:50%; background:var(--line); }
.nd-dev.d-ok::before   { background:var(--ok); }
.nd-dev.d-warn::before { background:var(--warn); }
.nd-dev.d-bad::before  { background:var(--bad); }
.nd-dev.d-none { color:var(--low); }

.nd-cam { display:flex; align-items:center; gap:8px; justify-content:flex-end; }
.nd-cam-bar { width:56px; height:5px; border-radius:3px; background:var(--paper-2); overflow:hidden; }
.nd-cam-bar i { display:block; height:100%; }
.nd-iot { display:flex; gap:4px; flex-wrap:wrap; }
.nd-iot span { font-size:11.5px; font-weight:600; padding:2px 7px; border-radius:5px; white-space:nowrap; }
.nd-iot .co2 { background:#EAF1FF; color:#1E4A99; }
.nd-iot .ph3 { background:#F1EBFB; color:#5B2BB5; }
.nd-status { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; padding:3px 9px; border-radius:999px; white-space:nowrap; }
.nd-status::before { content:''; width:7px; height:7px; border-radius:50%; }
.s-ok   { background:var(--ok-soft);   color:var(--ok-ink); }   .s-ok::before   { background:var(--ok); }
.s-warn { background:var(--warn-soft); color:var(--warn-ink); } .s-warn::before { background:var(--warn); }
.s-bad  { background:var(--bad-soft);  color:var(--bad-ink); }  .s-bad::before  { background:var(--bad); }
.s-none { background:var(--paper);     color:var(--mid); }      .s-none::before { background:var(--line); }
.b-ok { background:var(--ok); } .b-warn { background:var(--warn); } .b-bad { background:var(--bad); }
.nd-muted { color:var(--low); }

.nd-empty { padding:34px 18px; text-align:center; color:var(--mid); font-size:13px; }
.nd-empty a { color:var(--navy-2); font-weight:600; }
.nd-skel { display:block; height:14px; border-radius:4px; margin:14px 18px;
    background:linear-gradient(90deg,#F1EFEA 25%,#E6E3DC 50%,#F1EFEA 75%); background-size:400px 100%;
    animation:ndShimmer 1.4s infinite; }
.nd-tbl td .nd-skel { margin:0; width:60px; height:12px; }
.nd-hero .nd-skel { margin:0; height:25px; width:70%; background:linear-gradient(90deg,rgba(255,255,255,.08) 25%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.08) 75%); background-size:400px 100%; }
@keyframes ndShimmer { 0%{background-position:-400px 0} 100%{background-position:400px 0} }

@media (max-width:1200px) { .nd-reads { grid-template-columns:repeat(3,1fr); } }
@media (max-width:640px) {
    .nd-hero { padding:20px 16px; }
    .nd-reads { grid-template-columns:repeat(2,1fr); }
    .nd-search { width:100%; }
}
@media (prefers-reduced-motion:reduce) {
    .nd *, .nd *::before { animation:none !important; transition:none !important; }
}
</style>

<div class="nms nd">
@include('nms.partials.nav')

@php $isRO = auth()->user()->hasRole('region_officer'); @endphp
@if(!$isRO)
<div class="nd-crumbs">
    <nav aria-label="Breadcrumb">
        <a href="{{ route('nms.pages.regions') }}">Regions</a>
        <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
        <span aria-current="page">{{ $region }}</span>
    </nav>
    <a class="nd-back" href="{{ route('nms.pages.regions') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> All regions</a>
</div>
@endif

<section class="nd-hero" aria-labelledby="ndTitle">
    <div class="nd-hero-top">
        <div>
            <h1 class="nd-title" id="ndTitle">{{ $region }} region</h1>
            <div class="nd-meta" id="ndMeta">Loading warehouses…</div>
        </div>
        <div class="nd-overall">
            <div class="nd-overall-pct num" id="ndOverall">—</div>
            <div class="nd-overall-lbl">of NVRs, BTS and workstations online</div>
            <button type="button" class="nd-refresh" id="ndRefresh" onclick="load()">
                <i class="ri-refresh-line" aria-hidden="true"></i> Refresh
            </button>
        </div>
    </div>
    <div class="nd-reads" id="ndReads">
        @foreach (['Warehouse health','NVR','BTS','Workstation','CPE clients'] as $r)
            <div class="nd-read"><div class="nd-read-name">{{ $r }}</div><div class="nd-read-num"><span class="nd-skel"></span></div></div>
        @endforeach
    </div>
    <div class="nd-hero-err" id="ndErr" role="alert"></div>
</section>

<section class="nd-panel" aria-labelledby="ndListH">
    <div class="nd-panel-h">
        <h2 class="nd-h" id="ndListH">Warehouses in {{ $region }} <small id="ndCount"></small></h2>
        <div class="nd-tools">
            <div class="nd-tools" id="ndChips" role="group" aria-label="Filter by status"></div>
            <input type="search" class="nd-search" id="ndSearch" placeholder="Search warehouse" aria-label="Search warehouses" oninput="render()">
        </div>
    </div>
    <div class="nd-wrap">
        <table class="nd-tbl">
            <thead>
                <tr>
                    <th scope="col"><button type="button" class="nd-sort" data-key="warehouse_name">Warehouse <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col"><span>NVR</span></th>
                    <th scope="col"><span>BTS</span></th>
                    <th scope="col"><span>Workstation</span></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="clients">CPE clients <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="camPct">Cameras online <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col"><span>IoT sensors</span></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="pct">Uptime <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col"><span>Status</span></th>
                </tr>
            </thead>
            <tbody id="ndTbl">
                <tr><td colspan="9"><span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span></td></tr>
            </tbody>
        </table>
    </div>
</section>
</div>

<span id="whDetailBase" style="display:none">{{ route('nms.pages.warehouse.detail', '') }}</span>

@include('nms.partials.primary-merge')
<script>
const NMS     = @json(rtrim($nmsBase, '/'));
const REGION  = @json($region);
const WH_BASE = document.getElementById('whDetailBase').textContent.trim();
const GAS_API = 'https://co2ph3master.agiletech.net.in/api';
const IOT_MAP = @json($iotIdMap); // { nms_warehouse_id: iot_location_id }

const el   = id => document.getElementById(id);
const fN   = n => new Intl.NumberFormat('en-IN').format(Math.round(n || 0));
const esc  = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const pct  = (a, b) => b > 0 ? Math.round(a / b * 100) : 0;
const sum  = (arr, k) => arr.reduce((s, w) => s + (Number(w[k]) || 0), 0);
// Status follows device uptime (NVR + BTS + workstation): Healthy ≥ 80%, Partial ≥ 50%, Down below that
const STATUS = { ok: 'Healthy', warn: 'Partial', bad: 'Down', none: 'No devices' };
const tone   = p => p >= 80 ? 'ok' : p >= 50 ? 'warn' : 'bad';
const whUrl  = id => WH_BASE + '/' + encodeURIComponent(id ?? '');

let all = [], region = {};
let statusFilter = '';
let sortKey = 'pct', sortDir = 1;   // lowest uptime first
const iotCache = {};                // warehouse_id -> cell HTML

function readout(icon, name, numHtml, barHtml, foot) {
    return `<div class="nd-read">
        <div class="nd-read-name"><i class="${icon}" aria-hidden="true"></i>${name}</div>
        <div class="nd-read-num num">${numHtml}</div>
        ${barHtml || ''}
        <div class="nd-read-foot">${foot}</div>
    </div>`;
}

function typeReadout(icon, name, key) {
    const t = sum(all, key + '_total'), o = sum(all, key + '_online'), p = pct(o, t);
    return readout(icon, name, `<b>${fN(o)}</b><span>/ ${fN(t)}</span>`,
        `<div class="nd-read-bar" role="img" aria-label="${p}% online"><i class="b-${tone(p)}" style="width:${p}%"></i></div>`,
        t - o > 0 ? `<b>${fN(t - o)}</b> offline` : 'All online');
}

function renderHero() {
    const tot = sum(all, 'tot'), on = sum(all, 'on');
    const c = { ok: 0, warn: 0, bad: 0, none: 0 };
    all.forEach(w => c[w.tone]++);
    const n = all.length || 1;

    el('ndMeta').textContent = (region.manager_name ? `Managed by ${region.manager_name}. ` : '')
        + `${fN(all.length)} warehouses, updated `
        + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
    el('ndOverall').textContent = pct(on, tot) + '%';
    el('ndReads').innerHTML =
          readout('ri-building-2-line', 'Warehouse health',
                `<b>${fN(c.ok)}</b><span class="txt">of ${fN(all.length)} healthy</span>`,
                `<div class="nd-read-bar" role="img" aria-label="${c.ok} healthy, ${c.warn} partial, ${c.bad} down">
                    <i class="b-ok" style="width:${c.ok / n * 100}%"></i><i class="b-warn" style="width:${c.warn / n * 100}%"></i><i class="b-bad" style="width:${c.bad / n * 100}%"></i></div>`,
                `${fN(c.warn)} partial, <b>${fN(c.bad)}</b> down`)
        + typeReadout('ri-hard-drive-2-line', 'NVR', 'nvr')
        + typeReadout('ri-router-line', 'BTS', 'bts')
        + typeReadout('ri-computer-line', 'Workstation', 'ws')
        + readout('ri-wifi-line', 'CPE clients', `<b>${fN(sum(all, 'bts_clients'))}</b>`, '',
                `connected to ${fN(sum(all, 'bts_online'))} online BTS`);

    const nav = el('nmsNavTime');
    if (nav) nav.textContent = 'Updated ' + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
}

function renderChips() {
    const c = { ok: 0, warn: 0, bad: 0, none: 0 };
    all.forEach(w => c[w.tone]++);
    const chip = (val, label, count, dot) =>
        `<button type="button" class="nd-chip" aria-pressed="${statusFilter === val}" onclick="setStatus('${val}')">`
        + (dot ? `<span class="dot ${dot}"></span>` : '') + `${label}<span class="cnt">${fN(count)}</span></button>`;
    el('ndChips').innerHTML = chip('', 'All', all.length)
        + chip('ok', 'Healthy', c.ok, 'b-ok') + chip('warn', 'Partial', c.warn, 'b-warn') + chip('bad', 'Down', c.bad, 'b-bad')
        + (c.none ? chip('none', 'No devices', c.none, '') : '');
}

function setStatus(v) { statusFilter = v; renderChips(); render(); }

function setSort(key) {
    if (sortKey === key) sortDir = -sortDir;
    else { sortKey = key; sortDir = key === 'warehouse_name' || key === 'pct' || key === 'camPct' ? 1 : -1; }
    render();
}

function devCell(on, total) {
    if (!total) return '<span class="nd-dev d-none">None</span>';
    const t = on === total ? 'd-ok' : on > 0 ? 'd-warn' : 'd-bad';
    return `<span class="nd-dev ${t}" title="${on} of ${total} online"><span class="num">${fN(on)}</span><span class="nd-muted">/ ${fN(total)}</span></span>`;
}

function iotCell(id) {
    if (!IOT_MAP[String(id)]) return '<span class="nd-muted">—</span>';
    return iotCache[id] ?? '<span class="nd-skel"></span>';
}

function render() {
    const q = el('ndSearch').value.trim().toLowerCase();
    const list = all.filter(w => {
        if (statusFilter && w.tone !== statusFilter) return false;
        if (q && !String(w.warehouse_name || '').toLowerCase().includes(q)) return false;
        return true;
    }).sort((a, b) => {
        const x = a[sortKey], y = b[sortKey];
        // Rows without a value (e.g. no devices / no cameras) always go last
        if ((x == null) !== (y == null)) return x == null ? 1 : -1;
        const cmp = typeof x === 'string' ? String(x).localeCompare(String(y)) : (x || 0) - (y || 0);
        return cmp * sortDir || String(a.warehouse_name).localeCompare(String(b.warehouse_name));
    });

    document.querySelectorAll('.nd-sort').forEach(b => {
        const on = b.dataset.key === sortKey;
        b.toggleAttribute('data-active', on);
        b.closest('th').setAttribute('aria-sort', on ? (sortDir === 1 ? 'ascending' : 'descending') : 'none');
        b.querySelector('i').className = on ? (sortDir === 1 ? 'ri-arrow-up-line' : 'ri-arrow-down-line') : 'ri-arrow-up-down-line';
    });

    el('ndCount').textContent = all.length ? `${fN(list.length)} of ${fN(all.length)}` : '';
    const tbody = el('ndTbl');
    if (!list.length) {
        tbody.innerHTML = `<tr><td colspan="9"><div class="nd-empty">${all.length
            ? 'No warehouses match this filter. Clear the search or pick another status.'
            : 'No warehouses were found for this region. <a href="{{ route('nms.pages.regions') }}">Back to all regions</a>'}</div></td></tr>`;
        return;
    }
    tbody.innerHTML = list.map(w => {
        const url = whUrl(w.warehouse_id);
        const camT = w.total_cameras || 0, camOn = w.online_cameras || 0, cp = pct(camOn, camT);
        return `<tr onclick="location.href='${url}'">
            <td><a class="nd-wh-name" href="${url}" onclick="event.stopPropagation()">${esc(w.warehouse_name)}</a></td>
            <td>${devCell(w.nvr_online || 0, w.nvr_total || 0)}</td>
            <td>${devCell(w.bts_online || 0, w.bts_total || 0)}</td>
            <td>${devCell(w.ws_online || 0, w.ws_total || 0)}</td>
            <td class="r num">${w.bts_total ? fN(w.bts_clients) : '<span class="nd-muted">—</span>'}</td>
            <td class="r">${camT ? `<div class="nd-cam"><span class="num">${fN(camOn)}<span class="nd-muted"> / ${fN(camT)}</span></span>
                    <span class="nd-cam-bar" role="img" aria-label="${cp}% of cameras online"><i class="b-${tone(cp)}" style="width:${cp}%"></i></span></div>`
                : '<span class="nd-muted">No cameras</span>'}</td>
            <td id="iot-${esc(w.warehouse_id)}">${iotCell(w.warehouse_id)}</td>
            <td class="r num">${w.tot ? w.pct + '%' : '<span class="nd-muted">—</span>'}</td>
            <td><span class="nd-status s-${w.tone}">${STATUS[w.tone]}</span></td>
        </tr>`;
    }).join('');
}

async function load() {
    const btn = el('ndRefresh');
    btn.classList.add('is-busy'); btn.disabled = true;
    try {
        // Warehouses: primary NMS first, old NMS as fallback (see nms.partials.primary-merge).
        // The NMS "?region=" filter returns HTTP 500, so filter the full list here.
        const [rR, allWh] = await Promise.all([
            fetch(NMS + '/regions', { headers: { Accept: 'application/json' } }).catch(() => null),
            NmsMerge.warehouses(NMS),
        ]);
        const regs = rR && rR.ok ? (await rR.json()).data || [] : [];
        const key  = REGION.trim().toLowerCase();
        region = regs.find(x => (x.region_name || '').trim().toLowerCase() === key) || {};

        all = allWh.filter(w => region.region_id
                ? String(w.region_id) === String(region.region_id)
                : (w.region_name || '').trim().toLowerCase() === key)
            .map(w => {
                const tot = NmsMerge.devTot(w), on = NmsMerge.devOn(w), p = pct(on, tot);
                const camT = w.total_cameras || 0;
                return Object.assign({}, w, {
                    tot, on, pct: tot ? p : null, tone: tot ? tone(p) : 'none',
                    camPct: camT ? pct(w.online_cameras || 0, camT) : null,
                    clients: w.bts_total ? (w.bts_clients || 0) : null,
                });
            });

        el('ndErr').style.display = 'none';
        renderHero();
        renderChips();
        render();
        loadIotCounts(all);
    } catch (e) {
        console.error('Region detail load failed:', e);
        el('ndErr').textContent = 'Couldn’t load warehouse data: ' + (e.message || 'the NMS API did not respond') + '. Use Refresh to try again.';
        el('ndErr').style.display = 'block';
    } finally {
        btn.classList.remove('is-busy'); btn.disabled = false;
    }
}

// IoT sensor counts (CO₂ / PH₃) per warehouse, five warehouses at a time
async function loadIotCounts(warehouses) {
    const todo = warehouses.filter(w => IOT_MAP[String(w.warehouse_id)] && iotCache[w.warehouse_id] === undefined);
    for (let i = 0; i < todo.length; i += 5) {
        await Promise.all(todo.slice(i, i + 5).map(async w => {
            const iotId = IOT_MAP[String(w.warehouse_id)];
            let html = '<span class="nd-muted">—</span>';
            try {
                const r = await fetch(`${GAS_API}/devices?warehouse_id=${encodeURIComponent(iotId)}&page=1`);
                const j = r.ok ? await r.json() : null;
                if (j && j.success && j.count) {
                    let devs = j.data?.data || [];
                    const last = j.data?.last_page || 1;
                    for (let pg = 2; pg <= last; pg++) {
                        const rp = await fetch(`${GAS_API}/devices?warehouse_id=${encodeURIComponent(iotId)}&page=${pg}`);
                        if (!rp.ok) break;
                        devs = devs.concat((await rp.json()).data?.data || []);
                    }
                    const co2 = devs.filter(d => (d.device_type || '').toUpperCase() === 'CO2').length;
                    const ph3 = devs.filter(d => (d.device_type || '').toUpperCase() === 'PH3').length;
                    html = (co2 || ph3)
                        ? `<div class="nd-iot">${co2 ? `<span class="co2">CO₂ ${co2}</span>` : ''}${ph3 ? `<span class="ph3">PH₃ ${ph3}</span>` : ''}</div>`
                        : `<span class="num">${fN(j.count)}</span> <span class="nd-muted">sensors</span>`;
                }
            } catch { /* leave as — */ }
            iotCache[w.warehouse_id] = html;
            const cell = el('iot-' + w.warehouse_id);
            if (cell) cell.innerHTML = html;
        }));
    }
}

document.querySelectorAll('.nd-sort').forEach(b => b.addEventListener('click', () => setSort(b.dataset.key)));
load();
</script>
@endsection
