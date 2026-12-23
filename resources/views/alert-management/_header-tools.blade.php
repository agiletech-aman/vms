{{-- Export (everyone who can view) --}}
<div class="am-header-tools">
    @can('export_alert_management')
    <a href="{{ route('alert.management.export', array_filter(['type' => $config['type'], 'level' => $level ?? null, 'device' => $filters['device'] ?? null])) }}" class="am-btn-export">
        <i class="ri-file-excel-2-line"></i> Export
    </a>
    @endcan
</div>
