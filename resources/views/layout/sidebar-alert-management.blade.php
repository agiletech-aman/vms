@php
    $amActive = $currentRoute === 'alert.management';
    $amType   = $amActive ? request()->route('type') : null;
    $amItems  = [
        'fire'    => ['Fire Alerts',    'ri-fire-line',   'text-danger'],
        'rodent'  => ['Rodent Alerts',  'ri-bug-line',    'text-warning'],
        'smoke'   => ['Smoke Alerts',   'ri-mist-fill',   'text-secondary'],
        'frs'     => ['FRS Alerts',     'ri-user-unfollow-line', 'text-success'],
        'co2'     => ['CO2 Alerts',     'ri-cloud-line',  'text-info'],
        'ph3'     => ['PH3 Alerts',     'ri-flask-line',  'text-purple'],
        'devices' => ['Device Offline Alerts', 'ri-router-line', 'text-primary'],
    ];
    $amItems = array_filter($amItems, fn ($i, $type) => $type === 'devices'
        ? \App\Http\Controllers\AlertManagementController::allowedDeviceTypes() !== []
        : auth()->user()->can('view_am_' . $type), ARRAY_FILTER_USE_BOTH);
@endphp
@if(auth()->user()->canAny(['view_my_dashboard', 'view_dashboard', 'view_alert_management']))
<li class="{{ $currentRoute === 'my-dashboard' ? 'sb-active mm-active' : '' }}">
    <a href="{{ route('my-dashboard') }}" class="waves-effect {{ $currentRoute === 'my-dashboard' ? 'active' : '' }}">
        <i class="ri-dashboard-line text-primary"></i>
        <span>Alert Dashboard</span>
    </a>
</li>
@endif
@if($amItems && auth()->user()->can('view_alert_management'))
{{-- Alert Management modules listed directly (no dropdown) --}}
@foreach($amItems as $type => [$label, $icon, $color])
<li class="{{ $amType === $type ? 'sb-active mm-active' : '' }}">
    <a href="{{ route('alert.management', $type) }}" class="waves-effect {{ $amType === $type ? 'active' : '' }}">
        <i class="{{ $icon }} {{ $color }}"></i>
        <span>{{ $label }}</span>
    </a>
</li>
@endforeach
@endif
