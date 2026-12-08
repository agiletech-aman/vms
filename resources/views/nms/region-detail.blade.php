@extends('layout.master')
@section('title', 'NMS - ' . $region)
@section('content')
@include('nms.partials.styles')

<style>
@import url('https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600;700&display=swap');
.nms {
    --ink:#0B1B2B; --panel-dark:#123152; --steel:#1D4A75; --steel-soft:#2C6194;
    --paper:#F5F4F1; --paper-2:#ECEAE5; --card-line:#DCD8D0;
    --hazard:#FFB020; --hazard-deep:#B9720A; --hazard-soft:#FFE7B8;
    --signal:#1FA75E; --signal-soft:#DFF3E7;
    --alert:#E5484D; --alert-soft:#FBE1E1;
    --warn:#F0A63A; --warn-soft:#FDEDD3;
    --text-hi:#14171C; --text-mid:#5B6470; --text-low:#93989F;
    font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
    color:var(--text-hi);
}
.nms * { box-sizing:border-box; }

/* Hero */
.rg-hero { background:linear-gradient(135deg,#123152 0%,#1B4C7A 55%,#0E3457 100%);
    border-radius:14px; padding:26px 28px 22px; margin-bottom:20px;
    color:#fff; box-shadow:0 10px 28px rgba(18,49,82,.28);
    position:relative; overflow:hidden; }
.rg-hero::before { content:''; position:absolute; top:-70px; right:-70px; width:240px; height:240px;
    border-radius:50%; background:rgba(255,255,255,.07); }
.rg-hero::after  { content:''; position:absolute; bottom:-60px; left:22%; width:180px; height:180px;
    border-radius:50%; background:rgba(255,255,255,.04); }
.rg-hero-top { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex-wrap:wrap; position:relative; z-index:1; margin-bottom:18px; }
.rg-hero-ico { width:50px; height:50px; border-radius:12px; background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:21px; color:#fff; flex-shrink:0; }
.rg-hero-name { font-family:'Oswald',sans-serif; font-size:23px; font-weight:600; letter-spacing:.01em; text-transform:uppercase; line-height:1.1; }
.rg-hero-meta { font-size:11px; color:rgba(255,255,255,.55); margin-top:6px; font-family:'IBM Plex Mono',monospace; }

/* KPI strip */
.rkpi { display:grid; grid-template-columns:repeat(auto-fit,minmax(110px,1fr)); gap:10px; position:relative; z-index:1; }
.rkc { padding:16px 16px 14px; background:linear-gradient(135deg, rgba(255,255,255,.14), rgba(255,255,255,.03));
    border:1px solid rgba(255,255,255,.12); border-radius:10px;
    text-align:center; transition:transform .15s,background .15s; position:relative; overflow:hidden; }
.rkc:hover { transform:translateY(-2px); }
.rkc-ico { display:block; font-size:14px; color:#fff; opacity:.85; margin-bottom:6px; position:relative; z-index:1; }
.rkc-watermark { position:absolute; right:-8px; bottom:-14px; font-size:56px; line-height:1; color:#fff; opacity:.07; transform:rotate(-10deg); pointer-events:none; z-index:0; }
.rkl { font-size:8px; font-weight:700; text-transform:uppercase; letter-spacing:.1em; color:rgba(255,255,255,.5); margin-bottom:5px; position:relative; z-index:1; }
.rkv { font-family:'IBM Plex Mono',monospace; font-size:1.35rem; font-weight:700; color:#fff; line-height:1; position:relative; z-index:1; }
.rks { font-size:9.5px; color:rgba(255,255,255,.55); margin-top:4px; font-weight:500; position:relative; z-index:1; }

/* Section dividers */
.wsec { display:flex; align-items:center; gap:9px; margin:24px 0 13px;
    font-family:'Oswald',sans-serif; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.14em; color:var(--text-mid); }
.wsec::after { content:''; flex:1; height:1px; background:var(--card-line); }
.wsec i { font-size:13px; color:var(--hazard-deep); }

/* Table card */
.dev-tbl-card { background:#fff; border:1px solid var(--card-line); border-radius:8px; overflow:hidden; margin-bottom:20px; box-shadow:0 1px 3px rgba(20,23,28,.05); }
.dev-tbl-hdr  { padding:13px 18px; border-bottom:1px solid var(--card-line); font-family:'Oswald',sans-serif; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:.1em; color:var(--text-mid); display:flex; align-items:center; gap:7px; background:var(--paper); }
.dev-tbl-hdr i { color:var(--hazard-deep); }
.dev-tbl-count { margin-left:auto; background:var(--hazard); color:var(--ink); font-family:'IBM Plex Mono',monospace; font-size:10.5px; font-weight:700; padding:2px 9px; border-radius:10px; }
.dtbl { width:100%; border-collapse:collapse; }
.dtbl thead th { background:var(--paper-2); color:var(--text-mid); font-size:8.5px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; padding:8px 14px; border-bottom:1.5px solid var(--card-line); text-align:left; white-space:nowrap; }
.dtbl tbody td { padding:11px 14px; border-bottom:1px solid var(--paper-2); font-size:12px; color:var(--text-hi); vertical-align:middle; }
.dtbl tbody tr:last-child td { border-bottom:none; }
.dtbl tbody tr:hover td { background:var(--paper); cursor:pointer; }
.dtbl tr.drow-off td { background:#FFF8F8; }

/* Filters */
.nms-filters { display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:16px; }
.nms-filter-item { display:flex; flex-direction:column; gap:4px; }
.nms-filter-lbl { font-size:9px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; color:var(--text-low); }
.nms-filter-sel, .nms-filter-inp { height:36px; border:1.5px solid var(--card-line); border-radius:8px; padding:0 10px; font-size:13px; color:var(--text-hi); background:#fff; outline:none; }
.nms-filter-sel:focus, .nms-filter-inp:focus { border-color:#3b82f6; }

/* View btn */
.view-btn { display:inline-flex; align-items:center; gap:4px; padding:4px 12px; background:linear-gradient(135deg,#1e3a8a,#3b82f6); color:#fff; border-radius:6px; font-size:11px; font-weight:700; text-decoration:none; transition:all .15s; }
.view-btn:hover { transform:translateY(-1px); box-shadow:0 4px 10px rgba(59,130,246,.3); color:#fff; }

.chip { display:inline-flex; align-items:center; gap:6px; padding:4px 10px 4px 8px; border-radius:4px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; border:1px solid; }
.chi-ok   { background:var(--signal-soft); color:#166534; border-color:#B7E4C7; }
.chi-err  { background:var(--alert-soft); color:#9F1D22; border-color:#F3C2C2; }
.chi-warn { background:var(--warn-soft); color:#8A5A15; border-color:#F6D9A8; }
.chi-dot  { width:6px; height:6px; border-radius:50%; background:currentColor; box-shadow:0 0 6px 1px currentColor; }

@media(max-width:700px) { .rkpi{grid-template-columns:1fr 1fr} }
</style>

<div class="nms">
@include('nms.partials.nav')

{{-- Breadcrumb --}}
@php $isRO = auth()->user()->hasRole('region_officer'); @endphp
@if(!$isRO)
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
    <div style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--muted);">
        <a href="{{ route('nms.pages.regions') }}" style="color:var(--blue);text-decoration:none;">Regions</a>
        <i class="ri-arrow-right-s-line"></i>
        <span style="color:var(--text);">{{ $region }}</span>
    </div>
    <a href="{{ route('nms.pages.regions') }}" style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;background:#f1f5f9;border:1.5px solid #e2e8f0;border-radius:8px;font-size:12px;font-weight:700;color:#475569;text-decoration:none;">
        <i class="ri-arrow-left-line"></i> Back
    </a>
</div>
@endif

{{-- Hero --}}
<div class="rg-hero">
    <div class="rg-hero-top">
        <div style="display:flex;align-items:center;gap:14px;position:relative;z-index:1">
            <div class="rg-hero-ico"><i class="ri-map-pin-2-line"></i></div>
            <div>
                <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.4);margin-bottom:3px">Region</div>
                <div class="rg-hero-name">{{ $region }}</div>
                <div class="rg-hero-meta" id="heroMeta">Loading…</div>
            </div>
        </div>
        <div style="position:relative;z-index:1;font-size:10px;color:rgba(255,255,255,.35)" id="heroUpd"></div>
    </div>
    <div class="rkpi" id="kpiRow">
        <div class="rkc"><i class="rkc-ico ri-building-2-line"></i><i class="rkc-watermark ri-building-2-line"></i><div class="rkl">Warehouses</div><div class="rkv" id="kWh">—</div><div class="rks">in region</div></div>
        <div class="rkc"><i class="rkc-ico ri-stack-line"></i><i class="rkc-watermark ri-stack-line"></i><div class="rkl">Total Devices</div><div class="rkv" id="kDev">—</div><div class="rks" id="kDevS"> </div></div>
        <div class="rkc"><i class="rkc-ico ri-eye-line"></i><i class="rkc-watermark ri-eye-line"></i><div class="rkl">Online</div><div class="rkv" id="kOn" style="color:#34d399">—</div><div class="rks" id="kOnS"> </div></div>
        <div class="rkc"><i class="rkc-ico ri-eye-off-line"></i><i class="rkc-watermark ri-eye-off-line"></i><div class="rkl">Offline</div><div class="rkv" id="kOff" style="color:#f87171">—</div><div class="rks" id="kOffS"> </div></div>
        <div class="rkc"><i class="rkc-ico ri-vidicon-line"></i><i class="rkc-watermark ri-vidicon-line"></i><div class="rkl">Total Cameras</div><div class="rkv" id="kCam">—</div><div class="rks" id="kCamS"> </div></div>
    </div>
</div>

{{-- Filters --}}
<div class="nms-filters">
    <div class="nms-filter-item">
        <label class="nms-filter-lbl">Status</label>
        <select class="nms-filter-sel" id="fSt" onchange="applyF()">
            <option value="">All</option>
            <option value="healthy">Healthy</option>
            <option value="partial">Partial</option>
            <option value="down">Down</option>
        </select>
    </div>
    <div class="nms-filter-item">
        <label class="nms-filter-lbl">Search</label>
        <input type="text" class="nms-filter-inp" id="fQ" placeholder="Warehouse name…" oninput="applyF()">
    </div>
    <div style="margin-left:auto;font-size:12px;color:var(--text-mid);font-weight:600;align-self:center;" id="cnt"></div>
</div>

{{-- Warehouses Table --}}
<div class="dev-tbl-card">
    <div class="dev-tbl-hdr">
        <i class="ri-building-2-line"></i> Warehouses in {{ $region }}
        <span class="dev-tbl-count" id="whCount" style="display:none"></span>
    </div>
    <div style="overflow-x:auto">
        <table class="dtbl">
            <thead>
                <tr>
                    <th>Warehouse Name</th>
                    <th>Total Devices</th>
                    <th>Online</th>
                    <th>Offline</th>
                    <th>Cameras</th>
                    <th>IoT Sensors</th>
                    <th style="text-align:center">View</th>
                </tr>
            </thead>
            <tbody id="tbl">
                <tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-low)"><div style="display:inline-block;width:18px;height:18px;border:2px solid #e2e8f0;border-top-color:#3b82f6;border-radius:50%;animation:spin 0.6s linear infinite;margin-right:8px;vertical-align:middle"></div>Loading…</td></tr>
            </tbody>
        </table>
    </div>
</div>
</div>

<span id="whDetailBase" style="display:none">{{ route('nms.pages.warehouse.detail', '') }}</span>

<style>@keyframes spin{to{transform:rotate(360deg)}}</style>

<script>
const NMS     = '{{ $nmsBase }}';
const REGION  = '{{ $region }}';
const WH_BASE = document.getElementById('whDetailBase').textContent.trim();
const g   = id => document.getElementById(id);
const fN  = n  => new Intl.NumberFormat('en-IN').format(Math.round(n||0));
const pct = (a,b) => b>0 ? Math.min(100,Math.round(a/b*100)) : 0;
let all = [];

const bdg = on => `<span class="chip ${on?'chi-ok':'chi-err'}"><span class="chi-dot"></span>${on?'Online':'Offline'}</span>`;

async function load() {
    try {
        const [rR, wR] = await Promise.all([
            fetch(NMS + '/regions'),
            fetch(NMS + '/warehouses?region=' + encodeURIComponent(REGION))
        ]);
        const regs = rR.ok ? (await rR.json()).data || [] : [];
        all        = wR.ok ? (await wR.json()).data || [] : [];

        const r = regs.find(x => (x.region_name||'').toLowerCase() === REGION.toLowerCase()) || {};

        // Hero KPIs — sum individual device type counts
        const totDev = all.reduce((s,w)=>s+(w.nvr_total||0)+(w.bts_total||0)+(w.epc_total||0)+(w.ws_total||0),0);
        const onDev  = all.reduce((s,w)=>s+(w.nvr_online||0)+(w.bts_online||0)+(w.epc_online||0)+(w.ws_online||0),0);
        const offDev = totDev - onDev;
        const totCam = all.reduce((s,w)=>s+(w.total_cameras||0),0);
        const onCam  = all.reduce((s,w)=>s+(w.online_cameras||0),0);
        const camPct = pct(onCam, totCam);

        g('kWh').textContent  = fN(all.length);
        g('kDev').textContent  = fN(totDev);
        g('kDevS').textContent = pct(onDev,totDev) + '% online';
        g('kOn').textContent   = fN(onDev);
        g('kOnS').textContent  = pct(onDev,totDev) + '% of total';
        g('kOff').textContent  = fN(offDev);
        g('kOffS').textContent = pct(offDev,totDev) + '% of total';
        g('kCam').textContent  = fN(totCam);
        g('kCamS').textContent = fN(onCam) + ' online';
        g('heroMeta').textContent = (r.manager_name ? r.manager_name + ' · ' : '') + all.length + ' warehouses';
        g('heroUpd').textContent = 'Updated ' + new Date().toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});

        applyF();
        // Load IoT counts after table is rendered
        setTimeout(() => loadIotCounts(all), 100);
    } catch(e) {
        g('tbl').innerHTML = '<tr><td colspan="7" style="text-align:center;padding:2rem;color:#ef4444">Failed to load data</td></tr>';
    }
}

function applyF() {
    const st = g('fSt').value;
    const q  = g('fQ').value.toLowerCase().trim();
    const list = all.filter(w => {
        const cp = w.uptime_pct || pct(w.online_devices||0, w.total_devices||0);
        const wSt = cp>=80?'healthy':cp>=40?'partial':'down';
        if (st && wSt !== st) return false;
        if (q  && !(w.warehouse_name||'').toLowerCase().includes(q)) return false;
        return true;
    });
    g('cnt').textContent = list.length + ' warehouses';
    const el = g('whCount');
    if (el) { el.textContent = list.length; el.style.display = ''; }

    if (!list.length) {
        g('tbl').innerHTML = '<tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-low)">No warehouses found</td></tr>';
        return;
    }

    g('tbl').innerHTML = list.map(w => {
        const url    = WH_BASE + '/' + w.warehouse_id;
        const tot    = (w.nvr_total||0)+(w.bts_total||0)+(w.epc_total||0)+(w.ws_total||0);
        const on     = (w.nvr_online||0)+(w.bts_online||0)+(w.epc_online||0)+(w.ws_online||0);
        const off    = tot - on;
        const camT   = w.total_cameras  || 0;
        const camOn  = w.online_cameras || 0;
        const camCell = camT > 0
            ? `<span style="font-family:'IBM Plex Mono',monospace;font-weight:700">${fN(camOn)}/${fN(camT)}</span>`
            : '<span style="color:var(--text-low)">—</span>';
        return `<tr onclick="location.href='${url}'" style="cursor:pointer">
            <td style="font-weight:700;font-size:13px">${w.warehouse_name}</td>
            <td style="font-family:'IBM Plex Mono',monospace;font-weight:700">${fN(tot)}</td>
            <td style="font-family:'IBM Plex Mono',monospace;font-weight:700;color:#065f46">${fN(on)}</td>
            <td style="font-family:'IBM Plex Mono',monospace;font-weight:700;color:#991b1b">${fN(off)}</td>
            <td>${camCell}</td>
            <td id="iot-${w.warehouse_id}" style="font-size:11px;color:var(--text-low)">—</td>
            <td style="text-align:center"><a href="${url}" class="view-btn" onclick="event.stopPropagation()"><i class="ri-eye-line"></i> View</a></td>
        </tr>`;
    }).join('');
}

const GAS_API  = 'https://co2ph3master.agiletech.net.in/api';
const IOT_MAP  = @json($iotIdMap); // { nms_warehouse_id: iot_location_id }

async function loadIotCounts(warehouses) {
    const batch = 5;
    for (let i = 0; i < warehouses.length; i += batch) {
        const chunk = warehouses.slice(i, i + batch);
        await Promise.all(chunk.map(async w => {
            const cell   = document.getElementById('iot-' + w.warehouse_id);
            if (!cell) return;
            const iotId  = IOT_MAP[String(w.warehouse_id)];
            if (!iotId) { cell.textContent = '—'; return; }
            try {
                const r = await fetch(`${GAS_API}/devices?warehouse_id=${iotId}&page=1`);
                if (!r.ok) return;
                const j = await r.json();
                if (!j.success) { cell.textContent = '—'; return; }
                const total = j.count || 0;
                if (!total) { cell.textContent = '—'; return; }
                // Fetch all pages using correct 'page' param
                let allDevs = j.data?.data || [];
                const lastPage = j.data?.last_page || 1;
                for (let pg = 2; pg <= lastPage; pg++) {
                    const rp = await fetch(`${GAS_API}/devices?warehouse_id=${iotId}&page=${pg}`);
                    if (!rp.ok) break;
                    const jp = await rp.json();
                    allDevs = allDevs.concat(jp.data?.data || []);
                }
                const co2c = allDevs.filter(d=>(d.device_type||'').toUpperCase()==='CO2').length;
                const ph3c = allDevs.filter(d=>(d.device_type||'').toUpperCase()==='PH3').length;
                let html = `<span style="font-size:11px;font-weight:700;color:#1e293b">${total}</span><span style="font-size:10px;color:#64748b"> sensors</span>`;
                if (co2c || ph3c) {
                    html += '<br>';
                    if (co2c) html += `<span style="background:#EAF1FF;color:#1E4A99;padding:1px 6px;border-radius:3px;font-size:10px;font-weight:700;margin-right:2px">CO₂ ${co2c}</span>`;
                    if (ph3c) html += `<span style="background:#F1EBFB;color:#6D28D9;padding:1px 6px;border-radius:3px;font-size:10px;font-weight:700">PH₃ ${ph3c}</span>`;
                }
                cell.innerHTML = html;
            } catch { cell.textContent = '—'; }
        }));
    }
}

load();
</script>
@endsection
