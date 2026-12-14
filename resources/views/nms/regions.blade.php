@extends('layout.master')
@section('title','NMS — Regions')
@section('content')
@include('nms.partials.styles')

<style>
@import url('https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600;700&display=swap');

/* Tokens shared with the NMS dashboard and warehouse-detail pages */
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

.nd-reads { display:grid; grid-template-columns:repeat(4,1fr); gap:1px; background:rgba(255,255,255,.12);
    border-radius:10px; overflow:hidden; }
.nd-read { background:rgba(9,30,52,.55); padding:14px 16px 13px; }
.nd-read-name { display:flex; align-items:center; gap:7px; font-size:12.5px; font-weight:600; color:rgba(255,255,255,.78); }
.nd-read-name i { font-size:15px; color:var(--hazard); }
.nd-read-num { margin:9px 0 8px; display:flex; align-items:baseline; gap:6px; }
.nd-read-num b { font-size:25px; font-weight:700; line-height:1; }
.nd-read-num span { font-size:13px; color:rgba(255,255,255,.55); }
.nd-read-bar { display:flex; height:5px; border-radius:3px; background:rgba(255,255,255,.14); overflow:hidden; }
.nd-read-bar i { display:block; height:100%; transition:width .6s ease; }
.nd-read-foot { font-size:11.5px; margin-top:7px; color:rgba(255,255,255,.6); }
.nd-read-foot b { color:#FF9EA1; font-weight:600; }
.nd-hero-err { background:rgba(229,72,77,.18); border:1px solid rgba(229,72,77,.45); border-radius:8px;
    padding:10px 14px; font-size:13px; margin-top:14px; display:none; }

/* ── Regions table ─────────────────────────────────── */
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
.nd-search { border:1px solid var(--line); border-radius:8px; padding:6px 10px; font-size:12.5px; width:200px; background:#fff; }

.nd-wrap { overflow-x:auto; }
.nd-tbl { width:100%; min-width:760px; border-collapse:collapse; font-size:13px; }
.nd-tbl th { background:#FAF9F6; text-align:left; font-size:11.5px; font-weight:600; color:var(--mid);
    padding:0; border-bottom:1px solid var(--line); white-space:nowrap; }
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
.nd-reg-name { font-weight:600; font-size:14px; text-decoration:none; }
.nd-reg-name:hover { text-decoration:underline; }
.nd-reg-sub { font-size:11.5px; color:var(--low); margin-top:2px; }
.nd-seg { display:flex; height:9px; border-radius:5px; overflow:hidden; background:var(--paper-2); min-width:140px; }
.nd-seg i { display:block; height:100%; }
.nd-seg .on  { background:var(--ok); }
.nd-seg .off { background:var(--bad); opacity:.8; }
.nd-on  { color:var(--ok-ink); font-weight:600; }
.nd-off { color:var(--bad-ink); font-weight:600; }
.nd-status { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; padding:3px 9px; border-radius:999px; }
.nd-status::before { content:''; width:7px; height:7px; border-radius:50%; }
.s-ok   { background:var(--ok-soft);   color:var(--ok-ink); }   .s-ok::before   { background:var(--ok); }
.s-warn { background:var(--warn-soft); color:var(--warn-ink); } .s-warn::before { background:var(--warn); }
.s-bad  { background:var(--bad-soft);  color:var(--bad-ink); }  .s-bad::before  { background:var(--bad); }
.b-ok { background:var(--ok); } .b-warn { background:var(--warn); } .b-bad { background:var(--bad); }

.nd-empty { padding:34px 18px; text-align:center; color:var(--mid); font-size:13px; }
.nd-skel { display:block; height:14px; border-radius:4px; margin:14px 18px;
    background:linear-gradient(90deg,#F1EFEA 25%,#E6E3DC 50%,#F1EFEA 75%); background-size:400px 100%;
    animation:ndShimmer 1.4s infinite; }
.nd-hero .nd-skel { margin:0; height:25px; width:70%; background:linear-gradient(90deg,rgba(255,255,255,.08) 25%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.08) 75%); background-size:400px 100%; }
@keyframes ndShimmer { 0%{background-position:-400px 0} 100%{background-position:400px 0} }

@media (max-width:1100px) { .nd-reads { grid-template-columns:repeat(2,1fr); } }
@media (max-width:640px) {
    .nd-hero { padding:20px 16px; }
    .nd-search { width:100%; }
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
            <h1 class="nd-title" id="ndTitle">Regions</h1>
            <div class="nd-meta" id="ndMeta">Loading regions…</div>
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
        @foreach (['Region health','Warehouses','Devices online','Devices offline'] as $r)
            <div class="nd-read"><div class="nd-read-name">{{ $r }}</div><div class="nd-read-num"><span class="nd-skel"></span></div></div>
        @endforeach
    </div>
    <div class="nd-hero-err" id="ndErr" role="alert"></div>
</section>

<section class="nd-panel" aria-labelledby="ndListH">
    <div class="nd-panel-h">
        <h2 class="nd-h" id="ndListH">All regions <small id="ndCount"></small></h2>
        <div class="nd-tools">
            <div class="nd-tools" id="ndChips" role="group" aria-label="Filter by status"></div>
            <input type="search" class="nd-search" id="ndSearch" placeholder="Search region or manager" aria-label="Search regions" oninput="render()">
        </div>
    </div>
    <div class="nd-wrap">
        <table class="nd-tbl">
            <thead>
                <tr>
                    <th scope="col"><button type="button" class="nd-sort" data-key="region_name">Region <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="total_warehouses">Warehouses <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col" style="width:30%"><span style="display:block;padding:9px 16px">Devices online</span></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="online_devices">Online <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="offline_devices">Offline <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col" class="r"><button type="button" class="nd-sort" data-key="pct">Uptime <i class="ri-arrow-up-down-line" aria-hidden="true"></i></button></th>
                    <th scope="col"><span style="display:block;padding:9px 16px">Status</span></th>
                </tr>
            </thead>
            <tbody id="ndTbl">
                <tr><td colspan="7"><span class="nd-skel"></span><span class="nd-skel"></span><span class="nd-skel"></span></td></tr>
            </tbody>
        </table>
    </div>
</section>
</div>

<span id="regionDetailBase" style="display:none;">{{ route('nms.pages.region.detail', '') }}</span>

@include('nms.partials.primary-merge')
<script>
const NMS         = '{{ $nmsBase }}';
const REGION_BASE = document.getElementById('regionDetailBase').textContent.trim();
const el   = id => document.getElementById(id);
const fN   = n => new Intl.NumberFormat('en-IN').format(Math.round(n || 0));
const esc  = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const pct  = (a, b) => b > 0 ? Math.round(a / b * 100) : 0;
// Status follows device uptime: Healthy ≥ 80%, Partial ≥ 50%, Down below that
const STATUS = { ok: 'Healthy', warn: 'Partial', bad: 'Down' };
const tone   = p => p >= 80 ? 'ok' : p >= 50 ? 'warn' : 'bad';
const regUrl = name => REGION_BASE + '/' + encodeURIComponent(name ?? '');

let all = [];
let statusFilter = '';
let sortKey = 'pct', sortDir = 1;   // lowest uptime first

function readout(icon, name, numHtml, barHtml, foot) {
    return `<div class="nd-read">
        <div class="nd-read-name"><i class="${icon}" aria-hidden="true"></i>${name}</div>
        <div class="nd-read-num num">${numHtml}</div>
        ${barHtml || ''}
        <div class="nd-read-foot">${foot}</div>
    </div>`;
}

function renderHero(s) {
    const devP = pct(s.online_devices, s.total_devices);
    const c = { ok: 0, warn: 0, bad: 0 };
    all.forEach(r => c[r.tone]++);
    const n = all.length || 1;
    const offRegions = all.filter(r => (r.offline_devices || 0) > 0).length;

    el('ndMeta').textContent = `${fN(all.length)} regions and ${fN(s.total_warehouses)} warehouses, updated `
        + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
    el('ndOverall').textContent = devP + '%';
    el('ndReads').innerHTML =
          readout('ri-map-pin-2-line', 'Region health',
                `<b>${fN(c.ok)}</b><span style="font-family:Inter,sans-serif">of ${fN(all.length)} healthy</span>`,
                `<div class="nd-read-bar" role="img" aria-label="${c.ok} healthy, ${c.warn} partial, ${c.bad} down">
                    <i class="b-ok" style="width:${c.ok / n * 100}%"></i><i class="b-warn" style="width:${c.warn / n * 100}%"></i><i class="b-bad" style="width:${c.bad / n * 100}%"></i></div>`,
                `${fN(c.warn)} partial, <b>${fN(c.bad)}</b> down`)
        + readout('ri-building-2-line', 'Warehouses',
                `<b>${fN(s.total_warehouses)}</b>`, '',
                `across ${fN(all.length)} regions`)
        + readout('ri-checkbox-circle-line', 'Devices online',
                `<b>${fN(s.online_devices)}</b><span>/ ${fN(s.total_devices)}</span>`,
                `<div class="nd-read-bar" role="img" aria-label="${devP}% online"><i class="b-${tone(devP)}" style="width:${devP}%"></i></div>`,
                'NVRs, BTS and workstations')
        + readout('ri-error-warning-line', 'Devices offline',
                `<b>${fN(s.offline_devices)}</b>`, '',
                `in <b>${fN(offRegions)}</b> of ${fN(all.length)} regions`);

    const nav = el('nmsNavTime');
    if (nav) nav.textContent = 'Updated ' + new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
}

function renderChips() {
    const c = { ok: 0, warn: 0, bad: 0 };
    all.forEach(r => c[r.tone]++);
    const chip = (val, label, count, dot) =>
        `<button type="button" class="nd-chip" aria-pressed="${statusFilter === val}" onclick="setStatus('${val}')">`
        + (dot ? `<span class="dot ${dot}"></span>` : '') + `${label}<span class="cnt">${fN(count)}</span></button>`;
    el('ndChips').innerHTML = chip('', 'All', all.length)
        + chip('ok', 'Healthy', c.ok, 'b-ok') + chip('warn', 'Partial', c.warn, 'b-warn') + chip('bad', 'Down', c.bad, 'b-bad');
}

function setStatus(v) { statusFilter = v; renderChips(); render(); }

function setSort(key) {
    if (sortKey === key) sortDir = -sortDir;
    else { sortKey = key; sortDir = key === 'region_name' || key === 'pct' ? 1 : -1; }
    render();
}

function render() {
    const q = el('ndSearch').value.trim().toLowerCase();
    const list = all.filter(r => {
        if (statusFilter && r.tone !== statusFilter) return false;
        if (q && ![r.region_name, r.manager_name].some(v => String(v || '').toLowerCase().includes(q))) return false;
        return true;
    }).sort((a, b) => {
        const x = a[sortKey], y = b[sortKey];
        const cmp = typeof x === 'string' ? String(x).localeCompare(String(y)) : (x || 0) - (y || 0);
        return cmp * sortDir || String(a.region_name).localeCompare(String(b.region_name));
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
        tbody.innerHTML = `<tr><td colspan="7"><div class="nd-empty">${all.length
            ? 'No regions match this filter. Clear the search or pick another status.'
            : 'No region data came back from the NMS. Use Refresh to try again.'}</div></td></tr>`;
        return;
    }
    tbody.innerHTML = list.map(r => {
        const tot = r.total_devices || 0, on = r.online_devices || 0, off = r.offline_devices || 0;
        const url = regUrl(r.region_name);
        return `<tr onclick="location.href='${url}'">
            <td><a class="nd-reg-name" href="${url}" onclick="event.stopPropagation()">${esc(r.region_name)}</a>
                ${r.manager_name ? `<div class="nd-reg-sub">${esc(r.manager_name)}</div>` : ''}</td>
            <td class="r num">${fN(r.total_warehouses)}</td>
            <td><div class="nd-seg" role="img" aria-label="${fN(on)} of ${fN(tot)} devices online">
                <i class="on" style="width:${tot ? on / tot * 100 : 0}%"></i><i class="off" style="width:${tot ? off / tot * 100 : 0}%"></i></div></td>
            <td class="r num nd-on">${fN(on)}</td>
            <td class="r num ${off ? 'nd-off' : ''}">${fN(off)}</td>
            <td class="r num">${r.pct}%</td>
            <td><span class="nd-status s-${r.tone}">${STATUS[r.tone]}</span></td>
        </tr>`;
    }).join('');
}

async function load() {
    const btn = el('ndRefresh');
    btn.classList.add('is-busy'); btn.disabled = true;
    try {
        // Primary NMS first, old NMS as fallback; Embedded PCs left out (see nms.partials.primary-merge)
        const d = await NmsMerge.load(NMS);
        all = d.regions.map(r => {
            const p = pct(r.online_devices, r.total_devices);
            return Object.assign({}, r, { pct: p, tone: tone(p) });
        });
        el('ndErr').style.display = 'none';
        renderHero(d.summary);
        renderChips();
        render();
    } catch (e) {
        console.error('NMS regions error:', e);
        el('ndErr').textContent = 'Couldn’t load region data: ' + (e.message || 'the NMS API did not respond') + '. Use Refresh to try again.';
        el('ndErr').style.display = 'block';
    } finally {
        btn.classList.remove('is-busy'); btn.disabled = false;
    }
}

document.querySelectorAll('.nd-sort').forEach(b => b.addEventListener('click', () => setSort(b.dataset.key)));
load();
</script>
@endsection
