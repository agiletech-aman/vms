<?php

namespace App\Http\Controllers;

use App\Models\CameraAlert;
use App\Models\SensorAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * "Alert Dashboard": builds itself from the user's alert and module permissions.
 * Every card is a module the user may open; alert counts come from the Alert Management
 * tables (two grouped queries), scoped to the user's warehouses like the alert pages.
 */
class MyDashboardController extends Controller
{
    /** Alert Management types: permission view_am_<type> => [label, icon, colour]. */
    private const ALERT_TYPES = [
        'fire'        => ['Fire',        'ri-fire-line',          '#dc2626'],
        'smoke'       => ['Smoke',       'ri-mist-line',          '#475569'],
        'rodent'      => ['Rodent',      'ri-bug-line',           '#d97706'],
        'frs'         => ['FRS (Unknown face)', 'ri-user-unfollow-line', '#0f766e'],
        'co2'         => ['CO2 Alert',   'ri-cloud-line',         '#0891b2'],
        'ph3'         => ['PH3 Alert',   'ri-flask-line',         '#7c3aed'],
        'nvr'         => ['NVR offline', 'ri-hard-drive-2-line',  '#2563eb'],
        'bts'         => ['BTS offline', 'ri-base-station-line',  '#059669'],
        'workstation' => ['Workstation offline', 'ri-computer-line', '#9333ea'],
        'co2_sensor'  => ['CO2 sensor offline', 'ri-sensor-line', '#0e7490'],
        'ph3_sensor'  => ['PH3 sensor offline', 'ri-sensor-line', '#6d28d9'],
    ];

    /** Other modules: [permission(s), label, icon, colour, route name, route params]. */
    private const MODULES = [
        [['view_nms'],                         'NMS Dashboard',       'ri-dashboard-line',     '#2563eb', 'nms.pages.dashboard', []],
        [['view_nms_map'],                     'NMS Map',             'ri-map-pin-line',       '#0891b2', 'nms.pages.map', []],
        [['view_gas_alerts'],                  'CO2 Sensors',         'ri-cloud-line',         '#0891b2', 'gas.alerts.index', ['deviceTypeId' => 30000]],
        [['view_gas_alerts'],                  'PH3 Sensors',         'ri-flask-line',         '#7c3aed', 'gas.alerts.index', ['deviceTypeId' => 30001]],
        [['view_fire_alerts'],                 'Fire Detection',      'ri-fire-line',          '#dc2626', 'fns.alerts.fire', []],
        [['view_smoke_alerts'],                'Smoke Detection',     'ri-mist-line',          '#475569', 'fns.alerts.smoke', []],
        [['view_rodent_alerts'],               'Rodent Detection',    'ri-bug-line',           '#d97706', 'fns.alerts.rodent', []],
        [['view_live_stream'],                 'CCTV Live Streaming', 'ri-live-line',          '#e11d48', 'sso.redirect', ['target' => 'new']],
        [['view_alert_mail_schedule'],         'Schedule',            'ri-calendar-schedule-line', '#9333ea', 'alert-mails.info', []],
        [['view_frs'],                         'FRS Logs',            'ri-user-search-line',   '#0f766e', 'frs.logs', []],
        [['view_sack'],                        'Sack Counting',       'ri-stack-line',         '#b45309', 'sack.count', []],
        [['view_sms'],                         'SMS',                 'ri-message-2-line',     '#16a34a', 'sms.index', []],
        [['view_alert_mail'],                  'Mail',                'ri-mail-line',          '#dc2626', 'alert-mail.index', []],
        [['view_users', 'manage_users'],       'Users',               'ri-group-line',         '#475569', 'users.index', []],
        [['manage_permissions', 'manage_roles'], 'Roles & Permissions', 'ri-shield-keyhole-line', '#1d4ed8', 'roles-permissions.index', []],
    ];

