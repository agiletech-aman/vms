@extends('layout.master')

@section('title', 'Mail Logs')

@section('content')
@include('admin.alert-mail._page-style')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Mail Logs</h4>
        <div class="text-muted small">Every alert e-mail: which mail, to whom and when (IST). Kept for {{ \App\Models\AlertMailLog::KEEP_DAYS }} days.</div>
    </div>
    <a href="{{ route('alert-mail.who') }}" class="btn btn-sm btn-outline-primary"><i class="ri-calendar-schedule-line"></i> Who gets what, when</a>
</div>

<div class="row g-3 mb-3">
    @foreach ([
        ['ri-mail-check-line', 'success', $stats['today'], 'Mails sent today'],
        ['ri-group-line', 'primary', $stats['people'], 'Recipients reached today'],
        ['ri-mail-close-line', 'danger', $stats['failed'], 'Failed today'],
    ] as [$icon, $color, $val, $label])
        <div class="col-md-4">
            <div class="am-stat d-flex align-items-center gap-3">
                <div class="ic bg-{{ $color }}-subtle text-{{ $color }}"><i class="{{ $icon }}"></i></div>
                <div><div class="val">{{ $val }}</div><div class="lbl">{{ $label }}</div></div>
            </div>
        </div>
    @endforeach
</div>

<div class="card"><div class="card-body p-3 p-md-4">
    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">E-mail</label>
            <input type="search" name="email" value="{{ $filters['email'] ?? '' }}" class="form-control form-control-sm" placeholder="Search recipient">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Mail</label>
            <select name="type" class="form-select form-select-sm">
                <option value="">All mails</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="sent" @selected(($filters['status'] ?? '') === 'sent')>Sent</option>
                <option value="failed" @selected(($filters['status'] ?? '') === 'failed')>Failed</option>
            </select>
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label small fw-semibold mb-1">From</label>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label small fw-semibold mb-1">To</label>
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-sm btn-primary flex-grow-1"><i class="ri-filter-3-line"></i> Filter</button>
            <a href="{{ route('alert-mail.logs') }}" class="btn btn-sm btn-outline-secondary">Clear</a>
        </div>
    </form>

    <div class="table-responsive border rounded">
        <table class="table am-table align-middle mb-0">
            <thead class="table-light">
                <tr><th>Sent At (IST)</th><th>Mail</th><th>Subject</th><th>Sent To</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="small text-nowrap">{{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i:s A') }}</td>
                    <td class="small text-nowrap">{{ $log->typeLabel() }}</td>
                    <td class="small">{{ $log->subject }}</td>
                    <td class="small" style="max-width: 360px">
                        <span class="badge bg-primary-subtle text-primary me-1">{{ $log->recipient_count }}</span>{{ $log->recipients }}
                    </td>
                    <td class="small">
                        @if ($log->status === 'sent')
                            <span class="badge bg-success-subtle text-success">Sent</span>
                        @else
                            <span class="badge bg-danger-subtle text-danger" title="{{ $log->error }}">Failed</span>
                            <div class="text-danger small text-break mt-1">{{ \Illuminate\Support\Str::limit($log->error, 160) }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5"><i class="ri-mail-line fs-2 d-block mb-2"></i>No mail found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3">{{ $logs->links() }}</div>
</div></div>
@endsection
