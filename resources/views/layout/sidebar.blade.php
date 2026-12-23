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

    $currentRoute = request()->route()->getName() ?? '';
    $nmsActive    = str_starts_with($currentRoute, 'nms.pages.');

    $roRegionId   = $isRegionOfficer ? (session('ro_region_id') ?? $user->region_id) : null;
    $roRegionName = session('ro_region_name');

    $woWarehouseId = null;
    $woStateId     = null;
    $woLocationId  = null;
    if ($isWarehouseOfficer) {
        // NMS warehouse id from the warehouse.officer middleware (users.warehouse_id is the local table id)
        $woWarehouseId = session('wo_warehouse_id') ?? session('wo_nms_id')
            ?? app(\App\Services\WarehouseResolverService::class)->ensureSession($user);
        $woStateId     = session('wo_state_id');
        $woLocationId  = session('wo_location_id');
    }

    $co2Url = route('gas.alerts.index', array_filter(['deviceTypeId' => 30000, 'state' => $woStateId, 'location' => $woLocationId]));
    $ph3Url = route('gas.alerts.index', array_filter(['deviceTypeId' => 30001, 'state' => $woStateId, 'location' => $woLocationId]));

    // ── CCTV Live Streaming link ──
    // If the warehouse exists in the primary NMS (cwcnms.in:82), open the new CCTV
    // portal; otherwise fall back to the old SSO link. Warehouse = WO's own warehouse,
    // or the warehouse being viewed on the warehouse-detail page.
    $cctvUrl = route('sso.redirect', 'new');
    $cctvWarehouseId = $woWarehouseId;
    if (!$cctvWarehouseId && $currentRoute === 'nms.pages.warehouse.detail') {
        $cctvWarehouseId = collect(request()->route()->parameters())->first();
    }
    if ($cctvWarehouseId && is_scalar($cctvWarehouseId)) {
        $inPrimaryNms = \Illuminate\Support\Facades\Cache::remember(
            'nms_primary_has_wh_' . $cctvWarehouseId, 600,
            function () use ($cctvWarehouseId) {
                try {
                    $base = config('external-apis.nms_primary_base', 'https://cwcnms.in:82/api/nms/v1');
                    $res  = \Illuminate\Support\Facades\Http::timeout(5)->get($base . '/warehouses/' . $cctvWarehouseId);
                    return $res->successful()
                        && $res->json('status') === 'success'
                        && $res->json('data.warehouse_id') !== null;
                } catch (\Throwable $e) {
                    return false;
                }
            }
        );
        if ($inPrimaryNms) {
            // Same signed-token SSO as the old portal → auto login on cwcnewiot.in/newcctv
            $cctvUrl = route('sso.redirect', 'newiot');
        }
    }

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

                <li class="menu-title">IoT</li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
                    <a href="{{ $co2Url }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
                    <a href="{{ $ph3Url }}" class="waves-effect">
                        <i class="ri-flask-line text-purple"></i>
                        <span>Ph3 Sensors</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">Alert Management</li>
                @include('layout.sidebar-alert-management')
                <hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">CCTV</li>
                <li>
                    <a href="{{ $cctvUrl }}" class="waves-effect" target="_blank">
                        <i class="ri-live-line text-danger"></i>
                        <span>CCTV Live Streaming</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                @elseif($isRegionOfficer)
                {{-- ══ RO MENU ══ --}}
                <li class="menu-title">My Region</li>
                <li class="{{ str_starts_with($currentRoute,'nms.pages.region') ? 'mm-active' : '' }}">
                    <a href="{{ route('nms.pages.region.detail', $roRegionName ?? $roRegionId) }}" class="waves-effect">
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

                <li class="menu-title">IoT</li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30000]) }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30001]) }}" class="waves-effect">
                        <i class="ri-flask-line text-purple"></i>
                        <span>Ph3 Sensors</span>
                    </a>
                </li><hr style="width:80%;margin:0 auto;border-color:var(--muted)">

                <li class="menu-title">Alert Management</li>
                @include('layout.sidebar-alert-management')

                <li class="menu-title">CCTV</li>
                <li>
                    <a href="{{ $cctvUrl }}" class="waves-effect" target="_blank">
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

                <li class="menu-title">IoT</li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
                    <a href="{{ route('gas.alerts.index', ['deviceTypeId' => 30000]) }}" class="waves-effect">
                        <i class="ri-cloud-line text-info"></i>
                        <span>CO2 Sensors</span>
                    </a>
                </li>
                <li class="{{ $isActive('gas.alerts.index') ? 'sb-active' : '' }}">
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
                    <a href="{{ $cctvUrl }}" class="waves-effect" target="_blank">
                        <i class="ri-live-line text-danger"></i>
                        <span>CCTV Live Streaming</span>
                    </a>
                </li>

                @if($isSuperAdmin)
                <li class="menu-title">Admin</li>
                <li>
                    <a href="javascript:void(0);" class="has-arrow waves-effect">
                        <i class="ri-user-settings-line text-purple"></i>
                        <span>User Management</span>
                    </a>
                    <ul class="sub-menu">
                        <li><a href="{{ route('users.index') }}">All Users</a></li>
                        <li><a href="{{ route('users.create') }}">Create User</a></li>
                    </ul>
                </li>
                <li class="{{ $currentRoute === 'roles-permissions.index' ? 'sb-active' : '' }}">
                    <a href="{{ route('roles-permissions.index') }}" class="waves-effect">
                        <i class="ri-shield-keyhole-line text-primary"></i>
                        <span>Roles &amp; Permissions</span>
                    </a>
                </li>
                @endif

                @can('view_sms')
                <li class="menu-title">Communication</li>
                <li class="{{ str_starts_with((string) $currentRoute, 'sms.') ? 'sb-active mm-active' : '' }}">
                    <a href="{{ route('sms.index') }}" class="waves-effect {{ str_starts_with((string) $currentRoute, 'sms.') ? 'active' : '' }}">
                        <i class="ri-message-2-line text-info"></i>
                        <span>SMS</span>
                    </a>
                </li>
                @endcan

                @if($user->hasRole('superadmin'))
                <li class="menu-title">System</li>
                <li class="{{ str_starts_with((string) $currentRoute, 'monitor.') ? 'sb-active mm-active' : '' }}">
                    <a href="{{ route('monitor.index') }}" class="waves-effect {{ str_starts_with((string) $currentRoute, 'monitor.') ? 'active' : '' }}">
                        <i class="ri-pulse-line text-success"></i>
                        <span>API Monitor</span>
                    </a>
                </li>
                @endif

                @endif {{-- end role check --}}

            </ul>
        </div>
    </div>
</div>