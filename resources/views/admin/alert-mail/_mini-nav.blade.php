{{-- Alert Mail mini sidebar. On the Alert Mail page the first three are tabs; elsewhere they link back to it. --}}
@php $onIndex = $current === 'index'; @endphp
@once
<style>
    /* Full height and sticky: stays in view while the page scrolls. The theme sets
       .main-content { overflow: hidden }, which stops sticky; clip looks the same but lets it work. */
    .main-content { overflow: clip; }
    .am-side { position: sticky !important; top: 80px; height: calc(100vh - 100px); overflow-y: auto; }
    .am-side .nav-link { width: 100%; background: transparent; }
    .am-side .nav-link.active { background: rgba(var(--bs-primary-rgb), .1); }
    @media (max-width: 991.98px) { .am-side { position: static !important; height: auto; } }
</style>
@endonce
<div class="card am-side mb-0">
    <div class="nav flex-column am-tabs p-2" role="tablist">
        @foreach ([
            'recipients' => ['ri-user-add-line', 'Add Recipient'],
            'sender'     => ['ri-mail-settings-line', 'Sender'],
            'view'       => ['ri-group-line', 'Recipients'],
        ] as $tab => [$icon, $label])
            @if ($onIndex)
                <button class="nav-link {{ $tab === 'recipients' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-{{ $tab }}" type="button" data-tab="{{ $tab }}">
            @else
                <a class="nav-link" href="{{ route('alert-mail.index') }}#{{ $tab }}">
            @endif
                <i class="{{ $icon }}"></i><span>{{ $label }}</span>
                @if ($tab === 'view')
                    <span class="badge bg-primary-subtle text-primary ms-auto">{{ $recipientCount }}</span>
                @elseif ($tab === 'sender')
                    <span class="am-dot ms-auto {{ $isOn ? 'bg-success' : 'bg-secondary' }}" title="{{ $isOn ? 'Sending ON' : 'Sending OFF' }}"></span>
                @endif
            {!! $onIndex ? '</button>' : '</a>' !!}
        @endforeach
        <a class="nav-link {{ $current === 'who' ? 'active' : '' }}" href="{{ route('alert-mail.who') }}">
            <i class="ri-calendar-check-line"></i><span>Who Gets What</span>
        </a>
        <a class="nav-link {{ $current === 'logs' ? 'active' : '' }}" href="{{ route('alert-mail.logs') }}">
            <i class="ri-file-list-3-line"></i><span>Mail Logs</span>
        </a>
    </div>
</div>
