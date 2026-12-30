@extends('layout.master')

@section('title', 'Alert Dashboard')

@section('content')
@include('alert-management._styles', ['config' => ['color' => '#2563eb']])
<style>
/* Cards in the same style as the main dashboard KPI cards. */
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap');
.am-wrap, .am-wrap * { font-family: 'DM Sans', -apple-system, sans-serif; }
.md-sec { display:flex; align-items:center; gap:9px; margin:22px 0 14px; font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:#64748b; }
.md-sec-line { flex:1; height:1px; background:#e2e8f0; }
.md-sec i { font-size:15px; }
/* Summary cards */
.md-kpis { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:20px; }
.md-kpi { display:flex; align-items:center; gap:14px; min-width:0; background:linear-gradient(135deg,color-mix(in srgb,var(--c) 19%,#fff) 0%,color-mix(in srgb,var(--c) 9%,#fff) 55%,color-mix(in srgb,var(--c) 3%,#fff) 100%); border:1px solid color-mix(in srgb,var(--c) 30%,#fff); border-radius:12px; padding:13px 16px; box-shadow:0 1px 3px rgba(15,23,42,.05); }
.md-kpi .md-ic { width:40px; height:40px; font-size:20px; }
.md-kpi-label { font-size:12px; font-weight:600; color:#475569; }
.md-kpi-val { font-size:29px; font-weight:800; line-height:1.15; color:#0f172a; font-variant-numeric:tabular-nums; }
/* Alert cards: 3 per row */
.md-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:20px; }
.md-card { display:flex; flex-direction:column; min-width:0; overflow:hidden;
    background:linear-gradient(135deg,color-mix(in srgb,var(--c) 19%,#fff) 0%,color-mix(in srgb,var(--c) 9%,#fff) 55%,color-mix(in srgb,var(--c) 3%,#fff) 100%); border:1px solid color-mix(in srgb,var(--c) 30%,#fff); border-radius:12px; color:inherit; text-decoration:none;
    box-shadow:0 1px 3px rgba(15,23,42,.05); transition:transform .15s, box-shadow .15s, border-color .15s; animation:mdUp .38s ease both; }
a.md-card:hover { transform:translateY(-2px); box-shadow:0 10px 24px rgba(15,23,42,.1); border-color:var(--c); color:inherit; }
a.md-card:focus-visible { outline:3px solid color-mix(in srgb,var(--c) 45%,#fff); outline-offset:2px; }
@keyframes mdUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:none; } }
.md-main { flex:1; padding:14px 16px; }
.md-top { display:flex; align-items:center; gap:10px; margin-bottom:12px; }
.md-ic { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; background:linear-gradient(135deg,color-mix(in srgb,var(--c) 65%,#fff),color-mix(in srgb,var(--c) 88%,#fff)); color:#fff; }
.md-nm { flex:1; min-width:0; font-size:14px; font-weight:700; color:#0f172a; line-height:1.3; overflow-wrap:anywhere; }
.md-arrow { font-size:20px; color:#94a3b8; transition:transform .15s, color .15s; }
.md-card:hover .md-arrow { transform:translateX(3px); color:var(--c); }
.md-figures { display:flex; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; gap:12px; }
.md-val { font-size:36px; font-weight:800; line-height:1; color:#0f172a; font-variant-numeric:tabular-nums; }
.md-val-label { font-size:12px; font-weight:600; color:#475569; margin-top:4px; }
.md-subl { font-size:12px; color:#475569; font-weight:600; text-align:right; line-height:1.7; }
.md-subl b { font-size:15px; font-weight:700; font-variant-numeric:tabular-nums; }
.md-coverage { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); background:linear-gradient(90deg,color-mix(in srgb,var(--c) 18%,#fff),color-mix(in srgb,var(--c) 7%,#fff)); border-top:1px solid color-mix(in srgb,var(--c) 18%,#fff); padding:8px 0; }
.md-coverage.single { grid-template-columns:1fr; }
.md-coverage-stat { min-width:0; display:flex; align-items:baseline; justify-content:center; flex-wrap:wrap; gap:0 7px; padding:0 10px; }
.md-coverage-stat + .md-coverage-stat { border-left:1px solid color-mix(in srgb,var(--c) 25%,#fff); }
.md-coverage-val { color:#0f172a; font-size:21px; font-weight:800; line-height:1.2; font-variant-numeric:tabular-nums; }
.md-coverage-label { color:#475569; font-size:12px; font-weight:600; }
@media (max-width:1100px) { .md-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width:680px) { .md-grid, .md-kpis { grid-template-columns:1fr; gap:12px; } }
@media (prefers-reduced-motion:reduce) { .md-card { animation:none; transition:none; } }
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
        <div class="md-kpis">
            <div class="md-kpi" style="--c: #2563eb">
                <span class="md-ic"><i class="ri-notification-3-line"></i></span>
                <div><div class="md-kpi-label">Total alerts ({{ $periodDescription }})</div><div class="md-kpi-val">{{ number_format($summary['open'] + $summary['closed']) }}</div></div>
            </div>
            <div class="md-kpi" style="--c: #dc2626">
                <span class="md-ic"><i class="ri-time-line"></i></span>
                <div><div class="md-kpi-label">Pending alerts ({{ $periodDescription }})</div><div class="md-kpi-val">{{ number_format($summary['open']) }}</div></div>
            </div>
            <div class="md-kpi" style="--c: #16a34a">
                <span class="md-ic"><i class="ri-checkbox-circle-line"></i></span>
                <div><div class="md-kpi-label">Closed alerts ({{ $periodDescription }})</div><div class="md-kpi-val">{{ number_format($summary['closed']) }}</div></div>
            </div>
        </div>

        <div class="md-sec">
            <i class="ri-alarm-warning-line"></i> Alert Management
            <span class="md-sec-line"></span>
            <form method="GET" class="md-period-filter">
                <label for="mdPeriod" class="visually-hidden">Alert date range</label>
                <select id="mdPeriod" name="period" class="md-period-select" onchange="this.form.submit()" aria-label="Alert date range">
                    @foreach($periodOptions as $value => $label)
                        <option value="{{ $value }}" @selected($period === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="md-grid">
            @foreach($alerts as $a)
            <{{ $a['url'] ? 'a' : 'div' }} class="md-card" @if($a['url']) href="{{ $a['url'] }}" @endif style="--c: {{ $a['color'] }}; animation-delay: {{ $loop->index * .04 }}s">
                <div class="md-main">
                    <div class="md-top">
                        <span class="md-ic"><i class="{{ $a['icon'] }}"></i></span>
                        <span class="md-nm">{{ $a['label'] }}</span>
                        @if($a['url'])<i class="ri-arrow-right-s-line md-arrow"></i>@endif
                    </div>
                    <div class="md-figures">
                        <div>
                            <div class="md-val">{{ number_format($a['open']) }}</div>
                            <div class="md-val-label">Pending ({{ $periodDescription }})</div>
                        </div>
                        <div class="md-subl">
                            <div><b class="text-primary">{{ number_format($a['period_count']) }}</b> {{ $periodDescription }}</div>
                            <div><b class="text-success">{{ number_format($a['closed']) }}</b> closed</div>
                        </div>
                    </div>
                </div>
                <div class="md-coverage {{ $showRegionCoverage ? '' : 'single' }}">
                    @if($showRegionCoverage)
                    <div class="md-coverage-stat" title="Regions: {{ implode(', ', $a['region_names']) }}">
                        <div class="md-coverage-val">{{ number_format($a['region_count']) }}</div>
                        <div class="md-coverage-label">{{ $a['region_count'] === 1 ? 'Region' : 'Regions' }}</div>
                    </div>
                    @endif
                    <div class="md-coverage-stat">
                        <div class="md-coverage-val">{{ number_format($a['warehouse_count']) }}</div>
                        <div class="md-coverage-label">{{ $a['warehouse_count'] === 1 ? 'Warehouse' : 'Warehouses' }}</div>
                    </div>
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
