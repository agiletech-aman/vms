<header id="page-topbar">
    <div class="navbar-header">
        <div class="d-flex w-100 align-items-center">

            <!-- LEFT: Logo & Menu Toggle -->
            <div class="d-flex align-items-center">
                <div class="navbar-brand-box">
                    <a href="{{ route('dashboard') }}" class="logo logo-dark">
                        <span class="logo-sm">
                            <img src="{{ asset('backends/assets/images/cwc.jpg') }}" alt="logo-sm" height="40">
                        </span>
                        <span class="logo-lg">
                            <img src="{{ asset('backends/assets/images/cwclogo.png') }}" alt="logo-dark">
                        </span>
                    </a>
                    <a href="{{ route('dashboard') }}" class="logo logo-light">
                        <span class="logo-sm">
                            <img src="{{ asset('backends/assets/images/cwc.jpg') }}" alt="logo-sm-light" height="40">
                        </span>
                        <span class="logo-lg">
                            <img src="{{ asset('backends/assets/images/cwclogo.png') }}" alt="logo-light">
                        </span>
                    </a>
                </div>
                <button type="button" class="btn btn-sm px-3 font-size-24 header-item waves-effect" id="vertical-menu-btn">
                    <i class="ri-menu-2-line align-middle"></i>
                </button>
            </div>

            <!-- CENTER: Title & Breadcrumb -->
            <div class="flex-grow-1 text-left px-3">
                <h4 class="mb-0 fw-bold text-white d-flex align-items-center justify-content-center gap-2">
                    <i class="ri-dashboard-3-line"></i>
                    Smart Warehouse - Unified Dashboard
                </h4>
                @php
                    $user = Auth::user();
                    $woWarehouseName = session('wo_warehouse_name');
                    $woRegionName    = session('wo_region_name');
                    $roRegionName    = session('ro_region_name');
                @endphp

            </div>

            <!-- RIGHT: Role Badge + User Profile -->
            <div class="d-flex align-items-center gap-3">
                @php
                    $roleInfo = [
                        'superadmin'        => ['label' => 'Super Admin',       'color' => 'primary', 'icon' => 'ri-shield-star-line'],
                        'admin'             => ['label' => 'Admin',             'color' => 'primary', 'icon' => 'ri-admin-line'],
                        'region_officer'    => ['label' => 'Region Officer',    'color' => 'primary', 'icon' => 'ri-map-pin-user-line'],
                        'warehouse_officer' => ['label' => 'Warehouse Officer', 'color' => 'primary', 'icon' => 'ri-building-4-line'],
                    ];
                    $currentRole = null;
                    foreach ($roleInfo as $role => $info) {
                        if ($user->hasRole($role)) { $currentRole = $info; break; }
                    }
                    if (!$currentRole) {
                        $currentRole = ['label' => 'User', 'color' => 'secondary', 'icon' => 'ri-user-line'];
                    }
                @endphp

                @if($user->hasRole('warehouse_officer'))
                @php
                    $bellAlerts  = \App\Http\Controllers\AlertManagementController::summary();
                    $bellPending = array_sum(array_column($bellAlerts, 'pending'));
                @endphp
                <!-- Alerts Bell -->
                <div class="dropdown d-inline-block bell-dropdown">
                    <button type="button" class="btn header-item waves-effect position-relative"
                            id="page-header-alert-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Alerts">
                        <i class="ri-notification-3-line" style="font-size: 22px;"></i>
                        @if($bellPending)
                            <span class="bell-count">{{ $bellPending }}</span>
                        @endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-0" aria-labelledby="page-header-alert-dropdown" style="min-width: 280px;">
                        <div class="bell-head">
                            <span>Alerts</span>
                            <span class="bell-sub">{{ $bellPending }} pending</span>
                        </div>
                        @foreach($bellAlerts as $type => $a)
                            <a class="dropdown-item bell-item" href="{{ route('alert.management', $type) }}">
                                <span class="bell-icon" style="background: {{ $a['color'] }};"><i class="{{ $a['icon'] }}"></i></span>
                                <span class="flex-grow-1">{{ $a['title'] }}</span>
                                @if($a['pending'])
                                    <span class="badge rounded-pill bg-danger">{{ $a['pending'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="d-none d-lg-block">
                    <span class="badge badge-soft-{{ $currentRole['color'] }} px-3 py-2">
                        <i class="{{ $currentRole['icon'] }} me-1"></i>
                        {{ $currentRole['label'] }}
                    </span>
                </div>

                <!-- User Dropdown -->
                <div class="dropdown d-inline-block user-dropdown">
                    <button type="button" class="btn header-item bg-soft-light waves-effect"
                            id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <img class="rounded-circle header-profile-user"
                             src="{{ asset('backends/assets/images/users/user.png') }}" alt="Avatar">
                        <span class="d-none d-xl-inline-block ms-2 me-1">
                            @if($user->hasRole('warehouse_officer'))
                                WO {{ Str::limit($woWarehouseName ?? 'Unassigned', 20) }}
                            @elseif($user->hasRole('region_officer'))
                                RO {{ Str::limit($roRegionName ?? 'Unassigned', 20) }}
                            @else
                                {{ Str::limit(Auth::user()->name, 20) }}
                            @endif
                        </span>
                        <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end" style="min-width: 280px;">
                        <div class="p-3 bg-soft-{{ $currentRole['color'] }} border-bottom">
                            <div class="d-flex align-items-center">
                                <img class="rounded-circle me-3"
                                     src="{{ asset('backends/assets/images/users/user.png') }}"
                                     alt="Avatar" width="48" height="48">
                                <div class="flex-grow-1">

                                    <p class="text-muted mb-0 small">{{ Auth::user()->email }}</p>
                                </div>
                            </div>
                            <div class="mt-2">
                                <span class="badge bg-{{ $currentRole['color'] }} px-2 py-1">
                                    <i class="{{ $currentRole['icon'] }} me-1"></i>
                                    {{ $currentRole['label'] }}
                                </span>
                            </div>
                            @if($user->hasRole('region_officer') && $roRegionName)
                                <div class="mt-2 pt-2 border-top border-white">
                                    <small class="text-muted d-flex align-items-center">
                                        <i class="ri-map-pin-line me-2"></i>
                                        <strong>Region:</strong>&nbsp;{{ $roRegionName }}
                                    </small>
                                </div>
                            @elseif($user->hasRole('warehouse_officer'))
                                <div class="mt-2 pt-2 border-top border-white">
                                    <small class="text-muted d-flex align-items-center">
                                        <i class="ri-building-line me-2"></i>
                                        <strong>Warehouse:</strong>&nbsp;{{ $woWarehouseName ?? '—' }}
                                    </small>
                                    @if($woRegionName)
                                    <small class="text-muted d-flex align-items-center mt-1">
                                        <i class="ri-map-pin-line me-2"></i>
                                        <strong>Region:</strong>&nbsp;{{ $woRegionName }}
                                    </small>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item text-danger" href="{{ route('admin.logout') }}">
                            <i class="ri-shut-down-line align-middle me-2"></i>
                            <span class="align-middle">Logout</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<style>
#page-topbar {
    background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 50%, #1e3a8a 100%);
    box-shadow: 0 4px 20px rgba(30, 64, 175, 0.3);
    border-bottom: 3px solid rgba(255, 255, 255, 0.3);
}
.navbar-header { padding: 0; }
.navbar-brand-box {
    background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
    width: 250px; height: 70px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; position: relative; padding: 0 16px;
}
.navbar-brand-box::after {
    content: ''; position: absolute; right: 0; top: 10px; bottom: 10px; width: 2px;
    background: linear-gradient(180deg, transparent 0%, rgba(30, 64, 175, 0.2) 50%, transparent 100%);
}
.navbar-brand-box .logo { display: flex; align-items: center; justify-content: center; width: 100%; }
.navbar-brand-box .logo-lg img { max-height: 52px; max-width: 210px; width: auto; height: auto; object-fit: contain; display: block; }
.navbar-brand-box .logo-sm img { max-height: 40px; width: auto; object-fit: contain; }
body.vertical-collpsed .navbar-brand-box, .vertical-collpsed .navbar-brand-box { width: 70px; padding: 0 8px; }
.vertical-collpsed .navbar-brand-box .logo-lg { display: none !important; }
.vertical-collpsed .navbar-brand-box .logo-sm { display: block !important; }
#vertical-menu-btn { margin-left: 0; padding: 1rem 1.5rem; color: white !important; transition: all 0.3s ease; }
#vertical-menu-btn:hover { background: rgba(255,255,255,0.15) !important; }
.header-item { color: white !important; transition: all 0.3s ease; padding: 0.75rem 1rem; }
.header-item:hover { background: rgba(255,255,255,0.15) !important; transform: translateY(-1px); }
.bg-soft-light { background: rgba(255,255,255,0.15) !important; border: 1px solid rgba(255,255,255,0.25); }
.header-profile-user { width: 36px; height: 36px; border: 2px solid rgba(255,255,255,0.7); box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
.user-dropdown .dropdown-menu { margin-top: 0.5rem; border: none; box-shadow: 0 10px 40px rgba(30, 64, 175, 0.2); border-radius: 8px; overflow: hidden; }
.dropdown-item { padding: 0.65rem 1.25rem; transition: all 0.2s ease; }
.dropdown-item:hover { background: #f1f5f9; padding-left: 1.5rem; }
.dropdown-item i { font-size: 16px; }
.bell-dropdown .header-item { color: #e2e8f0; }
.bell-count { position: absolute; top: 14px; right: 6px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #ef4444; color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; }
.bell-dropdown .dropdown-menu { margin-top: 0.5rem; border: none; box-shadow: 0 10px 40px rgba(30, 64, 175, 0.2); border-radius: 8px; overflow: hidden; }
.bell-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 700; color: #0f172a; }
.bell-sub { font-size: 12px; font-weight: 600; color: #64748b; }
.bell-item { display: flex !important; align-items: center; gap: 10px; }
.bell-icon { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; color: #fff; }
.bell-icon i { font-size: 15px; }
.badge-soft-primary { background: rgba(30, 64, 175, 0.25); color: #ffffff; font-weight: 600; border: 1px solid rgba(255,255,255,0.2); }
.badge-soft-secondary { background: rgba(108, 117, 125, 0.25); color: #ffffff; font-weight: 600; border: 1px solid rgba(255,255,255,0.2); }
.bg-soft-primary  { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important; }
.bg-soft-warning  { background: linear-gradient(135deg, #fff8e1 0%, #ffecb3 100%) !important; }
.bg-soft-info     { background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%) !important; }
.bg-soft-secondary{ background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%) !important; }
@media (max-width: 991px) {
    .navbar-brand-box { width: 70px; padding: 0 8px; }
    .navbar-brand-box .logo-lg { display: none !important; }
    .navbar-brand-box .logo-sm { display: block !important; }
}
@media (max-width: 768px) {
    #page-topbar h4 { font-size: 1rem; }
    .navbar-brand-box { width: 70px; height: 60px; }
}
</style>
