@extends('layout.master')
@section('title','NMS — Warehouse')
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
.wh-hero { background:linear-gradient(135deg,#123152 0%,#1B4C7A 55%,#0E3457 100%);
    border-radius:14px; padding:26px 28px 22px; margin-bottom:20px;
    color:#fff; box-shadow:0 10px 28px rgba(18,49,82,.28);
    position:relative; overflow:hidden; }
.wh-hero::before { content:''; position:absolute; top:-70px; right:-70px; width:240px; height:240px;
    border-radius:50%; background:rgba(255,255,255,.07); }
.wh-hero::after  { content:''; position:absolute; bottom:-60px; left:22%; width:180px; height:180px;
    border-radius:50%; background:rgba(255,255,255,.04); }
.wh-hero-top { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex-wrap:wrap; position:relative; z-index:1; margin-bottom:18px; }
.wh-hero-ico { width:50px; height:50px; border-radius:12px; background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:21px; color:#fff; flex-shrink:0; }
.wh-hero-name { font-family:'Oswald',sans-serif; font-size:23px; font-weight:500; letter-spacing:.01em; text-transform:uppercase; line-height:1.1; }
.wh-hero-meta { font-size:11px; color:rgba(255,255,255,.55); margin-top:6px; font-family:'Oswald',sans-serif; letter-spacing:.03em; }
.wh-badge { display:inline-flex; align-items:center; gap:7px; padding:6px 14px 6px 10px; border-radius:20px;
    font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; border:1px solid; }
.wh-pulse { width:9px; height:9px; border-radius:50%; box-shadow:0 0 9px 2px currentColor; animation:wPulse 2s infinite; }
@keyframes wPulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.45;transform:scale(.8)} }
#kpiRow { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; }
@media(max-width:700px){ #kpiRow{grid-template-columns:repeat(2,1fr);} }
.wkc { padding:18px 18px 16px; border:1px solid rgba(255,255,255,.6); border-radius:14px;
    transition:transform .15s, box-shadow .15s; position:relative; overflow:hidden;
    box-shadow:0 4px 16px rgba(0,0,0,.08); }
.wkc:hover { transform:translateY(-2px); box-shadow:0 8px 24px rgba(0,0,0,.12); }
.wkc[onclick] { cursor: pointer; }
.wkc-watermark { position:absolute; right:-12px; bottom:-18px; font-size:72px; line-height:1;
    opacity:.10; transform:rotate(-10deg); pointer-events:none; }
.wkc-title { display:flex; align-items:center; gap:8px; margin-bottom:14px; }
.wkc-title i { font-size:16px; }
.wkc-title span { font-size:13px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; }
.wkc-sub-row { display:grid; gap:8px; }
.wkc-sub-row.cols2 { grid-template-columns:1fr 1fr; }
.wkc-sub-row.cols3 { grid-template-columns:1fr 1fr 1fr; }
.wkc-sub { border-radius:9px; padding:10px 8px; text-align:center; border:1px solid rgba(0,0,0,.06); }
.wkc-sub-val { font-family:'IBM Plex Mono',monospace; font-size:1.6rem; font-weight:800; line-height:1; }
.wkc-sub-lbl { font-size:9px; font-weight:700; text-transform:uppercase; letter-spacing:.08em; margin-top:5px; opacity:.6; }
.sto-bar { height:4px; background:rgba(255,255,255,.2); border-radius:2px; overflow:hidden; margin-top:6px; }
.sto-bar-f { height:100%; border-radius:2px; }
.wsec { display:flex; align-items:center; gap:9px; margin:24px 0 13px;
    font-family:'Oswald',sans-serif; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.14em; color:var(--text-mid); }
.wsec::after { content:''; flex:1; height:1px; background:var(--card-line); }
.wsec i { font-size:13px; color:var(--hazard-deep); }
.dcard { border-radius:10px; margin-bottom:12px; overflow:hidden; border:1px solid var(--card-line); background:#fff;
    box-shadow:0 1px 3px rgba(20,23,28,.05); transition:transform .12s, box-shadow .12s; }
.dcard:hover { transform:translateY(-1px); box-shadow:0 6px 18px rgba(20,23,28,.09); }
.dcard.doff { border-color:#F3C2C2; background:#FFF8F8; }
.dcard-h { display:flex; align-items:center; gap:12px; padding:14px 18px; border-bottom:1px solid var(--paper-2); }
.dcard-ico { width:38px; height:38px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:17px; flex-shrink:0; }
.dcard-name { font-family:'Oswald',sans-serif; font-size:14.5px; font-weight:600; letter-spacing:.01em; text-transform:uppercase; color:var(--text-hi); }
.dcard-sub  { font-size:10.5px; color:var(--text-low); margin-top:3px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; font-family:'IBM Plex Mono',monospace; }
.dcard-b { padding:16px 18px; }
.stat-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(90px,1fr)); gap:8px; margin-bottom:14px; }
.stat-box { border-radius:7px; padding:10px 12px; border:1px solid; text-align:center; background:var(--paper); }
.stat-lbl { font-size:8.5px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; margin-bottom:4px; }
.stat-val { font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:700; line-height:1; }
.sb-blue   { background:#EAF1FF; border-color:#BFD6FF; } .sb-blue .stat-lbl { color:#2A5FBE; } .sb-blue .stat-val { color:#1E4A99; }
.sb-green  { background:var(--signal-soft); border-color:#B7E4C7; } .sb-green .stat-lbl { color:#1B7A45; } .sb-green .stat-val { color:#155C34; }
.sb-red    { background:var(--alert-soft); border-color:#F3C2C2; } .sb-red .stat-lbl { color:#B93337; } .sb-red .stat-val { color:#96262A; }
.sb-orange { background:var(--warn-soft); border-color:#F6D9A8; } .sb-orange .stat-lbl { color:#A5701F; } .sb-orange .stat-val { color:#7D5314; }
.sb-navy   { background:var(--paper-2); border-color:var(--card-line); } .sb-navy .stat-lbl { color:var(--text-mid); } .sb-navy .stat-val { color:var(--text-hi); }
.nvr-sum { display:flex; align-items:center; gap:14px; background:var(--paper);
    border-radius:8px; padding:12px 14px; margin-bottom:14px; border:1px solid var(--card-line); }
.nvr-sum-mid { flex:1; min-width:0; }
.nvr-sum-num { font-family:'IBM Plex Mono',monospace; font-size:26px; font-weight:800; line-height:1; }
.nvr-sum-den { font-size:12px; color:var(--text-low); font-weight:500; }
.nvr-sum-pct { font-size:12px; font-weight:700; margin-left:4px; }
.chip { display:inline-flex; align-items:center; gap:6px; padding:4px 10px 4px 8px;
    border-radius:4px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; border:1px solid; }
.chi-ok   { background:var(--signal-soft); color:#166534; border-color:#B7E4C7; }
.chi-err  { background:var(--alert-soft); color:#9F1D22; border-color:#F3C2C2; }
.chi-warn { background:var(--warn-soft); color:#8A5A15; border-color:#F6D9A8; }
.chi-dot  { width:6px; height:6px; border-radius:50%; background:currentColor; box-shadow:0 0 6px 1px currentColor; }
.sublbl { font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:.1em; color:var(--text-low); margin-bottom:8px; font-family:'Oswald',sans-serif; }
.cam-tbl-wrap { border:1px solid var(--card-line); border-radius:7px; overflow:hidden; }
.cam-tbl-scroll { max-height:380px; overflow-y:auto; }
.ctbl { width:100%; border-collapse:collapse; }
.ctbl thead th { background:var(--paper-2); color:var(--text-mid); font-size:8.5px; font-weight:800;
    text-transform:uppercase; letter-spacing:.07em; padding:8px 12px;
    border-bottom:1.5px solid var(--card-line); text-align:left; white-space:nowrap; position:sticky; top:0; z-index:1; }
.ctbl tbody td { padding:7px 12px; font-size:11.5px; border-bottom:1px solid var(--paper-2); color:var(--text-hi); vertical-align:middle; }
.ctbl tbody tr:last-child td { border-bottom:none; }
.ctbl tbody tr:hover td { background:var(--paper); }
.ctbl tr.crow-off td { background:#FFF8F8; }
.gtbl-wrap { border:1px solid var(--card-line); border-radius:7px; overflow:hidden; overflow-x:auto; }
.gtbl { width:100%; border-collapse:collapse; }
.gtbl thead th { background:var(--paper-2); color:var(--text-mid); font-size:8.5px; font-weight:800;
    text-transform:uppercase; letter-spacing:.07em; padding:8px 12px;
    border-bottom:1.5px solid var(--card-line); text-align:left; white-space:nowrap; }
.gtbl tbody td { padding:7px 12px; font-size:11.5px; border-bottom:1px solid var(--paper-2); color:var(--text-hi); vertical-align:middle; }
.gtbl tbody tr:last-child td { border-bottom:none; }
.gtbl tbody tr:hover td { background:var(--paper); }
.gtbl tr.grow-off td { background:#FFF8F8; color:var(--text-low); }
.nip { font-family:'IBM Plex Mono',monospace; font-size:10px; background:var(--paper-2);
    padding:2px 7px; border-radius:4px; border:1px solid var(--card-line); color:var(--text-mid); }
.npt { background:var(--ink); color:rgba(255,255,255,.6); border-radius:3px; padding:0 4px; font-size:9px; margin-left:1px; }
.rpills { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
.rp   { background:var(--paper); border:1px solid var(--card-line); border-radius:6px; padding:7px 12px; text-align:center; min-width:60px; }
.rpv  { font-family:'IBM Plex Mono',monospace; font-size:13px; font-weight:800; color:var(--text-hi); line-height:1; }
.rpl  { font-size:8px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--text-low); margin-top:3px; }
.gw   { position:relative; width:56px; height:56px; flex-shrink:0; }
.gw svg { transform:rotate(-90deg); }
.gi   { position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; line-height:1; }
.gv   { font-family:'IBM Plex Mono',monospace; font-weight:800; font-size:12px; }
.gl   { font-size:7px; font-weight:700; text-transform:uppercase; color:var(--text-low); margin-top:2px; }
.bts-sum { display:flex; align-items:center; gap:14px; background:var(--paper);
    border-radius:8px; padding:12px 14px; margin-bottom:14px; border:1px solid var(--card-line); }
.bts-sum-mid { flex:1; min-width:0; }
.bts-sum-num { font-family:'IBM Plex Mono',monospace; font-size:26px; font-weight:800; color:var(--signal); line-height:1; }
.ifc { background:var(--paper); border-radius:6px; padding:10px 12px; border:1px solid var(--card-line); margin-bottom:7px; }
.ifc:last-child { margin-bottom:0; }
.ifc.up { border-color:#B7E4C7; background:var(--signal-soft); }
.ifc.dn { border-color:#F3C2C2; background:#FFF8F8; }
.tbdg { font-size:9px; padding:2px 7px; border-radius:3px; font-weight:700; border:1px solid; text-transform:uppercase; letter-spacing:.03em; }
.tbdg-nvr { background:#EAF1FF; color:#2A5FBE; border-color:#BFD6FF; }
.tbdg-bts { background:var(--signal-soft); color:#1B7A45; border-color:#B7E4C7; }
.tbdg-epc { background:var(--warn-soft); color:#A5701F; border-color:#F6D9A8; }
.tbdg-def { background:var(--paper-2); color:var(--text-mid); border-color:var(--card-line); }
.tbdg-ws { background:#EDEBFB; color:#5B21B6; border-color:#D9D3F5; }
.tbdg-co2 { background:#EAF1FF; color:#2A5FBE; border-color:#BFD6FF; }
.tbdg-ph3 { background:#F1EBFB; color:#6D28D9; border-color:#DDD0F5; }
.d-ico { width:28px; height:28px; border-radius:6px; display:inline-flex; align-items:center; justify-content:center; font-size:13px; margin-right:7px; vertical-align:middle; flex-shrink:0; }
.ico-nvr { background:#182634; color:#6FA8F5; border:1px solid #223349; }
.ico-bts { background:#122A22; color:#4ADE94; border:1px solid #1C3F32; }
.ico-epc { background:#2B2210; color:#FFC864; border:1px solid #40320F; }
.ico-def { background:#1C2027; color:#8B95A1; border:1px solid #2B313A; }
.ico-ws  { background:#241C38; color:#B39DF0; border:1px solid #382A57; }
.ico-co2 { background:#182634; color:#6FA8F5; }
.ico-ph3 { background:#241B33; color:#B892F0; }
.dev-tbl-card { background:#fff; border:1px solid var(--card-line); border-radius:8px; overflow:hidden; margin-bottom:20px; box-shadow:0 1px 3px rgba(20,23,28,.05); }
.dev-tbl-hdr  { padding:13px 18px; border-bottom:1px solid var(--card-line); font-family:'Oswald',sans-serif; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:.1em; color:var(--text-mid); display:flex; align-items:center; gap:7px; background:var(--paper); }
.dev-tbl-hdr i { color:var(--hazard-deep); }
.dev-tbl-count { margin-left:auto; background:var(--hazard); color:var(--ink); font-family:'IBM Plex Mono',monospace;
    font-size:10.5px; font-weight:700; letter-spacing:0; text-transform:none; padding:2px 9px; border-radius:10px; }
.dev-tbl-count-iot { margin-left:0; background:#DCEBFF; color:#1E4A99; }
.dtbl { width:100%; border-collapse:collapse; }
.dtbl thead th { background:var(--paper-2); color:var(--text-mid); font-size:8.5px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; padding:8px 14px; border-bottom:1.5px solid var(--card-line); text-align:left; white-space:nowrap; }
.dtbl tbody td { padding:10px 14px; border-bottom:1px solid var(--paper-2); font-size:12px; color:var(--text-hi); vertical-align:middle; }
.dtbl tbody tr:last-child td { border-bottom:none; }
.dtbl tbody tr:hover td { background:var(--paper); }
.dtbl tr.drow-off td { background:#FFF8F8; }
.dtbl tr.devrow-click { cursor:pointer; }
.dtbl tr.devrow-click:hover td { background:var(--hazard-soft); }
@keyframes dcardFlash { 0%{box-shadow:0 0 0 3px var(--hazard),0 6px 18px rgba(20,23,28,.12);} 100%{box-shadow:0 1px 3px rgba(20,23,28,.05);} }
.dcard-jump-flash { animation:dcardFlash 1.5s ease-out; }
.sig { display:flex; align-items:flex-end; gap:2px; height:13px; }
.sig span { width:3px; border-radius:1px; background:var(--paper-2); }
.sig.s4 span:nth-child(-n+4) { background:var(--signal); }
.sig.s3 span:nth-child(-n+3) { background:var(--signal); }
.sig.s2 span:nth-child(-n+2) { background:var(--hazard); }
.sig.s1 span:nth-child(-n+1) { background:var(--alert); }
.cam-bar-wrap { display:flex; align-items:center; gap:6px; }
.cam-bar { width:56px; height:4px; background:var(--paper-2); border-radius:2px; overflow:hidden; flex-shrink:0; }
.cam-bar-fill { height:100%; border-radius:2px; }
/* IoT */
.iot-overview { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; }
.iot-device-card { background:#fff; border-radius:8px; border:1px solid var(--card-line); padding:16px; box-shadow:0 1px 3px rgba(20,23,28,.05); }
.iot-device-card-hdr { display:flex; align-items:center; gap:10px; margin-bottom:12px; }
.iot-device-ico { width:36px; height:36px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; }
.iot-device-name { font-family:'Oswald',sans-serif; font-size:13.5px; font-weight:600; text-transform:uppercase; letter-spacing:.02em; color:var(--text-hi); }
.iot-device-sub  { font-size:10px; color:var(--text-low); }
.iot-stats-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; }
.iot-stat { background:var(--paper); border-radius:6px; padding:8px; text-align:center; border:1px solid var(--paper-2); }
.iot-stat-val { font-family:'IBM Plex Mono',monospace; font-size:18px; font-weight:800; line-height:1; }
.iot-stat-lbl { font-size:8px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; color:var(--text-low); margin-top:3px; }
.iot-tbl { width:100%; border-collapse:collapse; }
.iot-tbl thead th { background:var(--paper-2); color:var(--text-mid); font-size:8.5px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; padding:8px 12px; border-bottom:1.5px solid var(--card-line); text-align:left; white-space:nowrap; }
.iot-tbl tbody td { padding:8px 12px; font-size:11.5px; border-bottom:1px solid var(--paper-2); color:var(--text-hi); vertical-align:middle; }
.iot-tbl tbody tr:last-child td { border-bottom:none; }
.iot-tbl tbody tr:hover td { background:var(--paper); }
.iot-threshold-note { display:flex; flex:1; flex-wrap:wrap; gap:4px 14px; padding:0; background:transparent; color:var(--text-mid); font-size:10.5px; font-weight:700; line-height:1.5; }
.iot-threshold-note .iot-note-normal { color:#166534; }
.iot-threshold-note .iot-note-severe { color:#c2410c; }
.iot-threshold-note .iot-note-critical { color:#b91c1c; }
.iot-threshold-note .iot-note-offline { color:#6b7280; }
.iot-level-normal{color:#166534}.iot-level-severe{color:#8A5A15}.iot-level-critical{color:#9F1D22}.iot-level-unknown{color:var(--text-low)}
.iot-badge{display:inline-flex;align-items:center;gap:3px;padding:2px 9px;border-radius:4px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;border:1px solid}
.ib-normal{background:var(--signal-soft);color:#166534;border-color:#B7E4C7}.ib-severe{background:var(--warn-soft);color:#8A5A15;border-color:#F6D9A8}
.ib-critical{background:var(--alert-soft);color:#9F1D22;border-color:#F3C2C2}.ib-unknown{background:var(--paper-2);color:var(--text-mid);border-color:var(--card-line)}
.iot-history { background:#fff; border:1px solid var(--card-line); border-radius:10px; padding:18px; margin-bottom:14px; box-shadow:0 1px 3px rgba(20,23,28,.05); position:relative; }
.iot-history-loading { position:absolute; inset:0; background:rgba(255,255,255,.72); backdrop-filter:blur(1px); display:none; align-items:center; justify-content:center; border-radius:10px; z-index:5; }
.iot-history-loading .nms-spinner { margin:0; }
.iot-history-head { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:15px; }
.iot-history-heading { display:flex; align-items:flex-start; gap:10px; }
.iot-history-icon { width:32px; height:32px; display:flex; align-items:center; justify-content:center; border-radius:7px; background:#E6F6F3; color:#0F766E; font-size:16px; flex-shrink:0; }
.iot-history-title { font-family:'Oswald',sans-serif; font-size:14px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--text-hi); line-height:1.1; }
.iot-history-subtitle { color:var(--text-low); font-size:10px; margin-top:4px; }
.iot-history-controls { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.iot-history-controls button { border:1px solid var(--card-line); background:#fff; color:var(--text-mid); border-radius:5px; padding:6px 10px; font-size:10px; font-weight:700; cursor:pointer; }
.iot-history-controls button.active { background:var(--ink); border-color:var(--ink); color:#fff; }
.iot-history-views { display:flex; gap:5px; flex-wrap:wrap; margin-bottom:12px; }
.iot-history-views button { border:1px solid var(--card-line); background:#fff; color:var(--text-mid); border-radius:5px; padding:6px 10px; font-size:10px; font-weight:700; cursor:pointer; }
.iot-history-views button.active { background:#E6F6F3; border-color:#9DDDD5; color:#0F766E; }
.iot-history-gastype { display:flex; gap:6px; margin-bottom:12px; }
.iot-history-gastype button { border:1px solid var(--card-line); background:#fff; color:var(--text-mid); border-radius:5px; padding:6px 12px; font-size:10.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px; }
.iot-history-gastype button.gas-active-co2 { background:#EAF1FF; border-color:#BFD6FF; color:#1d4ed8; }
.iot-history-gastype button.gas-active-ph3 { background:#F1EBFB; border-color:#DDD0F5; color:#6d28d9; }
.iot-history-perdevice-btn { margin-left:auto; background:#F5F9FF !important; border-color:#BFD6FF !important; color:#1d4ed8 !important; }
.perdevice-modal-backdrop { position:fixed; inset:0; background:rgba(11,27,43,.55); display:none; align-items:center; justify-content:center; z-index:2000; padding:20px; }
.perdevice-modal-backdrop.open { display:flex; }
.perdevice-modal { background:#fff; border-radius:14px; width:100%; max-width:760px; max-height:88vh; overflow-y:auto; box-shadow:0 20px 60px rgba(11,27,43,.35); }
.perdevice-modal-hdr { display:flex; align-items:center; gap:12px; padding:18px 20px; border-bottom:1px solid var(--card-line); position:sticky; top:0; background:#fff; z-index:1; }
.perdevice-modal-title { font-family:'Oswald',sans-serif; font-size:15px; font-weight:600; text-transform:uppercase; letter-spacing:.03em; color:var(--text-hi); }
.perdevice-modal-sub { font-size:10.5px; color:var(--text-low); margin-top:2px; }
.perdevice-modal-close { margin-left:auto; width:30px; height:30px; border-radius:8px; border:1px solid var(--card-line); background:#fff; cursor:pointer; display:flex; align-items:center; justify-content:center; color:var(--text-mid); font-size:16px; }
.perdevice-modal-close:hover { background:var(--paper); }
.perdevice-modal-body { padding:18px 20px 22px; }
.perdevice-device-select { width:100%; padding:9px 12px; border:1px solid var(--card-line); border-radius:7px; font-size:12.5px; font-weight:600; color:var(--text-hi); background:#fff; margin-bottom:16px; }
.perdevice-days-row { display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap; }
.perdevice-days-row button { border:1px solid var(--card-line); background:#fff; color:var(--text-mid); border-radius:5px; padding:6px 12px; font-size:10.5px; font-weight:700; cursor:pointer; }
.perdevice-days-row button.active { background:var(--ink); border-color:var(--ink); color:#fff; }
.perdevice-select-row { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
.perdevice-select-row .perdevice-device-select { margin-bottom:16px; }
.perdevice-device-block { border:1px solid var(--card-line); border-radius:10px; padding:14px; margin-bottom:14px; }
.perdevice-device-block:last-child { margin-bottom:0; }
.perdevice-device-hdr { display:flex; align-items:baseline; gap:8px; margin-bottom:10px; flex-wrap:wrap; }
.perdevice-device-name { font-family:'Oswald',sans-serif; font-size:12.5px; font-weight:600; text-transform:uppercase; letter-spacing:.02em; color:var(--text-hi); }
.perdevice-device-counts { font-size:10px; color:var(--text-low); }
.perdevice-severity-legend { display:flex; gap:14px; flex-wrap:wrap; margin-bottom:16px; font-size:10px; color:var(--text-mid); font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
.perdevice-severity-legend span { display:inline-flex; align-items:center; gap:5px; }
.perdevice-summary-list { margin-top:14px; border-top:1px solid var(--card-line); padding-top:10px; }
.perdevice-summary-row { display:flex; align-items:center; gap:8px; padding:5px 0; flex-wrap:wrap; }
.perdevice-summary-dot { width:9px; height:9px; border-radius:50%; flex-shrink:0; }
.perdevice-summary-name { font-family:'Oswald',sans-serif; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.02em; color:var(--text-hi); }
.perdevice-summary-counts { font-size:10px; color:var(--text-low); margin-left:auto; }
.perdevice-kpis { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:16px; }
.perdevice-kpi { background:var(--paper); border:1px solid var(--paper-2); border-radius:8px; padding:9px 10px; text-align:center; }
.perdevice-kpi-val { font-family:'IBM Plex Mono',monospace; font-size:16px; font-weight:800; color:var(--text-hi); }
.perdevice-kpi-lbl { font-size:8px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--text-low); margin-top:3px; }
.perdevice-chart-wrap { height:220px; margin-bottom:6px; }
.perdevice-empty { text-align:center; color:var(--text-low); font-size:11.5px; padding:40px 10px; }
.iot-history-kpis { display:grid; grid-template-columns:repeat(3,1fr); gap:7px; margin-bottom:12px; }
.iot-history-kpi { background:var(--paper); border:1px solid var(--paper-2); border-radius:7px; padding:10px 12px; }
.iot-history-kpi-val { font-family:'IBM Plex Mono',monospace; font-size:18px; font-weight:800; color:var(--text-hi); }
.iot-history-kpi-lbl { font-size:8px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; color:var(--text-low); margin-top:3px; }
.iot-history-kpi.critical { background:var(--alert-soft); border-color:#F3C2C2; }
.iot-history-kpi.severe { background:var(--warn-soft); border-color:#F6D9A8; }
.iot-history-kpi.normal { background:var(--signal-soft); border-color:#B7E4C7; }
.iot-history-kpi.critical .iot-history-kpi-val { color:#96262A; }
.iot-history-kpi.severe .iot-history-kpi-val { color:#7D5314; }
.iot-history-kpi.normal .iot-history-kpi-val { color:#155C34; }
.iot-history-summary { display:grid; grid-template-columns:minmax(0,1fr) 220px; gap:12px; margin-bottom:12px; }
.iot-history-chart-panel { min-width:0; border:1px solid var(--paper-2); border-radius:8px; padding:10px 12px 4px; }
.iot-history-panel-label { display:flex; justify-content:space-between; align-items:center; gap:8px; color:var(--text-low); font-size:9px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; margin-bottom:3px; }
.iot-history-panel-label strong { color:var(--text-mid); font-family:'IBM Plex Mono',monospace; font-size:10px; letter-spacing:0; }
.iot-history-breakdown { border:1px solid var(--paper-2); border-radius:8px; padding:12px; }
.iot-history-breakdown-title { color:var(--text-mid); font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; margin-bottom:10px; }
.iot-history-meter { height:9px; display:flex; overflow:hidden; border-radius:4px; background:var(--paper-2); margin-bottom:10px; }
.iot-history-meter span { min-width:0; transition:width .2s ease; }
.iot-history-meter-critical { background:var(--alert); }.iot-history-meter-severe { background:var(--warn); }.iot-history-meter-normal { background:var(--signal); }.iot-history-meter-unknown { background:var(--text-low); }
.iot-history-breakdown-row { display:flex; align-items:center; gap:6px; font-size:10px; color:var(--text-mid); margin-top:7px; }
.iot-history-breakdown-row strong { margin-left:auto; color:var(--text-hi); font-family:'IBM Plex Mono',monospace; }
.iot-history-dot { width:7px; height:7px; border-radius:50%; flex-shrink:0; }
.iot-history-dot-critical { background:var(--alert); }.iot-history-dot-severe { background:var(--warn); }.iot-history-dot-normal { background:var(--signal); }.iot-history-dot-unknown { background:var(--text-low); }
.iot-history-chart { height:245px; position:relative; padding-top:4px; }
.iot-history-note { font-size:10px; color:var(--text-low); margin-top:8px; display:flex; align-items:center; gap:5px; }
@media(max-width:700px){.iot-history-summary{grid-template-columns:1fr}.iot-history-breakdown{min-height:0}}
@media(max-width:600px){.iot-history-kpis{grid-template-columns:1fr 1fr}.iot-history-kpi:last-child{grid-column:span 2}}
</style>

<div class="nms">
@include('nms.partials.nav')

<div style="display:flex;align-items:center;gap:5px;margin-bottom:11px;font-size:12px;font-weight:600;color:var(--muted)">
    <a href="{{ route('nms.pages.regions') }}" style="color:var(--blue);text-decoration:none">Warehouses</a>
    <i class="ri-arrow-right-s-line"></i>
    <span id="bcR"></span>
    <i class="ri-arrow-right-s-line"></i>
    <span id="bcW" style="color:var(--text)">Loading…</span>
</div>

<div class="wh-hero">
    <div class="wh-hero-top">
        <div style="display:flex;align-items:center;gap:14px;position:relative;z-index:1">
            <div class="wh-hero-ico"><i class="ri-archive-line"></i></div>
            <div>
                <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.4);margin-bottom:3px">Warehouse</div>
                <div class="wh-hero-name" id="wName">Loading…</div>
                <div class="wh-hero-meta" id="wMeta"></div>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;position:relative;z-index:1">
            <div id="wStatus"></div>
            <div style="font-size:10px;color:rgba(255,255,255,.35)" id="wUpd"></div>
        </div>
    </div>
    <div class="wkpi" id="kpiRowInHero" style="display:none"></div>
</div>

{{-- KPI Cards — light theme outside hero --}}
<div id="kpiRow" style="margin-bottom:20px"></div>

<div id="secIoT" style="display:none">
    <div class="wsec"><i class="ri-flask-line"></i> IoT Gas Monitoring</div>
    <div id="iotCards"></div>
</div>
<div id="secNvr" style="display:none"><div class="wsec"><i class="ri-hard-drive-2-line"></i> CCTV Details</div><div id="nvrCards"></div></div>
<div id="secBts" style="display:none"><div class="wsec"><i class="ri-router-line"></i> Base Transceiver Station (BTS)</div><div id="btsCards"></div></div>

<div class="dev-tbl-card" id="devTblCard" style="display:none">
    <div class="dev-tbl-hdr"><i class="ri-server-line"></i> All Devices at this Warehouse
        <span class="dev-tbl-count" id="devTblCount" style="display:none"></span>
        <span class="dev-tbl-count dev-tbl-count-iot" id="devTblIotCount" style="display:none"></span>
    </div>
    <div style="overflow-x:auto">
        <table class="dtbl">
            <thead><tr><th>Device Name</th><th>Type</th><th>IP / Port / Sensors</th><th>Cameras / Clients</th><th>Last Polled</th><th>Status</th></tr></thead>
            <tbody id="devTblBody"></tbody>
        </table>
    </div>
</div>

</div>

<span id="regionDetailBase" style="display:none">{{ route('nms.pages.region.detail', '') }}</span>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
'use strict';
const NMS = '{{ $nmsBase }}';
const NMS_PRIMARY = '{{ $nmsPrimaryBase ?? "https://cwcnms.in:82/api/nms/v1" }}';
const WID = '{{ $warehouseId }}';

// Old NMS's is_active flag for this warehouse, read once from its /warehouses list (see fetchNmsWarehouse).
let OLD_IS_ACTIVE;

// Fetch one NMS's warehouse record; resolves to null when it isn't there or the call fails.
async function fetchWarehouseFrom(base, timeoutMs = 8000) {
    const ctl = new AbortController();
    const t = setTimeout(() => ctl.abort(), timeoutMs);
    try {
        const r = await fetch(base + '/warehouses/' + WID, { signal: ctl.signal });
        if (!r.ok) return null;
        const j = await r.json();
        const d = j && j.data;
        if (!d || (j.status && j.status !== 'success')) return null;
        if (d.warehouse_id == null && !(d.devices || []).length) return null;
        return d;
    } catch (e) {
        console.warn('[NMS] ' + base + ' unavailable', e);
        return null;
    } finally { clearTimeout(t); }
}

// Query the primary and the old NMS together. If the warehouse exists in both
// and is active in the old NMS, show both (if it is inactive there, primary only): warehouse details come from the primary (falling back to the old NMS
// for missing fields) and the device lists are merged. Each device remembers which
// NMS it came from (_nms) so per-device calls (bts-detail) go to the right one,
// and gets a source-prefixed key (_key) so DOM ids never collide between the two.
async function fetchNmsWarehouse() {
    const same = NMS_PRIMARY === NMS;
    const [pri, oldRaw] = await Promise.all([
        fetchWarehouseFrom(NMS_PRIMARY),
        same ? Promise.resolve(null) : fetchWarehouseFrom(NMS),
    ]);
    // In both NMSes but inactive in the old one → show only the primary's data.
    // The old NMS's /warehouses/{id} doesn't return is_active (only its /warehouses
    // list does), so when the warehouse is in both, read the flag from the list.
    // (If the flag still can't be found it counts as active.)
    if (pri && oldRaw && oldRaw.is_active === undefined && OLD_IS_ACTIVE !== undefined) oldRaw.is_active = OLD_IS_ACTIVE;
    if (pri && oldRaw && oldRaw.is_active === undefined) {
        try {
            const ctl = new AbortController();
            const t = setTimeout(() => ctl.abort(), 30000);
            const r = await fetch(NMS + '/warehouses', { signal: ctl.signal }).finally(() => clearTimeout(t));
            const list = r.ok ? ((await r.json()).data || []) : [];
            const row = list.find(w => String(w.warehouse_id) === String(WID));
            if (row && row.is_active !== undefined) oldRaw.is_active = OLD_IS_ACTIVE = row.is_active;
        } catch (e) { console.warn('[NMS] could not read is_active from old NMS list', e); }
    }
    const v = oldRaw && oldRaw.is_active;
    const oldInactive = v === false || v === 0 || v === '0' || String(v).toLowerCase() === 'false';
    const old = (pri && oldInactive) ? null : oldRaw;
    if (pri && oldInactive) console.info('[NMS] warehouse ' + WID + ' is inactive in the old NMS — showing primary data only');
    const tag = (list, base, src) => (list || []).map(d => ({ ...d, _nms: base, _src: src, _key: src + '-' + d.device_id }));
    const priDevs = tag(pri?.devices, NMS_PRIMARY, 'p');
    const oldDevs = tag(old?.devices, NMS, 'o');

    // Drop old-NMS devices that are the same physical device as one in the primary.
    const sig = d => d.ip ? `${d.type}|${d.ip}|${d.port ?? ''}` : `${d.type}|${(d.name || '').trim().toLowerCase()}`;
    const seen = new Set(priDevs.map(sig));
    const devices = priDevs.concat(oldDevs.filter(d => !seen.has(sig(d))));

    console.info('[NMS] warehouse ' + WID + ': primary ' + (pri ? priDevs.length + ' devices' : 'not found') +
        ', old ' + (old ? oldDevs.length + ' devices' : 'not found') + ', merged ' + devices.length);

    const merged = { ...(old || {}) };
    Object.entries(pri || {}).forEach(([k, v]) => { if (v != null && v !== '') merged[k] = v; });
    merged.devices = devices;
    return merged;
}
const RB  = document.getElementById('regionDetailBase').textContent.trim();
const $   = id => document.getElementById(id);
const bwC = {};
const MAX = 125_000_000;

// Persists across every load()/renderIoT() call so the 2-minute auto-refresh
// doesn't rebuild the DOM, refetch cached data, or reset the user's active tab.
const iotSectionState = {
    built: false,
    activeTab: 'co2',
    page: { co2: 1, ph3: 1 },
    historyDays: 3,
    historyView: 'trend',
    historyChart: null,
    historyCache: new Map(),
    iotPageCache: new Map(),
};

const fmtBps = b => {
    if (!b||b<=0) return '—';
    if (b<1e3) return b+' bps';
    if (b<1e6) return (b/1e3).toFixed(1)+' Kbps';
    if (b<1e9) return (b/1e6).toFixed(2)+' Mbps';
    return (b/1e9).toFixed(2)+' Gbps';
};
const ago = iso => {
    if (!iso) return '—';
    try {
        const s=Math.floor((Date.now()-new Date(iso))/1000);
        if(s<5)  return 'just now';
        if(s<60) return s+'s ago';
        if(s<3600) return Math.floor(s/60)+'m ago';
        if(s<86400) return Math.floor(s/3600)+'h ago';
        return Math.floor(s/86400)+'d ago';
    } catch {return '—';}
};
const pct  = (a,b) => b>0?Math.min(100,Math.round(a/b*100)):0;
const cl   = h => (h||[]).filter(r=>(r.bw_in||0)<=MAX&&(r.bw_out||0)<=MAX);
const nipH = (a,p) => a?`<span class="nip">${a}${p?`<span class="npt">:${p}</span>`:''}</span>`:'—';
const bdg  = on  => `<span class="chip ${on?'chi-ok':'chi-err'}"><span class="chi-dot"></span>${on?'Online':'Offline'}</span>`;
const gH = (v,m,c,l) => {
    const CIRC=2*Math.PI*19, off=CIRC*(1-pct(v,m||1)/100);
    return `<div class="gw"><svg width="52" height="52" viewBox="0 0 52 52">
        <circle cx="26" cy="26" r="19" fill="none" stroke="#f1f5f9" stroke-width="4.5"/>
        <circle cx="26" cy="26" r="19" fill="none" stroke="${c}" stroke-width="4.5"
            stroke-dasharray="${CIRC}" stroke-dashoffset="${off}" stroke-linecap="round"/>
    </svg><div class="gi"><div class="gv" style="color:${c}">${pct(v,m||1)}%</div><div class="gl">${l}</div></div></div>`;
};
const sig = r => {
    const l=!r?2:r>-60?4:r>-70?3:r>-80?2:1;
    return `<div class="sig s${l}"><span style="height:3px"></span><span style="height:6px"></span><span style="height:9px"></span><span style="height:12px"></span></div>`;
};
function drawChart(id,iH,oH,lb) {
    if(bwC[id]) bwC[id].destroy();
    const ctx=$(id); if(!ctx) return;
    const all=[...iH,...oH].filter(v=>v>0);
    const yMax=all.length?Math.max(...all)*1.25:1000;
    bwC[id]=new Chart(ctx,{type:'line',data:{labels:lb,datasets:[
        {label:'BW In', data:iH,borderColor:'#3b82f6',backgroundColor:'rgba(59,130,246,.07)',fill:true,tension:.35,pointRadius:0,pointHoverRadius:3,borderWidth:1.5},
        {label:'BW Out',data:oH,borderColor:'#f59e0b',backgroundColor:'rgba(245,158,11,.07)',fill:true,tension:.35,pointRadius:0,pointHoverRadius:3,borderWidth:1.5},
    ]},options:{
        responsive:true,maintainAspectRatio:false,
        interaction:{mode:'index',intersect:false},
        plugins:{
            legend:{display:true,position:'top',align:'end',labels:{font:{size:10},boxWidth:7,padding:8,usePointStyle:true}},
            tooltip:{backgroundColor:'#0f172a',titleFont:{family:'IBM Plex Mono',size:9},bodyFont:{family:'IBM Plex Mono',size:9},padding:8,cornerRadius:5,
                callbacks:{label:c=>' '+c.dataset.label+': '+fmtBps(c.raw)}}
        },
        scales:{
            x:{grid:{display:false},ticks:{font:{family:'IBM Plex Mono',size:7.5},color:'#94a3b8',maxTicksLimit:8,maxRotation:0}},
            y:{min:0,max:yMax,grid:{color:'rgba(0,0,0,.03)'},ticks:{callback:v=>fmtBps(v),font:{family:'IBM Plex Mono',size:7.5},color:'#94a3b8',maxTicksLimit:5}}
        }
    }});
}

async function fetchWarehouseIotDevices(warehouseNmsId) {
    if (!warehouseNmsId) return [];
    const base = '{{ config("external-apis.master_alerts") }}/devices/' + warehouseNmsId;
    let first;
    try {
        const r = await fetch(`${base}?pageNumber=1&pageSize=100`);
        first = r.ok ? await r.json() : null;
    } catch { first = null; }
    if (!first) return [];
    let all = first.data || [];
    const totalPages = first.totalPages || 1;
    if (totalPages > 1) {
        const rest = await Promise.all(
            Array.from({ length: totalPages - 1 }, (_, i) =>
                fetch(`${base}?pageNumber=${i + 2}&pageSize=100`)
                    .then(r => r.ok ? r.json() : null)
                    .catch(() => null)
            )
        );
        rest.forEach(j => { if (j) all = all.concat(j.data || []); });
    }
    return all;
}

window.jumpToDevice = function(kind, id) {
    if (kind === 'iot-co2' || kind === 'iot-ph3') {
        const sec = document.getElementById('secIoT');
        if (sec) sec.scrollIntoView({behavior:'smooth', block:'start'});
        if (typeof window.iotSwitch === 'function') {
            setTimeout(() => window.iotSwitch(kind === 'iot-co2' ? 'co2' : 'ph3'), 300);
        }
        return;
    }
    const prefix = kind === 'nvr' ? 'dev-card-nvr-' : kind === 'bts' ? 'dev-card-bts-' : null;
    if (!prefix) return;
    const el = document.getElementById(prefix + id);
    if (!el) return;
    el.scrollIntoView({behavior:'smooth', block:'center'});
    el.classList.add('dcard-jump-flash');
    setTimeout(() => el.classList.remove('dcard-jump-flash'), 1600);
};

async function renderIoT(warehouseNmsId, iotDevicesRaw) {
    if (!warehouseNmsId) return;
    const sec = $('secIoT'), container = $('iotCards');
    if (!sec || !container) return;

    if (!iotSectionState.built) {
        sec.style.display = 'none';
        container.innerHTML = `
        <div class="iot-overview" style="display:none">
            <div class="iot-device-card" id="iotCardCO2" style="display:none">
                <div class="iot-device-card-hdr">
                    <div class="iot-device-ico ico-co2"><i class="ri-cloud-line"></i></div>
                    <div><div class="iot-device-name">CO₂ Sensors</div><div class="iot-device-sub" id="iotCO2Sub">Loading…</div></div>
                </div>
                <div class="iot-stats-grid">
                    <div class="iot-stat"><div class="iot-stat-val" id="iotCO2Total" style="color:#1e293b">—</div><div class="iot-stat-lbl">Total</div></div>
                    <div class="iot-stat"><div class="iot-stat-val" id="iotCO2Online" style="color:#065f46">—</div><div class="iot-stat-lbl">Online</div></div>
                    <div class="iot-stat"><div class="iot-stat-val" id="iotCO2Offline" style="color:#991b1b">—</div><div class="iot-stat-lbl">Offline</div></div>
                </div>
                <div style="margin-top:8px;font-size:10px;color:#94a3b8">Alert records: <strong style="color:#1d4ed8" id="iotKpiCO2">…</strong></div>
            </div>
            <div class="iot-device-card" id="iotCardPH3">
                <div class="iot-device-card-hdr">
                    <div class="iot-device-ico ico-ph3"><i class="ri-flask-line"></i></div>
                    <div><div class="iot-device-name">PH₃ Sensors</div><div class="iot-device-sub" id="iotPH3Sub">Loading…</div></div>
                </div>
                <div class="iot-stats-grid">
                    <div class="iot-stat"><div class="iot-stat-val" id="iotPH3Total" style="color:#1e293b">—</div><div class="iot-stat-lbl">Total</div></div>
                    <div class="iot-stat"><div class="iot-stat-val" id="iotPH3Online" style="color:#065f46">—</div><div class="iot-stat-lbl">Online</div></div>
                    <div class="iot-stat"><div class="iot-stat-val" id="iotPH3Offline" style="color:#991b1b">—</div><div class="iot-stat-lbl">Offline</div></div>
                </div>
                <div style="margin-top:8px;font-size:10px;color:#94a3b8">Alert records: <strong style="color:#6d28d9" id="iotKpiPH3">…</strong></div>
            </div>
        </div>
        <div class="dev-tbl-card">
           
            <div id="iotTabBar" style="display:flex;border-bottom:1.5px solid #e2e8f0;background:#f8fafc">
                <button id="iotTabCO2" onclick="iotSwitch('co2')" style="flex:1;padding:12px;font-size:12px;font-weight:700;border:none;background:#fff;color:#1d4ed8;border-bottom:2.5px solid #1d4ed8;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px">
                    <i class="ri-cloud-line"></i> CO₂ Alerts
                </button>
                <button id="iotTabPH3" onclick="iotSwitch('ph3')" style="flex:1;padding:12px;font-size:12px;font-weight:700;border:none;background:#f8fafc;color:#94a3b8;border-bottom:2.5px solid transparent;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px">
                    <i class="ri-flask-line"></i> PH₃ Alerts
                </button>
            </div>
            <div id="iotTableWrap">
                <div style="padding:30px;text-align:center;color:#94a3b8"><div class="nms-spinner" style="margin:0 auto 8px"></div>Loading…</div>
            </div>
            <div id="iotPaginationWrap" style="display:none;padding:14px 18px;border-top:1.5px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
                <div id="iotPaginationInfo" style="font-size:12px;color:#64748b;font-weight:600"></div>
                <div id="iotPaginationBtns" style="display:flex;gap:4px;flex-wrap:wrap"></div>
            </div>
        </div>
        <div class="perdevice-modal-backdrop" id="perDeviceModalBackdrop">
            <div class="perdevice-modal">
                <div class="perdevice-modal-hdr">
                    <div>
                        <div class="perdevice-modal-title">Sensor Graph</div>
                        <div class="perdevice-modal-sub" id="perDeviceModalSub">Reading trend &amp; severity, by hour</div>
                    </div>
                    <button type="button" class="perdevice-modal-close" id="perDeviceModalClose">&times;</button>
                </div>
                <div class="perdevice-modal-body">
                
                    <div class="perdevice-days-row" id="perDeviceDaysRow">
                        <button type="button" data-days="3" class="active">3 days</button>
                        <button type="button" data-days="7">7 days</button>
                        <button type="button" data-days="15">15 days</button>
                        <button type="button" data-days="30">30 days</button>
                    </div>
                    <div class="perdevice-select-row">
                        <select class="perdevice-device-select" id="perDeviceGodownSelect"></select>
                        <select class="perdevice-device-select" id="perDeviceCompartmentSelect" style="display:none"></select>
                    </div>
                    <div id="perDeviceStatus" class="perdevice-empty" style="display:none"></div>
                    <div id="perDeviceList"></div>
                    <div class="perdevice-empty" id="perDeviceEmpty" style="display:none"></div>
                </div>
            </div>
        </div>`;
        iotSectionState.built = true;
        setupIotSection(sec, container);
    }

    await iotSectionState.refresh(iotDevicesRaw);
}

// Builds every closure for the IoT section exactly once (guarded by iotSectionState.built
// in renderIoT above). Every refresh afterwards reuses these same functions and reads/writes
// tab, day-range and view state through iotSectionState — never through local variables —
// so the day-range buttons, the view-toggle buttons, and the CO2/PH3 tab switch can never
// drift out of sync with each other the way they could when these closures were being
// silently recreated (and orphaned) on every 2-minute auto-refresh.
function setupIotSection(sec, container) {
    const levelCls = l => ({critical:'iot-level-critical',severe:'iot-level-severe',normal:'iot-level-normal'}[(l||'').toLowerCase()]||'iot-level-unknown');
    const badgeCls = l => ({critical:'ib-critical',severe:'ib-severe',normal:'ib-normal'}[(l||'').toLowerCase()]||'ib-unknown');
    const fmtDt    = iso => {
        if (!iso) return '—';
        try { return new Date(iso).toLocaleString('en-IN',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}); }
        catch { return iso; }
    };

    // Internal Laravel routes use the app's own warehouse id (WID), same as the
    // Gate/Weighbridge/Smart Lock calls below — NOT warehouseNmsId, which is the
    // *external* master_alerts system's id (only correct for fetchWarehouseIotDevices).
    const IOT_BASE = '{{ url("/nms/warehouses") }}/' + WID + '/iot';
    const historyCache = iotSectionState.historyCache;
    const iotPageCache = iotSectionState.iotPageCache;
    const iotPageSize  = 20;
    const historyInFlight = new Map(); // cacheKey -> in-flight fetch promise, to dedupe concurrent calls

    // Fetches (or returns cached) history for a CO2/PH3 tab + day-range. Pure data —
    // no DOM writes — since the popup is the only consumer now and renders its own way.
    // Returns { data, fromDate, toDate, ...) on success, or { data: [], error } on failure.
    async function ensureHistoryCached(type, days) {
        const cacheKey = `${type}:${days}`;
        if (historyCache.has(cacheKey)) return historyCache.get(cacheKey);
        if (historyInFlight.has(cacheKey)) return historyInFlight.get(cacheKey);

        const typeId = type === 'co2' ? 30000 : 30001;
        const promise = (async () => {
            try {
                const response = await fetch(`${IOT_BASE}/history?deviceTypeId=${typeId}&days=${days}`, { credentials: 'same-origin' });
                const raw = await response.text();
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status} ${response.statusText} — ${raw.slice(0, 200) || '(empty body)'}`);
                }
                let payload;
                try {
                    payload = JSON.parse(raw);
                } catch {
                    throw new Error(`Non-JSON response (likely an HTML error/login page) — ${raw.slice(0, 200) || '(empty body)'}`);
                }
                historyCache.set(cacheKey, payload);
                return payload;
            } catch (error) {
                console.error('IoT history fetch failed', error);
                return { data: [], error: error.message || String(error) };
            } finally {
                historyInFlight.delete(cacheKey);
            }
        })();
        historyInFlight.set(cacheKey, promise);
        return promise;
    }

    // ── Godown / compartment hourly popup ─────────────────────────────
    // Reuses whatever is already in historyCache for the currently active
    // CO2/PH3 tab + day-range (no extra fetch). History readings only carry
    // a device name, not a location, so we build a device -> {godown,
    // compartment} lookup from the alerts table's already-cached pages
    // (iotPageCache — those rows carry shadName/columnName per device).
    // Flow: pick a godown, pick a compartment within it (or "All
    // compartments" for that godown), then every matching device is
    // rendered as its own hourly trend + severity block (device-wise),
    // rather than merging them into one chart.
    let perDeviceCharts = []; // Chart.js instances for the currently rendered device blocks
    let perDeviceTree = {};   // { godown: { compartment: { deviceName: [readings...] } } }

    let perDevicePayload = null;   // last successful/error payload from ensureHistoryCached (carries fromDate/toDate/error)

    async function ensureAllDevicePagesCached(type) {
        // buildDeviceLocationMap() below only sees whatever pages of the alerts
        // table happen to already be in iotPageCache — normally just page 1,
        // since that's all that auto-loads. That silently drops any device past
        // the first 100 from the Godown/Compartment dropdowns. Fetch every
        // remaining page up front so the popup always reflects the full device
        // list, not just whatever the user happened to page through in the table.
        const first = await fetchIotPage(type, 1);
        const totalPages = first?.totalPages || 1;
        if (totalPages <= 1) return;
        const missing = [];
        for (let p = 2; p <= totalPages; p++) {
            if (!iotPageCache.has(`${type}:${p}`)) missing.push(p);
        }
        if (missing.length) await Promise.all(missing.map(p => fetchIotPage(type, p)));
    }

    function buildDeviceLocationMap() {
        const map = {};
        const prefix = `${iotSectionState.activeTab}:`;
        for (const [key, json] of iotPageCache.entries()) {
            if (!key.startsWith(prefix)) continue;
            const rows = json?.alerts || json?.data || [];
            rows.forEach(r => {
                const name = r.deviceName || r.name;
                if (!name || map[name]) return;
                const godown = r.shadName || (r.location || '').split(' / ')[0] || 'Unassigned';
                const compartment = r.columnName || (r.location || '').split(' / ')[1] || 'Unassigned';
                map[name] = { godown, compartment };
            });
        }
        return map;
    }

    function destroyPerDeviceCharts() {
        perDeviceCharts.forEach(c => c.destroy());
        perDeviceCharts = [];
    }

    function openPerDeviceModal() {
        document.getElementById('perDeviceModalBackdrop').classList.add('open');
        refreshPerDeviceModal();
    }

    async function refreshPerDeviceModal() {
        const type = iotSectionState.activeTab;
        const days = iotSectionState.historyDays;
        const status = document.getElementById('perDeviceStatus');
        const selectRow = document.querySelector('.perdevice-select-row');
        const list = document.getElementById('perDeviceList');
        const empty = document.getElementById('perDeviceEmpty');

        status.textContent = 'Loading…';
        status.style.display = '';
        selectRow.style.display = 'none';
        list.innerHTML = '';
        empty.style.display = 'none';

        const sub = document.getElementById('perDeviceModalSub');
        if (sub) sub.textContent = `${type === 'co2' ? 'CO₂' : 'PH₃'} · last ${days} day${days === 1 ? '' : 's'}`;

        const [payload] = await Promise.all([
            ensureHistoryCached(type, days),
            ensureAllDevicePagesCached(type),
        ]);
        perDevicePayload = payload;
        const readings = Array.isArray(payload?.data) ? payload.data : [];

        if (payload?.error) {
            status.textContent = `Couldn't load history — ${payload.error}`;
            status.style.display = '';
            return;
        }
        if (!readings.length) {
            status.textContent = 'No readings for the current CO₂/PH₃ tab and day range.';
            status.style.display = '';
            return;
        }
        status.style.display = 'none';

        const locationMap = buildDeviceLocationMap();
        const tree = {};
        readings.forEach(r => {
            const loc = locationMap[r.device] || { godown: 'Unassigned', compartment: 'Unassigned' };
            const godownBucket = (tree[loc.godown] ||= {});
            const compartmentBucket = (godownBucket[loc.compartment] ||= {});
            (compartmentBucket[r.device || 'Unknown device'] ||= []).push(r);
        });
        perDeviceTree = tree;

        const godownSelect = document.getElementById('perDeviceGodownSelect');
        const compartmentSelect = document.getElementById('perDeviceCompartmentSelect');
        const godownNames = Object.keys(tree).sort();
        selectRow.style.display = '';
        godownSelect.innerHTML = '<option value="__all__">All devices</option>' +
            godownNames.map(name => `<option value="${name.replace(/"/g, '&quot;')}">${name}</option>`).join('');
        godownSelect.value = '__all__';
        compartmentSelect.innerHTML = '';
        compartmentSelect.style.display = 'none';
        showAllDevicesView();
    }

    function showAllDevicesView() {
        renderDeviceBlocks(flattenAllDevices());
    }

    function onGodownChange() {
        const godownSelect = document.getElementById('perDeviceGodownSelect');
        const compartmentSelect = document.getElementById('perDeviceCompartmentSelect');
        if (godownSelect.value === '__all__') {
            compartmentSelect.style.display = 'none';
            compartmentSelect.innerHTML = '';
            showAllDevicesView();
        } else {
            compartmentSelect.style.display = '';
            populateCompartmentSelect(godownSelect.value);
        }
    }

    function onCompartmentChange() {
        const godownSelect = document.getElementById('perDeviceGodownSelect');
        const compartmentSelect = document.getElementById('perDeviceCompartmentSelect');
        if (compartmentSelect.value === '__all__') {
            renderDeviceBlocks(flattenGodownDevices(godownSelect.value));
        } else {
            renderCompartmentDevices(godownSelect.value, compartmentSelect.value);
        }
    }

    function populateCompartmentSelect(godownName) {
        const compartmentSelect = document.getElementById('perDeviceCompartmentSelect');
        const compartments = Object.keys(perDeviceTree[godownName] || {}).sort();
        compartmentSelect.innerHTML = '<option value="__all__">All compartments</option>' +
            compartments.map(name => `<option value="${name.replace(/"/g, '&quot;')}">${name}</option>`).join('');
        compartmentSelect.value = '__all__';
        renderDeviceBlocks(flattenGodownDevices(godownName));
    }

    function closePerDeviceModal() {
        document.getElementById('perDeviceModalBackdrop').classList.remove('open');
    }

    function bucketReadingsByInterval(readings, intervalHours) {
        const byBucket = {};
        readings.forEach(r => {
            let dateStr = null, hourNum = null;
            if (typeof r.timestamp === 'string') {
                const m = r.timestamp.match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2})/);
                if (m) { dateStr = m[1]; hourNum = parseInt(m[2], 10); }
            }
            if (dateStr === null) {
                const d = new Date(r.timestamp);
                if (Number.isNaN(d.getTime())) return;
                dateStr = d.toISOString().slice(0, 10);
                hourNum = d.getUTCHours();
            }
            const bucketStartHour = Math.floor(hourNum / intervalHours) * intervalHours;
            const bucketKey = `${dateStr}T${String(bucketStartHour).padStart(2, '0')}:00`;
            const bucket = (byBucket[bucketKey] ||= { values: [], levels: { critical: 0, severe: 0, normal: 0, unknown: 0 } });
            if (Number.isFinite(Number(r.value))) bucket.values.push(Number(r.value));
            const lvl = String(r.level || '').toLowerCase();
            const norm = bucket.levels[lvl] === undefined ? 'unknown' : lvl;
            bucket.levels[norm]++;
        });
        return byBucket;
    }

    const SEVERITY_COLORS = { critical:'#E5484D', severe:'#F0A63A', normal:'#1FA75E', unknown:'#93989F' };
    const SEVERITY_LABELS = { critical:'Critical', severe:'Severe', normal:'Normal', unknown:'Unknown' };
    const DEVICE_PALETTE = ['#0284C7','#7C3AED','#0F766E','#B45309','#4338CA','#059669','#9333EA','#DB2777','#65A30D','#0EA5E9'];
    function worstSeverity(levels) {
        if (levels.critical > 0) return 'critical';
        if (levels.severe > 0) return 'severe';
        if (levels.normal > 0) return 'normal';
        return 'unknown';
    }

    function renderDeviceBlocks(devices) {
        destroyPerDeviceCharts();
        const list = document.getElementById('perDeviceList');
        const deviceNames = Object.keys(devices).sort((a, b) => devices[b].length - devices[a].length);

        if (!deviceNames.length) {
            list.innerHTML = '<div class="perdevice-empty">No readings for the current selection.</div>';
            return;
        }

        if (deviceNames.length === 1) {
            renderSingleDeviceChart(deviceNames[0], devices[deviceNames[0]]);
        } else {
            renderDevicesComparisonChart(devices, deviceNames);
        }
    }

    const HOUR_LABEL_MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    function formatHourLabel(key, intervalHours) {
        const m = key.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):00$/);
        if (!m) return key;
        const [, , mo, d, h] = m;
        const startH = parseInt(h, 10);
        const monthName = HOUR_LABEL_MONTHS[parseInt(mo, 10) - 1] || mo;
        const endH = (startH + intervalHours) % 24;
        return `${d} ${monthName}, ${String(startH).padStart(2,'0')}:00–${String(endH).padStart(2,'0')}:00`;
    }
    // Axis ticks show only the date; the full date+time-range stays in the tooltip title.
    function dateOnlyTick(labelValue) {
        return String(labelValue).split(',')[0];
    }

    // Single device: the full Max/Avg/Min three-line chart — clear with just one
    // device on screen, and the severity-colored Avg points flag bad readings.
    function renderSingleDeviceChart(name, readings) {
        const list = document.getElementById('perDeviceList');
        const intervalHours = 4;
        const totals = { critical: 0, severe: 0, normal: 0, unknown: 0 };
        const byHour = bucketReadingsByInterval(readings, intervalHours);
        readings.forEach(r => {
            const lvl = String(r.level || '').toLowerCase();
            totals[totals[lvl] === undefined ? 'unknown' : lvl]++;
        });

        list.innerHTML = `
            <div class="perdevice-device-block">
                <div class="perdevice-device-hdr">
                    <div class="perdevice-device-name">${name}</div>
                    <div class="perdevice-device-counts">${readings.length} readings · ${totals.critical} critical · ${totals.severe} severe</div>
                </div>
                <div class="perdevice-chart-wrap"><canvas id="perDeviceTrendChart_0"></canvas></div>
            </div>
        `;

        const hourKeys = Object.keys(byHour).sort();
        if (!hourKeys.length) return;
        const hourLabels = hourKeys.map(k => formatHourLabel(k, intervalHours));
        const avgSeries = hourKeys.map(k => { const v = byHour[k].values; return v.length ? Number((v.reduce((a,b)=>a+b,0)/v.length).toFixed(2)) : null; });
        const minSeries = hourKeys.map(k => byHour[k].values.length ? Math.min(...byHour[k].values) : null);
        const maxSeries = hourKeys.map(k => byHour[k].values.length ? Math.max(...byHour[k].values) : null);
        const pointColors = hourKeys.map(k => SEVERITY_COLORS[worstSeverity(byHour[k].levels)]);
        const pointLevels = hourKeys.map(k => SEVERITY_LABELS[worstSeverity(byHour[k].levels)]);

        const trendCanvas = document.getElementById('perDeviceTrendChart_0');
        if (!trendCanvas) return;
        perDeviceCharts.push(new Chart(trendCanvas, { type:'line', data:{ labels:hourLabels, datasets:[
            { label:'Max', data:maxSeries, borderColor:'#F0A63A', backgroundColor:'transparent', borderDash:[4,3], tension:.3, pointRadius:0, borderWidth:1.25, spanGaps:true },
            { label:'Avg', data:avgSeries, borderColor:'#64748B', backgroundColor:'#64748B14', fill:true, tension:.3, pointRadius:4, pointHoverRadius:6, pointBackgroundColor:pointColors, pointBorderColor:'#fff', pointBorderWidth:1, borderWidth:2, spanGaps:true },
            { label:'Min', data:minSeries, borderColor:'#1FA75E', backgroundColor:'transparent', borderDash:[4,3], tension:.3, pointRadius:0, borderWidth:1.25, spanGaps:true },
        ]}, options:{ responsive:true, maintainAspectRatio:false, interaction:{mode:'index',intersect:false},
            plugins:{ legend:{display:true,position:'bottom',labels:{font:{size:9},padding:10,usePointStyle:true}},
                tooltip:{callbacks:{label: c => c.dataset.label === 'Avg'
                    ? ` Avg: ${c.raw==null?'—':Number(c.raw).toLocaleString('en-IN')} ppm (${pointLevels[c.dataIndex]})`
                    : ` ${c.dataset.label}: ${c.raw==null?'—':Number(c.raw).toLocaleString('en-IN')} ppm`}}},
            scales:{ x:{grid:{display:false},ticks:{font:{family:'IBM Plex Mono',size:7.5},maxTicksLimit:8,maxRotation:0,callback:function(val){ return dateOnlyTick(this.getLabelForValue(val)); }}},
                     y:{beginAtZero:false,title:{display:true,text:'ppm',font:{size:9}},ticks:{font:{family:'IBM Plex Mono',size:7.5},maxTicksLimit:5}} }
        }}));
    }

    // Multiple devices: one line per device (identity via color), severity flagged
    // by larger red/orange-ringed points. Hovering a point shows that device's
    // own Min/Avg/Max for the hovered window, not just its average.
    function renderDevicesComparisonChart(devices, deviceNames) {
        const list = document.getElementById('perDeviceList');
        const intervalHours = 4;
        const bucketsByDevice = {};
        const allHourKeys = new Set();
        const summaries = [];

        deviceNames.forEach(name => {
            const readings = devices[name];
            const byHour = bucketReadingsByInterval(readings, intervalHours);
            bucketsByDevice[name] = byHour;
            Object.keys(byHour).forEach(k => allHourKeys.add(k));

            const totals = { critical: 0, severe: 0, normal: 0, unknown: 0 };
            readings.forEach(r => {
                const lvl = String(r.level || '').toLowerCase();
                totals[totals[lvl] === undefined ? 'unknown' : lvl]++;
            });
            summaries.push({ name, count: readings.length, critical: totals.critical, severe: totals.severe });
        });

        const hourKeys = Array.from(allHourKeys).sort();
        const hourLabels = hourKeys.map(k => formatHourLabel(k, intervalHours));

        list.innerHTML = `
            <div class="sublbl">${deviceNames.length} devices · avg reading per 4h window, in ppm · larger red/orange-ringed points = critical/severe · hover a point for that device's min/avg/max</div>
            <div class="perdevice-chart-wrap" style="height:300px"><canvas id="perDeviceCompareChart"></canvas></div>
            <div class="perdevice-summary-list">
                ${summaries.map((s, i) => `
                    <div class="perdevice-summary-row">
                        <span class="perdevice-summary-dot" style="background:${DEVICE_PALETTE[i % DEVICE_PALETTE.length]}"></span>
                        <span class="perdevice-summary-name">${s.name}</span>
                        <span class="perdevice-summary-counts">${s.count} readings · ${s.critical} critical · ${s.severe} severe</span>
                    </div>
                `).join('')}
            </div>
        `;

        const canvas = document.getElementById('perDeviceCompareChart');
        if (!canvas || !hourKeys.length) return;

        const datasets = deviceNames.map((name, i) => {
            const byHour = bucketsByDevice[name];
            const color = DEVICE_PALETTE[i % DEVICE_PALETTE.length];
            const series = hourKeys.map(k => {
                const b = byHour[k];
                return (b && b.values.length) ? Number((b.values.reduce((a,c)=>a+c,0) / b.values.length).toFixed(2)) : null;
            });
            const pointRadii = hourKeys.map(k => {
                const b = byHour[k];
                if (!b) return 0;
                const lvl = worstSeverity(b.levels);
                return (lvl === 'critical' || lvl === 'severe') ? 6 : 2.5;
            });
            const pointBorderColors = hourKeys.map(k => {
                const b = byHour[k];
                if (!b) return color;
                const lvl = worstSeverity(b.levels);
                return (lvl === 'critical' || lvl === 'severe') ? SEVERITY_COLORS[lvl] : color;
            });
            const pointBorderWidths = hourKeys.map(k => {
                const b = byHour[k];
                const lvl = b ? worstSeverity(b.levels) : 'unknown';
                return (lvl === 'critical' || lvl === 'severe') ? 2.5 : 0;
            });
            return {
                label: name, data: series, borderColor: color, backgroundColor: color,
                tension:.3, pointRadius:pointRadii, pointHoverRadius:pointRadii.map(r => r + 2),
                pointBackgroundColor: color, pointBorderColor: pointBorderColors, pointBorderWidth: pointBorderWidths,
                borderWidth:1.75, spanGaps:true
            };
        });

        perDeviceCharts.push(new Chart(canvas, { type:'line', data:{ labels:hourLabels, datasets }, options:{
            responsive:true, maintainAspectRatio:false, interaction:{mode:'index',intersect:false},
            plugins:{ legend:{display:true,position:'bottom',labels:{font:{size:9},padding:8,usePointStyle:true,boxWidth:8}},
                tooltip:{callbacks:{label: c => {
                    const byHour = bucketsByDevice[c.dataset.label];
                    const b = byHour ? byHour[hourKeys[c.dataIndex]] : null;
                    if (!b || !b.values.length) return ` ${c.dataset.label}: —`;
                    const min = Math.min(...b.values);
                    const max = Math.max(...b.values);
                    const lvl = SEVERITY_LABELS[worstSeverity(b.levels)];
                    return [
                        `${c.dataset.label} (${lvl})`,
                        `  Avg: ${Number(c.raw).toLocaleString('en-IN')} ppm`,
                        `  Min: ${min.toLocaleString('en-IN')} ppm`,
                        `  Max: ${max.toLocaleString('en-IN')} ppm`,
                    ];
                }}}},
            scales:{ x:{grid:{display:false},ticks:{font:{family:'IBM Plex Mono',size:7.5},maxTicksLimit:10,maxRotation:0,callback:function(val){ return dateOnlyTick(this.getLabelForValue(val)); }}},
                     y:{beginAtZero:false,title:{display:true,text:'ppm',font:{size:9}},ticks:{font:{family:'IBM Plex Mono',size:7.5},maxTicksLimit:6}} }
        }}));
    }

    function renderCompartmentDevices(godownName, compartmentName) {
        renderDeviceBlocks(perDeviceTree[godownName]?.[compartmentName] || {});
    }

    function flattenGodownDevices(godownName) {
        const flat = {};
        const compartments = perDeviceTree[godownName] || {};
        Object.values(compartments).forEach(devices => {
            Object.entries(devices).forEach(([name, readings]) => {
                (flat[name] ||= []).push(...readings);
            });
        });
        return flat;
    }

    function flattenAllDevices() {
        const flat = {};
        Object.values(perDeviceTree).forEach(compartments => {
            Object.values(compartments).forEach(devices => {
                Object.entries(devices).forEach(([name, readings]) => {
                    (flat[name] ||= []).push(...readings);
                });
            });
        });
        return flat;
    }

    async function fetchIotPage(type, page) {
        const deviceTypeId = type === 'co2' ? 30000 : 30001;
        const cacheKey = `${type}:${page}`;
        if (iotPageCache.has(cacheKey)) return iotPageCache.get(cacheKey);
        const params = new URLSearchParams({ deviceTypeId, page, pageSize: 100 });
        const resp = await fetch(`${IOT_BASE}?${params}`, { credentials: 'same-origin' });
        if (!resp.ok) return null;
        const json = await resp.json();
        iotPageCache.set(cacheKey, json);
        return json;
    }

    async function fetchKpis(iotDevicesRaw) {
        const all = iotDevicesRaw || [];
        const co2 = all.filter(d=>(d.type||'').toUpperCase()==='CO2');
        const ph3 = all.filter(d=>(d.type||'').toUpperCase()==='PH3');
        const fmt = n => Number(n).toLocaleString('en-IN');
        const el  = id => document.getElementById(id);
        const [co2R, ph3R] = await Promise.all([
            fetch(`${IOT_BASE}?deviceTypeId=30000&page=1`, {credentials:'same-origin'}).then(r=>r.json()).catch(()=>null),
            fetch(`${IOT_BASE}?deviceTypeId=30001&page=1`, {credentials:'same-origin'}).then(r=>r.json()).catch(()=>null),
        ]);
        const co2On  = co2.filter(d=>d.status==='online').length;
        const co2Off = co2.length - co2On;
        const ph3On  = ph3.filter(d=>d.status==='online').length;
        const ph3Off = ph3.length - ph3On;
        const co2Crit = co2.filter(d=>d.level==='critical').length;
        const ph3Crit = ph3.filter(d=>d.level==='critical').length;
        const co2Sev  = co2.filter(d=>d.level==='severe').length;
        const ph3Sev  = ph3.filter(d=>d.level==='severe').length;
        if(el('iotCO2Total'))  el('iotCO2Total').textContent  = fmt(co2.length);
        if(el('iotCO2Online')) el('iotCO2Online').textContent = fmt(co2On);
        if(el('iotCO2Offline'))el('iotCO2Offline').textContent= fmt(co2Off);
        if(el('iotCO2Sub'))   el('iotCO2Sub').textContent     = `${co2Crit?co2Crit+' critical · ':''}${co2Sev?co2Sev+' severe · ':''}${co2On} online`;
        if(el('iotPH3Total'))  el('iotPH3Total').textContent  = fmt(ph3.length);
        if(el('iotPH3Online')) el('iotPH3Online').textContent = fmt(ph3On);
        if(el('iotPH3Offline'))el('iotPH3Offline').textContent= fmt(ph3Off);
        if(el('iotPH3Sub'))   el('iotPH3Sub').textContent     = `${ph3Crit?ph3Crit+' critical · ':''}${ph3Sev?ph3Sev+' severe · ':''}${ph3On} online`;
        if(el('iotKpiCO2'))  el('iotKpiCO2').textContent  = fmt(co2R?.totalRecords || co2.length) + ' records';
        if(el('iotKpiPH3'))  el('iotKpiPH3').textContent  = fmt(ph3R?.totalRecords || ph3.length) + ' records';
        if(el('iotCardCO2')) el('iotCardCO2').style.display = co2.length ? '' : 'none';
        if(el('iotCardPH3')) el('iotCardPH3').style.display = ph3.length ? '' : 'none';
        // ── Update hero KPI cards ────────────────────────────────────
        const fmt2 = n => Number(n).toLocaleString('en-IN');
        const upd = (id, v) => { const el=$(id); if(el) el.textContent=v; };
        upd('kpi-co2-tot',  fmt2(co2.length));
        upd('kpi-co2-on',   fmt2(co2On));
        upd('kpi-co2-off',  fmt2(co2Off));
        upd('kpi-ph3-tot',  fmt2(ph3.length));
        upd('kpi-ph3-on',   fmt2(ph3On));
        upd('kpi-ph3-off',  fmt2(ph3Off));
        return { co2: co2.length, ph3: ph3.length };
    }

    async function renderIotTable(type, page) {
        const wrap = document.getElementById('iotTableWrap');
        wrap.innerHTML = '<div style="padding:30px;text-align:center;color:#94a3b8"><div class="nms-spinner" style="margin:0 auto 8px"></div>Loading…</div>';
        const json = await fetchIotPage(type, page);
        if (!json) { wrap.innerHTML = '<div style="padding:24px;text-align:center;color:#ef4444;font-size:13px">Failed to load</div>'; return; }
        const data       = json.alerts || json.data || [];
        const total      = json.totalRecords || json.totalCount || 0;
        const totalPages = json.totalPages || Math.ceil(total / iotPageSize) || 1;
        iotSectionState.page[type] = page;
        if (!data.length) {
            wrap.innerHTML = '<div style="padding:24px;text-align:center;color:#94a3b8;font-size:13px">No records found</div>';
            document.getElementById('iotPaginationWrap').style.display = 'none';
            return;
        }
        const rows = data.map(d => {
            const name    = d.deviceName || d.name || '—';
            const godown  = d.shadName   || (d.location||'').split(' / ')[0] || '—';
            const col     = d.columnName || (d.location||'').split(' / ')[1] || '';
            const ip      = d.deviceIp   || '—';
            const val     = d.deviceValue !== undefined ? d.deviceValue : (d.latestReading !== undefined ? d.latestReading : 'N/A');
            const reading = (val === null || val === undefined || val === 'N/A') ? '—' : val;
            const unit    = d.unit || 'ppm';
            const type    = d.alertType  || ({critical:'CRITICAL',severe:'SEVERE',normal:'NORMAL'}[(d.level||'').toLowerCase()] || 'UNKNOWN');
            const status  = d.deviceStatus || d.status || '';
            const isOn    = status.toLowerCase() === 'online';
            const ts      = d.regDate || d.latestReadingTime || null;
            return `<tr>
            <td style="font-weight:700">${name}</td>
            <td style="font-size:10px;color:#64748b;font-family:'IBM Plex Mono',monospace">${godown} / ${col}</td>
            <td style="font-family:'IBM Plex Mono',monospace;font-size:10px;color:#64748b">${ip}</td>
            <td><span class="${levelCls(type)}" style="font-family:'IBM Plex Mono',monospace;font-weight:800;font-size:14px">${reading}</span>
                <span style="font-size:9px;color:#94a3b8"> ${unit}</span></td>
            <td><span class="iot-badge ${badgeCls(type)}">${type.charAt(0)+type.slice(1).toLowerCase()}</span></td>
            <td><span class="chip ${isOn?'chi-ok':'chi-err'}"><span class="chi-dot"></span>${status||'—'}</span></td>
            <td style="font-size:11px;color:#64748b">${fmtDt(ts)}</td>
        </tr>`;}).join('');
        wrap.innerHTML = `<div style="overflow-x:auto"><table class="iot-tbl">
            <thead><tr>
                <th>Device</th><th>Location</th><th>IP Address</th>
                <th>Latest Reading</th><th>Level</th><th>Status</th><th>Last Updated</th>
            </tr></thead>
            <tbody>${rows}</tbody>
        </table></div>`;
        const pgWrap = document.getElementById('iotPaginationWrap');
        const pgInfo = document.getElementById('iotPaginationInfo');
        const pgBtns = document.getElementById('iotPaginationBtns');
        pgWrap.style.display = 'flex';
        pgInfo.textContent = `Page ${page} of ${totalPages.toLocaleString('en-IN')} · ${total.toLocaleString('en-IN')} records`;
        const pb = (label, p, active=false, disabled=false) => {
            const btn = document.createElement('button');
            btn.innerHTML = label;
            btn.style.cssText = `min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid ${active?'transparent':'#e2e8f0'};background:${active?'linear-gradient(135deg,#0891b2,#06b6d4)':'#fff'};color:${active?'#fff':'#64748b'};font-size:11px;font-weight:600;cursor:${disabled?'not-allowed':'pointer'};opacity:${disabled?.4:1}`;
            if (!disabled && !active) btn.onclick = () => renderIotTable(type, p);
            return btn;
        };
        pgBtns.innerHTML = '';
        pgBtns.appendChild(pb('<i class="ri-skip-back-mini-line"></i>', 1, false, page<=1));
        pgBtns.appendChild(pb('<i class="ri-arrow-left-s-line"></i>', page-1, false, page<=1));
        const start = Math.max(1,page-2), end = Math.min(totalPages,page+2);
        if(start>1) pgBtns.appendChild(pb('1',1));
        if(start>2) { const sp=document.createElement('span'); sp.textContent='…'; sp.style.cssText='padding:0 4px;color:#94a3b8;align-self:center;font-size:11px'; pgBtns.appendChild(sp); }
        for(let p=start;p<=end;p++) pgBtns.appendChild(pb(p,p,p===page));
        if(end<totalPages-1) { const sp=document.createElement('span'); sp.textContent='…'; sp.style.cssText='padding:0 4px;color:#94a3b8;align-self:center;font-size:11px'; pgBtns.appendChild(sp); }
        if(end<totalPages) pgBtns.appendChild(pb(totalPages,totalPages));
        pgBtns.appendChild(pb('<i class="ri-arrow-right-s-line"></i>', page+1, false, page>=totalPages));
        pgBtns.appendChild(pb('<i class="ri-skip-forward-mini-line"></i>', totalPages, false, page>=totalPages));
    }

    function iotSwitch(tab) {
        iotSectionState.activeTab = tab;
        const isCO2 = tab === 'co2';
        const tabCO2 = document.getElementById('iotTabCO2');
        const tabPH3 = document.getElementById('iotTabPH3');
        tabCO2.style.background   = isCO2?'#fff':'#f8fafc';
        tabCO2.style.color        = isCO2?'#1d4ed8':'#94a3b8';
        tabCO2.style.borderBottom = isCO2?'2.5px solid #1d4ed8':'2.5px solid transparent';
        tabPH3.style.background   = isCO2?'#f8fafc':'#fff';
        tabPH3.style.color        = isCO2?'#94a3b8':'#6d28d9';
        tabPH3.style.borderBottom = isCO2?'2.5px solid transparent':'2.5px solid #6d28d9';
        renderIotTable(tab, iotSectionState.page[tab]);
        ensureHistoryCached(tab, iotSectionState.historyDays); // prefetch so the popup opens instantly
    }
    window.iotSwitch = iotSwitch;

    const perDeviceBtn = document.getElementById('iotPerDeviceBtn');
    if (perDeviceBtn) perDeviceBtn.addEventListener('click', openPerDeviceModal);
    const perDeviceGodownSelect = document.getElementById('perDeviceGodownSelect');
    if (perDeviceGodownSelect) perDeviceGodownSelect.addEventListener('change', onGodownChange);
    const perDeviceCompartmentSelect = document.getElementById('perDeviceCompartmentSelect');
    if (perDeviceCompartmentSelect) perDeviceCompartmentSelect.addEventListener('change', onCompartmentChange);
    document.querySelectorAll('#perDeviceDaysRow button').forEach(button => {
        button.addEventListener('click', () => {
            iotSectionState.historyDays = Number(button.dataset.days);
            document.querySelectorAll('#perDeviceDaysRow button').forEach(b => b.classList.toggle('active', b === button));
            refreshPerDeviceModal();
        });
    });
    const perDeviceClose = document.getElementById('perDeviceModalClose');
    if (perDeviceClose) perDeviceClose.addEventListener('click', closePerDeviceModal);
    const perDeviceBackdrop = document.getElementById('perDeviceModalBackdrop');
    if (perDeviceBackdrop) perDeviceBackdrop.addEventListener('click', e => { if (e.target === perDeviceBackdrop) closePerDeviceModal(); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && perDeviceBackdrop && perDeviceBackdrop.classList.contains('open')) closePerDeviceModal();
    });

    iotSectionState.refresh = async function(iotDevicesRaw) {
        const totals = await fetchKpis(iotDevicesRaw);
        if (!totals.co2 && !totals.ph3) { sec.style.display = 'none'; return; }
        sec.style.display = '';
        const both = totals.co2 > 0 && totals.ph3 > 0;
        const tabBar = document.getElementById('iotTabBar');
        if (tabBar) tabBar.style.display = both ? 'flex' : 'none';
        const overviewEl = container.querySelector('.iot-overview');
        if (overviewEl) overviewEl.style.gridTemplateColumns = both ? '1fr 1fr' : '1fr';
        // Keep whatever tab the user is already on (if it still has data),
        // instead of forcing back to CO2 on every 2-minute auto-refresh.
        const preferred = iotSectionState.activeTab;
        const preferredStillValid = (preferred === 'co2' && totals.co2 > 0) || (preferred === 'ph3' && totals.ph3 > 0);
        iotSwitch(preferredStillValid ? preferred : (totals.co2 > 0 ? 'co2' : 'ph3'));
    };
}

// ── Lynkit: Gate/Weighbridge + Smart Lock daily activity ──────────
async function renderLynkitActivity(externalWarehouseId) {
    if (!externalWarehouseId) return;

    const todayIST = new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Kolkata' }); // -> YYYY-MM-DD
    const params = new URLSearchParams({
        start_date: todayIST,
        end_date: todayIST,
        warehouse_id: String(externalWarehouseId),
    });

    const setTxt = (id, val) => { const el = $(id); if (el) el.textContent = val; };

    // Gate & Weighbridge
    try {
        const r = await fetch(`{{ url('/nms/warehouses') }}/${WID}/gate-wb-activity`, { credentials: 'same-origin' });
        const j = await r.json();
        if (!j.error) {
            const day = (j.data?.series || [])[0] || {};
            const gi = day.gate_in_count ?? 0, go = day.gate_out_count ?? 0;
            const wi = day.wb_in_count ?? 0,   wo = day.wb_out_count ?? 0;
            setTxt('kpi-gate-in', gi);  setTxt('kpi-gate-out', go);
            setTxt('kpi-wb-in',   wi);  setTxt('kpi-wb-out',   wo);
            setTxt('tbl-gate-in', gi);  setTxt('tbl-gate-out', go);
            setTxt('tbl-wb-in',   wi);  setTxt('tbl-wb-out',   wo);
        } else {
            console.warn('gate-wb-activity error:', j.message);
        }
    } catch (e) { console.error('gate-wb-activity fetch failed', e); }

    // Smart Lock
    try {
const r = await fetch(`{{ url('/nms/warehouses') }}/${WID}/smart-lock-activity`, { credentials: 'same-origin' });        const j = await r.json();
        if (!j.error) {
            const day = (j.data?.series || [])[0] || {};
            const op = day.open_count ?? 0, cl = day.close_count ?? 0;
            const devices = j.data?.assigned_device_count ?? '—';
            setTxt('kpi-lock-open', op);  setTxt('kpi-lock-close', cl);  setTxt('kpi-lock-devices', devices);
            setTxt('tbl-lock-open', op);  setTxt('tbl-lock-close', cl);
        } else {
            console.warn('smart-lock-activity error:', j.message);
        }
    } catch (e) { console.error('smart-lock-activity fetch failed', e); }
}

async function load() {
    try {
        const wh = await fetchNmsWarehouse();
        const devs = wh.devices||[];
        const iotRaw = await fetchWarehouseIotDevices(wh.warehouse_id);
        const iotMapped = iotRaw.map(d=>{
            const isCo2 = (d.type||'').toUpperCase()==='CO2';
            return {
                device_id: d.id ?? d.device_id ?? d.deviceId ?? (d.name||d.deviceName||Math.random().toString(36).slice(2)),
                name: d.name || d.deviceName || d.device_name || (isCo2?'CO₂ Sensor':'PH₃ Sensor'),
                type: isCo2?'CO2':'PH3',
                ip: d.ip || d.deviceIp || null,
                port: null,
                status: (d.status||'').toLowerCase()==='online' ? 'Online' : 'Offline',
                last_polled: d.last_polled || d.updated_at || d.regDate || d.latestReadingTime || null,
                cameras: null,
                client_count: 0,
            };
        });

        const rn=wh.region_name||'';
        $('bcR').innerHTML=`<a href="${RB}/${encodeURIComponent(rn)}" style="color:var(--blue);text-decoration:none">${rn}</a>`;
        $('bcW').textContent=wh.warehouse_name||WID;
        $('wName').textContent=wh.warehouse_name||'Unknown';
        $('wMeta').textContent=rn+(wh.address&&wh.address!==rn+'/'+wh.warehouse_name?' · '+wh.address:'');
        $('wUpd').textContent='Last updated: '+new Date().toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'})+' '+new Date().toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});

        const nvrs=devs.filter(d=>d.type==='NVR'||d.type==='DVR');
        const nvrOn=nvrs.filter(d=>d.status==='Online').length;
        const anyOn=devs.some(d=>d.status==='Online');
        const hlth=nvrs.length===0?(anyOn?'Partial':'Down'):nvrOn/nvrs.length>=.8?'Healthy':nvrOn>0?'Partial':'Down';
        const sc=hlth==='Healthy'?'var(--green)':hlth==='Partial'?'var(--orange)':'var(--red)';
        $('wStatus').innerHTML=`<div class="wh-badge" style="background:${sc}22;border-color:${sc}55;color:${sc}"><div class="wh-pulse" style="background:${sc}"></div>${hlth}</div>`;

        let tot=0,on=0,btsc=0;
        devs.forEach(d=>{if(d.cameras){tot+=d.cameras.total||0;on+=d.cameras.online||0;}if(d.type==='BTS')btsc+=d.client_count||0;});
        const off=tot-on, dOn=devs.filter(d=>d.status==='Online').length, dOff=devs.length-dOn;

        // ── 6 NEW KPI CARDS ──────────────────────────────────────────
        // OLD pills commented out:
        // const pills=[['Total Devices',...],['Total Cameras',...],['Online Cameras',...],['Offline Cameras',...],['CPE Clients',...]]
        // const storageHtml = nvrDisks.map(...)
        // ── END OLD PILLS ──

        const camOnPct  = pct(on,tot);
        const camColGr  = camOnPct>=80?'linear-gradient(135deg,#d1fae5,#a7f3d0)':camOnPct>=50?'linear-gradient(135deg,#fef3c7,#fde68a)':'linear-gradient(135deg,#fee2e2,#fecaca)';
        const camTextCol= camOnPct>=80?'#065f46':camOnPct>=50?'#92400e':'#991b1b';

        const card = (bg, borderCol, iconCol, textCol, subBg, icon, title, subRowClass, subcards, onclick='') => `
            <div class="wkc" style="background:${bg};border-color:${borderCol}" ${onclick}>
                <i class="${icon} wkc-watermark" style="color:${iconCol}"></i>
                <div class="wkc-title">
                    <i class="${icon}" style="color:${iconCol}"></i>
                    <span style="color:${textCol}">${title}</span>
                </div>
                <div class="wkc-sub-row ${subRowClass}">${subcards}</div>
            </div>`;

        const sub = (val, lbl, id='', valCol='#1e293b', bg='rgba(255,255,255,.7)') =>
            `<div class="wkc-sub" style="background:${bg}">
                <div class="wkc-sub-val" style="color:${valCol}" ${id?`id="${id}"`:''}>${val}</div>
                <div class="wkc-sub-lbl" style="color:${valCol}">${lbl}</div>
            </div>`;

        @php($lynkClick = auth()->user()?->hasRole('warehouse_officer')) {{-- Gate / Weighbridge / Smart Lock open only for Warehouse Manager --}}
        $('kpiRow').innerHTML =
    // Smart Lock — light blue-grey (cols3 to fit device count) — click opens Lynktrac in new tab

            // Gate Automation — light teal-white — click opens Lynkid in new tab
            card('linear-gradient(135deg,#f0f4ff,#e8eeff)','#c7d2fe','#4338ca','#3730a3','rgba(255,255,255,.8)',
                'ri-car-line','Gate','cols2',
                sub('—','Vehicle In','kpi-gate-in','#0f5155') + sub('—','Vehicle Out','kpi-gate-out','#0f5155'),
                @if($lynkClick)`onclick="window.open('{{ route('lynkit.gate', ['checkpointType' => 'gateIn']) }}','_blank')" style="cursor:pointer"`@else''@endif) +

            // Weighbridge — light lavender-white — TODO: replace '#' once a real weighbridge portal URL exists
            card('linear-gradient(135deg,#f0fafa,#e2f5f5)','#99d4d4','#0f766e','#0f5155','rgba(255,255,255,.8)',
                'ri-scales-line','Weighbridge','cols2',
                sub('—','Vehicle In','kpi-wb-in','#5b21b6') + sub('—','Vehicle Out','kpi-wb-out','#5b21b6'),
                @if($lynkClick)`onclick="window.open('{{ route('lynkit.gate', ['checkpointType' => 'weighbridgeIn']) }}','_blank')" style="cursor:pointer"`@else''@endif) +

            card('linear-gradient(135deg,#faf8ff,#f3efff)','#d8b4fe','#7c3aed','#4c1d95','rgba(255,255,255,.8)',
                'ri-lock-line','Smart Lock','cols3',
                sub('—','Open','kpi-lock-open','#3730a3') + sub('—','Close','kpi-lock-close','#3730a3') + sub('—','Devices','kpi-lock-devices','#3730a3'),
                @if($lynkClick)`onclick="window.open('{{ route('lynkit.smartlock', []) }}','_blank')" style="cursor:pointer"`@else''@endif) +

            // CO2 — light sky-white
            card('linear-gradient(135deg,#f0f9ff,#e0f2fe)','#bae6fd','#0284c7','#0c4a6e','rgba(255,255,255,.8)',
                'ri-cloud-line','CO₂ Sensors','cols3',
                sub('—','Total','kpi-co2-tot','#0c4a6e') + sub('—','Online','kpi-co2-on','#065f46') + sub('—','Offline','kpi-co2-off','#991b1b'),
                `onclick="document.getElementById('secIoT')?.scrollIntoView({behavior:'smooth'});setTimeout(()=>window.iotSwitch&&window.iotSwitch('co2'),400)"`) +

            // PH3 — light violet-white
            card('linear-gradient(135deg,#faf8ff,#f3efff)','#d8b4fe','#7c3aed','#4c1d95','rgba(255,255,255,.8)',
                'ri-flask-line','PH₃ Sensors','cols3',
                sub('—','Total','kpi-ph3-tot','#4c1d95') + sub('—','Online','kpi-ph3-on','#065f46') + sub('—','Offline','kpi-ph3-off','#991b1b'),
                `onclick="document.getElementById('secIoT')?.scrollIntoView({behavior:'smooth'});setTimeout(()=>window.iotSwitch&&window.iotSwitch('ph3'),400)"`) +

            // Cameras — light green-white
            card('linear-gradient(135deg,#f0fff8,#dcfce7)','#86efac','#15803d','#14532d','rgba(255,255,255,.8)',
                'ri-vidicon-line','Cameras','cols3',
                sub(tot||'0','Total','','#14532d') + sub(on||'0','Online','','#065f46') + sub(off||'0','Offline','','#991b1b'),
                `onclick="document.getElementById('secNvr')?.scrollIntoView({behavior:'smooth'})"`);

        if(devs.length || iotMapped.length) {
            const typeIco={NVR:'ri-hard-drive-2-line',DVR:'ri-hard-drive-2-line',BTS:'ri-router-line','Embedded PC':'ri-computer-line',EPC:'ri-computer-line',Workstation:'ri-terminal-window-line',Router:'ri-router-fill',HDD:'ri-database-2-line'};
            const typeIcoCls={NVR:'ico-nvr',DVR:'ico-nvr',BTS:'ico-bts','Embedded PC':'ico-epc',EPC:'ico-epc',Workstation:'ico-ws'};
            const typeBdgCls={NVR:'tbdg-nvr',DVR:'tbdg-nvr',BTS:'tbdg-bts','Embedded PC':'tbdg-epc',EPC:'tbdg-epc',Workstation:'tbdg-ws'};
            const typeLabel={NVR:'NVR',DVR:'DVR',BTS:'BTS','Embedded PC':'Embedded PC',EPC:'EPC',Workstation:'Workstation',Router:'Router',HDD:'HDD / Storage'};
            const jumpMap={NVR:'nvr',DVR:'nvr',BTS:'bts'};
            // Embedded PC rows hidden (commented out) — remove this filter to show them again
            const deviceRows=devs.filter(d=>d.type!=='Embedded PC' && d.type!=='EPC').map(d=>{
                const isOn=d.status==='Online';
                const ico=typeIco[d.type]||'ri-server-line';
                const icoCls=typeIcoCls[d.type]||'ico-def';
                const bdgCls=typeBdgCls[d.type]||'tbdg-def';
                const lbl=typeLabel[d.type]||d.type||'Device';
                const cams=d.cameras;
                const camTot=cams?.total||0, camOn=cams?.online||0;
                const camPct=pct(camOn,camTot);
                const camColD=camPct>=80?'var(--green)':camPct>=50?'var(--orange)':'var(--red)';
                let camCell='—';
                if(cams&&camTot>0){
                    camCell=`<div class="cam-bar-wrap"><div class="cam-bar"><div class="cam-bar-fill" style="width:${camPct}%;background:${camColD}"></div></div><span style="font-family:'IBM Plex Mono',monospace;font-size:10px;color:var(--muted)">${camOn}/${camTot}</span></div>`;
                } else if(d.type==='BTS'){
                    camCell=`<span style="font-size:10.5px;color:var(--muted)">${d.client_count||0} clients</span>`;
                }
                const jt=jumpMap[d.type];
                return`<tr class="${isOn?'':'drow-off'}${jt?' devrow-click':''}" ${jt?`data-jump="${jt}" data-device-id="${d._key}"`:''}>
                    <td style="font-weight:700"><span class="d-ico ${icoCls}"><i class="${ico}" style="font-size:13px"></i></span>${d.name}</td>
                    <td><span class="tbdg ${bdgCls}">${lbl}</span></td>
                    <td>${nipH(d.ip,d.port)}</td>
                    <td>${camCell}</td>
                    <td style="font-size:10px;color:var(--muted)">${ago(d.last_polled)}</td>
                    <td>${bdg(isOn)}</td>
                </tr>`;
            }).join('');

            const iotRow=(sensorType, iconCls, badgeCls, iconGlyph, label)=>{
                const list=iotMapped.filter(d=>d.type===sensorType);
                if(!list.length) return '';
                const onCount=list.filter(d=>d.status==='Online').length;
                const total=list.length, offCount=total-onCount;
                const p=pct(onCount,total), col=p>=80?'var(--green)':p>=50?'var(--orange)':'var(--red)';
                const statusCell=offCount>0
                    ? `<span class="chip chi-ok">${onCount} on</span> <span class="chip chi-err">${offCount} off</span>`
                    : `<span class="chip chi-ok">All online</span>`;
                return `<tr class="devrow-click" data-jump="iot-${sensorType.toLowerCase()}">
                    <td style="font-weight:700"><span class="d-ico ${iconCls}"><i class="${iconGlyph}" style="font-size:13px"></i></span>${label}</td>
                    <td><span class="tbdg ${badgeCls}">${label}</span></td>
                    <td><span style="font-size:10.5px;color:var(--muted)">${total} sensors</span></td>
                    <td><div class="cam-bar-wrap"><div class="cam-bar"><div class="cam-bar-fill" style="width:${p}%;background:${col}"></div></div><span style="font-family:'IBM Plex Mono',monospace;font-size:10px;color:var(--muted)">${onCount}/${total}</span></div></td>
                    <td style="font-size:10px;color:var(--muted)">Live</td>
                    <td>${statusCell}</td>
                </tr>`;
            };
            const co2Row=iotRow('CO2','ico-co2','tbdg-co2','ri-cloud-line','CO₂ Sensors');
            const ph3Row=iotRow('PH3','ico-ph3','tbdg-ph3','ri-flask-line','PH₃ Sensors');

            const staticRows = `
                <tr>
                    <td style="font-weight:700"><span class="d-ico" style="background:#e0e7ff;color:#4338ca;border:1px solid #c7d2fe"><i class="ri-lock-line" style="font-size:13px"></i></span>Smart Lock</td>
                    <td><span class="tbdg" style="background:#e0e7ff;color:#4338ca;border-color:#c7d2fe">Smart Lock</span></td>
                    <td>—</td>
                    <td style="font-size:12px">
                        <span id="tbl-lock-open" style="font-weight:700;color:#065f46">—</span> Open &nbsp;
                        <span id="tbl-lock-close" style="font-weight:700;color:#991b1b">—</span> Close
                    </td>
                    <td style="font-size:10px;color:var(--muted)">Live</td>
                    <td><span class="chip chi-ok"><span class="chi-dot"></span>Active</span></td>
                </tr>
                <tr>
                    <td style="font-weight:700"><span class="d-ico" style="background:#fef9c3;color:#b45309;border:1px solid #fcd34d"><i class="ri-car-line" style="font-size:13px"></i></span>Gate Automation</td>
                    <td><span class="tbdg" style="background:#fef9c3;color:#b45309;border-color:#fcd34d">Gate</span></td>
                    <td>—</td>
                    <td style="font-size:12px">
                        <span id="tbl-gate-in" style="font-weight:700;color:#065f46">—</span> In &nbsp;
                        <span id="tbl-gate-out" style="font-weight:700;color:#991b1b">—</span> Out
                    </td>
                    <td style="font-size:10px;color:var(--muted)">Today</td>
                    <td><span class="chip chi-ok"><span class="chi-dot"></span>Active</span></td>
                </tr>
                <tr>
                    <td style="font-weight:700"><span class="d-ico" style="background:#ede9fe;color:#7c3aed;border:1px solid #c4b5fd"><i class="ri-scales-line" style="font-size:13px"></i></span>Weighbridge</td>
                    <td><span class="tbdg" style="background:#ede9fe;color:#7c3aed;border-color:#c4b5fd">Weighbridge</span></td>
                    <td>—</td>
                    <td style="font-size:12px">
                        <span id="tbl-wb-in" style="font-weight:700;color:#065f46">—</span> In &nbsp;
                        <span id="tbl-wb-out" style="font-weight:700;color:#991b1b">—</span> Out
                    </td>
                    <td style="font-size:10px;color:var(--muted)">Last reading</td>
                    <td><span class="chip chi-ok"><span class="chi-dot"></span>Active</span></td>
                </tr>`;

            $('devTblBody').innerHTML=staticRows+deviceRows+co2Row+ph3Row;
            $('devTblCard').style.display='';

            $('devTblBody').querySelectorAll('tr[data-jump]').forEach(tr=>{
                tr.addEventListener('click', ()=>jumpToDevice(tr.dataset.jump, tr.dataset.deviceId));
            });
        }

        const cntEl=$('devTblCount');
        const shownDevCnt=devs.filter(d=>d.type!=='Embedded PC' && d.type!=='EPC').length;   // Embedded PC hidden
        if(cntEl && shownDevCnt){ cntEl.textContent=shownDevCnt+' device'+(shownDevCnt!==1?'s':''); cntEl.style.display=''; }
        const iotCntEl=$('devTblIotCount');
        if(iotCntEl && iotMapped.length){ iotCntEl.textContent=iotMapped.length+' IoT sensor'+(iotMapped.length!==1?'s':''); iotCntEl.style.display=''; }

        const btsList  =devs.filter(d=>d.type==='BTS');
        const nvrList  =devs.filter(d=>d.type==='NVR'||d.type==='DVR');

        await renderBts(btsList);
        renderNvr(nvrList);
        await renderIoT(wh.warehouse_id, iotRaw);

        // Lynkit warehouse_id is now resolved server-side via warehouse_id_maps
await renderLynkitActivity(WID);

    } catch(e){console.error(e);}
}

async function renderBts(list) {
    if(!list.length) return;
    $('secBts').style.display='';
    $('btsCards').innerHTML=list.map((_,i)=>
        `<div class="dcard" id="bC_${i}"><div class="dcard-b" style="text-align:center;color:var(--muted);font-size:12px;padding:20px"><div class="nms-spinner" style="margin:0 auto 8px"></div>Loading BTS detail…</div></div>`
    ).join('');

    const dets=await Promise.all(list.map(d=>
        fetch((d._nms||NMS)+'/devices/'+d.device_id+'/bts-detail').then(r=>r.ok?r.json():null).catch(()=>null)
    ));

    list.forEach((d,idx)=>{
        const det=dets[idx]?.data||null;
        const on=d.status==='Online';
        const clients=det?.clients||[];
        const radio=det?.radio||{};
        const cnt=det?.client_count||d.client_count||0;
        const hist=cl(det?.bw_history||[]);
        const hasRad=radio.frequency||radio.channel_width||radio.tx_power!=null||radio.firmware;

        const cRows=clients.length?clients.map(c=>{
            return`<tr class="${on?'':'grow-off'}">
                <td style="font-weight:700;font-size:11.5px">${c.name||'—'}</td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9.5px;color:var(--muted)">${c.ip||'—'}</td>
                <td><div style="display:flex;align-items:center;gap:4px">${on&&c.signal!=null?sig(c.signal):''}<span style="font-family:'IBM Plex Mono',monospace;font-size:9.5px;color:var(--muted)">${on&&c.signal!=null?c.signal+' dBm':'—'}</span></div></td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9.5px">${on&&c.snr!=null?c.snr+'dB':'—'}</td>
                <td style="font-size:9px;color:var(--muted)">${on?`TX:${c.tx_mcs??'—'}`:'—'}</td>
                <td>${bdg(on)}</td>
            </tr>`;
        }).join(''):`<tr><td colspan="6" style="text-align:center;padding:12px;color:var(--muted);font-size:11px">${on?'No clients connected':'Device offline'}</td></tr>`;

        let body=`<div class="bts-sum">
            ${gH(cnt,Math.max(cnt*2,8),'var(--green)','CPE Clients')}
            <div class="bts-sum-mid">
                <div><span class="bts-sum-num">${cnt}</span><span style="font-size:12px;color:var(--muted);font-weight:500"> CPE clients connected</span></div>
            </div>
        </div>`;

        body+=`<div style="margin-bottom:12px">
            <div class="sublbl">Connected CPE Clients (${clients.length})</div>
            <div class="gtbl-wrap"><table class="gtbl">
                <thead><tr><th>Name</th><th>IP</th><th>Signal</th><th>SNR</th><th>MCS</th><th>Status</th></tr></thead>
                <tbody>${cRows}</tbody>
            </table></div>
        </div>`;

        if(on && hasRad){
            body+=`<div class="rpills">
                ${radio.frequency?   `<div class="rp"><div class="rpv">${radio.frequency}<span style="font-size:8px"> MHz</span></div><div class="rpl">Frequency</div></div>`:''}
                ${radio.channel_width?`<div class="rp"><div class="rpv">${radio.channel_width}<span style="font-size:8px"> MHz</span></div><div class="rpl">Ch Width</div></div>`:''}
                ${radio.tx_power!=null?`<div class="rp"><div class="rpv">${radio.tx_power}<span style="font-size:8px"> dBm</span></div><div class="rpl">TX Power</div></div>`:''}
                ${radio.firmware?`<div class="rp"><div class="rpv" style="font-size:11px">${radio.firmware}</div><div class="rpl">Firmware</div></div>`:''}
            </div>`;
        }

        $('bC_'+idx).outerHTML=`<div class="dcard dcard-bts${!on?' doff':''}" id="dev-card-bts-${d._key}">
            <div class="dcard-h">
                <div class="dcard-ico ico-bts"><i class="ri-router-line"></i></div>
                <div style="flex:1;min-width:0">
                    <div class="dcard-name">${d.name}</div>
                    <div class="dcard-sub">${nipH(d.ip,d.port)}<span style="font-size:9.5px;color:var(--muted)">${cnt} client${cnt!==1?'s':''} · BTS</span></div>
                </div>
                ${bdg(on)}
            </div>
            <div class="dcard-b">${body}</div>
        </div>`;
    });
}

function renderNvr(list) {
    if(!list.length) return;
    $('secNvr').style.display='';
    $('nvrCards').innerHTML=list.map((d,idx)=>{
        const on=d.status==='Online';
        const cams=d.cameras, tot=cams?.total||0, con=cams?.online||0, coff=tot-con;
        const cp=pct(con,tot), cc=cp>=80?'var(--green)':cp>=50?'var(--orange)':'var(--red)';
        const chs=cams?.channels||[];

        const rows=chs.map((c,i)=>{
            const co=c.status==='Online';
            return`<tr class="${co?'':'crow-off'}">
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9px;color:var(--muted);font-weight:700">${c.channel||(i+1)}</td>
                <td style="font-weight:700;font-size:11.5px">${c.name||'—'}</td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9.5px;color:var(--muted)">${c.ip||'—'}</td>
                <td style="font-size:10.5px">${c.res||'—'}</td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9.5px">${c.fps?c.fps+' fps':'—'}</td>
                <td style="font-size:10.5px">${c.codec||'—'}</td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:9.5px;color:var(--muted)">${c.bitrate||'—'}</td>
                <td>${bdg(co)}</td>
            </tr>`;
        }).join('');

        let body='';
        if(tot>0){
            body+=`<div class="nvr-sum">
                ${gH(con,tot,cc,'Cams')}
                <div class="nvr-sum-mid">
                    <div><span class="nvr-sum-num" style="color:${cc}">${con}</span><span class="nvr-sum-den"> / ${tot} cameras</span><span class="nvr-sum-pct" style="color:${cc}">${cp}%</span></div>
                    <div style="display:flex;gap:5px;margin-top:4px;flex-wrap:wrap">
                        <span class="chip chi-ok"><span class="chi-dot"></span>${con} online</span>
                        ${coff>0?`<span class="chip chi-err"><span class="chi-dot"></span>${coff} offline</span>`:''}
                    </div>
                </div>
            </div>`;
        }
        if(chs.length){
            body+=`<div class="sublbl">${chs.length} Cameras${coff>0?' · '+coff+' offline':''}</div>
            <div class="cam-tbl-wrap"><div class="cam-tbl-scroll">
                <table class="ctbl">
                    <thead><tr><th>CH</th><th>Camera Name</th><th>IP Address</th><th>Resolution</th><th>FPS</th><th>Codec</th><th>Bitrate</th><th>Status</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div></div>`;
        }
        const sto=d.storage||[];
        if(sto.length){
            const sT=sto.reduce((s,x)=>s+(x.total||0),0);
            const sU=sto.reduce((s,x)=>s+(x.used||0),0);
            const sF=sto.reduce((s,x)=>s+(x.free||0),0);
            const sP=sT>0?Math.round(sU/sT*100):0;
            const sC=sP>=90?'var(--red)':sP>=70?'var(--orange)':'var(--green)';
            const sBg=sP>=90?'var(--red-l)':sP>=70?'var(--orange-l)':'var(--green-l)';
            const sTx=sP>=90?'var(--red-d)':sP>=70?'var(--orange-d)':'var(--green-d)';
            const sE=sto.filter(x=>x.status&&x.status.toLowerCase()!=='running'&&x.status.toLowerCase()!=='idle').length;
            const sMsg=sP>=90?`Critically full — ${sP}% used`:sP>=70?`Getting full — ${sP}% used`:`${sF.toLocaleString()} GB free`;
            body+=`<div style="margin-top:11px;padding-top:11px;border-top:1px solid #f0f4f8">
                <div class="sublbl" style="display:flex;align-items:center;gap:4px"><i class="ri-hard-drive-2-line" style="font-size:10px"></i>HDD Storage</div>
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:7px">
                    <div style="flex:1">
                        <div style="display:flex;justify-content:space-between;font-size:9.5px;margin-bottom:3px">
                            <span style="color:var(--muted);font-weight:600">${sU.toLocaleString()} / ${sT.toLocaleString()} GB</span>
                            <span style="font-family:'IBM Plex Mono',monospace;font-weight:800;color:${sC}">${sP}%</span>
                        </div>
                        <div style="height:5px;background:#f1f5f9;border-radius:3px;overflow:hidden">
                            <div style="height:100%;width:${sP}%;background:${sC};border-radius:3px"></div>
                        </div>
                    </div>
                    <div style="background:${sE>0?'var(--red-l)':'var(--green-l)'};border-radius:6px;padding:3px 8px;text-align:center;flex-shrink:0">
                        <div style="font-family:'IBM Plex Mono',monospace;font-size:11px;font-weight:800;color:${sE>0?'var(--red-d)':'var(--green-d)'}">${sE>0?sE:'✓'}</div>
                        <div style="font-size:7.5px;font-weight:700;text-transform:uppercase;color:${sE>0?'var(--red-d)':'var(--green-d)'}">${sE>0?'err':'ok'}</div>
                    </div>
                </div>
                <div style="background:${sBg};border-radius:5px;padding:4px 9px;font-size:9.5px;font-weight:700;color:${sTx}">${sMsg}</div>
            </div>`;
        }

        return`<div class="dcard dcard-nvr${!on?' doff':''}" id="dev-card-nvr-${d._key}">
            <div class="dcard-h">
                <div class="dcard-ico ico-nvr"><i class="ri-hard-drive-2-line"></i></div>
                <div style="flex:1;min-width:0">
                    <div class="dcard-name">${d.name}</div>
                    <div class="dcard-sub">${nipH(d.ip,d.port)}<span style="font-size:9.5px;color:var(--muted)">${d.type} · ${tot} cameras</span></div>
                </div>
                ${bdg(on)}
            </div>
            ${body?`<div class="dcard-b">${body}</div>`:''}
        </div>`;
    }).join('');
}

load();
setInterval(load, 2 * 60 * 1000); // auto-refresh every 2 minutes
</script>
@endsection