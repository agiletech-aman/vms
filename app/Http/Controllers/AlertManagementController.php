<?php

namespace App\Http\Controllers;

use App\Models\CameraAlert;
use App\Models\SensorAlert;
use App\Services\RegionResolverService;
use App\Services\SensorAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alert Management. Alerts are created from live feeds by `alerts:sync-camera`
 * and `alerts:sync-sensor`. Warehouse officers act on their own warehouse's
 * alerts; region officers (their region) and corporate office — superadmin and
 * admin (all warehouses) — get a read-only view plus CSV export.
 * Sensor actions are handled by SensorAlertController.
 */
class AlertManagementController extends Controller
{
    private const MAX_REMARK_WORDS = 100;

    public const REMARK_OTHER = 'Other (remarks mandatory)';

    /** Predefined remark choices shown in the Add Remark modal, per alert type. */
    public const REMARK_OPTIONS = [
        'fire' => [
            'False Alert – No Action Required',
            'Fire/Smoke – Extinguished through Local Fire Fighting',
            'Fire/Smoke – Local Authority Informed, Action Initiated as per SOP',
            self::REMARK_OTHER,
        ],
        'smoke' => [
            'False Alert – No Action Required',
            'Fire/Smoke – Extinguished through Local Fire Fighting',
            'Fire/Smoke – Local Authority Informed, Action Initiated as per SOP',
            'Smoke Source Checked – No Fire Found (Dust/Steam/Exhaust)',
            self::REMARK_OTHER,
        ],
        'rodent' => [
            'False Alert – No Action Required',
            'Rodent Removed through Local Pest Control (Traps/Bait Placed)',
            'Pest Control Team Informed – Action Initiated as per SOP',
            'Entry Points Sealed / Preventive Action Taken',
            self::REMARK_OTHER,
        ],
        'frs' => [
            'FCI Officials',
            'DWT Party',
            'Visitor',
            'Labourer',
            self::REMARK_OTHER,
        ],
        'nvr' => self::DEVICE_REMARKS,
        'bts' => self::DEVICE_REMARKS,
        'workstation' => self::DEVICE_REMARKS,
        'co2_sensor' => self::DEVICE_REMARKS,
        'ph3_sensor' => self::DEVICE_REMARKS,
        'devices' => self::DEVICE_REMARKS,
    ];

    /** Remark choices for device offline alerts (NVR / BTS / Workstation). */
    private const DEVICE_REMARKS = [
        'Internet (network / connectivity issue)',
        'Power (power cut, UPS failure)',
        'Damage (device physically damaged)',
        'Device restarted, back online',
        'Technical fault, ticket raised',
        self::REMARK_OTHER,
    ];

    /**
     * Permission for a remark action on a camera_alerts type: device offline alerts
     * (NVR / BTS / Workstation) have their own set, fire / smoke / rodent the camera set.
     * @param string $action remark | auto_close
     */
    public static function permFor(?string $type, string $action): string
    {
        return $action . '_' . (self::isDevice($type) ? 'device' : 'camera') . '_alerts';
    }

    /** All device offline alerts share one page: /alert-management/devices, filtered by device type. */
    public const DEVICE_PAGE = 'devices';

    public const DEVICE_LABELS = [
        'nvr' => 'NVR', 'bts' => 'BTS', 'workstation' => 'Workstation',
        'co2_sensor' => 'CO2 Sensor Device', 'ph3_sensor' => 'PH3 Sensor Device',
    ];

    public static function isDevice(?string $type): bool
    {
        return $type === self::DEVICE_PAGE || in_array($type, self::DEVICE_TYPES, true);
    }

    /** Device types this user may view (view_am_nvr, view_am_bts, ...). */
    public static function allowedDeviceTypes(): array
    {
        if (!self::can('view_am_devices')) {
            return []; // the Device Alerts page itself is switched off for this user
        }

        return array_values(array_filter(self::DEVICE_TYPES, fn ($t) => self::can('view_am_' . $t)));
    }

    /** Device offline alert types, stored in camera_alerts by `alerts:mail-device-offline`. */
    public const DEVICE_TYPES = ['nvr', 'bts', 'workstation', 'co2_sensor', 'ph3_sensor'];

    public const RO_REMARK_OTHER = 'Other';

    /** Region officer remark choices (same for every alert type). */
    public const RO_REMARK_OPTIONS = [
        'Sensitized WHM to close within 24 Hrs',
        'Sensitized WHM to close within 48 Hrs',
        self::RO_REMARK_OTHER,
    ];

    /** Roles that may open Alert Management. Only warehouse officers can act on alerts. */
    public const VIEW_ROLES = 'warehouse_officer|region_officer|superadmin|admin';

