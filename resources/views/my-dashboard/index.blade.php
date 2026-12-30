@extends('layout.master')

@section('title', 'Alert Dashboard')

@section('content')
@include('alert-management._styles', ['config' => ['color' => '#2563eb']])
<style>
/* Cards in the same style as the main dashboard KPI cards. */
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@600;700;800&display=swap');
.am-wrap, .am-wrap * { font-family: 'DM Sans', -apple-system, sans-serif; }
.md-sec { display:flex; align-items:center; gap:9px; margin:22px 0 14px; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.14em; color:#94a3b8; }
.md-sec-line { flex:1; height:1px; background:#e2e8f0; }
.md-sec i { font-size:12px; }
.md-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:18px; }
@media (max-width:1200px) { .md-grid { grid-template-columns:repeat(2,1fr); } }
@media (max-width:640px)  { .md-grid { grid-template-columns:1fr; } }
.md-card { --bg: color-mix(in srgb, var(--c) 9%, #fff); background:linear-gradient(135deg,#fff 0%,var(--bg) 100%); border:1.5px solid var(--c);
    border-radius:12px; padding:16px 17px; display:flex; flex-direction:column; box-shadow:0 1px 3px rgba(0,0,0,.04); color:inherit; text-decoration:none;
    transition:transform .15s, box-shadow .15s; animation:mdUp .38s ease both; min-width:0; }
.md-card:hover { transform:translateY(-2px); box-shadow:0 8px 20px rgba(0,0,0,.09); color:inherit; }
@keyframes mdUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:none; } }
.md-top { display:flex; align-items:flex-start; justify-content:space-between; gap:6px; margin-bottom:12px; }
.md-top-l { display:flex; align-items:center; gap:9px; min-width:0; flex:1; }
.md-ic { width:32px; height:32px; border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; background:var(--bg); color:var(--c); }
.md-nm { font-size:11.5px; font-weight:900; text-transform:uppercase; letter-spacing:.05em; color:#0f172a; line-height:1.2; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.md-nm small { display:block; font-weight:600; font-size:9px; text-transform:none; letter-spacing:0; color:#94a3b8; margin-top:1px; }
.md-arrow { font-size:13px; color:#cbd5e1; transition:transform .15s, color .15s; margin-top:2px; }
.md-card:hover .md-arrow { transform:translateX(2px); color:var(--c); }
.md-val { font-family:'IBM Plex Mono', monospace; font-size:30px; font-weight:800; line-height:1; color:#0f172a; }
.md-subl { font-size:11.5px; color:#94a3b8; font-weight:600; margin-top:8px; }
.md-subl b { font-weight:700; }
.md-period-filter { margin:0; flex-shrink:0; }
.md-period-select { height:32px; border:1px solid #dbe3ee; border-radius:7px; padding:0 10px; background:#fff; color:#475569; font-size:12px; font-weight:700; letter-spacing:0; text-transform:none; }
.md-table { min-width:0 !important; }
.md-empty { background:#fff; border:1px dashed #e2e8f0; border-radius:14px; padding:40px; text-align:center; color:#94a3b8; }
</style>

<div class="am-wrap">
    @if(!$alerts && !$modules)
        <div class="md-empty"><i class="ri-lock-2-line fs-2 d-block mb-2"></i>No module is assigned to you yet. Please contact the administrator.</div>
    @endif

    @if($noScope)
        <div class="alert alert-warning py-2">No warehouse is assigned to you, so alert counts are empty. Contact administrator.</div>
    @endif

    @if($alerts)
        <div class="am-stats">
            <div class="am-stat"><div class="label">Pending alerts ({{ $periodDescription }})</div><div class="value text-danger">{{ number_format($summary['open']) }}</div></div>
            <div class="am-stat"><div class="label">{{ $period === 'today' ? "Today's alerts" : ($period === 'all' ? 'All alerts' : 'Alerts (' . $periodDescription . ')') }}</div><div class="value">{{ number_format($summary['period']) }}</div></div>
            <div class="am-stat"><div class="label">Closed ({{ $periodDescription }})</div><div class="value text-success">{{ number_format($summary['closed']) }}</div></div>
            <div class="am-stat"><div class="label">Total ({{ $periodDescription }})</div><div class="value">{{ number_format($summary['open'] + $summary['closed']) }}</div></div>
        </div>

        <div class="md-sec">
            <i class="ri-alarm-warning-line"></i> Alert Management
            <span class="md-sec-line"></span>
            <form method="GET" class="md-period-filter">
                <label for="mdPeriod" class="visually-hidden">Alert date range</label>
                <select id="mdPeriod" name="period" class="md-period-select" onchange="this.form.submit()" aria-label="Alert date range">
                    @foreach($periodOptions as $value => $label)
                        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="md-grid">
            @foreach($alerts as $a)
            <{{ $a['url'] ? 'a' : 'div' }} class="md-card" @if($a['url']) href="{{ $a['url'] }}" @endif style="--c: {{ $a['color'] }}; animation-delay: {{ $loop->index * .04 }}s">
                <div class="md-top">
                    <div class="md-top-l"><span class="md-ic"><i class="{{ $a['icon'] }}"></i></span><span class="md-nm">{{ $a['label'] }}<small>Pending ({{ $periodDescription }})</small></span></div>
                    @if($a['url'])<i class="ri-arrow-right-s-line md-arrow"></i>@endif
                </div>
                <div class="md-val">{{ number_format($a['open']) }}</div>
                <div class="md-subl"><b class="text-primary">{{ number_format($a['period_count']) }}</b> {{ $periodDescription }} · <b class="text-success">{{ number_format($a['closed']) }}</b> closed {{ $periodDescription }}</div>
                <div class="md-subl">
                    <b>{{ number_format($a['warehouse_count']) }}</b> {{ $a['warehouse_count'] === 1 ? 'warehouse' : 'warehouses' }} covered
                    @if($showRegionCoverage)
                        · <b title="Regions: {{ implode(', ', $a['region_names']) }}">{{ number_format($a['region_count']) }}</b> {{ $a['region_count'] === 1 ? 'region' : 'regions' }}
                    @endif
                </div>
            </{{ $a['url'] ? 'a' : 'div' }}>
            @endforeach
        </div>
    @endif


    @if($latest->isNotEmpty())
        <div class="am-table-card">
            <div class="am-table-card-header"><h5><i class="ri-history-line"></i> Latest Alerts</h5></div>
            <div class="table-responsive">
                <table class="am-table md-table">
                    <thead><tr><th>Date / Time</th><th>Type</th><th>Warehouse</th><th>Device</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($latest as $l)
                        <tr>
                            <td class="am-mono">{{ optional($l->first_seen_at)->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                            <td>{{ $labels[$l->type] ?? ucfirst($l->type) }}</td>
                            <td>{{ $l->warehouse_name ?: $l->warehouse_code }}</td>
                            <td class="am-sub">{{ $l->device_label }}</td>
                            <td><span class="am-badge am-st-{{ $l->status }}">{{ $l->status }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
