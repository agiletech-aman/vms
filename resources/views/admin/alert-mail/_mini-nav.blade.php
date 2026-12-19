{{-- Alert Mail mini sidebar. On the Alert Mail page the first three are tabs; elsewhere they link back to it. --}}
@php $onIndex = $current === 'index'; @endphp
<div class="card am-side mb-0">
    <div class="nav flex-column am-tabs p-2" role="tablist">
        @foreach ([
            'recipients' => ['ri-group-line', 'Recipients'],
            'sender'     => ['ri-mail-settings-line', 'Sender'],
            'view'       => ['ri-eye-line', 'View'],
        ] as $tab => [$icon, $label])
            @if ($onIndex)
                <button class="nav-link {{ $tab === 'recipients' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-{{ $tab }}" type="button" data-tab="{{ $tab }}">
            @else
                <a class="nav-link" href="{{ route('alert-mail.index') }}#{{ $tab }}">
            @endif
                <i class="{{ $icon }}"></i><span>{{ $label }}</span>
                @if ($tab === 'recipients')
                    <span class="badge bg-primary-subtle text-primary ms-auto">{{ $recipientCount }}</span>
                @elseif ($tab === 'sender')
                    <span class="am-dot ms-auto {{ $isOn ? 'bg-success' : 'bg-secondary' }}" title="{{ $isOn ? 'Sending ON' : 'Sending OFF' }}"></span>
                @endif
            {!! $onIndex ? '</button>' : '</a>' !!}
        @endforeach
        <a class="nav-link {{ $current === 'who' ? 'active' : '' }}" href="{{ route('alert-mail.who') }}">
            <i class="ri-calendar-schedule-line"></i><span>Who Gets What</span>
        </a>
        <a class="nav-link {{ $current === 'logs' ? 'active' : '' }}" href="{{ route('alert-mail.logs') }}">
            <i class="ri-file-list-3-line"></i><span>Mail Logs</span>
        </a>
    </div>
</div>
