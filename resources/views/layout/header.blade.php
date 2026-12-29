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
                        'region_officer'    => ['label' => 'Regional Manager',  'color' => 'primary', 'icon' => 'ri-map-pin-user-line'],
                        'warehouse_officer' => ['label' => 'Warehouse Manager', 'color' => 'primary', 'icon' => 'ri-building-4-line'],
                    ];
                    $currentRole = null;
                    foreach ($roleInfo as $role => $info) {
                        if ($user->hasRole($role)) { $currentRole = $info; break; }
                    }
                    if (!$currentRole) {
                        // Any other role (RO Technical, RO Business, ...): its own name from Roles & Permissions.
                        $rn = $user->getRoleNames()->first();
                        $currentRole = ['label' => $rn ? (\App\Http\Controllers\ScheduleController::ROLE_NAMES[$rn] ?? ucwords(str_replace('_', ' ', $rn))) : 'User', 'color' => 'primary', 'icon' => 'ri-user-star-line'];
                    }
                @endphp

                {{-- Alert bell: pending (new) alerts the user can see, refreshed every 60s --}}
                @if($user->can('view_alert_bell'))
                @php
                    try { $bellSummary = \App\Http\Controllers\AlertManagementController::summary(); }
                    catch (\Throwable $e) { $bellSummary = []; }
                    $bellTotal = array_sum(array_column($bellSummary, 'pending'));
                @endphp
                <div class="dropdown d-inline-block">
                    <button type="button" class="btn header-item noti-icon position-relative" id="amBellBtn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="New alerts">
                        <i class="ri-notification-3-line {{ $bellTotal ? 'am-bell-ring' : '' }}" id="amBellIcon"></i>
                        <span class="am-bell-count {{ $bellTotal ? '' : 'd-none' }}" id="amBellCount">{{ $bellTotal > 99 ? '99+' : $bellTotal }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-0 am-bell-menu">
                        <div class="px-3 py-2 border-bottom fw-semibold">New Alerts</div>
                        <div id="amBellList">
                            @foreach($bellSummary as $type => $c)
                                <a href="{{ route('alert.management', $type) }}" class="dropdown-item d-flex align-items-center justify-content-between">
                                    <span><i class="{{ $c['icon'] }} me-2" style="color: {{ $c['color'] }}"></i>{{ $c['title'] }}</span>
                                    <span class="badge {{ $c['pending'] ? 'bg-danger' : 'bg-light text-muted' }}">{{ $c['pending'] }}</span>
                                </a>
                            @endforeach
                        </div>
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
                                WM {{ Str::limit($woWarehouseName ?? 'Unassigned', 20) }}
                            @elseif($user->hasRole('region_officer'))
                                RM {{ Str::limit($roRegionName ?? 'Unassigned', 20) }}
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
.noti-icon i { font-size: 22px; }
.am-bell-count { position: absolute; top: 8px; right: 4px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px;
    background: #ef4444; color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; border: 2px solid #1e3a8a; }
.am-bell-menu { min-width: 260px; border: none; border-radius: 8px; box-shadow: 0 10px 40px rgba(30,64,175,.2); overflow: hidden; }
.am-bell-ring { display: inline-block; animation: amBellRing 2s ease-in-out infinite; transform-origin: top center; }
@keyframes amBellRing { 0%,60%,100% { transform: rotate(0) } 10%,30% { transform: rotate(14deg) } 20%,40% { transform: rotate(-14deg) } }
</style>
<script>
(function () {
    const countEl = document.getElementById('amBellCount');
    if (!countEl) return;
    const icon = document.getElementById('amBellIcon'), list = document.getElementById('amBellList');
    const url = @json(route('alert.management.bell'));

    async function poll() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const d = await res.json();
            countEl.textContent = d.total > 99 ? '99+' : d.total;
            countEl.classList.toggle('d-none', !d.total);
            icon.classList.toggle('am-bell-ring', d.total > 0);
            list.replaceChildren(...d.types.map(t => {
                const a = Object.assign(document.createElement('a'), { href: t.url, className: 'dropdown-item d-flex align-items-center justify-content-between' });
                const label = document.createElement('span');
                const i = Object.assign(document.createElement('i'), { className: t.icon + ' me-2' });
                i.style.color = t.color;
                label.append(i, t.title);
                const b = Object.assign(document.createElement('span'), { className: 'badge ' + (t.pending ? 'bg-danger' : 'bg-light text-muted'), textContent: t.pending });
                a.append(label, b);
                return a;
            }));
        } catch (e) { /* keep last count */ }
    }
    setInterval(poll, 60000);
})();
</script>
