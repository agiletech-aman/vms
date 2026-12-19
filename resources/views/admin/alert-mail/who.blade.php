@extends('layout.master')

@section('title', 'Who Gets What, When')

@section('content')
@include('admin.alert-mail._page-style')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Who Gets What, When</h4>
        <div class="text-muted small">Active recipients by send time (IST). Fire / Smoke / Rodent and Unknown Face mails also go out instantly. Change recipients on the <a href="{{ route('alert-mail.index') }}">Alert Mail</a> page.</div>
    </div>
    <a href="{{ route('alert-mail.logs') }}" class="btn btn-sm btn-outline-secondary"><i class="ri-file-list-3-line"></i> Mail logs</a>
</div>

@include('admin.alert-mail._flash')

<div class="card"><div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h6 class="mb-1">Send now</h6>
                <div class="small text-muted">Sends the report to its recipients right away, outside the schedule.</div>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" form="sendReportNow" class="btn btn-sm btn-outline-success" onclick="return confirm('Send the alert report to all recipients now?')"><i class="ri-send-plane-line"></i> Send report now</button>
                <button type="submit" form="sendOfflineNow" class="btn btn-sm btn-outline-warning" onclick="return confirm('Send the device offline report now?')"><i class="ri-send-plane-line"></i> Send offline now</button>
                <button type="submit" form="sendEscalationNow" class="btn btn-sm btn-outline-danger" onclick="return confirm('Send the escalation report (alerts open 24+ hours) now?')"><i class="ri-send-plane-line"></i> Send escalation now</button>
            </div>
        </div>
        <form id="sendReportNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="report"></form>
        <form id="sendOfflineNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="offline"></form>
        <form id="sendEscalationNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="escalation"></form>

        @forelse ($timeline as $time => $list)
            <div class="am-block mb-3" style="height:auto">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-primary fs-6">{{ \Carbon\Carbon::createFromFormat('H:i', $time)->format('h:i A') }}</span>
                    <span class="small text-muted">{{ count($list) }} recipient(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm am-table align-middle mb-0">
                        <thead><tr><th>Recipient</th><th>Type</th><th>Days</th><th>Data</th><th>Gets</th></tr></thead>
                        <tbody>
                        @foreach ($list as $rcp)
                            @php $d = $rcp->days(); @endphp
                            <tr>
                                <td class="small"><b>{{ $rcp->name ?: $rcp->email }}</b>@if ($rcp->name)<div class="text-muted">{{ $rcp->email }}</div>@endif</td>
                                <td class="small">{{ $rcp->seesAll() ? 'All Data' : ($rcp->scope === 'region' ? 'Regional Manager' : 'Warehouse Manager') }}</td>
                                <td class="small">{{ count($d) === 7 ? 'Every day' : implode(', ', array_map(fn ($n) => \App\Models\AlertMailRecipient::DAYS[$n], $d)) }}</td>
                                <td class="small">{{ ucfirst($rcp->periodText()) }}</td>
                                <td class="small">
                                    @foreach ($rcp->reportSheets() as $sheet)<span class="badge bg-success-subtle text-success me-1">{{ $sheet }}</span>@endforeach
                                    @if ($rcp->offline)<span class="badge bg-warning-subtle text-warning-emphasis">Device Offline</span>@endif
                                    @if ($rcp->escalation)<span class="badge bg-danger-subtle text-danger">Escalation</span>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5"><i class="ri-calendar-close-line fs-2 d-block mb-2"></i>No active recipient gets scheduled mail yet.</div>
        @endforelse
</div></div>
@endsection
