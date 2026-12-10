@php
    $withMail = $withMail ?? false; // Alert Mail settings: superadmin only
    $mailActive = $withMail && str_starts_with($currentRoute, 'alert-mail.');
    $amActive = $currentRoute === 'alert.management' || $mailActive;
    $amType   = $amActive ? request()->route('type') : null;
    $amItems  = [
        'fire'   => ['Fire',   'ri-fire-line'],
        'rodent' => ['Rodent', 'ri-bug-line'],
        'smoke'  => ['Smoke',  'ri-mist-fill'],
        'co2'    => ['CO2',    'ri-cloud-line'],
        'ph3'    => ['PH3',    'ri-flask-line'],
    ];
@endphp

<li class="{{ $amActive ? 'mm-active' : '' }}">
    <a href="javascript:void(0);" class="has-arrow waves-effect {{ $amActive ? 'active' : '' }}">
        <i class="ri-alarm-warning-line text-danger"></i>
        <span>Alert Management</span>
    </a>
    <ul class="sub-menu {{ $amActive ? 'mm-show' : '' }}">
        @foreach($amItems as $type => [$label, $icon])
        <li class="{{ $amType === $type ? 'mm-active' : '' }}">
            <a href="{{ route('alert.management', $type) }}"><i class="{{ $icon }}"></i> {{ $label }}</a>
        </li>
        @endforeach
        @if($withMail)
        <li class="{{ $mailActive ? 'mm-active' : '' }}">
            <a href="{{ route('alert-mail.index') }}"><i class="ri-mail-settings-line"></i> Alert Mail</a>
        </li>
        @endif
    </ul>
</li>
