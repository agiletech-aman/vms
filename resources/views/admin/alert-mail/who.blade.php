@extends('layout.master')

@section('title', 'Who Gets What, When')

@section('content')
@include('admin.alert-mail._page-style')
@php
    use App\Models\AlertMailRecipient as R;
    $fmt = fn ($c) => $c->format('d M, h:i A');
    $scopeText = fn (R $r) => $r->seesAll() ? 'All warehouses'
        : ($r->scope === 'region' ? 'Region: ' . implode(', ', $r->region_names ?? []) : 'Warehouse: ' . (implode(', ', $r->warehouseNames()) ?: '-'));
    $dayText = fn (R $r) => count($r->days()) === 7 ? 'Every day' : implode(', ', array_map(fn ($n) => R::DAYS[$n], $r->days()));
    $kindBadge = ['report' => ['success', 'Alert Report'], 'offline' => ['warning', 'Device Offline'], 'escalation' => ['danger', 'Escalation']];
@endphp
<style>
    .wg-stat { display: flex; gap: 12px; align-items: center; }
    .wg-pill { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; }
    .wg-time { font-variant-numeric: tabular-nums; }
    .wg-report { border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 16px; background: #fff; height: 100%; }
    .wg-report .hd { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
    .wg-report .ic { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; font-size: 19px; }
    .wg-kv { font-size: 12.5px; margin-bottom: 4px; }
    .wg-kv b { color: #475569; font-weight: 600; min-width: 74px; display: inline-block; }
    .wg-slot { border-left: 3px solid var(--bs-primary); padding: 10px 14px; margin-bottom: 12px; background: #fff; border-radius: 0 10px 10px 0; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
    .wg-slot.today { border-left-color: #16a34a; }
    .wg-who { font-size: 12.5px; padding: 6px 0; border-top: 1px dashed #e5e7eb; display: grid; grid-template-columns: minmax(180px, 1.2fr) minmax(140px, 1fr) 1.6fr; gap: 10px; align-items: center; }
    .wg-who:first-of-type { border-top: 0; }
    .wg-win { font-size: 12px; color: #334155; }
    @media (max-width: 767.98px) { .wg-who { grid-template-columns: 1fr; gap: 2px; } }
    .wg-off { opacity: .55; }
    .wg-tabs .nav-link { font-weight: 600; font-size: 13.5px; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Who Gets What, When</h4>
        <div class="text-muted small">Every alert mail, worked out live from the recipients and settings. All times IST · now {{ $now->format('d M Y, h:i A') }}.</div>
    </div>
    <div class="d-flex gap-2">
        <button type="submit" form="sendReportNow" class="btn btn-sm btn-outline-success" onclick="return confirm('Send the alert report to all recipients now?')"><i class="ri-send-plane-line"></i> Report now</button>
        <button type="submit" form="sendOfflineNow" class="btn btn-sm btn-outline-warning" onclick="return confirm('Send the device offline report now?')"><i class="ri-send-plane-line"></i> Offline now</button>
        <button type="submit" form="sendEscalationNow" class="btn btn-sm btn-outline-danger" onclick="return confirm('Send the escalation report (alerts open 24+ hours) now?')"><i class="ri-send-plane-line"></i> Escalation now</button>
    </div>
</div>
<form id="sendReportNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="report"></form>
<form id="sendOfflineNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="offline"></form>
<form id="sendEscalationNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="escalation"></form>

@include('admin.alert-mail._flash')

<div class="am-layout">
@include('admin.alert-mail._mini-nav', ['current' => 'who'])
<div>
    @unless($sendingOn)
        <div class="alert alert-warning py-2 small"><i class="ri-error-warning-line"></i> Sending is <b>OFF</b> (or the sender is not set up), so nothing below is actually mailed. Turn it on under <a href="{{ route('alert-mail.index') }}#sender">Sender</a>.</div>
    @endunless

    {{-- Stats --}}
    <div class="row g-3 mb-3">
        @foreach ([
            ['ri-group-line', 'primary', $stats['recipients'], 'Active recipients'],
            ['ri-calendar-event-line', 'success', $stats['today'], 'Scheduled mails left today'],
            ['ri-time-line', 'info', $stats['next'] ? $stats['next']->format('h:i A') . ($stats['next']->isToday() ? '' : ' · ' . $stats['next']->format('d M')) : '—', 'Next scheduled send'],
            ['ri-flashlight-line', 'warning', $stats['instantOn'], 'Instant mails ON'],
        ] as [$ic, $c, $v, $l])
            <div class="col-6 col-xl-3">
                <div class="am-stat wg-stat"><div class="ic bg-{{ $c }}-subtle text-{{ $c }}"><i class="{{ $ic }}"></i></div><div><div class="val">{{ $v }}</div><div class="lbl">{{ $l }}</div></div></div>
            </div>
        @endforeach
    </div>

    <div class="card mb-0"><div class="card-body p-3 p-md-4">
    <ul class="nav nav-tabs wg-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#wg-reports" type="button"><i class="ri-file-list-3-line"></i> Reports</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#wg-upcoming" type="button"><i class="ri-calendar-schedule-line"></i> Upcoming sends</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#wg-instant" type="button"><i class="ri-flashlight-line"></i> Instant mails</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#wg-people" type="button"><i class="ri-user-settings-line"></i> By recipient</button></li>
    </ul>
    <div class="tab-content">

    {{-- Reports --}}
    <div class="tab-pane fade show active" id="wg-reports">
        <div class="row g-3">
        @foreach ($catalog as $key => $c)
            <div class="col-lg-4">
                <div class="wg-report">
                    <div class="hd">
                        <div class="ic bg-{{ $c['color'] }}-subtle text-{{ $c['color'] }}"><i class="{{ $c['icon'] }}"></i></div>
                        <div><div class="fw-bold">{{ $c['title'] }}</div><div class="small text-muted">{{ $c['recipients']->count() }} recipient(s)</div></div>
                    </div>
                    <div class="wg-kv"><b>What</b> {{ $c['what'] }}</div>
                    <div class="wg-kv"><b>Data</b> {{ $c['data'] }}</div>
                    <div class="wg-kv"><b>When</b>
                        @forelse ($c['times'] as $t)<span class="badge bg-light text-dark border wg-time me-1">{{ \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A') }}</span>@empty <span class="text-muted">no recipient</span>@endforelse
                    </div>
                    <div class="wg-kv"><b>To</b>
                        @forelse ($c['recipients']->take(6) as $r)<span class="badge bg-{{ $c['color'] }}-subtle text-body me-1 mb-1" title="{{ $r->email }}">{{ $r->name ?: $r->email }}</span>@empty <span class="text-muted">nobody</span>@endforelse
                        @if ($c['recipients']->count() > 6)<span class="small text-muted">+{{ $c['recipients']->count() - 6 }} more</span>@endif
                    </div>
                </div>
            </div>
        @endforeach
        </div>
        <div class="small text-muted mt-3"><i class="ri-information-line"></i> Each recipient gets the reports only on its own days and times, and only for its own warehouses / region. Exact windows per send are on <b>Upcoming sends</b>.</div>
    </div>

    {{-- Upcoming --}}
    <div class="tab-pane fade" id="wg-upcoming">
        @forelse ($slots as $slot)
            <div class="wg-slot {{ $slot['at']->isToday() ? 'today' : '' }}">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge {{ $slot['at']->isToday() ? 'bg-success' : 'bg-primary' }} fs-6 wg-time">{{ $slot['at']->format('h:i A') }}</span>
                    <span class="fw-semibold">{{ $slot['at']->isToday() ? 'Today' : ($slot['at']->isTomorrow() ? 'Tomorrow' : $slot['at']->format('l')) }}, {{ $slot['at']->format('d M') }}</span>
                    <span class="small text-muted">· in {{ $slot['at']->diffForHumans($now, ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }} · {{ count($slot['items']) }} recipient(s)</span>
                </div>
                @foreach ($slot['items'] as $i)
                    <div class="wg-who">
                        <div><b>{{ $i['r']->name ?: $i['r']->email }}</b>@if ($i['r']->name)<div class="text-muted">{{ $i['r']->email }}</div>@endif</div>
                        <div>@foreach ($i['kinds'] as $k)<span class="wg-pill bg-{{ $kindBadge[$k][0] }}-subtle me-1">{{ $kindBadge[$k][1] }}</span>@endforeach
                            <div class="text-muted small">{{ $scopeText($i['r']) }}</div></div>
                        <div class="wg-win">
                            @if ($i['window'])
                                <i class="ri-time-line"></i> Alerts from <b>{{ $fmt($i['window'][0]) }}</b> to <b>{{ $fmt($i['window'][1]) }}</b>
                                <span class="text-muted">({{ $i['window'][0]->diffForHumans($i['window'][1], ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }})</span>
                            @endif
                            @if (in_array('offline', $i['kinds'], true))<div class="text-muted">Offline devices: status at send time</div>@endif
                            @if (in_array('escalation', $i['kinds'], true))<div class="text-muted">Escalation: alerts open 24+ hours at send time</div>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        @empty
            <div class="text-center text-muted py-5"><i class="ri-calendar-close-line fs-2 d-block mb-2"></i>No scheduled mail in the next 7 days.</div>
        @endforelse
        @if (count($slots) === 30)<div class="small text-muted">Showing the next 30 send times.</div>@endif
    </div>

    {{-- Instant --}}
    <div class="tab-pane fade" id="wg-instant">
        <div class="table-responsive">
            <table class="table table-sm am-table align-middle">
                <thead><tr><th>Mail</th><th>Status</th><th>Goes out</th><th>How fast</th><th>Recipient group</th><th>To</th></tr></thead>
                <tbody>
                @foreach ($instant as $key => $m)
                    <tr class="{{ $m['on'] && $m['scheduled'] ? '' : 'wg-off' }}">
                        <td class="fw-semibold small">{{ $m['label'] }}</td>
                        <td>
                            @if (!$m['scheduled'])
                                <span class="badge bg-danger" title="{{ $m['command'] }} is not in the scheduler (app/Console/Kernel.php)">Not scheduled</span>
                            @elseif ($m['on'])
                                <span class="badge bg-success">ON</span>
                            @else
                                <span class="badge bg-secondary">OFF</span>
                            @endif
                        </td>
                        <td class="small">{{ $m['trigger'] }}</td>
                        <td class="small">{{ $m['timing'] }}</td>
                        <td class="small">{{ $m['group'] }}</td>
                        <td class="small">
                            {{ $m['recipients']->count() }} &middot;
                            <span class="text-muted">{{ $m['recipients']->take(3)->map(fn ($r) => $r->name ?: $r->email)->implode(', ') }}{{ $m['recipients']->count() > 3 ? '…' : '' }}</span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="small text-muted"><i class="ri-information-line"></i> Instant mails go to every recipient with that group switched on, filtered to its warehouses / region, at any time of day. Switch types on/off in <a href="{{ route('alert-mail.index') }}#sender">Sender</a>.</div>
    </div>

    {{-- By recipient --}}
    <div class="tab-pane fade" id="wg-people">
        <input type="text" class="form-control form-control-sm mb-2" id="wgSearch" placeholder="Search name, e-mail, warehouse, region…" style="max-width: 320px">
        <div class="table-responsive">
            <table class="table table-sm am-table align-middle" id="wgPeople">
                <thead><tr><th>Recipient</th><th>Sees</th><th>Days</th><th>Times</th><th>Data period</th><th>Scheduled</th><th>Instant</th><th>Next send</th></tr></thead>
                <tbody>
                @forelse ($recipients as $r)
                    <tr>
                        <td class="small"><b>{{ $r->name ?: $r->email }}</b>@if ($r->name)<div class="text-muted">{{ $r->email }}</div>@endif</td>
                        <td class="small">{{ $scopeText($r) }}</td>
                        <td class="small">{{ $dayText($r) }}</td>
                        <td class="small wg-time">{{ implode(', ', array_map(fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A'), $r->reportTimes())) }}</td>
                        <td class="small">{{ $r->report ? ucfirst($r->periodText()) : '—' }}</td>
                        <td class="small">
                            @foreach ($kindBadge as $k => [$c, $l])
                                @if (($catalog[$k]['has'])($r))<span class="wg-pill bg-{{ $c }}-subtle me-1">{{ $l }}</span>@endif
                            @endforeach
                        </td>
                        <td class="small">
                            @foreach (R::INSTANT_GROUPS as $g)
                                @if ($r->{$g})<span class="wg-pill bg-info-subtle me-1">{{ R::GROUPS[$g] }}</span>@endif
                            @endforeach
                        </td>
                        <td class="small wg-time">{{ isset($nextFor[$r->id]) ? $nextFor[$r->id]->format('d M, h:i A') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No active recipients.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    </div>
    </div></div>
</div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('wgSearch')?.addEventListener('input', function () {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#wgPeople tbody tr').forEach(tr => tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none');
});
</script>
@endpush
