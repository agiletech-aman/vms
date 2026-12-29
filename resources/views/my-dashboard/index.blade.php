@extends('layout.master')

@section('title', 'My Dashboard')

@section('content')
@include('alert-management._styles', ['config' => ['color' => '#2563eb']])
<style>
.md-wrap { padding: 4px 0 24px; }
.md-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.md-head h4 { margin: 0; font-weight: 700; }
.md-sub { color: #64748b; font-size: 13px; }
.md-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
.md-stat { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; }
.md-stat .n { font-size: 26px; font-weight: 800; line-height: 1.1; }
.md-stat .l { font-size: 12px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
.md-title { font-size: 13px; font-weight: 700; color: #334155; text-transform: uppercase; letter-spacing: .5px; margin: 6px 0 10px; }
.md-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; margin-bottom: 22px; }
.md-card { display: block; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; color: inherit; text-decoration: none; transition: box-shadow .15s, transform .15s; }
.md-card:hover { box-shadow: 0 6px 18px rgba(15,23,42,.08); transform: translateY(-1px); color: inherit; }
.md-ic { width: 38px; height: 38px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 20px; }
.md-card .name { font-weight: 700; font-size: 14px; margin-left: 10px; }
.md-nums { display: flex; gap: 14px; margin-top: 12px; }
.md-nums div { font-size: 11px; color: #64748b; font-weight: 600; }
.md-nums b { display: block; font-size: 18px; color: #0f172a; }
.md-mod { display: flex; align-items: center; }
.md-empty { background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 28px; text-align: center; color: #64748b; }
.md-table { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
.md-table table { margin: 0; font-size: 13px; }
.md-table th { font-size: 11px; text-transform: uppercase; color: #64748b; background: #f8fafc; }
</style>

<div class="md-wrap">
    <div class="md-head">
        <div>
            <h4>My Dashboard</h4>
            <div class="md-sub">{{ auth()->user()->name }} · modules as per your permissions</div>
        </div>
        <div class="md-sub">{{ now('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
    </div>

    @if(!$alerts && !$modules)
        <div class="md-empty"><i class="ri-lock-line fs-3 d-block mb-2"></i>No module is assigned to you yet. Please contact the administrator.</div>
    @endif

    @if($noScope)
        <div class="alert alert-warning py-2">No warehouse is assigned to you, so alert counts are empty. Contact administrator.</div>
    @endif

    @if($alerts)
        <div class="md-strip">
            <div class="md-stat"><div class="l">Pending alerts</div><div class="n text-danger">{{ number_format($summary['open']) }}</div></div>
            <div class="md-stat"><div class="l">New today</div><div class="n text-primary">{{ number_format($summary['today']) }}</div></div>
            <div class="md-stat"><div class="l">Closed</div><div class="n text-success">{{ number_format($summary['closed']) }}</div></div>
            <div class="md-stat"><div class="l">Alert modules</div><div class="n">{{ count($alerts) }}</div></div>
        </div>

        <div class="md-title">Alert Management</div>
        <div class="md-grid">
            @foreach($alerts as $a)
            <a class="md-card" href="{{ $a['url'] }}">
                <div class="md-mod">
                    <span class="md-ic" style="background: {{ $a['color'] }}1a; color: {{ $a['color'] }}"><i class="{{ $a['icon'] }}"></i></span>
                    <span class="name">{{ $a['label'] }}</span>
                </div>
                <div class="md-nums">
                    <div><b class="text-danger">{{ number_format($a['open']) }}</b>Pending</div>
                    <div><b>{{ number_format($a['today']) }}</b>Today</div>
                    <div><b class="text-success">{{ number_format($a['closed']) }}</b>Closed</div>
                </div>
            </a>
            @endforeach
        </div>
    @endif

    @if($modules)
        <div class="md-title">Modules</div>
        <div class="md-grid">
            @foreach($modules as $m)
            <a class="md-card md-mod" href="{{ $m['url'] }}">
                <span class="md-ic" style="background: {{ $m['color'] }}1a; color: {{ $m['color'] }}"><i class="{{ $m['icon'] }}"></i></span>
                <span class="name">{{ $m['label'] }}</span>
                <i class="ri-arrow-right-s-line ms-auto text-muted"></i>
            </a>
            @endforeach
        </div>
    @endif

    @if($latest->isNotEmpty())
        <div class="md-title">Latest alerts</div>
        <div class="md-table table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Date / Time</th><th>Type</th><th>Warehouse</th><th>Device</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($latest as $l)
                    <tr>
                        <td>{{ optional($l->first_seen_at)->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                        <td>{{ $labels[$l->type] ?? ucfirst($l->type) }}</td>
                        <td>{{ $l->warehouse_name ?: $l->warehouse_code }}</td>
                        <td class="text-muted">{{ $l->device_label }}</td>
                        <td><span class="badge {{ $l->status === 'Closed' ? 'bg-success' : 'bg-danger' }}-subtle {{ $l->status === 'Closed' ? 'text-success' : 'text-danger' }}">{{ strtoupper($l->status) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
