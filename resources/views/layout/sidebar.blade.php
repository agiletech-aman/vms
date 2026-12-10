@php
    $user = auth()->user();

    $canViewDashboard     = $user->can('view_dashboard');
    $canViewRegions       = $user->can('view_regions');
    $canManageRegions     = $user->can('manage_regions');
    $canViewWarehouses    = $user->can('view_warehouses');
    $canManageWarehouses  = $user->can('manage_warehouses');
    $canViewReports       = $user->can('view_reports');
    $isSuperAdmin         = $user->hasRole('superadmin');
    $isWarehouseOfficer   = $user->hasRole('warehouse_officer');
    $isRegionOfficer      = $user->hasRole('region_officer');

    $currentRoute = optional(request()->route())->getName() ?? '';
    $nmsActive    = str_starts_with($currentRoute, 'nms.pages.');
    $usersActive  = str_starts_with($currentRoute, 'users.');

    // CO2 and Ph3 share one route; tell them apart by the device type in the URL
    $gasType   = (string) request()->query('deviceTypeId', '');
    $co2Active = $currentRoute === 'gas.alerts.index' && $gasType === '30000';
    $ph3Active = $currentRoute === 'gas.alerts.index' && $gasType === '30001';

    // Filled in by the warehouse.officer middleware (NMS ids, not local table ids)
    $roRegionId   = $isRegionOfficer ? session('ro_region_id') : null;
    $roRegionName = session('ro_region_name');

    $woWarehouseId = null;
    $woStateId     = null;
    $woLocationId  = null;
    if ($isWarehouseOfficer) {
        $woWarehouseId = session('wo_warehouse_id') ?? session('wo_nms_id');
        $woStateId     = session('wo_state_id');
        $woLocationId  = session('wo_location_id');
    }

    $co2Url = route('gas.alerts.index', array_filter(['deviceTypeId' => 30000, 'state' => $woStateId, 'location' => $woLocationId]));
    $ph3Url = route('gas.alerts.index', array_filter(['deviceTypeId' => 30001, 'state' => $woStateId, 'location' => $woLocationId]));

    // Active route helpers
    $isActive = fn($route) => $currentRoute === $route;
    $isActivePrefix = fn($prefix) => str_starts_with($currentRoute, $prefix);
@endphp

<style>
/* ── Sidebar active item highlight ── */
#sidebar-menu ul li.mm-active > a,
#sidebar-menu ul li.sb-active > a {
    background: linear-gradient(90deg, rgba(85,110,230,.13), rgba(85,110,230,.04)) !important;
    border-left: 3px solid #556ee6 !important;
    color: #556ee6 !important;
    font-weight: 700 !important;
    border-radius: 0 6px 6px 0;
    padding-left: 17px !important;
}
#sidebar-menu ul li.mm-active > a i,
#sidebar-menu ul li.sb-active > a i {
    color: #556ee6 !important;
}
#sidebar-menu ul li > a {
    border-left: 3px solid transparent;
    transition: all .15s;
}
#sidebar-menu ul li > a:hover {
    background: rgba(85,110,230,.06) !important;
    border-left-color: rgba(85,110,230,.3) !important;
    color: #556ee6 !important;
}
</style>

