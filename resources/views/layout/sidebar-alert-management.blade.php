@php
    $amActive = $currentRoute === 'alert.management';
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
    </ul>
</li>