    private const TYPES = [
        'fire' => [
            'title'  => 'Fire Alerts',
            'icon'   => 'ri-fire-fill',
            'color'  => '#dc2626',
            'source' => 'Camera',
            'metric' => 'Confidence',
            'unit'   => '%',
        ],
        'rodent' => [
            'title'  => 'Rodent Alerts',
            'icon'   => 'ri-bug-fill',
            'color'  => '#d97706',
            'source' => 'Camera',
            'metric' => 'Confidence',
            'unit'   => '%',
        ],
        'smoke' => [
            'title'  => 'Smoke Alerts',
            'icon'   => 'ri-mist-fill',
            'color'  => '#475569',
            'source' => 'Camera',
            'metric' => 'Confidence',
            'unit'   => '%',
        ],
        'frs' => [
            'title'  => 'FRS Alerts',
            'icon'   => 'ri-user-unfollow-fill',
            'color'  => '#0f766e',
            'source' => 'Camera',
            'metric' => 'Confidence',
            'unit'   => '%',
        ],
        'co2' => [
            'title'  => 'CO2 Alerts',
            'icon'   => 'ri-cloud-fill',
            'color'  => '#0891b2',
            'source' => 'Sensor',
            'metric' => 'Reading',
            'unit'   => ' ppm',
        ],
        'ph3' => [
            'title'  => 'PH3 Alerts',
            'icon'   => 'ri-flask-fill',
            'color'  => '#7c3aed',
            'source' => 'Sensor',
            'metric' => 'Reading',
            'unit'   => ' ppm',
        ],
        'nvr' => [
            'title'  => 'NVR Alerts',
            'icon'   => 'ri-hard-drive-2-fill',
            'color'  => '#2563eb',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
        'bts' => [
            'title'  => 'BTS Alerts',
            'icon'   => 'ri-base-station-fill',
            'color'  => '#059669',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
        'workstation' => [
            'title'  => 'Workstation Alerts',
            'icon'   => 'ri-computer-fill',
            'color'  => '#9333ea',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
        'co2_sensor' => [
            'title'  => 'CO2 Sensor Device Alerts',
            'icon'   => 'ri-sensor-fill',
            'color'  => '#0e7490',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
        'ph3_sensor' => [
            'title'  => 'PH3 Sensor Device Alerts',
            'icon'   => 'ri-sensor-fill',
            'color'  => '#6d28d9',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
        'devices' => [
            'title'  => 'Device Offline Alerts',
            'icon'   => 'ri-router-fill',
            'color'  => '#2563eb',
            'source' => 'Device',
            'metric' => '',
            'unit'   => '',
        ],
    ];

    /**
     * Per-type title/icon/color + pending count, used by the header bell dropdown.
     */
    public static function summary(): array
    {
        $codes = self::visibleWarehouseCodes();
        $any   = $codes !== [];

        $cameraPending = $any
            ? self::scoped(CameraAlert::query(), $codes)
                ->where('status', CameraAlert::STATUS_PENDING)
                ->groupBy('type')
                ->selectRaw('type, count(*) as total')
                ->pluck('total', 'type')
            : collect();

        $sensorPending = $any
            ? self::scoped(SensorAlert::query(), $codes)
                ->where('status', SensorAlert::STATUS_OPEN)
                ->groupBy('device_type')
                ->selectRaw('device_type, count(*) as total')
                ->pluck('total', 'device_type')
            : collect();

        $summary = [];
        $deviceTypes = self::allowedDeviceTypes();
        foreach (self::TYPES as $type => $config) {
            if (in_array($type, self::DEVICE_TYPES, true)) {
                continue; // counted under "devices"
            }
            // only the alert pages this user may open
            if ($type === self::DEVICE_PAGE ? $deviceTypes === [] : !self::can('view_am_' . $type)) {
                continue;
            }
            $pending = $type === self::DEVICE_PAGE
                ? array_sum(array_map(fn ($t) => (int) ($cameraPending[$t] ?? 0), $deviceTypes))
                : (int) ($cameraPending[$type] ?? $sensorPending[$type] ?? 0);
            $summary[$type] = $config + ['pending' => $pending];
        }

        return $summary;
    }

    /** JSON for the header bell: pending per type + total, polled by the layout. */
    public function bell(): JsonResponse
    {
        self::authorizePerm('view_alert_bell');
        $summary = self::summary();

        return response()->json([
            'total' => array_sum(array_column($summary, 'pending')),
            'types' => collect($summary)->map(fn ($c, $type) => [
                'title'   => $c['title'],
                'icon'    => $c['icon'],
                'color'   => $c['color'],
                'pending' => $c['pending'],
                'url'     => route('alert.management', $type),
            ])->values(),
        ]);
    }

    /**
     * JSON: alert counts warehouse-wise per type, like the Alert Management pages.
     *   pending = no action yet (camera / device: Pending; CO2 / PH3: open)
     *   open    = not closed yet (pending + acknowledged / action taken)
     *   closed  = closed;  total = open + closed
     * API (routes/api.php, no login). Optional filters, all combinable:
     *   ?type=fire,co2          one or more types (comma separated)
     *   ?start_date=2026-12-01  alerts created on / after this date (IST, YYYY-MM-DD)
     *   ?end_date=2026-12-29    alerts created on / before this date (IST, YYYY-MM-DD)
     *   ?region=AHMEDABAD       warehouses of this region
     *   ?warehouse=WH070        one warehouse: WH code or warehouse name
     *   ?cwc_code=1721          one warehouse by its CWC code
     */
    public function counts(Request $request): JsonResponse
    {
        $types = array_values(array_diff(array_keys(self::TYPES), [self::DEVICE_PAGE]));
        $v = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'type'       => ['nullable', 'string', 'max:300'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'region'     => ['nullable', 'string', 'max:100'],
            'warehouse'  => ['nullable', 'string', 'max:150'],
            'cwc_code'   => ['nullable', 'string', 'max:30'],
        ]);
        if ($v->fails()) {
            return response()->json(['status' => false, 'message' => $v->errors()->first()], 422);
        }

        $want = $types;
        if ($request->filled('type')) {
            $want = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower($request->query('type')))))));
            if ($bad = array_diff($want, $types)) {
                return response()->json(['status' => false, 'message' => 'Unknown type: ' . implode(', ', $bad) . '. Use: ' . implode(', ', $types)], 422);
            }
        }
        $camTypes = array_values(array_diff($want, ['co2', 'ph3']));
        $senTypes = array_values(array_intersect($want, ['co2', 'ph3']));

        // Region -> its warehouses' WH codes (same map as the RO pages).
        $codes = null;
        $region = trim((string) $request->query('region', ''));
        if ($region !== '') {
            $codes = DB::table('warehouse_id_maps')->whereRaw('UPPER(TRIM(region_name)) = ?', [strtoupper($region)])
                ->whereNotNull('location_id')->pluck('location_id')->map(fn ($l) => self::warehouseCode($l))->unique()->values()->all();
        }
        $warehouse = trim((string) $request->query('warehouse', ''));

        $tz = 'Asia/Kolkata';
        $from = $request->filled('start_date') ? \Carbon\Carbon::parse($request->query('start_date'), $tz)->startOfDay()->utc() : null;
        $to   = $request->filled('end_date') ? \Carbon\Carbon::parse($request->query('end_date'), $tz)->endOfDay()->utc() : null;
        $filter = function ($q) use ($codes, $warehouse, $from, $to) {
            $q = self::scoped($q, $codes);
            if ($warehouse !== '') {
                $q->where(fn ($w) => $w->where('warehouse_code', $warehouse)->orWhereRaw('UPPER(TRIM(warehouse_name)) = ?', [strtoupper($warehouse)]));
            }
            return $q->when($from, fn ($x) => $x->where('created_at', '>=', $from))->when($to, fn ($x) => $x->where('created_at', '<=', $to));
        };

        // Alerts store the WH code. CWC code: WH code map (sensor feed / NMS + warehouse_id_maps), then an
        // unmapped sensor device alert's own "CWC-<code>", then the warehouse name in the NMS list.
        $api    = \App\Http\Controllers\Api\WarehouseApiController::class;
        $cwcMap = app($api)->cwcCodeMap();
        $cwcOf  = fn (?string $wh, ?string $name = null) => $cwcMap['wh'][strtoupper((string) $wh)]
            ?? (str_starts_with(strtoupper((string) $wh), 'CWC-') ? substr((string) $wh, 4) : null)
            ?? ($name !== null ? ($cwcMap['name'][$api::normName($name)] ?? null) : null);

        // ?cwc_code= picks one warehouse; matched on each grouped row's CWC code below.
        $cwc = $request->query('cwc_code');
        $cwc = is_string($cwc) && trim($cwc) !== '' ? strtoupper(trim($cwc)) : null;

        $camera = $camTypes === [] || $codes === [] ? collect() : $filter(CameraAlert::query())
            ->whereIn('type', $camTypes)
            ->groupBy('warehouse_code', 'type')
            ->selectRaw('warehouse_code, max(warehouse_name) as warehouse_name, type,
                sum(status = ?) as pending, sum(status <> ?) as open, sum(status = ?) as closed',
                [CameraAlert::STATUS_PENDING, CameraAlert::STATUS_CLOSED, CameraAlert::STATUS_CLOSED])
            ->get();

        $sensor = $senTypes === [] || $codes === [] ? collect() : $filter(SensorAlert::query())
            ->whereIn('device_type', $senTypes)
            ->groupBy('warehouse_code', 'device_type')
            ->selectRaw('warehouse_code, max(warehouse_name) as warehouse_name, device_type as type,
                sum(status = ?) as pending, sum(status <> ?) as open, sum(status = ?) as closed',
                [SensorAlert::STATUS_OPEN, SensorAlert::STATUS_CLOSED, SensorAlert::STATUS_CLOSED])
            ->get();

        $zero = fn () => ['pending' => 0, 'open' => 0, 'closed' => 0, 'total' => 0];
        $byType = array_fill_keys($want, $zero());
        $total = $zero();
        $warehouses = [];

        foreach ($camera->concat($sensor) as $row) {
            $rowCwc = $cwcOf($row->warehouse_code, $row->warehouse_name);
            if ($cwc !== null && strtoupper((string) $rowCwc) !== $cwc) {
                continue;
            }
            $c = ['pending' => (int) $row->pending, 'open' => (int) $row->open, 'closed' => (int) $row->closed];
            $c['total'] = $c['open'] + $c['closed'];
            $wh = &$warehouses[$row->warehouse_code];
            $wh ??= ['cwc_code' => $rowCwc, 'warehouse_name' => null, 'total' => $zero(), 'types' => []];
            $wh['warehouse_name'] ??= $row->warehouse_name;
            $wh['types'][$row->type] = $c;
            foreach ($c as $k => $n) {
                $wh['total'][$k] += $n;
                $byType[$row->type][$k] += $n;
                $total[$k] += $n;
            }
            unset($wh);
        }

