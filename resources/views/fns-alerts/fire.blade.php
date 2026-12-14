@extends('layout.master')

@section('title', 'Fire Alerts')

@section('content')

@php $isWO = auth()->user()->hasRole('warehouse_officer'); @endphp

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500&display=swap" rel="stylesheet">

<style>
:root {
    --fns-bg: #f8fafc; --fns-card: #ffffff; --fns-text: #0f172a; --fns-muted: #64748b;
    --fns-border: #e2e8f0; --fns-accent: #dc2626; --fns-accent-bg: #fef2f2;
    --fns-accent-light: #fee2e2; --fns-radius: 12px;
    --fns-shadow: 0 1px 3px rgba(0,0,0,.05), 0 1px 2px rgba(0,0,0,.06);
    --fns-shadow-lg: 0 4px 6px rgba(0,0,0,.05), 0 10px 15px rgba(0,0,0,.08);
}
* { font-family: 'DM Sans', -apple-system, sans-serif; }
body { background: var(--fns-bg); }
.fns-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
.fns-back-btn { display: inline-flex; align-items: center; gap: 8px; background: var(--fns-card); color: var(--fns-text); font-size: 14px; font-weight: 600; padding: 10px 18px; border-radius: 10px; border: 1px solid var(--fns-border); text-decoration: none; transition: all 0.2s ease; box-shadow: var(--fns-shadow); }
.fns-back-btn:hover { background: #f8fafc; color: var(--fns-text); text-decoration: none; transform: translateY(-1px); box-shadow: var(--fns-shadow-lg); }
.fns-title { display: flex; align-items: center; gap: 12px; margin: 0; }
.fns-icon { width: 44px; height: 44px; background: linear-gradient(135deg, #dc2626, #ef4444); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff; box-shadow: 0 4px 12px rgba(220,38,38,0.3); }
.fns-title h4 { font-size: 24px; font-weight: 800; color: var(--fns-text); margin: 0; letter-spacing: -0.5px; }
.fns-title .subtitle { font-size: 13px; color: var(--fns-muted); font-weight: 500; margin-top: 2px; }
.fns-filter-card { background: var(--fns-card); border: 1px solid var(--fns-border); border-radius: var(--fns-radius); padding: 24px; margin-bottom: 20px; box-shadow: var(--fns-shadow); }
.fns-filter-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--fns-muted); margin-bottom: 8px; display: block; }
.fns-filter-card .form-select, .fns-filter-card .form-control { height: 48px; border: 1.5px solid var(--fns-border); border-radius: 10px; font-size: 14px; font-weight: 500; color: var(--fns-text); background: #f8fafc; transition: all 0.2s ease; }
.fns-filter-card .form-select:focus, .fns-filter-card .form-control:focus { border-color: var(--fns-accent); background: #fff; box-shadow: 0 0 0 3px rgba(220,38,38,0.08); outline: none; }
.fns-filter-actions { display: flex; gap: 10px; }
.fns-btn-filter { height: 48px; background: linear-gradient(135deg, #dc2626, #b91c1c); color: #fff; border: none; border-radius: 10px; font-size: 14px; font-weight: 700; padding: 0 24px; transition: all 0.2s ease; box-shadow: 0 4px 12px rgba(220,38,38,0.25); cursor: pointer; }
.fns-btn-filter:hover { background: linear-gradient(135deg, #b91c1c, #991b1b); transform: translateY(-2px); box-shadow: 0 6px 16px rgba(220,38,38,0.35); }
.fns-btn-reset { height: 48px; background: var(--fns-card); color: var(--fns-muted); border: 1.5px solid var(--fns-border); border-radius: 10px; font-size: 14px; font-weight: 600; padding: 0 24px; transition: all 0.2s ease; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.fns-btn-reset:hover { background: #f8fafc; border-color: #cbd5e1; color: var(--fns-text); }
.fns-info-banner { background: var(--fns-accent-bg); border: 1px solid var(--fns-accent-light); border-left: 4px solid var(--fns-accent); border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; font-size: 13px; color: #7f1d1d; font-weight: 600; }
.fns-table-card { background: var(--fns-card); border: 1px solid var(--fns-border); border-radius: var(--fns-radius); overflow: hidden; box-shadow: var(--fns-shadow-lg); margin-bottom: 16px; }
.fns-table-card-header { padding: 18px 24px; border-bottom: 1px solid var(--fns-border); background: #f9fafb; display: flex; align-items: center; justify-content: space-between; }
.fns-table-card-title { font-size: 16px; font-weight: 700; color: var(--fns-text); margin: 0; display: flex; align-items: center; gap: 8px; }
.fns-table-card-title i { color: var(--fns-accent); }
#fnsFireTable { width: 100%; margin: 0; border-collapse: collapse; }
#fnsFireTable thead th { background: #f9fafb; color: var(--fns-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; padding: 16px 20px; border-bottom: 1px solid var(--fns-border); white-space: nowrap; text-align: left; cursor: pointer; user-select: none; }
#fnsFireTable thead th:after { content: ' ⇅'; font-size: 10px; opacity: 0.4; }
#fnsFireTable thead th.sort-asc:after  { content: ' ↑'; opacity: 1; }
#fnsFireTable thead th.sort-desc:after { content: ' ↓'; opacity: 1; }
#fnsFireTable thead th.no-sort:after   { content: ''; }
#fnsFireTable tbody td { padding: 16px 20px; color: var(--fns-text); font-size: 14px; font-weight: 500; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
#fnsFireTable tbody tr:hover { background: #f9fafb; }
#fnsFireTable tbody tr:last-child td { border-bottom: none; }
.fns-empty-state { text-align: center; padding: 60px 20px; color: var(--fns-muted); }
.fns-empty-state i { font-size: 40px; display: block; margin-bottom: 12px; opacity: 0.4; }
.fns-datetime-cell { font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: var(--fns-muted); font-weight: 600; }
.fns-camera-name { font-weight: 600; color: var(--fns-text); }
.fns-ip-cell { font-family: 'IBM Plex Mono', monospace; font-size: 12px; color: var(--fns-muted); }
.fns-location-cell { color: var(--fns-muted); font-size: 13px; }
.fns-confidence-badge { display: inline-flex; align-items: center; padding: 4px 10px; background: #f1f5f9; color: var(--fns-text); border-radius: 6px; font-size: 12px; font-weight: 700; font-family: 'IBM Plex Mono', monospace; }
.fns-alert-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; background: var(--fns-accent-bg); color: var(--fns-accent); border: 1px solid var(--fns-accent-light); border-radius: 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
.fns-preview-img { width: 70px; height: 70px; object-fit: cover; border-radius: 10px; cursor: pointer; transition: all 0.2s ease; border: 2px solid var(--fns-border); }
.fns-preview-img:hover { transform: scale(1.05); box-shadow: 0 4px 12px rgba(0,0,0,0.15); border-color: var(--fns-accent); }
.fns-pagination-wrapper { background: var(--fns-card); border: 1px solid var(--fns-border); border-radius: var(--fns-radius); padding: 16px 24px; margin-top: 16px; box-shadow: var(--fns-shadow); }
.fns-pagination-wrapper .pagination { margin: 0; gap: 6px; display: flex; justify-content: center; align-items: center; }
.fns-pagination-wrapper .page-item { list-style: none; }
.fns-pagination-wrapper .page-link { border: 1.5px solid var(--fns-border); border-radius: 8px; color: var(--fns-text); font-weight: 600; font-size: 14px; padding: 10px 16px; transition: all 0.2s ease; text-decoration: none; background: var(--fns-card); }
.fns-pagination-wrapper .page-link:hover { background: var(--fns-accent); color: #fff; border-color: var(--fns-accent); }
.fns-pagination-wrapper .page-item.active .page-link { background: var(--fns-accent); border-color: var(--fns-accent); color: #fff; }
.fns-pagination-wrapper .page-item.disabled .page-link { opacity: 0.5; cursor: not-allowed; pointer-events: none; }
.modal-content { border-radius: var(--fns-radius); border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
#fnsPreviewImage { border-radius: var(--fns-radius); max-width: 100%; height: auto; }
@media (max-width: 768px) { .fns-header { flex-direction: column; align-items: flex-start; } .fns-filter-actions { width: 100%; } }
</style>

<div style="padding: 0;">

    {{-- Header --}}
    <div class="fns-header">
        <div class="fns-title">
            <div class="fns-icon"><i class="ri-fire-fill"></i></div>
            <div>
                <h4>Fire Detection Alerts</h4>
                <div class="subtitle">
                    @if($isWO)
                        Showing alerts for {{ session('wo_warehouse_name', 'your warehouse') }}
                    @else
                        AI Camera Detections &middot; 
                    @endif
                </div>
            </div>
        </div>
        <a href="{{ route('dashboard') }}" class="fns-back-btn">
            <i class="ri-arrow-left-line"></i> Back to Dashboard
        </a>
    </div>

    {{-- Filter Card --}}
    <div class="fns-filter-card">
        <form method="GET" id="fnsFilterForm" class="row g-3">
            @if($isWO)
                <div class="col-md-5">
                    <label class="fns-filter-label">From Date</label>
                    <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                </div>
                <div class="col-md-5">
                    <label class="fns-filter-label">To Date</label>
                    <input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-2">
                    <label class="fns-filter-label" style="opacity:0;">Actions</label>
                    <div class="fns-filter-actions">
                        <button type="submit" class="fns-btn-filter flex-fill"><i class="ri-search-line"></i></button>
                        <a href="{{ route('fns.alerts.fire') }}" class="fns-btn-reset"><i class="ri-refresh-line"></i></a>
                    </div>
                </div>
            @else
                <div class="col-md-4">
                    <label class="fns-filter-label">Warehouse</label>
                    <select name="warehouse" class="form-select">
                        <option value="">All Warehouses</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh }}" {{ request('warehouse') == $wh ? 'selected' : '' }}>{{ $wh }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="fns-filter-label">From Date</label>
                    <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                </div>
                <div class="col-md-3">
                    <label class="fns-filter-label">To Date</label>
                    <input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-2">
                    <label class="fns-filter-label" style="opacity:0;">Actions</label>
                    <div class="fns-filter-actions">
                        <button type="submit" class="fns-btn-filter flex-fill"><i class="ri-search-line"></i></button>
                        <a href="{{ route('fns.alerts.fire') }}" class="fns-btn-reset"><i class="ri-refresh-line"></i></a>
                    </div>
                </div>
            @endif
        </form>
    </div>

    @if(request('from_date') && request('to_date'))
    <div class="fns-info-banner">
        <i class="ri-calendar-line"></i>
        <div>Showing records from <strong>{{ \Carbon\Carbon::parse(request('from_date'))->format('d M Y') }}</strong> to <strong>{{ \Carbon\Carbon::parse(request('to_date'))->format('d M Y') }}</strong></div>
    </div>
    @endif

    {{-- Table Card --}}
    <div class="fns-table-card">
        <div class="fns-table-card-header">
            <h5 class="fns-table-card-title"><i class="ri-fire-line"></i> Fire Alert Logs</h5>
            <div style="display:flex;align-items:center;gap:10px;">
                @if($total > 0)
                <span style="font-size:13px;color:var(--fns-muted);font-weight:600;">{{ number_format($total) }} total records</span>
                @endif
                @if($alerts->count() > 0)
                <a href="{{ route('fns.alerts.fire.export') }}?{{ http_build_query(request()->query()) }}"
                   style="display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg,#dc2626,#b91c1c);color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;height:34px;padding:0 14px;cursor:pointer;box-shadow:0 4px 10px rgba(220,38,38,.25);text-decoration:none;">
                    <i class="ri-file-excel-line"></i> Export All
                </a>
                @endif
            </div>
        </div>

        @if($alerts->count() > 0)
        <div class="table-responsive">
            <table id="fnsFireTable" class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th data-col="0">Date &amp; Time</th>
                        <th data-col="1">Camera Name</th>
                        <th data-col="2">Camera IP</th>
                        <th data-col="3">Warehouse</th>
                        <th data-col="4">Location</th>
                        <th data-col="5">Confidence</th>
                        <th data-col="6">Alert Type</th>
                        <th class="no-sort" style="cursor:default;">Image</th>
                    </tr>
                </thead>
                <tbody id="fnsFireTableBody">
                    @foreach($alerts as $row)
                        <tr>
                            <td class="fns-datetime-cell">{{ \Carbon\Carbon::parse($row['detected_at'])->format('d-m-Y H:i:s') }}</td>
                            <td class="fns-camera-name">{{ $row['name'] ?? '-' }}</td>
                            <td class="fns-ip-cell">{{ $row['camera_ip'] ?? '-' }}</td>
                            <td>{{ $row['warehouse_name'] ?? '-' }}</td>
                            <td class="fns-location-cell">{{ $row['location'] ?? '-' }}</td>
                            <td><span class="fns-confidence-badge">{{ is_numeric($row['confidence'] ?? null) ? number_format((float) $row['confidence'], 1) . '%' : '-' }}</span></td>
                            <td><span class="fns-alert-badge"><i class="ri-fire-fill"></i> Fire</span></td>
                        
<td class="text-center">
    @php
        $imageUrl = null;

        // 1. Check Base64 snapshot first
        $snapshot = trim($row['snapshot_base64'] ?? '');

        if ($snapshot !== '') {
            $mimeType = $row['snapshot_mime_type'] ?? 'image/jpeg';

            // Handle Base64 containing a data URI prefix
            if (preg_match(
                '/\Adata:(image\/(?:jpeg|png|gif|webp));base64,(.*)\z/is',
                $snapshot,
                $matches
            )) {
                $mimeType = $matches[1];
                $snapshot = $matches[2];
            }

            $snapshot = preg_replace('/\s+/', '', $snapshot);

            if (
                in_array(strtolower($mimeType), [
                    'image/jpeg',
                    'image/png',
                    'image/gif',
                    'image/webp'
                ], true)
                && base64_decode($snapshot, true) !== false
            ) {
                $imageUrl = 'data:' . $mimeType . ';base64,' . $snapshot;
            }
        }

        // 2. If Base64 is unavailable, use snapshot URL
        if (!$imageUrl && !empty($row['snapshot_url'])) {
            $snapshotUrl = trim($row['snapshot_url']);

            if (preg_match('/^https?:\/\//i', $snapshotUrl)) {
                $imageUrl = $snapshotUrl;
            } else {
                $baseUrl = rtrim(
                    config('external-apis.fns.base_url'),
                    '/'
                );

                $imageUrl = $baseUrl . '/' . ltrim($snapshotUrl, '/');
            }
        }
    @endphp

    @if($imageUrl)
        <img
            src="{{ $imageUrl }}"
            class="fns-preview-img"
            loading="lazy"
            alt="Fire Alert"
            onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';"
        >
        <span
            style="display:none;color:var(--fns-muted);font-size:12px;"
        >Image unavailable</span>
    @else
        <span style="color:var(--fns-muted);font-size:12px;">
            No Image
        </span>
    @endif
</td>

                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="fns-empty-state">
            <i class="ri-fire-line"></i>
            <p>No fire alerts found.</p>
        </div>
        @endif
    </div>

    @if($alerts->hasPages())
    <div class="fns-pagination-wrapper mb-4">
        {{ $alerts->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
    @endif

</div>

{{-- Image Preview Modal --}}
<div class="modal fade" id="fnsImagePreviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center">
                <img id="fnsPreviewImage" class="img-fluid rounded" alt="Alert Preview">
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('fnsFireTable');
    let sortCol = 0, sortDir = -1;
    if (table) {
        const headers = table.querySelectorAll('thead th[data-col]');
        const tbody   = table.querySelector('tbody');
        function sortTable(colIndex, dir) {
            const rows = Array.from(tbody.querySelectorAll('tr'));
            rows.sort((a, b) => (a.cells[colIndex]?.innerText || '').trim().localeCompare((b.cells[colIndex]?.innerText || '').trim(), undefined, { numeric: true }) * dir);
            rows.forEach(r => tbody.appendChild(r));
            headers.forEach(h => { h.classList.remove('sort-asc','sort-desc'); if (parseInt(h.dataset.col) === colIndex) h.classList.add(dir === 1 ? 'sort-asc' : 'sort-desc'); });
        }
        sortTable(0, -1);
        headers.forEach(th => th.addEventListener('click', function () { const col = parseInt(this.dataset.col); if (col === sortCol) sortDir *= -1; else { sortCol = col; sortDir = 1; } sortTable(sortCol, sortDir); }));
    }

    document.addEventListener('click', function (e) {
        if (e.target.classList.contains('fns-preview-img')) {
            document.getElementById('fnsPreviewImage').src = e.target.currentSrc || e.target.src;
            new bootstrap.Modal(document.getElementById('fnsImagePreviewModal')).show();
        }
    });
});
</script>
@endpush