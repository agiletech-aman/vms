{{-- Export (everyone who can view) + read-only marker for RO / corporate office --}}
<div class="am-header-tools">
    @unless($canAct)
        <span class="am-readonly"><i class="ri-eye-line"></i> View only</span>
    @endunless
    <a href="{{ route('alert.management.export', array_filter(['type' => $config['type'], 'level' => $level ?? null])) }}" class="am-btn-export">
        <i class="ri-file-excel-2-line"></i> Export
    </a>
</div>