        $warehouses = collect($warehouses)
            ->map(function ($w) use ($types) {
                // same type order as the pages; only types that have alerts
                $w['types'] = array_intersect_key(array_merge(array_flip($types), $w['types']), $w['types']);
                return $w;
            })
            ->sortBy(fn ($w) => strtolower($w['warehouse_name'] ?? (string) $w['cwc_code']))
            ->values();

        return response()->json([
            'status'          => true,
            'urls'            => config('alerts.api_urls'),
            'filters'         => [
                'type'       => $request->filled('type') ? $want : null,
                'start_date' => $request->query('start_date'),
                'end_date'   => $request->query('end_date'),
                'region'     => $region !== '' ? $region : null,
                'warehouse'  => $warehouse !== '' ? $warehouse : null,
                'cwc_code'   => $cwc,
            ],
            'cwc_code'        => $cwc,
            'total'           => $total,
            'by_type'         => $byType,
            'warehouse_count' => $warehouses->count(),
            'warehouses'      => $warehouses,
        ]);
    }

    /**
     * JSON: alert details, newest first, same filters as counts():
     *   ?type= &start_date= &end_date= &region= &warehouse= &cwc_code=
     *   ?status=pending|open|closed   (open = not closed yet)
     *   ?page=1 &per_page=100        (per_page max 500)
     * The WH code is not sent (cwc_code identifies the warehouse); 'urls' = the app's UAT and production URLs.
     */
    public function alerts(Request $request): JsonResponse
    {
        $types = array_values(array_diff(array_keys(self::TYPES), [self::DEVICE_PAGE]));
        $v = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'type'       => ['nullable', 'string', 'max:300'],
            'status'     => ['nullable', 'in:pending,open,closed'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'region'     => ['nullable', 'string', 'max:100'],
            'warehouse'  => ['nullable', 'string', 'max:150'],
            'cwc_code'   => ['nullable', 'string', 'max:30'],
            'page'       => ['nullable', 'integer', 'min:1'],
            'per_page'   => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        if ($v->fails()) {
            return response()->json(['status' => false, 'message' => $v->errors()->first()], 422);
        }
        $want = $types;
        if ($request->filled('type')) {
            $want = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower($request->query('type')))))));
            if ($bad = array_diff($want, $types)) {
                return response()->json(['status' => false, 'message' => 'Unknown type: ' . implode(', ', $bad) . '. Use: ' . implode(', ', $types)], 422);
            }
        }
        $camTypes = array_values(array_diff($want, ['co2', 'ph3']));
        $senTypes = array_values(array_intersect($want, ['co2', 'ph3']));

        // Warehouse filters -> WH codes (null = every warehouse)
        $codes = null;
        $region = trim((string) $request->query('region', ''));
        if ($region !== '') {
            $codes = DB::table('warehouse_id_maps')->whereRaw('UPPER(TRIM(region_name)) = ?', [strtoupper($region)])
                ->whereNotNull('location_id')->pluck('location_id')->map(fn ($l) => self::warehouseCode($l))->unique()->values()->all();
        }
        $api    = \App\Http\Controllers\Api\WarehouseApiController::class;
        $cwcMap = app($api)->cwcCodeMap();
        $cwc = trim((string) $request->query('cwc_code', ''));
        $cwc = $cwc !== '' ? strtoupper($cwc) : null;
        if ($cwc !== null) {
            $byCwc = array_keys(array_filter($cwcMap['wh'], fn ($c) => strtoupper((string) $c) === $cwc));
            $byCwc[] = 'CWC-' . $cwc;
            $codes = $codes === null ? $byCwc : array_values(array_intersect($codes, $byCwc));
        }
        $warehouse = trim((string) $request->query('warehouse', ''));
        $tz = 'Asia/Kolkata';
        $from = $request->filled('start_date') ? \Carbon\Carbon::parse($request->query('start_date'), $tz)->startOfDay()->utc() : null;
        $to   = $request->filled('end_date') ? \Carbon\Carbon::parse($request->query('end_date'), $tz)->endOfDay()->utc() : null;
        $status = $request->query('status');

        $base = function ($q, bool $camera) use ($codes, $warehouse, $from, $to, $status) {
            self::sinceStartDate($q);
            $closed  = $camera ? CameraAlert::STATUS_CLOSED : SensorAlert::STATUS_CLOSED;
            $pending = $camera ? CameraAlert::STATUS_PENDING : SensorAlert::STATUS_OPEN;
            return $q->when($codes !== null, fn ($x) => $x->whereIn('warehouse_code', $codes))
                ->when($warehouse !== '', fn ($x) => $x->where(fn ($w) => $w->where('warehouse_code', $warehouse)
                    ->orWhereRaw('UPPER(TRIM(warehouse_name)) = ?', [strtoupper($warehouse)])))
                ->when($from, fn ($x) => $x->where('created_at', '>=', $from))
                ->when($to, fn ($x) => $x->where('created_at', '<=', $to))
                ->when($status === 'closed', fn ($x) => $x->where('status', $closed))
                ->when($status === 'open', fn ($x) => $x->where('status', '<>', $closed))
                ->when($status === 'pending', fn ($x) => $x->where('status', $pending));
        };

        $parts = [];
        if ($camTypes && $codes !== []) {
            $parts[] = $base(CameraAlert::query(), true)->whereIn('type', $camTypes)->toBase()->selectRaw(
                "'camera' as src, id, type, warehouse_code, warehouse_name, device_label, status, confidence, occurrences,
                 null as level, null as start_reading, null as max_reading, null as last_reading,
                 first_seen_at as started_at, last_seen_at, remark, remark_at, ro_remark, ro_remark_at, closed_at, created_at");
        }
        if ($senTypes && $codes !== []) {
            $parts[] = $base(SensorAlert::query(), false)->whereIn('device_type', $senTypes)->toBase()->selectRaw(
                "'sensor' as src, id, device_type as type, warehouse_code, warehouse_name, device_label, status, null as confidence, null as occurrences,
                 level, start_reading, max_reading, last_reading,
                 start_time as started_at, last_reading_at as last_seen_at, null as remark, null as remark_at, ro_remark, ro_remark_at, closed_at, created_at");
        }

        $perPage = (int) $request->query('per_page', 100);
        $page    = (int) $request->query('page', 1);
        $total = 0;
        $rows = collect();
        if ($parts) {
            $union = array_shift($parts);
            foreach ($parts as $p) {
                $union->unionAll($p);
            }
            $wrapped = DB::query()->fromSub($union, 'a');
            $total = (clone $wrapped)->count();
            $rows = $wrapped->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $perPage)->get();
        }

        $cwcOf = fn (?string $wh, ?string $name) => $cwcMap['wh'][strtoupper((string) $wh)]
            ?? (str_starts_with(strtoupper((string) $wh), 'CWC-') ? substr((string) $wh, 4) : null)
            ?? ($cwcMap['name'][$api::normName((string) $name)] ?? null);
        $iso = fn ($t) => $t ? \Carbon\Carbon::parse($t, 'UTC')->timezone($tz)->toIso8601String() : null;
        $state = function ($r) {
            $s = strtolower((string) $r->status);
            return $s === 'closed' ? 'closed' : (in_array($s, ['pending', 'open'], true) ? 'pending' : 'open');
        };

        // WH code -> regional office, one query
        $regionOf = DB::table('warehouse_id_maps')->whereNotNull('location_id')->whereNotNull('region_name')
            ->get(['location_id', 'region_name'])
            ->mapWithKeys(fn ($m) => [self::warehouseCode($m->location_id) => ucwords(strtolower(trim($m->region_name)))])->all();

        $data = $rows->map(fn ($r) => [
            'id'              => (int) $r->id,
            'triggered_at'    => $iso($r->started_at ?: $r->created_at),
            'warehouse'       => $r->warehouse_name,
            'cwc_code'        => $cwcOf($r->warehouse_code, $r->warehouse_name),
            'regional_office' => $regionOf[strtoupper((string) $r->warehouse_code)] ?? null,
            'type'            => $r->type,
            'type_title'      => self::TYPES[$r->type]['title'] ?? $r->type,
            'details'         => $r->device_label,
            'status'          => $state($r),
        ])->values();

        return response()->json([
            'status'  => true,
            'urls'    => config('alerts.api_urls'),
            'filters' => [
                'type'       => $request->filled('type') ? $want : null,
                'status'     => $status,
                'start_date' => $request->query('start_date'),
                'end_date'   => $request->query('end_date'),
                'region'     => $region !== '' ? $region : null,
                'warehouse'  => $warehouse !== '' ? $warehouse : null,
                'cwc_code'   => $cwc,
            ],
            'pagination' => [
                'page' => $page, 'per_page' => $perPage, 'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
            'count' => $data->count(),
            'data'  => $data,
        ]);
    }

    public function show(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        // Old per-device URLs open the combined page with that device type selected.
        if (in_array($type, self::DEVICE_TYPES, true)) {
            return redirect()->route('alert.management', [self::DEVICE_PAGE, 'device' => $type] + $request->query());
        }
        self::authorizePerm('view_alert_management');
        $type === self::DEVICE_PAGE ? abort_unless(self::allowedDeviceTypes(), 403) : self::authorizePerm('view_am_' . $type);

        $codes  = self::visibleWarehouseCodesOrAbort();
        $config = self::TYPES[$type] + ['type' => $type];
        $camera = $config['source'] !== 'Sensor'; // camera + device alerts share camera_alerts
        $flags  = self::remarkFlags($camera, $type);
        $canAct = $flags['canAct'];
        view()->share($flags);

        return $camera
            ? $this->showCamera($request, $codes, $type, $config, $canAct)
            : $this->showSensor($request, $codes, $type, $config, $canAct);
    }

    private function showCamera(Request $request, ?array $codes, string $type, array $config, bool $canAct)
    {
        $deviceTypes = $type === self::DEVICE_PAGE ? self::allowedDeviceTypes() : [];
        $device = in_array($request->query('device'), $deviceTypes, true) ? $request->query('device') : null;
        $showRegionFilter = $codes === null;
        $regions = $showRegionFilter ? self::regionOptions() : collect();
        $region = $showRegionFilter ? self::selectedRegion($request->query('region'), $regions) : null;
        $regionCodes = $region ? self::warehouseCodesForRegion($region) : null;
        $scope = fn () => self::scoped(CameraAlert::query(), $codes)
            ->when($type === self::DEVICE_PAGE, fn ($q) => $q->whereIn('type', $device ? [$device] : $deviceTypes), fn ($q) => $q->where('type', $type));

        $total   = $scope()->count();
        $pending = $scope()->where('status', CameraAlert::STATUS_PENDING)->count();
        $closed  = $scope()->where('status', CameraAlert::STATUS_CLOSED)->count();
        $stats   = ['total' => $total, 'pending' => $pending, 'closed' => $closed];

        // Filters (stats cards above stay unfiltered).
        $filters = [
            'device'    => $device,
            'status'    => in_array($request->query('status'), ['Pending', 'Closed'], true) ? $request->query('status') : null,
            'region'    => $region,
            'warehouse' => is_string($request->query('warehouse')) && $request->query('warehouse') !== '' ? $request->query('warehouse') : null,
            'remark'    => in_array($request->query('remark'), ['wo', 'ro', 'none'], true) ? $request->query('remark') : null,
            'from'      => self::dateParam($request->query('from')),
            'to'        => self::dateParam($request->query('to')),
        ];
        $perPage = self::perPage($request);

        $warehouses = self::warehouseOptions($codes, $regionCodes);

        $alerts = $scope()
            ->with(['remarkAuthor:id,name', 'roRemarkAuthor:id,name'])
            ->when($regionCodes !== null, fn ($q) => $q->whereIn('warehouse_code', $regionCodes))
            ->when($filters['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($filters['warehouse'], fn ($q, $v) => $q->where('warehouse_code', $v))
            ->when($filters['remark'] === 'wo', fn ($q) => $q->whereNotNull('remark'))
            ->when($filters['remark'] === 'ro', fn ($q) => $q->whereNotNull('ro_remark'))
            ->when($filters['remark'] === 'none', fn ($q) => $q->whereNull('remark')->whereNull('ro_remark'))
            ->when($filters['from'], fn ($q, $v) => $q->where('last_seen_at', '>=', Carbon::parse($v, CameraAlert::DISPLAY_TZ)->startOfDay()->utc()))
            ->when($filters['to'], fn ($q, $v) => $q->where('first_seen_at', '<=', Carbon::parse($v, CameraAlert::DISPLAY_TZ)->endOfDay()->utc()))
            ->orderByRaw('case when status = ? then 0 else 1 end', [CameraAlert::STATUS_PENDING])
            ->orderByDesc('last_seen_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (CameraAlert $alert) => $this->presentCamera($alert, $config));

        $deviceOptions = array_intersect_key(self::DEVICE_LABELS, array_flip($deviceTypes));

        return view('alert-management.index', compact('config', 'alerts', 'stats', 'canAct', 'filters', 'perPage', 'warehouses', 'deviceOptions', 'showRegionFilter', 'regions'));
    }

    private function showSensor(Request $request, ?array $codes, string $type, array $config, bool $canAct)
    {
        $showRegionFilter = $codes === null;
        $regions = $showRegionFilter ? self::regionOptions() : collect();
        $region = $showRegionFilter ? self::selectedRegion($request->query('region'), $regions) : null;
        $regionCodes = $region ? self::warehouseCodesForRegion($region) : null;
        $scope = fn () => self::scoped(SensorAlert::query(), $codes)->where('device_type', $type);

        $stats = [
            // "Open" = not closed yet (open + action taken); the Action Taken card was removed.
            'open'         => $scope()->whereIn('status', [SensorAlert::STATUS_OPEN, SensorAlert::STATUS_ACTION_TAKEN])->count(),
            'closed'       => $scope()->where('status', SensorAlert::STATUS_CLOSED)->count(),
            'severe'       => $scope()->whereNotNull('open_key')->where('level', SensorAlert::LEVEL_SEVERE)->count(),
            'critical'     => $scope()->whereNotNull('open_key')->where('level', SensorAlert::LEVEL_CRITICAL)->count(),
        ];

        $level = self::levelFilter($request);
        $status = in_array($request->query('status'), ['open', 'action_taken', 'closed', 'active'], true)
            ? $request->query('status') : null;

        $service = app(SensorAlertService::class);

        // Same filters as the camera / device pages (stats cards above stay unfiltered).
        $filters = [
            'region'    => $region,
            'warehouse' => is_string($request->query('warehouse')) && $request->query('warehouse') !== '' ? $request->query('warehouse') : null,
            'remark'    => in_array($request->query('remark'), ['wo', 'ro', 'none'], true) ? $request->query('remark') : null,
            'from'      => self::dateParam($request->query('from')),
            'to'        => self::dateParam($request->query('to')),
        ];
        $warehouses = self::warehouseOptions($codes, $regionCodes);

        $alerts = $scope()
            ->with(['actions.author:id,name', 'roRemarkAuthor:id,name'])
            ->when($regionCodes !== null, fn ($q) => $q->whereIn('warehouse_code', $regionCodes))
            ->when($filters['warehouse'], fn ($q, $v) => $q->where('warehouse_code', $v))
            // WM remark on CO2 / PH3 = an action recorded on the alert
            ->when($filters['remark'] === 'wo', fn ($q) => $q->whereHas('actions'))
            ->when($filters['remark'] === 'ro', fn ($q) => $q->whereNotNull('ro_remark'))
            ->when($filters['remark'] === 'none', fn ($q) => $q->whereDoesntHave('actions')->whereNull('ro_remark'))
            ->when($filters['from'], fn ($q, $v) => $q->where('last_reading_at', '>=', Carbon::parse($v, CameraAlert::DISPLAY_TZ)->startOfDay()->utc()))
            ->when($filters['to'], fn ($q, $v) => $q->where('start_time', '<=', Carbon::parse($v, CameraAlert::DISPLAY_TZ)->endOfDay()->utc()))
            ->when($level, fn ($query) => $query->where('level', $level))
            ->when($status === 'active', fn ($query) => $query->whereNotNull('open_key'))
            ->when($status === 'open', fn ($query) => $query->whereIn('status', [SensorAlert::STATUS_OPEN, SensorAlert::STATUS_ACTION_TAKEN]))
            ->when($status && !in_array($status, ['active', 'open'], true), fn ($query) => $query->where('status', $status))
            ->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', [SensorAlert::STATUS_OPEN, SensorAlert::STATUS_ACTION_TAKEN])
            ->orderByDesc('last_reading_at')
            ->paginate($perPage = self::perPage($request))
            ->withQueryString()
            ->through(fn (SensorAlert $alert) => $this->presentSensor($alert, $config, $service));

        return view('alert-management.sensor', compact('config', 'alerts', 'stats', 'level', 'status', 'canAct', 'perPage', 'filters', 'warehouses', 'showRegionFilter', 'regions'));
    }

    /** CSV export of every alert of this type the user can see. */
    public function export(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        self::authorizePerm('export_alert_management');
        $type === self::DEVICE_PAGE ? abort_unless(self::allowedDeviceTypes(), 403) : self::authorizePerm('view_am_' . $type);
        $deviceTypes = $type === self::DEVICE_PAGE
            ? (in_array($request->query('device'), self::allowedDeviceTypes(), true) ? [$request->query('device')] : self::allowedDeviceTypes())
            : [$type];

        $codes  = self::visibleWarehouseCodesOrAbort();
        $config = self::TYPES[$type];
        $camera = $config['source'] !== 'Sensor'; // camera + device alerts share camera_alerts
        $level  = $camera ? null : self::levelFilter($request);

        $filename = str_replace(' ', '_', $config['title']) . '_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($codes, $type, $config, $camera, $level, $deviceTypes) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [$config['title'] . ' Export']);
            fputcsv($handle, ['Generated:', now()->timezone(CameraAlert::DISPLAY_TZ)->format('d M Y h:i A')]);
            if (!$camera) {
                fputcsv($handle, ['Severity:', $level ? ucfirst($level) : 'All']);
            }
            fputcsv($handle, []);

            $count = $camera
                ? $this->writeCameraRows($handle, $codes, $deviceTypes, $config)
                : $this->writeSensorRows($handle, $codes, $type, $config, $level);

            fputcsv($handle, []);
            fputcsv($handle, ['Total Records:', $count]);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function writeCameraRows($handle, ?array $codes, array $types, array $config): int
    {
        fputcsv($handle, ['Alert ID', 'Warehouse', 'Warehouse Code', 'Camera', 'Confidence', 'Detections',
            'First Seen', 'Last Seen', 'Status', 'Acknowledged At', 'Remark', 'Remark By', 'Remark At', 'RO Remark', 'RO Remark By', 'RO Remark At', 'Closed At']);

        $count = 0;
        self::scoped(CameraAlert::query(), $codes)
            ->whereIn('type', $types)
            ->with(['remarkAuthor:id,name', 'roRemarkAuthor:id,name'])
            ->orderByDesc('id')
            ->lazy(500)
            ->each(function (CameraAlert $alert) use ($handle, $config, &$count) {
                fputcsv($handle, [
                    strtoupper($alert->type) . '-' . str_pad((string) $alert->id, 5, '0', STR_PAD_LEFT),
                    $alert->warehouse_name ?? '-',
                    $alert->warehouse_code,
                    $alert->device_label,
                    $alert->confidence === null ? '-' : number_format($alert->confidence, 2) . $config['unit'],
                    $alert->occurrences,
                    self::formatTime($alert->first_seen_at),
                    self::formatTime($alert->last_seen_at),
                    $alert->status,
                    self::formatTime($alert->acknowledged_at) ?? '-',
                    $alert->remark ?? '-',
                    $alert->remark === null ? '-' : ($alert->remarkAuthor?->name ?? 'Unknown'),
                    self::formatTime($alert->remark_at) ?? '-',
                    $alert->ro_remark ?? '-',
                    $alert->ro_remark === null ? '-' : ($alert->roRemarkAuthor?->name ?? 'Unknown'),
                    self::formatTime($alert->ro_remark_at) ?? '-',
                    self::formatTime($alert->closed_at) ?? '-',
                ]);
                $count++;
            });

        return $count;
    }

    private function writeSensorRows($handle, ?array $codes, string $type, array $config, ?string $level): int
    {
        $statusLabels = [
            SensorAlert::STATUS_OPEN         => 'Open',
            SensorAlert::STATUS_ACTION_TAKEN => 'Action Taken',
            SensorAlert::STATUS_CLOSED       => 'Closed',
        ];
        $service = app(SensorAlertService::class);

        fputcsv($handle, ['Alert ID', 'Warehouse', 'Warehouse Code', 'Sensor', 'Severity', 'Status', 'Start Time',
            'Max Reading', 'Max Reading At', 'Last Reading', 'Last Reading At', 'Latest Action', 'Remarks',
            'Action By', 'Action At', 'Closed At', 'RO Remark', 'RO Remark By', 'RO Remark At']);

        $count = 0;
        self::scoped(SensorAlert::query(), $codes)
            ->where('device_type', $type)
            ->when($level, fn ($query) => $query->where('level', $level))
            ->with(['actions.author:id,name', 'roRemarkAuthor:id,name'])
            ->orderByDesc('id')
            ->lazy(500)
            ->each(function (SensorAlert $alert) use ($handle, $config, $statusLabels, $service, &$count) {
                $latest = $alert->actions->last();
                $closed = $alert->closed_at === null
                    ? '-'
                    : self::formatTime($alert->closed_at) . ($alert->closed_by === null ? ' (auto)' : '');

                fputcsv($handle, [
                    strtoupper($alert->device_type) . '-' . str_pad((string) $alert->id, 5, '0', STR_PAD_LEFT),
                    $alert->warehouse_name ?? '-',
                    $alert->warehouse_code,
                    $alert->device_label,
                    ucfirst($alert->level),
                    $statusLabels[$alert->status] ?? $alert->status,
                    self::formatTime($alert->start_time),
                    self::formatReading($alert->max_reading) . $config['unit'],
                    self::formatTime($alert->max_reading_at),
                    self::formatReading($alert->last_reading) . $config['unit'],
                    self::formatTime($alert->last_reading_at),
                    $latest ? implode(', ', $service->labelsFor($alert->device_type, $latest->action_codes)) : '-',
                    $latest?->remarks ?? '-',
                    $latest ? ($latest->author?->name ?? 'Unknown') : '-',
                    $latest ? self::formatTime($latest->created_at) : '-',
                    $closed,
                    $alert->ro_remark ?? '-',
                    $alert->ro_remark === null ? '-' : ($alert->roRemarkAuthor?->name ?? 'Unknown'),
                    self::formatTime($alert->ro_remark_at) ?? '-',
                ]);
                $count++;
            });

        return $count;
    }

    public const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private static function perPage(Request $request): int
    {
        $n = (int) $request->query('per_page', 20);

        return in_array($n, self::PER_PAGE_OPTIONS, true) ? $n : 20;
    }

    /** Y-m-d from a date input, or null. */
    private static function dateParam($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private static function levelFilter(Request $request): ?string
    {
        $level = $request->query('level');

        return in_array($level, [SensorAlert::LEVEL_SEVERE, SensorAlert::LEVEL_CRITICAL], true) ? $level : null;
    }

    public function acknowledge(CameraAlert $alert): JsonResponse
    {
        $this->authorizeAlert($alert);
        self::authorizePerm(self::permFor($alert->type, 'remark'));

        if ($alert->status !== CameraAlert::STATUS_ACKNOWLEDGED) {
            $alert->update([
                'status'          => CameraAlert::STATUS_ACKNOWLEDGED,
                'acknowledged_by' => auth()->id(),
                'acknowledged_at' => now(),
            ]);
        }

        return response()->json(['status' => $alert->status]);
    }

    public function remark(Request $request, CameraAlert $alert): JsonResponse
    {
        $this->authorizeAlert($alert);
        self::authorizePerm(self::permFor($alert->type, 'remark'));

        $option = $request->input('option');
        if (!is_string($option) || !in_array($option, self::REMARK_OPTIONS[$alert->type] ?? [], true)) {
            return response()->json(['message' => 'Please select a remark.'], 422);
        }

        $input = $request->input('remark');
        $text  = is_string($input) ? trim($input) : '';
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));

        if ($option === self::REMARK_OTHER && $words === 0) {
            return response()->json(['message' => 'Please enter a remark for "Other".'], 422);
        }
        if ($words > self::MAX_REMARK_WORDS) {
            return response()->json(['message' => 'Remark cannot exceed ' . self::MAX_REMARK_WORDS . ' words.'], 422);
        }

        $label = $option === self::REMARK_OTHER ? 'Other' : $option;
        $text  = $text === '' ? $label : $label . ': ' . $text;

        if ($alert->remark !== null) {
            return response()->json(['message' => 'A remark has already been saved for this alert.'], 409);
        }

        $this->saveCameraRemark($alert, 'wo', $text, now());

        return response()->json(['status' => $alert->status, 'closed_at' => self::formatTime($alert->closed_at), 'remark' => [
            'text' => $alert->remark,
            'by'   => auth()->user()->name,
            'at'   => self::formatTime($alert->remark_at),
        ]]);
    }

    /** WO closes an alert that the RO has remarked on (WO cannot remark after the RO). */
    public function close(CameraAlert $alert): JsonResponse
    {
        $this->authorizeAlert($alert);
        self::authorizePerm(self::permFor($alert->type, 'auto_close'));

        if ($alert->ro_remark === null) {
            return response()->json(['message' => 'Add a remark to close this alert.'], 409);
        }

        if ($alert->status !== CameraAlert::STATUS_CLOSED) {
            $alert->update([
                'status'    => CameraAlert::STATUS_CLOSED,
                'closed_by' => auth()->id(),
                'closed_at' => now(),
            ]);
        }

        return response()->json(['status' => $alert->status, 'closed_at' => self::formatTime($alert->closed_at)]);
    }

    /**
     * Remark on one or many alerts at once (Region Officer: RO remark on camera or sensor alerts;
     * anyone else: WO remark on fire / smoke / rodent). Alerts already remarked in that style,
     * or closed, are skipped. Auto close follows the auto_close_* permission.
     */
    public function roRemark(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind'   => 'required|in:camera,sensor',
            'type'   => 'nullable|in:fire,smoke,rodent,nvr,bts,workstation,co2_sensor,ph3_sensor,devices',
            'ids'    => 'required|array|min:1|max:200',
            'ids.*'  => 'integer',
            'option' => 'required|string',
            'remark' => 'nullable|string|max:2000',
        ], ['ids.required' => 'Select at least one alert.', 'option.required' => 'Please select a remark.']);

        $camera = $data['kind'] === 'camera';
        $style  = self::remarkStyle();
        self::authorizePerm($camera ? self::permFor($data['type'] ?? null, 'remark') : 'act_sensor_alerts');

        if ($style === 'wo' && !$camera) {
            return response()->json(['message' => 'Use the Remark button on each CO2 / PH3 alert.'], 422);
        }
        $ids = array_values(array_unique($data['ids']));
        if (count($ids) > 1 && !self::can('bulk_remark_alerts')) {
            return response()->json(['message' => 'You are not allowed to remark on multiple alerts at once.'], 403);
        }

        [$options, $other] = $style === 'ro'
            ? [self::RO_REMARK_OPTIONS, self::RO_REMARK_OTHER]
            : [self::REMARK_OPTIONS[$data['type'] ?? ''] ?? [], self::REMARK_OTHER];
        if (!in_array($data['option'], $options, true)) {
            return response()->json(['message' => 'Please select a remark.'], 422);
        }

        $text  = trim((string) ($data['remark'] ?? ''));
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));
        if ($data['option'] === $other && $words === 0) {
            return response()->json(['message' => 'Please enter a remark for "Other".'], 422);
        }
        if ($words > self::MAX_REMARK_WORDS) {
            return response()->json(['message' => 'Remark cannot exceed ' . self::MAX_REMARK_WORDS . ' words.'], 422);
        }
        $label = $data['option'] === $other ? 'Other' : $data['option'];
        $final = $text === '' ? $label : $label . ': ' . $text;

        $column = $style === 'ro' ? 'ro_remark' : 'remark';
        $codes  = self::visibleWarehouseCodes();
        $now    = now();
        $statuses = [];

        $alerts = ($camera ? CameraAlert::query() : SensorAlert::query())
            ->whereIn('id', $ids)
            ->when($codes !== null, fn ($q) => $q->whereIn('warehouse_code', $codes))
            ->whereNull($column)
            ->tap(fn ($q) => self::overdueForRegion($q))
            ->when($camera, fn ($q) => $q->where('status', '!=', CameraAlert::STATUS_CLOSED))
            ->when($camera, fn ($q) => ($data['type'] ?? '') === self::DEVICE_PAGE
                ? $q->whereIn('type', self::allowedDeviceTypes())
                : $q->where('type', $data['type'] ?? ''))
            ->when(!$camera, fn ($q) => $q->where('status', '!=', SensorAlert::STATUS_CLOSED))
            ->get();

        foreach ($alerts as $alert) {
            $camera ? $this->saveCameraRemark($alert, $style, $final, $now) : $this->saveSensorRoRemark($alert, $final, $now);
            $statuses[$alert->id] = $alert->status;
        }

        $saved   = count($statuses);
        $skipped = count($ids) - $saved;
        $closed  = count(array_filter($statuses, fn ($st) => in_array($st, [CameraAlert::STATUS_CLOSED, SensorAlert::STATUS_CLOSED], true)));

        return response()->json([
            'saved'    => $saved,
            'skipped'  => $skipped,
            'statuses' => $statuses,
            'message'  => "Remark saved on $saved alert(s)" . ($closed ? ", $closed closed" : '')
                . ($skipped ? ", $skipped skipped (already remarked or closed)." : '.'),
            'remark'   => ['text' => $final, 'by' => auth()->user()->name, 'at' => self::formatTime($now)],
        ]);
    }

    /** Saves a WO or RO remark on a camera alert; closes it when the user may auto close. */
    private function saveCameraRemark(CameraAlert $alert, string $style, string $text, $now): void
    {
        $uid = auth()->id();
        $update = $style === 'ro'
            ? ['ro_remark' => $text, 'ro_remark_by' => $uid, 'ro_remark_at' => $now]
            : ['remark' => $text, 'remark_by' => $uid, 'remark_at' => $now];

        // Only Pending / Closed are used (no Acknowledged): without auto close the alert stays Pending.
        if (self::can(self::permFor($alert->type, 'auto_close'))) {
            $update += ['status' => CameraAlert::STATUS_CLOSED, 'closed_by' => $uid, 'closed_at' => $now];
        }

        $alert->update($update);
    }

    /** RO remark on a CO2 / PH3 alert; closes it when the user may auto close (not during fumigation). */
    private function saveSensorRoRemark(SensorAlert $alert, string $text, $now): void
    {
        $alert->update(['ro_remark' => $text, 'ro_remark_by' => auth()->id(), 'ro_remark_at' => $now]);

        $service = app(SensorAlertService::class);
        if (self::can('auto_close_sensor_alerts') && !$alert->isClosed() && !$service->isFumigationPending($alert)) {
            $service->close($alert, auth()->id());
        }
    }

    /** Region Officers and corporate office roles add the RO remark; everyone else the WO remark / action. */
    public static function remarkStyle(): string
    {
        $user = auth()->user();

        return $user && ($user->isRegionOfficer() || $user->isCorporateOfficer()) ? 'ro' : 'wo';
    }

    /** What the alert page may show for remarks, from the user's permissions. */
    public static function remarkFlags(bool $camera, ?string $type = null): array
    {
        $can = self::can($camera ? self::permFor($type, 'remark') : 'act_sensor_alerts');
        $ro  = self::remarkStyle() === 'ro';

        return [
            'canAct'      => $can && !$ro,                         // WO remark (camera) / Take Action (sensor)
            'canRoRemark' => $can && $ro,                          // RO remark
            // CO2 / PH3: only the RO remark can go on many alerts at once (the WO one is Take Action per alert)
            'canBulk'     => $can && ($camera || $ro) && self::can('bulk_remark_alerts'),
            'remarkStyle' => $ro ? 'ro' : 'wo',
        ];
    }

    public static function canRoRemark(): bool
    {
        return self::remarkStyle() === 'ro' && (self::can('remark_camera_alerts') || self::can('remark_device_alerts') || self::can('act_sensor_alerts'));
    }

    /** Permission check (config/permissions.php); superadmin has all of them. */
    public static function can(string $permission): bool
    {
        return (bool) auth()->user()?->can($permission);
    }

    private static function authorizePerm(string $permission): void
    {
        abort_unless(self::can($permission), 403, 'You do not have permission for this action.');
    }

    private static function presentRoRemark($alert): ?array
    {
        return $alert->ro_remark === null ? null : [
            'text' => $alert->ro_remark,
            'by'   => $alert->roRemarkAuthor?->name ?? 'Unknown',
            'at'   => self::formatTime($alert->ro_remark_at),
        ];
    }

    /** Snapshot opened from an alert e-mail (signed link, no login). */
    public function mailSnapshot(CameraAlert $alert)
    {
        if (!$alert->snapshot) {
            app(\App\Services\CameraAlertSyncService::class)->fillSnapshot($alert, 5);
        }
        abort_if(!$alert->snapshot, 404, 'No image for this alert.');
        if (str_starts_with($alert->snapshot, 'http')) {
            return redirect()->away($alert->snapshot);
        }
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($alert->snapshot), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($alert->snapshot, null, [
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /** Serves a camera alert's locally stored snapshot to users who can see the alert. */
    public function snapshot(CameraAlert $alert)
    {
        abort_unless(self::canViewAlert($alert->warehouse_code), 403);
        self::authorizePerm('view_alert_snapshots');
        if (!$alert->snapshot) {
            app(\App\Services\CameraAlertSyncService::class)->fillSnapshot($alert, 5);
        }
        abort_if(!$alert->snapshot, 404);
        if (str_starts_with($alert->snapshot, 'http')) {
            return redirect()->away($alert->snapshot);
        }
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($alert->snapshot), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($alert->snapshot, null, [
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /** A batch of the alert's detection images for the gallery, read live from the feed. */
    public function detections(Request $request, CameraAlert $alert): JsonResponse
    {
        abort_unless(self::canViewAlert($alert->warehouse_code), 403);
        self::authorizePerm('view_alert_snapshots');
        abort_if(!$alert->first_seen_at || !$alert->last_seen_at, 404);

        $page = max(1, (int) $request->query('page', 1));

        return response()->json(
            app(\App\Services\CameraAlertSyncService::class)->detectionImages($alert, $page)
        );
    }

    private function authorizeAlert(CameraAlert $alert): void
    {
        // Any alert the user can see (own warehouse for WO, region for RO, all for corporate).
        abort_unless(self::canViewAlert($alert->warehouse_code), 403);
    }

    /** Remark / action are permission based (config/permissions.php). */
    public static function canAct(): bool
    {
        return self::remarkStyle() === 'wo' && (self::can('remark_camera_alerts') || self::can('remark_device_alerts') || self::can('act_sensor_alerts'));
    }

    /**
     * WH-codes of the warehouses whose alerts the user may see:
     * null = every warehouse (corporate office), [] = none.
     */
    public static function visibleWarehouseCodes(): ?array
    {
        $user = auth()->user();

        if (!$user) {
            return [];
        }
        if ($user->hasRole('warehouse_officer')) {
            $code = self::officerWarehouseCode();
            return $code ? [$code] : [];
        }
        if ($user->isRegionOfficer()) {
            return self::regionWarehouseCodes();
        }
        if ($user->seesAllWarehouses()) {
            return null;
        }

        return [];
    }

    public static function canViewAlert(string $warehouseCode): bool
    {
        $codes = self::visibleWarehouseCodes();

        return $codes === null || in_array($warehouseCode, $codes, true);
    }

    private static function visibleWarehouseCodesOrAbort(): ?array
    {
        $codes = self::visibleWarehouseCodes();
        abort_if($codes === [], 403, auth()->user()?->isRegionOfficer()
            ? 'No warehouses found for your region. Contact administrator.'
            : 'No warehouse assigned. Contact administrator.');

        return $codes;
    }

    private static function scoped($query, ?array $codes)
    {
        self::sinceStartDate($query);
        self::overdueForRegion($query);

        return $codes === null ? $query : $query->whereIn('warehouse_code', $codes);
    }

    /**
     * Hides alerts whose last activity is before config('alerts.show_from') (IST date).
     * Last activity, not start: an older gas alert that is still active must stay visible.
     */
    public static function sinceStartDate($query)
    {
        $from = config('alerts.show_from');
        if (!$from) {
            return $query;
        }

        $column = $query->getModel() instanceof SensorAlert ? 'last_reading_at' : 'last_seen_at';

        return $query->where($column, '>=', Carbon::parse($from, CameraAlert::DISPLAY_TZ)->startOfDay()->utc());
    }

    /** Region-level roles only see alerts left without action for this many hours. */
    public const REGION_OVERDUE_HOURS = 24;

    /** Region-level (Regional Manager, RO Business / Engineer / Technical) and corporate office roles: limited to overdue alerts. */
    public static function seesOnlyOverdue(): bool
    {
        $user = auth()->user();

        return $user && !$user->hasRole('warehouse_officer') && ($user->isRegionOfficer() || $user->isCorporateOfficer());
    }

    /**
     * For region-level users, keeps only alerts that started 24+ hours ago and still have no
     * warehouse action: not closed, no WM remark (camera / device) or action (CO2 / PH3).
     * An RO remark alone does not hide the alert. Other users: query unchanged.
     */
    public static function overdueForRegion($query)
    {
        if (!self::seesOnlyOverdue()) {
            return $query;
        }
        $cutoff = now()->subHours(self::REGION_OVERDUE_HOURS);

        return $query->getModel() instanceof SensorAlert
            ? $query->where('status', SensorAlert::STATUS_OPEN)->where('start_time', '<=', $cutoff)
            : $query->where('status', CameraAlert::STATUS_PENDING)->whereNull('remark')->where('first_seen_at', '<=', $cutoff);
    }

    /** WH-codes of every warehouse in the region officer's region. */
    private static function regionWarehouseCodes(): array
    {
        auth()->user()?->ensureRegionSession();
        $regionName = session('ro_region_name');

        if (!$regionName && ($user = auth()->user())) {
            $regionName = app(RegionResolverService::class)->resolveByEmail($user->email)['region_name'] ?? null;
            if ($regionName) {
                session(['ro_region_name' => $regionName]);
            }
        }

        if (!$regionName) {
            return [];
        }

        return self::warehouseCodesForRegion($regionName);
    }

    /** Warehouse filter choices, including accessible warehouses with no alerts yet. */
    private static function warehouseOptions(?array $codes, ?array $regionCodes = null)
    {
        $options = DB::table('warehouse_id_maps')
            ->whereNotNull('location_id')
            ->where('location_id', '<>', '')
            ->select('location_id', DB::raw('max(warehouse_name) as warehouse_name'))
            ->groupBy('location_id')
            ->get()
            ->mapWithKeys(function ($row) {
                $code = self::warehouseCode($row->location_id);

                return [$code => $row->warehouse_name ?: $code];
            });

        if ($codes !== null) {
            $options = $options->filter(fn ($name, $code) => in_array($code, $codes, true));
        }
        if ($regionCodes !== null) {
            $options = $options->filter(fn ($name, $code) => in_array($code, $regionCodes, true));
        }

        return $options->sortBy(fn ($name) => strtolower($name));
    }

    private static function regionOptions()
    {
        return DB::table('warehouse_id_maps')
            ->whereNotNull('region_name')
            ->whereRaw("TRIM(region_name) <> ''")
            ->pluck('region_name')
            ->map(fn ($name) => trim($name))
            ->unique(fn ($name) => strtoupper($name))
            ->sort()
            ->values();
    }

    private static function selectedRegion($requestedRegion, $regions): ?string
    {
        if (!is_string($requestedRegion) || trim($requestedRegion) === '') {
            return null;
        }

        return $regions->first(fn ($region) => strtoupper($region) === strtoupper(trim($requestedRegion)));
    }

    /** WH-codes assigned to one region, whether or not alerts exist for them. */
    private static function warehouseCodesForRegion(string $region): array
    {
        return DB::table('warehouse_id_maps')
            ->whereRaw('UPPER(TRIM(region_name)) = ?', [strtoupper(trim($region))])
            ->whereNotNull('location_id')
            ->where('location_id', '<>', '')
            ->pluck('location_id')
            ->map(fn ($locationId) => self::warehouseCode($locationId))
            ->unique()
            ->values()
            ->all();
    }

    private static function warehouseCode($locationId): string
    {
        return 'WH' . str_pad((string) $locationId, 3, '0', STR_PAD_LEFT);
    }

    /**
     * The officer's warehouse as the WH-code the upstream feeds use (location 70 = WH070).
     */
    public static function officerWarehouseCode(): ?string
    {
        $locationId = session('wo_location_id');

        if (!$locationId) {
            // Never users.warehouse_id: that is the local table id, not the NMS one.
            $user  = auth()->user();
            $nmsId = session('wo_warehouse_id')
                ?? ($user?->hasRole('warehouse_officer') ? app(\App\Services\WarehouseResolverService::class)->ensureSession($user) : null);
            $locationId = $nmsId
                ? DB::table('warehouse_id_maps')->where('nms_id', $nmsId)->value('location_id')
                : null;

            if ($locationId) {
                session(['wo_location_id' => $locationId]);
            }
        }

        return $locationId ? self::warehouseCode($locationId) : null;
    }

    private function presentCamera(CameraAlert $alert, array $config): array
    {
        return [
            'db_id'       => $alert->id,
            'type'        => $alert->type,
            'id'          => strtoupper($alert->type) . '-' . str_pad((string) $alert->id, 5, '0', STR_PAD_LEFT),
            'datetime'    => self::formatTime($alert->last_seen_at),
            'first_seen'  => self::formatTime($alert->first_seen_at),
            'occurrences' => $alert->occurrences,
            'warehouse'   => $alert->warehouse_name ?? $alert->warehouse_code,
            'device'      => $alert->device_label,
            'value'       => $alert->confidence === null ? '—' : number_format($alert->confidence, 2) . $config['unit'],
            'status'      => $alert->status,
            // Alerts without a stored image get the route too: it fetches the image on first view.
            'snapshot'    => in_array($alert->type, self::DEVICE_TYPES, true) ? null : ($alert->snapshot && str_starts_with($alert->snapshot, 'http')
                ? $alert->snapshot
                : route('alert.management.snapshot', $alert->id)),
            'remark'      => $alert->remark === null ? null : [
                'text' => $alert->remark,
                'by'   => $alert->remarkAuthor?->name ?? 'Unknown',
                'at'   => self::formatTime($alert->remark_at),
            ],
            'ro_remark'   => self::presentRoRemark($alert),
            'closed_at'   => self::formatTime($alert->closed_at),
        ];
    }

    private function presentSensor(SensorAlert $alert, array $config, SensorAlertService $service): array
    {
        $latest = $alert->actions->last();

        return [
            'db_id'              => $alert->id,
            'id'                 => strtoupper($alert->device_type) . '-' . str_pad((string) $alert->id, 5, '0', STR_PAD_LEFT),
            'device'             => $alert->device_label,
            'warehouse'          => $alert->warehouse_name ?? $alert->warehouse_code,
            'level'              => $alert->level,
            'status'             => $alert->status,
            'start_time'         => self::formatTime($alert->start_time),
            'max_reading'        => self::formatReading($alert->max_reading) . $config['unit'],
            'max_reading_at'     => self::formatTime($alert->max_reading_at),
            'last_reading'       => self::formatReading($alert->last_reading) . $config['unit'],
            'last_reading_at'    => self::formatTime($alert->last_reading_at),
            'closed_at'          => self::formatTime($alert->closed_at),
            'auto_closed'        => $alert->isClosed() && $alert->closed_by === null,
            'compartment_closed' => $alert->isClosed() ? false : $service->isFumigationPending($alert),
            'can_close'          => $service->closeBlockReason($alert) === null,
            'ro_remark'          => self::presentRoRemark($alert),
            'latest_action'      => $latest ? [
                'labels' => $service->labelsFor($alert->device_type, $latest->action_codes),
                'by'     => $latest->author?->name ?? 'Unknown',
                'at'     => self::formatTime($latest->created_at),
            ] : null,
        ];
    }

    private static function formatReading(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public static function formatTime($time): ?string
    {
        return $time?->copy()->timezone(CameraAlert::DISPLAY_TZ)->format('d M Y, h:i A');
    }
}