<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu">
            <ul class="metismenu list-unstyled" id="side-menu">

                @if($isWarehouseOfficer)
                {{-- ══ WO MENU ══ --}}
                <li class="menu-title">My Warehouse</li>
                <li class="{{ $currentRoute === 'nms.pages.warehouse.detail' ? 'mm-active' : '' }}">
                    <a href="{{ $woWarehouseId ? route('nms.pages.warehouse.detail', $woWarehouseId) : 'javascript:void(0);' }}" class="waves-effect">
                        <i class="ri-building-2-line text-primary"></i>
                        <span>Dashboard</span>
                    </a>
                </li><hr>


                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'gateIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-building-line text-primary"></i>
                        <span>Gate</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'weighbridgeIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-scales-line text-warning"></i>
                        <span>Weighbridge</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.smartlock', []) }}" class="waves-effect" target="_blank">
                        <i class="ri-lock-line text-primary"></i>
                        <span>Smart Lock</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                @if($canViewReports)
                <li class="menu-title">AI Enabled</li>
                <li class="{{ $isActive('frs.logs') ? 'sb-active' : '' }}">
                    <a href="{{ route('frs.logs') }}" class="waves-effect">
                        <i class="ri-user-search-line text-info"></i>
                        <span>Facial Recognition</span>
                    </a>
                </li>
                <li class="{{ $isActive('sack.count') ? 'sb-active' : '' }}">
                    <a href="{{ route('sack.count') }}" class="waves-effect">
                        <i class="ri-archive-line text-success"></i>
                        <span>Bag Counting</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.fire') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.fire') }}" class="waves-effect">
                        <i class="ri-fire-line text-danger"></i>
                        <span>Fire Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.smoke') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.smoke') }}" class="waves-effect">
                        <i class="ri-mist-fill text-danger"></i>
                        <span>Smoke Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.rodent') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.rodent') }}" class="waves-effect">
                        <i class="ri-bug-line text-warning"></i>
                        <span>Rodent Detection</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">
                @endif

                <li class="menu-title">IoT Reports</li>
                <li class="{{ $co2Active ? 'sb-active' : '' }}">
                    <a href="{{ $co2Url }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $ph3Active ? 'sb-active' : '' }}">
                    <a href="{{ $ph3Url }}" class="waves-effect">
                        <i class="ri-flask-line text-purple"></i>
                        <span>Ph3 Sensors</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">Alert Management</li>
                @include('layout.sidebar-alert-management')

                <li class="menu-title">CCTV</li>
                <li>
                    <a href="{{ route('sso.redirect', 'new') }}" class="waves-effect" target="_blank">
                        <i class="ri-live-line text-danger"></i>
                        <span>CCTV Live Streaming</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                @elseif($isRegionOfficer)
                {{-- ══ RO MENU ══ --}}
                <li class="menu-title">My Region</li>
                <li class="{{ str_starts_with($currentRoute,'nms.pages.region') ? 'mm-active' : '' }}">
                    <a href="{{ ($roRegionName ?? $roRegionId) ? route('nms.pages.region.detail', $roRegionName ?? $roRegionId) : 'javascript:void(0);' }}" class="waves-effect">
                        <i class="ri-map-pin-2-line text-primary"></i>
                        <span>{{ $roRegionName ?? 'My Region' }}</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">Smart Operations</li>
                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'gateIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-building-line text-primary"></i>
                        <span>Gate</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'weighbridgeIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-scales-line text-warning"></i>
                        <span>Weighbridge</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.smartlock', []) }}" class="waves-effect" target="_blank">
                        <i class="ri-lock-line text-primary"></i>
                        <span>Smart Lock</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">AI Enabled</li>
                <li class="{{ $isActive('frs.logs') ? 'sb-active' : '' }}">
                    <a href="{{ route('frs.logs') }}" class="waves-effect">
                        <i class="ri-user-search-line text-info"></i>
                        <span>Facial Recognition</span>
                    </a>
                </li>
                <li class="{{ $isActive('sack.count') ? 'sb-active' : '' }}">
                    <a href="{{ route('sack.count') }}" class="waves-effect">
                        <i class="ri-archive-line text-success"></i>
                        <span>Bag Counting</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.fire') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.fire') }}" class="waves-effect">
                        <i class="ri-fire-line text-danger"></i>
                        <span>Fire Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.smoke') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.smoke') }}" class="waves-effect">
                        <i class="ri-mist-fill text-danger"></i>
                        <span>Smoke Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.rodent') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.rodent') }}" class="waves-effect">
                        <i class="ri-bug-line text-warning"></i>
                        <span>Rodent Detection</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">IoT Reports</li>
                <li class="{{ $co2Active ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30000]) }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $ph3Active ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30001]) }}" class="waves-effect">
                        <i class="ri-flask-line text-purple"></i>
                        <span>Ph3 Sensors</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">Alert Management</li>
                @include('layout.sidebar-alert-management')

                <li class="menu-title">CCTV</li>
                <li>
                    <a href="{{ route('sso.redirect', 'new') }}" class="waves-effect" target="_blank">
                        <i class="ri-live-line text-danger"></i>
                        <span>CCTV Live Streaming</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                @else
                {{-- ══ ADMIN MENU ══ --}}
                @if($canViewDashboard)
                <li class="{{ $isActive('dashboard') ? 'sb-active' : '' }}">
                    <a href="{{ route('dashboard') }}" class="waves-effect">
                        <i class="ri-dashboard-line text-primary"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                @endif

                <li class="{{ $nmsActive ? 'mm-active' : '' }}">
                    <a href="javascript:void(0);" class="has-arrow waves-effect {{ $nmsActive ? 'active' : '' }}">
                        <i class="ri-router-line text-danger"></i>
                        <span>NMS</span>
                    </a>
                    <ul class="sub-menu {{ $nmsActive ? 'mm-show' : '' }}">
                        <li class="{{ $currentRoute === 'nms.pages.dashboard' ? 'mm-active' : '' }}">
                            <a href="{{ route('nms.pages.dashboard') }}"><i class="ri-dashboard-3-line"></i> Dashboard</a>
                        </li>
                        <li class="{{ str_starts_with($currentRoute, 'nms.pages.warehouse') || str_starts_with($currentRoute, 'nms.pages.region') ? 'mm-active' : '' }}">
                            <a href="{{ route('nms.pages.warehouses') }}"><i class="ri-building-2-line"></i> Warehouses</a>
                        </li>
                        <li class="{{ $currentRoute === 'nms.pages.map' ? 'mm-active' : '' }}">
                            <a href="{{ route('nms.pages.map') }}"><i class="ri-map-pin-2-line"></i> Live Map</a>
                        </li>
                        <li class="{{ $currentRoute === 'nms.pages.poll-history' ? 'mm-active' : '' }}">
                            <a href="{{ route('nms.pages.poll-history') }}"><i class="ri-history-line"></i> Poll History</a>
                        </li>
                    </ul>
                </li>

                <li class="menu-title">Smart Operations</li>
                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'gateIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-building-line text-primary"></i>
                        <span>Gate</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.gate', ['checkpointType' => 'weighbridgeIn']) }}" class="waves-effect" target="_blank">
                        <i class="ri-scales-line text-warning"></i>
                        <span>Weighbridge</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('lynkit.smartlock', []) }}" class="waves-effect" target="_blank">
                        <i class="ri-lock-line text-primary"></i>
                        <span>Smart Lock</span>
                    </a>
                </li>

                @if($canViewReports)
                <li class="menu-title">AI Enabled</li>
                <li class="{{ $isActive('frs.logs') ? 'sb-active' : '' }}">
                    <a href="{{ route('frs.logs') }}" class="waves-effect">
                        <i class="ri-user-search-line text-info"></i>
                        <span>Facial Recognition</span>
                    </a>
                </li>
                <li class="{{ $isActive('sack.count') ? 'sb-active' : '' }}">
                    <a href="{{ route('sack.count') }}" class="waves-effect">
                        <i class="ri-archive-line text-success"></i>
                        <span>Bag Counting</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.fire') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.fire') }}" class="waves-effect">
                        <i class="ri-fire-line text-danger"></i>
                        <span>Fire Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.smoke') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.smoke') }}" class="waves-effect">
                        <i class="ri-mist-fill text-danger"></i>
                        <span>Smoke Detection</span>
                    </a>
                </li>
                <li class="{{ $isActive('fns.alerts.rodent') ? 'sb-active' : '' }}">
                    <a href="{{ route('fns.alerts.rodent') }}" class="waves-effect">
                        <i class="ri-bug-line text-warning"></i>
                        <span>Rodent Detection</span>
                    </a>
                </li>
                @endif

                <li class="menu-title">IoT Reports</li>
                <li class="{{ $co2Active ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30000]) }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $ph3Active ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30001]) }}" class="waves-effect">
                        <i class="ri-flask-line text-purple"></i>
                        <span>Ph3 Sensors</span>
                    </a>
                </li>

                @if($isSuperAdmin || $user->hasRole('admin'))
                <li class="menu-title">Alert Management</li>
                @include('layout.sidebar-alert-management')
                @if($isSuperAdmin)
                <li class="{{ str_starts_with($currentRoute, 'alert-mail.') ? 'sb-active' : '' }}">
                    <a href="{{ route('alert-mail.index') }}" class="waves-effect">
                        <i class="ri-mail-settings-line text-info"></i>
                        <span>Alert Mail</span>
                    </a>
                </li>
                @endif
                <li class="{{ $isActive('alert-mails.info') ? 'sb-active' : '' }}">
                    <a href="{{ route('alert-mails.info') }}" class="waves-effect">
                        <i class="ri-mail-send-line text-warning"></i>
                        <span>Alert Mail Schedule</span>
                    </a>
                </li>
                @endif

                <li class="menu-title">CCTV</li>
                <li>
                    <a href="{{ route('sso.redirect', 'new') }}" class="waves-effect" target="_blank">
                        <i class="ri-live-line text-danger"></i>
                        <span>CCTV Live Streaming</span>
                    </a>
                </li>

                @if($isSuperAdmin)
                <li class="menu-title">Admin</li>
                <li class="{{ $usersActive ? 'mm-active' : '' }}">
                    <a href="javascript:void(0);" class="has-arrow waves-effect {{ $usersActive ? 'active' : '' }}">
                        <i class="ri-user-settings-line text-purple"></i>
                        <span>User Management</span>
                    </a>
                    <ul class="sub-menu {{ $usersActive ? 'mm-show' : '' }}">
                        <li class="{{ in_array($currentRoute, ['users.index', 'users.edit']) ? 'mm-active' : '' }}">
                            <a href="{{ route('users.index') }}"><i class="ri-team-line"></i> All Users</a>
                        </li>
                        <li class="{{ $currentRoute === 'users.create' ? 'mm-active' : '' }}">
                            <a href="{{ route('users.create') }}"><i class="ri-user-add-line"></i> Create User</a>
                        </li>
                    </ul>
                </li>
                @endif

                @endif {{-- end role check --}}

            </ul>
        </div>
    </div>
</div>