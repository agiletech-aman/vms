@extends('layout.master')
@section('title','NMS — Warehouses')
@section('content')
@include('nms.partials.styles')

<style>
@import url('https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600;700&display=swap');

/* Tokens shared with the NMS dashboard, regions and warehouse-detail pages */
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
.nd a:focus-visible, .nd button:focus-visible, .nd input:focus-visible, .nd select:focus-visible {
    outline:2px solid var(--hazard); outline-offset:2px; border-radius:6px;
}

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
.nd-search, .nd-select { border:1px solid var(--line); border-radius:8px; padding:6px 10px; font-size:12.5px; background:#fff; color:var(--hi); }
.nd-search { width:200px; }

.nd-wrap { overflow-x:auto; }
.nd-tbl { width:100%; min-width:900px; border-collapse:collapse; font-size:13px; }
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
.nd-wh-sub { font-size:11.5px; color:var(--low); margin-top:2px; }

/* One pill per device type: online / total, coloured by state */
.nd-dev { display:inline-flex; align-items:center; gap:6px; font-size:12.5px; white-space:nowrap; }
.nd-dev::before { content:''; width:8px; height:8px; border-radius:50%; background:var(--line); }
.nd-dev.d-ok::before   { background:var(--ok); }
.nd-dev.d-warn::before { background:var(--warn); }
.nd-dev.d-bad::before  { background:var(--bad); }
.nd-dev.d-none { color:var(--low); }

.nd-cam { display:flex; align-items:center; gap:8px; justify-content:flex-end; }
.nd-cam-bar { width:56px; height:5px; border-radius:3px; background:var(--paper-2); overflow:hidden; }
.nd-cam-bar i { display:block; height:100%; }
.nd-status { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; padding:3px 9px; border-radius:999px; white-space:nowrap; }
.nd-status::before { content:''; width:7px; height:7px; border-radius:50%; }
.s-ok   { background:var(--ok-soft);   color:var(--ok-ink); }   .s-ok::before   { background:var(--ok); }
.s-warn { background:var(--warn-soft); color:var(--warn-ink); } .s-warn::before { background:var(--warn); }
.s-bad  { background:var(--bad-soft);  color:var(--bad-ink); }  .s-bad::before  { background:var(--bad); }
.s-none { background:var(--paper);     color:var(--mid); }      .s-none::before { background:var(--line); }
.b-ok { background:var(--ok); } .b-warn { background:var(--warn); } .b-bad { background:var(--bad); }
.nd-muted { color:var(--low); }

/* Pagination */
.nd-pager { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
    padding:12px 18px; border-top:1px solid var(--paper-2); font-size:12.5px; color:var(--mid); }
.nd-pages { display:flex; gap:4px; align-items:center; }
.nd-page { min-width:32px; height:30px; padding:0 8px; border:1px solid var(--line); border-radius:7px; background:#fff;
    color:var(--hi); font-size:12.5px; font-weight:600; cursor:pointer; font-variant-numeric:tabular-nums; }
.nd-page:hover:not(:disabled) { border-color:#B9B3A8; }
.nd-page[aria-current="page"] { background:var(--navy); border-color:var(--navy); color:#fff; }
.nd-page:disabled { opacity:.4; cursor:default; }

.nd-empty { padding:34px 18px; text-align:center; color:var(--mid); font-size:13px; }
.nd-skel { display:block; height:14px; border-radius:4px; margin:14px 18px;
    background:linear-gradient(90deg,#F1EFEA 25%,#E6E3DC 50%,#F1EFEA 75%); background-size:400px 100%;
    animation:ndShimmer 1.4s infinite; }
.nd-hero .nd-skel { margin:0; height:25px; width:70%; background:linear-gradient(90deg,rgba(255,255,255,.08) 25%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.08) 75%); background-size:400px 100%; }
@keyframes ndShimmer { 0%{background-position:-400px 0} 100%{background-position:400px 0} }

@media (max-width:1200px) { .nd-reads { grid-template-columns:repeat(3,1fr); } }
@media (max-width:640px) {
    .nd-hero { padding:20px 16px; }
    .nd-reads { grid-template-columns:repeat(2,1fr); }
    .nd-search, .nd-select { width:100%; }
}
@media (prefers-reduced-motion:reduce) {
    .nd *, .nd *::before { animation:none !important; transition:none !important; }
}
</style>

<div class="nms nd">
@include('nms.partials.nav')

<section class="nd-hero" aria-labelledby="ndTitle">
    <div class="nd-hero-top">
        <div>
            <h1 class="nd-title" id="ndTitle">Warehouses</h1>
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
        <h2 class="nd-h" id="ndListH">All warehouses <small id="ndCount"></small></h2>
        <div class="nd-tools">
            <div class="nd-tools" id="ndChips" role="group" aria-label="Filter by status"></div>
            <select class="nd-select" id="ndRegion" aria-label="Filter by region" onchange="applyFilters()">
                <option value="">All regions</option>
            </select>
            <input type="search" class="nd-search" id="ndSearch" placeholder="Search warehouse" aria-label="Search warehouses" oninput="applyFilters()">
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
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="pct">Uptime <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col"><span>Status</span></th>
                </tr>
            </thead>
            <tbody id="ndTbl">
                <tr><td colspan="8"><span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span></td></tr>
            </tbody>
        </table>
    </div>
    <div class="nd-pager" id="ndPager" hidden></div>
</section>
</div>

<span id="whDetailBase" style="display:none;">{{ route('nms.pages.warehouse.detail', '') }}</span>

@include('nms.partials.primary-merge')
<script>
const NMS     = '{{ $nmsBase }}';
const WH_BASE = document.getElementById('whDetailBase').textContent.trim();
const el   = id => document.getElementById(id);
const fN   = n => new Intl.NumberFormat('en-IN').format(Math.round(n || 0));
const esc  = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const pct  = (a, b) => b > 0 ? Math.round(a / b * 100) : 0;
const sum  = (arr, k) => arr.reduce((s, w) => s + (Number(w[k]) || 0), 0);
// Status follows device uptime (NVR + BTS + workstation): Healthy ≥ 80%, Partial ≥ 50%, Down below that
const STATUS = { ok: 'Healthy', warn: 'Partial', bad: 'Down', none: 'No devices' };
const tone   = p => p >= 80 ? 'ok' : p >= 50 ? 'warn' : 'bad';
const whUrl  = id => WH_BASE + '/' + encodeURIComponent(id ?? '');

const PAGE_SIZE = 25;
let all = [], filtered = [];
let statusFilter = '', page = 1;
let sortKey = 'pct', sortDir = 1;   // lowest uptime first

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
    const regions = new Set(all.map(w => w.region_name).filter(Boolean)).size;

    el('ndMeta').textContent = `${fN(all.length)} warehouses in ${fN(regions)} regions, updated `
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

function renderRegionSelect() {
    const sel = el('ndRegion'), keep = sel.value;
    const regions = [...new Set(all.map(w => w.region_name).filter(Boolean))].sort();
    sel.innerHTML = '<option value="">All regions</option>'
        + regions.map(r => `<option value="${esc(r)}">${esc(r)}</option>`).join('');
    if (regions.includes(keep)) sel.value = keep;
}

function setStatus(v) { statusFilter = v; renderChips(); applyFilters(); }

function setSort(key) {
    if (sortKey === key) sortDir = -sortDir;
    else { sortKey = key; sortDir = key === 'warehouse_name' || key === 'pct' || key === 'camPct' ? 1 : -1; }
    applyFilters();
}

function applyFilters() { page = 1; render(); }

function devCell(on, total) {
    if (!total) return '<span class="nd-dev d-none">None</span>';
    const t = on === total ? 'd-ok' : on > 0 ? 'd-warn' : 'd-bad';
    return `<span class="nd-dev ${t}" title="${on} of ${total} online"><span class="num">${fN(on)}</span><span class="nd-muted">/ ${fN(total)}</span></span>`;
}

function render() {
    const reg = el('ndRegion').value;
    const q = el('ndSearch').value.trim().toLowerCase();
    filtered = all.filter(w => {
        if (statusFilter && w.tone !== statusFilter) return false;
        if (reg && w.region_name !== reg) return false;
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

    const pages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    page = Math.min(page, pages);
    const rows = filtered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
    el('ndCount').textContent = all.length ? `${fN(filtered.length)} of ${fN(all.length)}` : '';

    const tbody = el('ndTbl');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nd-empty">${all.length
            ? 'No warehouses match these filters. Clear the search or pick another status or region.'
            : 'No warehouse data came back from the NMS. Use Refresh to try again.'}</div></td></tr>`;
    } else {
        tbody.innerHTML = rows.map(w => {
            const url = whUrl(w.warehouse_id);
            const camT = w.total_cameras || 0, camOn = w.online_cameras || 0, cp = pct(camOn, camT);
            return `<tr onclick="location.href='${url}'">
                <td><a class="nd-wh-name" href="${url}" onclick="event.stopPropagation()">${esc(w.warehouse_name)}</a>
                    <div class="nd-wh-sub">${esc(w.region_name || '—')}</div></td>
                <td>${devCell(w.nvr_online || 0, w.nvr_total || 0)}</td>
                <td>${devCell(w.bts_online || 0, w.bts_total || 0)}</td>
                <td>${devCell(w.ws_online || 0, w.ws_total || 0)}</td>
                <td class="r num">${w.bts_total ? fN(w.bts_clients) : '<span class="nd-muted">—</span>'}</td>
                <td class="r">${camT ? `<div class="nd-cam"><span class="num">${fN(camOn)}<span class="nd-muted"> / ${fN(camT)}</span></span>
                        <span class="nd-cam-bar" role="img" aria-label="${cp}% of cameras online"><i class="b-${tone(cp)}" style="width:${cp}%"></i></span></div>`
                    : '<span class="nd-muted">No cameras</span>'}</td>
                <td class="r num">${w.tot ? w.pct + '%' : '<span class="nd-muted">—</span>'}</td>
                <td><span class="nd-status s-${w.tone}">${STATUS[w.tone]}</span></td>
            </tr>`;
        }).join('');
    }
    renderPager(pages);
}

function renderPager(pages) {
    const pager = el('ndPager');
    if (pages <= 1) { pager.hidden = true; return; }
    const start = (page - 1) * PAGE_SIZE + 1, end = Math.min(page * PAGE_SIZE, filtered.length);
    const list = [];
    for (let i = 1; i <= pages; i++) {
        if (i === 1 || i === pages || Math.abs(i - page) <= 2) list.push(i);
        else if (list[list.length - 1] !== '…') list.push('…');
    }
    pager.hidden = false;
    pager.innerHTML = `<span>Showing <span class="num">${fN(start)}–${fN(end)}</span> of <span class="num">${fN(filtered.length)}</span></span>
        <nav class="nd-pages" aria-label="Pages">
            <button type="button" class="nd-page" onclick="goPage(${page - 1})" ${page === 1 ? 'disabled' : ''} aria-label="Previous page"><i class="ri-arrow-left-s-line"></i></button>
            ${list.map(p => p === '…' ? '<span class="nd-muted" style="padding:0 4px">…</span>'
                : `<button type="button" class="nd-page" onclick="goPage(${p})" ${p === page ? 'aria-current="page"' : ''}>${p}</button>`).join('')}
            <button type="button" class="nd-page" onclick="goPage(${page + 1})" ${page === pages ? 'disabled' : ''} aria-label="Next page"><i class="ri-arrow-right-s-line"></i></button>
        </nav>`;
}

function goPage(p) {
    const pages = Math.ceil(filtered.length / PAGE_SIZE);
    if (p < 1 || p > pages) return;
    page = p;
    render();
    el('ndListH').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function load() {
    const btn = el('ndRefresh');
    btn.classList.add('is-busy'); btn.disabled = true;
    try {
        // Both NMSes combined; a warehouse in both shows both only if active in the old NMS,
        // otherwise primary only. Embedded PCs left out (see nms.partials.primary-merge)
        const list = await NmsMerge.warehouses(NMS);
        all = list.map(w => {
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
        renderRegionSelect();
        render();
    } catch (e) {
        console.error('NMS warehouses error:', e);
        el('ndErr').textContent = 'Couldn’t load warehouse data: ' + (e.message || 'the NMS API did not respond') + '. Use Refresh to try again.';
        el('ndErr').style.display = 'block';
    } finally {
        btn.classList.remove('is-busy'); btn.disabled = false;
    }
}

document.querySelectorAll('.nd-sort').forEach(b => b.addEventListener('click', () => setSort(b.dataset.key)));
load();
</script>
@endsection
