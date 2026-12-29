{{-- What actually goes, read live (ScheduleController::actualRows); same columns as the Schedule page.
     $rows: rows of one channel, $channel: mail | sms --}}
@once
<style>
.wa-table { background: #fff; border: 1px solid #e8edf3; border-radius: 12px; overflow: hidden; }
.wa-table table { margin: 0; font-size: 13px; }
.wa-table th { font-size: 11px; text-transform: uppercase; letter-spacing: .4px; color: #74788d; background: #f8fafc; padding: 11px 14px; white-space: nowrap; }
.wa-table th i { margin-right: 4px; color: #556ee6; }
.wa-table td { padding: 11px 14px; vertical-align: top; border-color: #f1f4f8; }
.wa-who b { display: block; font-size: 14px; color: #0f172a; }
.wa-who small { color: #74788d; display: block; }
.wa-role { display: inline-block; margin-top: 4px; font-size: 11px; font-weight: 700; border-radius: 6px; padding: 1px 7px; background: #eef2ff; color: #4338ca; }
.wa-kind { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 6px; padding: 2px 8px; margin-bottom: 4px; }
.wa-kind.Instant { background: #fff4e5; color: #c2410c; } .wa-kind.Scheduled { background: #e0f2fe; color: #0369a1; }
.wa-data div { padding-left: 14px; position: relative; margin-bottom: 2px; }
.wa-data div:before { content: ''; position: absolute; left: 2px; top: 7px; width: 6px; height: 6px; border-radius: 50%; background: #34c38f; }
.wa-period { font-size: 12px; color: #74788d; margin-top: 4px; padding-left: 0 !important; }
.wa-period:before { display: none; }
</style>
@endonce
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="small text-muted">Live from the current settings: exactly what goes out by {{ $channel === 'sms' ? 'SMS' : 'Mail' }}.</div>
    @can('view_alert_mail_schedule')
        <a href="{{ route('alert-mails.actual') }}" class="btn btn-sm btn-outline-primary"><i class="ri-calendar-schedule-line"></i> Mail + SMS together</a>
    @endcan
</div>
<div class="wa-table table-responsive">
    <table class="table table-hover">
        <thead><tr>
            <th><i class="ri-user-line"></i>Who gets it</th>
            <th><i class="ri-calendar-line"></i>When</th>
            <th><i class="ri-time-line"></i>What time</th>
            <th><i class="ri-file-list-3-line"></i>Which data</th>
        </tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td class="wa-who"><b>{{ $r['who'] }}</b><small>{{ $r['contact'] }}</small>
                    <span class="wa-role">{{ $r['role'] }}</span><small class="mt-1">{{ $r['where'] }}</small></td>
                <td><span class="wa-kind {{ $r['kind'] }}">{{ $r['kind'] }}</span><div>{{ $r['when'] }}</div></td>
                <td class="fw-semibold">{{ $r['time'] }}</td>
                <td class="wa-data">@foreach($r['data'] as $d)<div>{{ $d }}</div>@endforeach<div class="wa-period">Data: {{ $r['period'] }}</div></td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4"><i class="ri-inbox-line fs-3 d-block"></i>Nothing goes out yet: add a recipient first.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