    public function index()
    {
        $user  = auth()->user();
        $types = array_values(array_filter(array_keys(self::ALERT_TYPES),
            fn ($t) => $user->can('view_am_' . $t)
                && (!in_array($t, AlertManagementController::DEVICE_TYPES, true) || $user->can('view_am_devices'))));
        $canOpenAm = $user->can('view_alert_management');
        // Without Alert Management the card opens the module's own page (if allowed), else it only shows counts.
        $ownPage = [
            'co2' => ['view_gas_alerts', 'gas.alerts.index', ['deviceTypeId' => 30000]], 'ph3' => ['view_gas_alerts', 'gas.alerts.index', ['deviceTypeId' => 30001]],
            'fire' => ['view_fire_alerts', 'fns.alerts.fire', []], 'smoke' => ['view_smoke_alerts', 'fns.alerts.smoke', []],
            'rodent' => ['view_rodent_alerts', 'fns.alerts.rodent', []], 'frs' => ['view_frs', 'frs.logs', []],
        ];

        $codes = $types ? AlertManagementController::visibleWarehouseCodes() : [];
        $scope = function ($query) use ($codes) {
            AlertManagementController::sinceStartDate($query);
            AlertManagementController::overdueForRegion($query);
            return $codes === null ? $query : $query->whereIn('warehouse_code', $codes);
        };
        $periodOptions = [
            'today' => 'Today',
            '7' => '7 days',
            '15' => '15 days',
            '30' => '30 days',
            'all' => 'All',
        ];
        $period = is_string(request()->query('period')) && isset($periodOptions[request()->query('period')])
            ? request()->query('period')
            // region-level users only see alerts 24+ hours old, so "today" would always be empty
            : (AlertManagementController::seesOnlyOverdue() ? 'all' : 'today');
        $periodDescription = [
            'today' => 'today',
            '7' => 'last 7 days',
            '15' => 'last 15 days',
            '30' => 'last 30 days',
            'all' => 'overall',
        ][$period];
        $rangeStart = $period === 'all'
            ? null
            : now('Asia/Kolkata')->startOfDay()->subDays(($period === 'today' ? 1 : (int) $period) - 1)->utc();

        $camTypes = array_values(array_diff($types, ['co2', 'ph3']));
        $senTypes = array_values(array_intersect($types, ['co2', 'ph3']));
        $counts = [];
        $coverage = [];
        $regionByWarehouse = [];
        $accessibleRegions = [];

        if ($codes === null) {
            DB::table('warehouse_id_maps')
                ->whereNotNull('location_id')
                ->whereNotNull('region_name')
                ->get(['location_id', 'region_name'])
                ->each(function ($row) use (&$regionByWarehouse, &$accessibleRegions) {
                    $warehouseCode = 'WH' . str_pad((string) $row->location_id, 3, '0', STR_PAD_LEFT);
                    $regionName = trim($row->region_name);
                    if ($regionName === '') {
                        return;
                    }
                    $key = strtoupper($regionName);
                    $regionByWarehouse[$warehouseCode][$key] = $regionName;
                    $accessibleRegions[$key] = true;
                });
        }
        $showRegionCoverage = count($accessibleRegions) > 1;

        $recordCoverage = function ($rows) use (&$coverage, $regionByWarehouse, $showRegionCoverage) {
            foreach ($rows as $row) {
                $coverage[$row->type]['warehouses'][$row->warehouse_code] = true;
                if ($showRegionCoverage) {
                    foreach ($regionByWarehouse[$row->warehouse_code] ?? [] as $regionKey => $regionName) {
                        $coverage[$row->type]['regions'][$regionKey] = $regionName;
                    }
                }
            }
        };

        if ($camTypes && $codes !== []) {
            $scope(CameraAlert::query())->whereIn('type', $camTypes)->groupBy('type')
                ->when($rangeStart, fn ($query) => $query->where('created_at', '>=', $rangeStart))
                ->selectRaw('type, sum(status <> ?) as open, sum(status = ?) as closed, count(*) as period_count',
                    [CameraAlert::STATUS_CLOSED, CameraAlert::STATUS_CLOSED])
                ->get()->each(function ($r) use (&$counts) { $counts[$r->type] = $r->only(['open', 'closed', 'period_count']); });
            $recordCoverage($scope(CameraAlert::query())->whereIn('type', $camTypes)
                ->when($rangeStart, fn ($query) => $query->where('created_at', '>=', $rangeStart))
                ->select('type', 'warehouse_code')->distinct()->get());
        }
        if ($senTypes && $codes !== []) {
            $scope(SensorAlert::query())->whereIn('device_type', $senTypes)->groupBy('device_type')
                ->when($rangeStart, fn ($query) => $query->where('created_at', '>=', $rangeStart))
                ->selectRaw('device_type as type, sum(status <> ?) as open, sum(status = ?) as closed, count(*) as period_count',
                    [SensorAlert::STATUS_CLOSED, SensorAlert::STATUS_CLOSED])
                ->get()->each(function ($r) use (&$counts) { $counts[$r->type] = $r->only(['open', 'closed', 'period_count']); });
            $recordCoverage($scope(SensorAlert::query())->whereIn('device_type', $senTypes)
                ->when($rangeStart, fn ($query) => $query->where('created_at', '>=', $rangeStart))
                ->selectRaw('device_type as type, warehouse_code')->distinct()->get());
        }

        $deviceTypes = AlertManagementController::DEVICE_TYPES;
        $alerts = [];
        foreach ($types as $t) {
            [$label, $icon, $color] = self::ALERT_TYPES[$t];
            $c = $counts[$t] ?? [];
            $coveredWarehouses = $coverage[$t]['warehouses'] ?? [];
            $coveredRegions = $coverage[$t]['regions'] ?? [];
            $alerts[] = [
                'type' => $t, 'label' => $label, 'icon' => $icon, 'color' => $color,
                'open' => (int) ($c['open'] ?? 0), 'closed' => (int) ($c['closed'] ?? 0), 'period_count' => (int) ($c['period_count'] ?? 0),
                'warehouse_count' => count($coveredWarehouses), 'region_count' => count($coveredRegions),
                'region_names' => array_values($coveredRegions),
                'url'  => $canOpenAm
                    ? (in_array($t, $deviceTypes, true)
                        ? route('alert.management', [AlertManagementController::DEVICE_PAGE, 'device' => $t])
                        : route('alert.management', $t))
                    : (isset($ownPage[$t]) && $user->can($ownPage[$t][0]) ? route($ownPage[$t][1], $ownPage[$t][2]) : null),
            ];
        }

        $latest = $camTypes && $codes !== []
            ? $scope(CameraAlert::query())->whereIn('type', $camTypes)
                ->when($rangeStart, fn ($query) => $query->where('created_at', '>=', $rangeStart))
                ->latest('id')->limit(10)
                ->get(['id', 'type', 'warehouse_name', 'warehouse_code', 'device_label', 'status', 'first_seen_at'])
            : collect();

        $modules = [];
        foreach (self::MODULES as [$perms, $label, $icon, $color, $route, $params]) {
            if ($user->canAny($perms) && Route::has($route)) {
                $modules[] = compact('label', 'icon', 'color') + ['url' => route($route, $params)];
            }
        }

        $summary = [
            'open'   => array_sum(array_column($alerts, 'open')),
            'period' => array_sum(array_column($alerts, 'period_count')),
            'closed' => array_sum(array_column($alerts, 'closed')),
        ];

        return view('my-dashboard.index', [
            'alerts'  => $alerts,
            'latest'  => $latest,
            'modules' => $modules,
            'summary' => $summary,
            'period' => $period,
            'periodOptions' => $periodOptions,
            'periodDescription' => $periodDescription,
            'showRegionCoverage' => $showRegionCoverage,
            'labels'  => array_map(fn ($v) => $v[0], self::ALERT_TYPES),
            'noScope' => $types && $codes === [],
        ]);
    }
}
