@extends('layout.master')
@section('title', 'NMS — Dashboard')
@section('content')
@include('nms.partials.styles')

<style>
@import url('https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600;700&display=swap');

/* Tokens shared with the warehouse-detail page */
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

/* ── Hero: network status ───────────────────────────── */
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

.nd-reads { display:grid; grid-template-columns:repeat(4,1fr); gap:1px; background:rgba(255,255,255,.12);
    border-radius:10px; overflow:hidden; }
.nd-read { background:rgba(9,30,52,.55); padding:14px 16px 13px; }
.nd-read-name { display:flex; align-items:center; gap:7px; font-size:12.5px; font-weight:600; color:rgba(255,255,255,.78); }
.nd-read-name i { font-size:15px; color:var(--hazard); }
.nd-read-num { margin:9px 0 8px; display:flex; align-items:baseline; gap:6px; }
.nd-read-num b { font-size:25px; font-weight:700; line-height:1; }
.nd-read-num span { font-size:13px; color:rgba(255,255,255,.55); }
.nd-read-bar { height:5px; border-radius:3px; background:rgba(255,255,255,.14); overflow:hidden; }
.nd-read-bar i { display:block; height:100%; border-radius:3px; transition:width .6s ease; }
.nd-read-foot { font-size:11.5px; margin-top:7px; color:rgba(255,255,255,.6); }
.nd-read-foot b { color:#FF9EA1; font-weight:600; }
.nd-hero-err { background:rgba(229,72,77,.18); border:1px solid rgba(229,72,77,.45); border-radius:8px;
    padding:10px 14px; font-size:13px; margin-top:14px; display:none; }

/* ── Panels ────────────────────────────────────────── */
.nd-grid { display:grid; grid-template-columns:minmax(0,1.55fr) minmax(0,1fr); gap:18px; margin-bottom:18px; }
.nd-panel { min-width:0; background:#fff; border:1px solid var(--line); border-radius:10px; overflow:hidden; }
.nd-panel-h { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
    padding:14px 18px; border-bottom:1px solid var(--paper-2); }
.nd .nd-h { font-family:'Oswald',sans-serif; font-weight:500; font-size:17px; margin:0; letter-spacing:.01em; color:var(--hi); }
.nd-h small { font-family:'Inter',sans-serif; font-size:12.5px; font-weight:500; color:var(--low); margin-left:8px; }
.nd-link { font-size:12.5px; font-weight:600; color:var(--navy-2); text-decoration:none; }
.nd-link:hover { text-decoration:underline; }
.nd-scroll { max-height:452px; overflow-y:auto; }

/* Region board */
.nd-reg { display:grid; grid-template-columns:minmax(110px,1fr) minmax(120px,2fr) 74px 50px; align-items:center;
    gap:14px; padding:11px 18px; border-bottom:1px solid var(--paper-2); text-decoration:none; }
.nd-reg:last-child { border-bottom:none; }
.nd-reg:hover { background:#FAF9F6; }
.nd-reg-name { font-weight:600; font-size:13.5px; }
.nd-reg-sub { font-size:11.5px; color:var(--low); margin-top:2px; }
.nd-seg { display:flex; height:9px; border-radius:5px; overflow:hidden; background:var(--paper-2); }
.nd-seg i { display:block; height:100%; }
.nd-seg .on  { background:var(--ok); }
.nd-seg .off { background:var(--bad); opacity:.8; }
.nd-reg-count { font-size:12px; color:var(--mid); text-align:right; }
.nd-pct { font-size:13px; font-weight:700; text-align:right; }
.t-ok   { color:var(--ok-ink); }  .t-warn { color:var(--warn-ink); }  .t-bad { color:var(--bad-ink); }
.b-ok   { background:var(--ok); } .b-warn { background:var(--warn); } .b-bad { background:var(--bad); }

/* Warehouses needing attention */
.nd-wh { display:flex; align-items:center; gap:12px; padding:11px 18px; border-bottom:1px solid var(--paper-2); text-decoration:none; }
.nd-wh:last-child { border-bottom:none; }
.nd-wh:hover { background:#FAF9F6; }
.nd-wh-main { flex:1; min-width:0; }
.nd-wh-name { font-weight:600; font-size:13.5px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.nd-wh-sub { font-size:11.5px; color:var(--low); margin-top:2px; }
.nd-wh-stats { text-align:right; font-size:12px; color:var(--mid); line-height:1.5; white-space:nowrap; }
.nd-wh-stats b { color:var(--bad-ink); font-weight:700; }

/* Offline table */
.nd-tools { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.nd-chip { border:1px solid var(--line); background:#fff; color:var(--mid); border-radius:999px;
    padding:5px 11px; font-size:12px; font-weight:600; cursor:pointer; }
.nd-chip:hover { border-color:#B9B3A8; }
.nd-chip[aria-pressed="true"] { background:var(--navy); border-color:var(--navy); color:#fff; }
.nd-chip .num { font-family:inherit; font-variant-numeric:tabular-nums; font-weight:600; opacity:.75; margin-left:4px; }
.nd-search { border:1px solid var(--line); border-radius:8px; padding:6px 10px; font-size:12.5px; width:200px; background:#fff; }
.nd-tbl { width:100%; min-width:720px; border-collapse:collapse; font-size:13px; }
.nd-tbl th { position:sticky; top:0; background:#FAF9F6; text-align:left; font-size:11.5px; font-weight:600;
    color:var(--mid); padding:9px 14px; border-bottom:1px solid var(--line); white-space:nowrap; }
.nd-tbl td { padding:10px 14px; border-bottom:1px solid var(--paper-2); vertical-align:middle; }
.nd-tbl tbody tr:hover { background:#FAF9F6; }
.nd-tbl a { text-decoration:none; font-weight:600; }
.nd-tbl a:hover { text-decoration:underline; }
.nd-type { display:inline-block; font-size:11px; font-weight:600; padding:2px 8px; border-radius:5px; border:1px solid; white-space:nowrap; }
.ty-NVR { background:#EAF1FF; color:#1E4A99; border-color:#BFD6FF; }
.ty-BTS { background:var(--ok-soft); color:var(--ok-ink); border-color:#B7E4C7; }
.ty-Workstation { background:#F1EBFB; color:#5B2BB5; border-color:#DACBF5; }
.ty-other { background:var(--paper); color:var(--mid); border-color:var(--line); }
.nd-muted { color:var(--low); }

/* States */
.nd-empty { padding:34px 18px; text-align:center; color:var(--mid); font-size:13px; }
.nd-empty i { display:block; font-size:26px; color:var(--ok); margin-bottom:6px; }
.nd-skel { display:block; height:14px; border-radius:4px; margin:14px 18px;
    background:linear-gradient(90deg,#F1EFEA 25%,#E6E3DC 50%,#F1EFEA 75%); background-size:400px 100%;
    animation:ndShimmer 1.4s infinite; }
.nd-hero .nd-skel { margin:0; height:25px; width:70%; background:linear-gradient(90deg,rgba(255,255,255,.08) 25%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.08) 75%); background-size:400px 100%; }
@keyframes ndShimmer { 0%{background-position:-400px 0} 100%{background-position:400px 0} }

@media (max-width:1100px) { .nd-reads { grid-template-columns:repeat(2,1fr); } }
@media (max-width:1000px) { .nd-grid { grid-template-columns:1fr; } }
@media (max-width:640px) {
    .nd-hero { padding:20px 16px; }
    .nd-reads { grid-template-columns:repeat(2,1fr); }
    .nd-reg { grid-template-columns:1fr 64px 44px; }
    .nd-reg .nd-seg { grid-column:1 / -1; grid-row:2; }
    .nd-search { width:100%; }
}
@media (prefers-reduced-motion:reduce) {
    .nd *, .nd *::before { animation:none !important; transition:none !important; }
}
</style>

<div class="nms nd">
@include('nms.partials.nav')

{{-- ── Network status ── --}}
<section class="nd-hero" aria-labelledby="ndTitle">
    <div class="nd-hero-top">
        <div>
            <h1 class="nd-title" id="ndTitle">Network status</h1>
            <div class="nd-meta" id="ndMeta">Loading regions and warehouses…</div>
        </div>
        <div class="nd-overall">
            <div class="nd-overall-pct num" id="ndOverall">—</div>
            <div class="nd-overall-lbl">of NVRs, BTS and workstations online</div>
            <button type="button" class="nd-refresh" id="ndRefresh" onclick="loadDashboard()">
                <i class="ri-refresh-line" aria-hidden="true"></i> Refresh
            </button>
        </div>
    </div>
    <div class="nd-reads" id="ndReads">
        @foreach (['NVR','BTS','Workstation','CPE clients'] as $r)
            <div class="nd-read"><div class="nd-read-name">{{ $r }}</div><div class="nd-read-num"><span class="nd-skel"></span></div></div>
        @endforeach
    </div>
    <div class="nd-hero-err" id="ndErr" role="alert"></div>
</section>

<div class="nd-grid">
    {{-- ── Regions ── --}}
    <section class="nd-panel" aria-labelledby="ndRegH">
        <div class="nd-panel-h">
            <h2 class="nd-h" id="ndRegH">Regions <small>lowest uptime first</small></h2>
            <a class="nd-link" href="{{ route('nms.pages.regions') }}">All regions</a>
        </div>
        <div class="nd-scroll" id="ndRegions">
            <span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span>
        </div>
    </section>

    {{-- ── Warehouses needing attention ── --}}
    <section class="nd-panel" aria-labelledby="ndWhH">
        <div class="nd-panel-h">
            <h2 class="nd-h" id="ndWhH">Warehouses needing attention</h2>
            <a class="nd-link" href="{{ route('nms.pages.warehouses') }}">All warehouses</a>
        </div>
        <div class="nd-scroll" id="ndWh">
            <span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span>
        </div>
    </section>
</div>

{{-- ── Offline devices ── --}}
<section class="nd-panel" aria-labelledby="ndOffH" style="margin-bottom:18px">
    <div class="nd-panel-h">
        <h2 class="nd-h" id="ndOffH">Offline devices <small id="ndOffCount"></small></h2>
        <div class="nd-tools">
            <div class="nd-tools" id="ndChips" role="group" aria-label="Filter by device type"></div>
            <input type="search" class="nd-search" id="ndSearch" placeholder="Search device, warehouse or region" aria-label="Search offline devices" oninput="renderOffline()">
        </div>
    </div>
    <div class="nd-scroll" style="max-height:520px;overflow-x:auto">
        <table class="nd-tbl">
            <thead>
                <tr><th scope="col">Device</th><th scope="col">Type</th><th scope="col">Warehouse</th><th scope="col">Region</th><th scope="col">Last polled</th></tr>
            </thead>
            <tbody id="ndOffTbl">
                <tr><td colspan="5"><span class="nd-skel"></span><span class="nd-skel"></span></td></tr>
            </tbody>
        </table>
    </div>
</section>
</div>

<span id="whDetailBase" style="display:none;">{{ route('nms.pages.warehouse.detail', '') }}</span>
<span id="regionDetailBase" style="display:none;">{{ route('nms.pages.region.detail', '') }}</span>

@include('nms.partials.primary-merge')
<script>
const NMS      = '{{ $nmsBase }}';
const WH_BASE  = document.getElementById('whDetailBase').textContent.trim();
const REG_BASE = document.getElementById('regionDetailBase').textContent.trim();
const el   = id => document.getElementById(id);
const fN   = n => new Intl.NumberFormat('en-IN').format(Math.round(n || 0));
const esc  = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const pct  = (a, b) => b > 0 ? Math.round(a / b * 100) : 0;
const tone = p => p >= 80 ? 'ok' : p >= 50 ? 'warn' : 'bad';
const whUrl  = id => WH_BASE + '/' + encodeURIComponent(id ?? '');
const regUrl = name => REG_BASE + '/' + encodeURIComponent(name ?? '');

let offAll = [];
let offType = '';

function readout(icon, name, on, total, foot) {
    const p = pct(on, total);
    return `<div class="nd-read">
        <div class="nd-read-name"><i class="${icon}" aria-hidden="true"></i>${name}</div>
        <div class="nd-read-num num"><b>${fN(on)}</b><span>/ ${fN(total)}</span></div>
        <div class="nd-read-bar" role="img" aria-label="${p}% online"><i class="b-${tone(p)}" style="width:${p}%"></i></div>
        <div class="nd-read-foot">${foot}</div>
    </div>`;
}

function renderHero(d) {
    const s = d.summary;
    const t = k => d.types.find(x => x.type === k) || { total: 0, online: 0, offline: 0 };
    const nvr = t('NVR'), bts = t('BTS'), ws = t('Workstation');
    const devP = pct(s.online_devices, s.total_devices);

    el('ndMeta').textContent = `${fN(s.total_regions)} regions and ${fN(s.total_warehouses)} warehouses, updated `
        + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
    el('ndOverall').textContent = devP + '%';

    const off = n => n > 0 ? `<b>${fN(n)}</b> offline` : 'All online';
    el('ndReads').innerHTML =
          readout('ri-hard-drive-2-line', 'NVR',         nvr.online, nvr.total, off(nvr.offline))
        + readout('ri-router-line',       'BTS',         bts.online, bts.total, off(bts.offline))
        + readout('ri-computer-line',     'Workstation', ws.online,  ws.total,  off(ws.offline))
        + `<div class="nd-read">
              <div class="nd-read-name"><i class="ri-wifi-line" aria-hidden="true"></i>CPE clients</div>
              <div class="nd-read-num num"><b>${fN(s.bts_clients)}</b></div>
              <div class="nd-read-foot">connected to ${fN(bts.online)} online BTS</div>
           </div>`;

    const nav = el('nmsNavTime');
    if (nav) nav.textContent = 'Updated ' + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
}

function renderRegions(regs) {
    const list = [...regs].sort((a, b) => pct(a.online_devices, a.total_devices) - pct(b.online_devices, b.total_devices));
    el('ndRegions').innerHTML = list.length ? list.map(r => {
        const tot = r.total_devices || 0, on = r.online_devices || 0, p = pct(on, tot);
        return `<a class="nd-reg" href="${regUrl(r.region_name)}">
            <span><div class="nd-reg-name">${esc(r.region_name)}</div>
                  <div class="nd-reg-sub">${fN(r.total_warehouses)} warehouses</div></span>
            <span class="nd-seg" role="img" aria-label="${fN(on)} of ${fN(tot)} devices online">
                <i class="on" style="width:${tot ? on / tot * 100 : 0}%"></i><i class="off" style="width:${tot ? (tot - on) / tot * 100 : 0}%"></i>
            </span>
            <span class="nd-reg-count num">${fN(on)} / ${fN(tot)}</span>
            <span class="nd-pct num t-${tone(p)}">${p}%</span>
        </a>`;
    }).join('') : '<div class="nd-empty">No region data came back from the NMS.</div>';
}

function renderWarehouses(whs) {
    const rows = whs.map(w => {
        const tot = NmsMerge.devTot(w), on = NmsMerge.devOn(w);
        const camT = w.total_cameras || 0, camOff = Math.max(0, camT - (w.online_cameras || 0));
        return { w, tot, off: tot - on, camT, camOff };
    }).filter(x => x.off > 0 || x.camOff > 0)
      .sort((a, b) => (b.off - a.off) || (b.camOff - a.camOff))
      .slice(0, 15);

    el('ndWh').innerHTML = rows.length ? rows.map(x => `
        <a class="nd-wh" href="${whUrl(x.w.warehouse_id)}">
            <div class="nd-wh-main">
                <div class="nd-wh-name">${esc(x.w.warehouse_name)}</div>
                <div class="nd-wh-sub">${esc(x.w.region_name || '—')}</div>
            </div>
            <div class="nd-wh-stats">
                <div><b class="num">${fN(x.off)}</b> of <span class="num">${fN(x.tot)}</span> devices offline</div>
                <div>${x.camT ? `<b class="num">${fN(x.camOff)}</b> of <span class="num">${fN(x.camT)}</span> cameras offline` : '<span class="nd-muted">No cameras reported</span>'}</div>
            </div>
        </a>`).join('')
        : '<div class="nd-empty"><i class="ri-checkbox-circle-line" aria-hidden="true"></i>Every warehouse has all devices and cameras online.</div>';
}

function renderChips() {
    const counts = {};
    offAll.forEach(d => { const t = d.type || d.device_type || 'Other'; counts[t] = (counts[t] || 0) + 1; });
    const chip = (val, label, n) =>
        `<button type="button" class="nd-chip" aria-pressed="${offType === val}" onclick="setOffType('${val}')">${label}<span class="num">${fN(n)}</span></button>`;
    el('ndChips').innerHTML = chip('', 'All', offAll.length)
        + Object.keys(counts).sort().map(t => chip(esc(t), esc(t), counts[t])).join('');
}

function setOffType(t) { offType = t; renderChips(); renderOffline(); }

function renderOffline() {
    const q = el('ndSearch').value.trim().toLowerCase();
    const list = offAll.filter(d => {
        if (offType && (d.type || d.device_type) !== offType) return false;
        if (q && ![d.name, d.warehouse_name, d.region_name].some(v => String(v || '').toLowerCase().includes(q))) return false;
        return true;
    });
    el('ndOffCount').textContent = offAll.length ? `${fN(list.length)} shown` : '';
    const tbody = el('ndOffTbl');
    if (!offAll.length) {
        tbody.innerHTML = '<tr><td colspan="5"><div class="nd-empty"><i class="ri-checkbox-circle-line" aria-hidden="true"></i>All NVRs, BTS and workstations are online.</div></td></tr>';
        return;
    }
    if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="5"><div class="nd-empty">No offline devices match this filter. Clear the search or pick another type.</div></td></tr>';
        return;
    }
    tbody.innerHTML = list.map(d => {
        const type = d.type || d.device_type || '—';
        const tyCls = ['NVR', 'BTS', 'Workstation'].includes(type) ? 'ty-' + type : 'ty-other';
        return `<tr>
            <td><a href="${whUrl(d.warehouse_id)}">${esc(d.name || '—')}</a></td>
            <td><span class="nd-type ${tyCls}">${esc(type)}</span></td>
            <td>${esc(d.warehouse_name || '—')}</td>
            <td class="nd-muted">${esc(d.region_name || '—')}</td>
            <td class="nd-muted">${esc(d.last_polled_human || '—')}</td>
        </tr>`;
    }).join('');
}

async function loadDashboard() {
    const btn = el('ndRefresh');
    btn.classList.add('is-busy'); btn.disabled = true;
    try {
        // Primary NMS first, old NMS as fallback; Embedded PCs left out (see nms.partials.primary-merge)
        const d = await NmsMerge.load(NMS, { alerts: true });
        el('ndErr').style.display = 'none';
        renderHero(d);
        renderRegions(d.regions);
        renderWarehouses(d.warehouses);
        offAll = d.offline;
        if (offType && !offAll.some(x => (x.type || x.device_type) === offType)) offType = '';
        renderChips();
        renderOffline();
    } catch (e) {
        console.error('NMS dashboard error:', e);
        el('ndErr').textContent = 'Couldn’t load network data: ' + (e.message || 'the NMS API did not respond') + '. Use Refresh to try again.';
        el('ndErr').style.display = 'block';
    } finally {
        btn.classList.remove('is-busy'); btn.disabled = false;
    }
}

loadDashboard();
setInterval(loadDashboard, 2 * 60 * 1000);
</script>
@endsection
