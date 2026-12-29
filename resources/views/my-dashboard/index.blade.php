@extends('layout.master')

@section('title', 'My Dashboard')

@section('content')
@include('alert-management._styles', ['config' => ['color' => '#2563eb']])
<style>
/* Same look as the Alert Management pages (_styles); only the module cards are new. */
.md-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; margin-bottom: 24px; }
.md-card { display: block; background: var(--am-card); border: 1px solid var(--am-border); border-radius: var(--am-radius); padding: 16px 18px;
    box-shadow: var(--am-shadow); color: inherit; text-decoration: none; transition: box-shadow .15s, border-color .15s; }
.md-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.08); border-color: var(--c); color: inherit; }
.md-top { display: flex; align-items: center; gap: 10px; }
.md-ic { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; color: #fff; background: var(--c); flex-shrink: 0; }
.md-nm { font-size: 14px; font-weight: 700; color: var(--am-text); }
.md-go { margin-left: auto; color: var(--am-muted); }
.md-nums { display: flex; gap: 18px; margin-top: 14px; }
.md-nums .label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--am-muted); }
.md-nums .value { font-size: 20px; font-weight: 800; color: var(--am-text); }
.md-sec { font-size: 16px; font-weight: 700; color: var(--am-text); margin: 4px 0 12px; display: flex; align-items: center; gap: 8px; }
.md-sec i { color: var(--am-accent); }
.md-table { min-width: 0 !important; }
.md-empty { background: var(--am-card); border: 1px dashed var(--am-border); border-radius: var(--am-radius); padding: 40px; text-align: center; color: var(--am-muted); }
</style>

<div class="am-wrap">
    <div class="am-header">
        <div class="am-title">
            <div class="am-icon"><i class="ri-layout-grid-line"></i></div>
            <div>
                <h4>My Dashboard</h4>
                <div class="subtitle">Your modules and alerts, as per your permissions</div>
            </div>
        </div>
        <div class="am-sub"><i class="ri-calendar-line"></i> {{ now('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
    </div>

    @if(!$alerts && !$modules)
        <div class="md-empty"><i class="ri-lock-2-line fs-2 d-block mb-2"></i>No module is assigned to you yet. Please contact the administrator.</div>
    @endif

    @if($noScope)
        <div class="alert alert-warning py-2">No warehouse is assigned to you, so alert counts are empty. Contact administrator.</div>
    @endif

    @if($alerts)
        <div class="am-stats">
            <div class="am-stat"><div class="label">Pending alerts</div><div class="value text-danger">{{ number_format($summary['open']) }}</div></div>
            <div class="am-stat"><div class="label">New today</div><div class="value">{{ number_format($summary['today']) }}</div></div>
            <div class="am-stat"><div class="label">Closed</div><div class="value text-success">{{ number_format($summary['closed']) }}</div></div>
            <div class="am-stat"><div class="label">Alert modules</div><div class="value">{{ count($alerts) }}</div></div>
        </div>

        <div class="md-sec"><i class="ri-alarm-warning-line"></i> Alert Management</div>
        <div class="md-grid">
            @foreach($alerts as $a)
            <a class="md-card" href="{{ $a['url'] }}" style="--c: {{ $a['color'] }}">
                <div class="md-top">
                    <span class="md-ic"><i class="{{ $a['icon'] }}"></i></span>
                    <span class="md-nm">{{ $a['label'] }}</span>
                    <i class="ri-arrow-right-s-line md-go"></i>
                </div>
                <div class="md-nums">
                    <div><div class="label">Pending</div><div class="value text-danger">{{ number_format($a['open']) }}</div></div>
                    <div><div class="label">Today</div><div class="value">{{ number_format($a['today']) }}</div></div>
                    <div><div class="label">Closed</div><div class="value text-success">{{ number_format($a['closed']) }}</div></div>
                </div>
            </a>
            @endforeach
        </div>
    @endif

    @if($modules)
        <div class="md-sec"><i class="ri-apps-line"></i> Modules</div>
        <div class="md-grid">
            @foreach($modules as $m)
            <a class="md-card" href="{{ $m['url'] }}" style="--c: {{ $m['color'] }}">
                <div class="md-top">
                    <span class="md-ic"><i class="{{ $m['icon'] }}"></i></span>
                    <span class="md-nm">{{ $m['label'] }}</span>
                    <i class="ri-arrow-right-s-line md-go"></i>
                </div>
            </a>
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
