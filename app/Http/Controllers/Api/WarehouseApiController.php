<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AlertManagementController;
use App\Http\Controllers\Controller;
use App\Models\CameraAlert;
use App\Models\SensorAlert;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Warehouse-wise read APIs (Sanctum bearer token).
 *
 *   GET /api/sensor-alerts    open CO2 / PH3 alerts          ?warehouse_id= ?type=co2|ph3
 *   GET /api/camera-alerts    open fire / smoke / rodent     ?warehouse_id= ?type=fire|smoke|rodent
 *   GET /api/sensor-devices   every CO2 / PH3 sensor         ?warehouse_id= ?type=co2|ph3
 *   GET /api/devices          NVRs (with cameras), BTS, Workstations   ?warehouse_id=
 *
 * Same meaning as the Alert Management pages, so counts match them:
 *   open camera alert = status "Pending" (the Pending card / header bell)
 *   open sensor alert = status "open"    (the Open card / header bell)
 *   both limited to config('alerts.show_from'), like the pages.
 * Online / offline = the status the source systems report (NMS for NVR / BTS / Workstation /
 * cameras, the CO2/PH3 master for sensors), as on the dashboard.
 *
 * warehouse_id is the warehouse code the alerts use (location 70 = "WH070").
 * A user only gets the warehouses Alert Management shows them
 * (AlertManagementController::visibleWarehouseCodes(): officer = own, RO = region, admin = all).
 *
 * Every source is read in bulk (one DB query / parallel page fetches), never per warehouse.
 */
class WarehouseApiController extends Controller
{
    private const CACHE_SECONDS = 60;
    private const NMS_TYPES = ['nvrs' => 'NVR', 'bts' => 'BTS', 'workstations' => 'Workstation'];

    public function sensorAlerts(Request $request): JsonResponse
    {
        $type = $this->typeFilter($request, [SensorAlert::TYPE_CO2, SensorAlert::TYPE_PH3]);
        [$codes, $only] = $this->scope($request);

        $alerts = SensorAlert::query()
            ->where('status', SensorAlert::STATUS_OPEN)
            ->tap(fn ($q) => AlertManagementController::overdueForRegion($q))
            ->when($type, fn ($q) => $q->where('device_type', $type))
            ->when($codes !== null, fn ($q) => $q->whereIn('warehouse_code', $codes))
            ->when($only, fn ($q) => $q->where('warehouse_code', $only))
            ->when($this->showFrom(), fn ($q, $from) => $q->where('last_reading_at', '>=', $from))
            ->orderBy('start_time')
            ->get(['id', 'device_type', 'warehouse_code', 'warehouse_name', 'sensor_device_id', 'device_label', 'start_time']);

        return $this->respond($alerts->map(fn (SensorAlert $a) => [
            '_code' => $a->warehouse_code,
            '_name' => $a->warehouse_name,
            'alert_id'    => $a->id,
            'alert_type'  => $a->device_type,
            'opened_at'   => $a->start_time?->toIso8601String(),
            'device_id'   => $a->sensor_device_id,
            'device_name' => $a->device_label,
        ]), ['type' => $type, 'open_means' => 'status = open']);
    }

    public function cameraAlerts(Request $request): JsonResponse
    {
        $type = $this->typeFilter($request, ['fire', 'smoke', 'rodent']);
        [$codes, $only] = $this->scope($request);

        $alerts = CameraAlert::query()
            ->whereIn('type', $type ? [$type] : ['fire', 'smoke', 'rodent'])
            ->where('status', CameraAlert::STATUS_PENDING)
            ->tap(fn ($q) => AlertManagementController::overdueForRegion($q))
            ->when($codes !== null, fn ($q) => $q->whereIn('warehouse_code', $codes))
            ->when($only, fn ($q) => $q->where('warehouse_code', $only))
            ->when($this->showFrom(), fn ($q, $from) => $q->where('last_seen_at', '>=', $from))
            ->orderBy('first_seen_at')
            ->get(['id', 'type', 'warehouse_code', 'warehouse_name', 'device_key', 'device_label', 'first_seen_at']);

        return $this->respond($alerts->map(fn (CameraAlert $a) => [
            '_code' => $a->warehouse_code,
            '_name' => $a->warehouse_name,
            'alert_id'    => $a->id,
            'alert_type'  => $a->type,
            'opened_at'   => $a->first_seen_at?->toIso8601String(),
            'device_id'   => $a->device_key,
            'device_name' => $a->device_label,
        ]), ['type' => $type, 'open_means' => 'status = Pending']);
    }

    /**
     * Every open alert, all types together, warehouse wise:
     * fire / smoke / rodent / co2 / ph3 and device alerts (nvr / bts / workstation / co2_sensor / ph3_sensor).
     * Each warehouse has its total, a count per type, and the alerts.  ?warehouse_id= ?type=
     * Open = what Alert Management counts as open (camera_alerts "Pending", sensor_alerts "open").
     */
    public function openAlerts(Request $request): JsonResponse
    {
        $cameraTypes = array_merge(['fire', 'smoke', 'rodent'], AlertManagementController::DEVICE_TYPES);
        $sensorTypes = [SensorAlert::TYPE_CO2, SensorAlert::TYPE_PH3];
        $type = $this->typeFilter($request, array_merge($cameraTypes, $sensorTypes));
        [$codes, $only] = $this->scope($request);
        $from = $this->showFrom();

        $camera = !$type || in_array($type, $cameraTypes, true)
            ? CameraAlert::query()
                ->whereIn('type', $type ? [$type] : $cameraTypes)
                ->where('status', CameraAlert::STATUS_PENDING)
                ->tap(fn ($q) => AlertManagementController::overdueForRegion($q))
                ->when($codes !== null, fn ($q) => $q->whereIn('warehouse_code', $codes))
                ->when($only, fn ($q) => $q->where('warehouse_code', $only))
                ->when($from, fn ($q, $f) => $q->where('last_seen_at', '>=', $f))
                ->get(['id', 'type', 'warehouse_code', 'warehouse_name', 'device_key', 'device_label', 'first_seen_at'])
                ->map(fn (CameraAlert $a) => [
                    '_code' => $a->warehouse_code, '_name' => $a->warehouse_name,
                    'alert_id' => $a->id, 'alert_type' => $a->type,
                    'opened_at' => $a->first_seen_at?->toIso8601String(),
                    'device_id' => $a->device_key, 'device_name' => $a->device_label,
                ])
            : collect();

        $sensor = !$type || in_array($type, $sensorTypes, true)
            ? SensorAlert::query()
                ->where('status', SensorAlert::STATUS_OPEN)
                ->tap(fn ($q) => AlertManagementController::overdueForRegion($q))
                ->when($type, fn ($q) => $q->where('device_type', $type))
                ->when($codes !== null, fn ($q) => $q->whereIn('warehouse_code', $codes))
                ->when($only, fn ($q) => $q->where('warehouse_code', $only))
                ->when($from, fn ($q, $f) => $q->where('last_reading_at', '>=', $f))
                ->get(['id', 'device_type', 'warehouse_code', 'warehouse_name', 'sensor_device_id', 'device_label', 'start_time'])
                ->map(fn (SensorAlert $a) => [
                    '_code' => $a->warehouse_code, '_name' => $a->warehouse_name,
                    'alert_id' => $a->id, 'alert_type' => $a->device_type,
                    'opened_at' => $a->start_time?->toIso8601String(),
                    'device_id' => $a->sensor_device_id, 'device_name' => $a->device_label,
                ])
            : collect();

        $all = $camera->concat($sensor)->sortByDesc('opened_at')->values();

        $response = $this->respond($all, ['type' => $type], fn (Collection $items) => [
            'by_type' => $items->countBy('alert_type')->sortKeys()->all(),
        ]);
        $payload = $response->getData(true);
        $payload['by_type'] = $all->countBy('alert_type')->sortKeys()->all();

        return response()->json($payload);
    }

    public function sensorDevices(Request $request): JsonResponse
    {
        $type = $this->typeFilter($request, ['co2', 'ph3']);
        [$codes, $only] = $this->scope($request);

        try {
            $sensors = $this->sensorFeed();
        } catch (\Throwable $e) {
            return $this->upstreamError('CO2/PH3 master', $e);
        }

        $items = collect($sensors)
            ->filter(fn ($s) => !empty($s['warehouseCode']))
            ->filter(fn ($s) => !$type || strtolower((string) ($s['type'] ?? '')) === $type)
            ->filter(fn ($s) => $this->allowed($s['warehouseCode'], $codes, $only))
            ->map(fn ($s) => [
                '_code' => $s['warehouseCode'],
                '_name' => $s['warehouse'] ?? null,
                'device_id'   => (string) ($s['code'] ?? $s['id'] ?? ''),
                'device_name' => trim(($s['name'] ?? '') . (empty($s['location']) ? '' : ' (' . $s['location'] . ')')),
                'device_type' => strtolower((string) ($s['type'] ?? '')),
                'status'      => strtolower((string) ($s['status'] ?? '')) === 'online' ? 'online' : 'offline',
            ]);

        return $this->respond($items, ['type' => $type], fn (Collection $list) => [
            'online'  => $list->where('status', 'online')->count(),
            'offline' => $list->where('status', 'offline')->count(),
        ]);
    }

    public function devices(Request $request): JsonResponse
    {
        [$codes, $only] = $this->scope($request);

        try {
            [$devices, $cameras] = $this->nmsFeed();
        } catch (\Throwable $e) {
            return $this->upstreamError('NMS', $e);
        }
        $whCode = $this->nmsWarehouseCodes();

        // Cameras grouped by NVR id, built once (no per-NVR lookups).
        $byNvr = [];
        foreach ($cameras as $c) {
            $byNvr[(int) ($c['nvr_id'] ?? 0)][] = [
                'camera_name' => $c['camera_name'] ?? null,
                'channel'     => $c['channel'] ?? null,
                'status'      => strtolower((string) ($c['status'] ?? '')) === 'online' ? 'online' : 'offline',
            ];
        }

        $groups = [];
        foreach ($devices as $key => $list) {
            foreach ($list as $d) {
                $code = $whCode($d);
                if (!$this->allowed($code, $codes, $only)) {
                    continue;
                }
                $g = &$groups[$code];
                $g ??= ['warehouse_id' => $code, 'warehouse_name' => $d['warehouse_name'] ?? null, 'nvrs' => [], 'bts' => [], 'workstations' => []];
                $item = [
                    'device_id'   => $d['device_id'] ?? null,
                    'device_name' => $d['name'] ?? null,
                    'ip'          => $d['ip'] ?? null,
                    'status'      => strtolower((string) ($d['status'] ?? '')) === 'online' ? 'online' : 'offline',
                    'last_polled' => $d['last_polled'] ?? null,
                ];
                if ($key === 'nvrs') {
                    $cams = $byNvr[(int) ($d['device_id'] ?? 0)] ?? [];
                    $item['cameras_total']   = count($cams);
                    $item['cameras_offline'] = count(array_filter($cams, fn ($c) => $c['status'] === 'offline'));
                    $item['cameras'] = $cams;
                }
                $g[$key][] = $item;
                unset($g);
            }
        }

        $data = collect($groups)->map(function ($g) {
            $all = array_merge($g['nvrs'], $g['bts'], $g['workstations']);
            return ['warehouse_id' => $g['warehouse_id'], 'warehouse_name' => $g['warehouse_name'],
                    'count' => count($all),
                    'offline' => count(array_filter($all, fn ($d) => $d['status'] === 'offline'))]
                + array_intersect_key($g, array_flip(['nvrs', 'bts', 'workstations']));
        })->sortBy(fn ($g) => strtoupper((string) ($g['warehouse_name'] ?? $g['warehouse_id'])))->values();

        return response()->json([
            'status'      => true,
            'generated_at' => now()->toIso8601String(),
            'warehouses'  => $data->count(),
            'total'       => $data->sum('count'),
            'data'        => $data,
        ]);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /**
     * Groups rows (with _code / _name) by warehouse, sorted by name.
     * @param \Closure|null $extra extra per-warehouse fields from its items
     */
    private function respond(Collection $rows, array $filters, ?\Closure $extra = null): JsonResponse
    {
        $data = $rows->groupBy('_code')->map(function (Collection $items, $code) use ($extra) {
            $clean = $items->map(fn ($i) => array_diff_key($i, ['_code' => 1, '_name' => 1]))->values();

            return ['warehouse_id' => $code, 'warehouse_name' => $items->pluck('_name')->filter()->first(), 'count' => $items->count()]
                + ($extra ? $extra($clean) : [])
                + ['items' => $clean];
        })->sortBy(fn ($g) => strtoupper((string) ($g['warehouse_name'] ?? $g['warehouse_id'])))->values();

        return response()->json([
            'status'       => true,
            'generated_at' => now()->toIso8601String(),
            'filters'      => array_filter($filters + ['warehouse_id' => request('warehouse_id')]),
            'warehouses'   => $data->count(),
            'total'        => $data->sum('count'),
            'data'         => $data,
        ]);
    }

    /** @return array{0: ?array, 1: ?string} [allowed codes (null = all), ?warehouse_id filter] */
    private function scope(Request $request): array
    {
        $codes = AlertManagementController::visibleWarehouseCodes();
        $only = $request->query('warehouse_id');
        $only = is_string($only) && $only !== '' ? strtoupper(trim($only)) : null;
        if ($only !== null && $codes !== null && !in_array($only, $codes, true)) {
            abort(response()->json(['status' => false, 'message' => 'You do not have access to this warehouse.'], 403));
        }

        return [$codes, $only];
    }

    private function allowed(?string $code, ?array $codes, ?string $only): bool
    {
        return $code !== null && $code !== ''
            && ($codes === null || in_array($code, $codes, true))
            && ($only === null || $code === $only);
    }

    private function typeFilter(Request $request, array $types): ?string
    {
        $type = $request->query('type');
        if ($type === null || $type === '') {
            return null;
        }
        $type = strtolower((string) $type);
        if (!in_array($type, $types, true)) {
            abort(response()->json(['status' => false, 'message' => 'type must be one of: ' . implode(', ', $types)], 422));
        }

        return $type;
    }

    /** Same cut-off as Alert Management (config alerts.show_from, IST date). */
    private function showFrom(): ?Carbon
    {
        $from = config('alerts.show_from');

        return $from ? Carbon::parse($from, CameraAlert::DISPLAY_TZ)->startOfDay()->utc() : null;
    }

    /** Every CO2 / PH3 sensor (all pages fetched in parallel), cached briefly. */
    private function sensorFeed(): array
    {
        return Cache::remember('api:sensor-devices', self::CACHE_SECONDS, function () {
            $url = rtrim(config('external-apis.master_alerts'), '/') . '/devices';
            // 200, not 500: with pageSize 500 the upstream pages overlap (duplicates, ~370 sensors never returned).
            $size = 200;
            $first = Http::timeout(30)->get($url, ['pageNumber' => 1, 'pageSize' => $size])->throw()->json();
            $rows = $first['data'] ?? [];
            $pages = (int) ($first['totalPages'] ?? 1);
            if ($pages > 1) {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn ($p) => $pool->timeout(30)->get($url, ['pageNumber' => $p, 'pageSize' => $size]),
                    range(2, $pages)
                ));
                foreach ($responses as $r) {
                    if (!$r instanceof \Illuminate\Http\Client\Response || !$r->successful()) {
                        throw new \RuntimeException('a sensor page failed');
                    }
                    array_push($rows, ...($r->json('data') ?? []));
                }
            }

            // One row per sensor, even if pages overlap again.
            return array_values(collect($rows)->keyBy(fn ($s) => $s['code'] ?? $s['id'] ?? spl_object_id((object) $s))->all());
        });
    }

    /** @return array{0: array<string, array>, 1: array} [nvrs/bts/workstations => devices, cameras] */
    private function nmsFeed(): array
    {
        return Cache::remember('api:nms-devices', self::CACHE_SECONDS, function () {
            $base = rtrim(config('external-apis.nms_base', config('apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1')), '/');
            $http = fn () => Http::timeout(60)->withoutVerifying();

            // Page 1 of each type, plus the full camera list, in parallel.
            $first = Http::pool(fn (Pool $pool) => array_merge(
                array_map(fn ($type) => $pool->as($type)->timeout(60)->withoutVerifying()->get("$base/devices", ['type' => $type, 'page' => 1]), self::NMS_TYPES),
                [$pool->as('cameras')->timeout(120)->withoutVerifying()->get("$base/cameras")]
            ));
            foreach ($first as $name => $r) {
                if (!$r instanceof \Illuminate\Http\Client\Response || !$r->successful()) {
                    throw new \RuntimeException("NMS {$name} failed");
                }
            }

            $devices = [];
            $more = [];
            foreach (self::NMS_TYPES as $key => $type) {
                $devices[$key] = $first[$type]->json('data') ?? [];
                for ($p = 2; $p <= (int) $first[$type]->json('meta.last_page', 1); $p++) {
                    $more[] = [$key, $type, $p];
                }
            }
            if ($more) {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn ($m) => $pool->timeout(60)->withoutVerifying()->get("$base/devices", ['type' => $m[1], 'page' => $m[2]]), $more));
                foreach ($responses as $i => $r) {
                    if (!$r instanceof \Illuminate\Http\Client\Response || !$r->successful()) {
                        throw new \RuntimeException('NMS device page failed');
                    }
                    array_push($devices[$more[$i][0]], ...($r->json('data') ?? []));
                }
            }
            // Keep only the requested type (the API may ignore the filter).
            foreach (self::NMS_TYPES as $key => $type) {
                $devices[$key] = array_values(array_filter($devices[$key], fn ($d) => strcasecmp((string) ($d['type'] ?? $type), $type) === 0));
            }

            return [$devices, $first['cameras']->json('data') ?? []];
        });
    }

    /**
     * NMS device -> warehouse code used by alerts (WH070). From warehouse_id_maps (nms_id -> location_id);
     * if a warehouse is not mapped there, from the CWC code the sensor master pairs with its WH code.
     */
    private function nmsWarehouseCodes(): \Closure
    {
        $byNms = DB::table('warehouse_id_maps')->whereNotNull('location_id')->pluck('location_id', 'nms_id')
            ->map(fn ($loc) => 'WH' . str_pad((string) $loc, 3, '0', STR_PAD_LEFT))->all();
        $byCwc = null;

        return function (array $d) use ($byNms, &$byCwc) {
            $nmsId = (int) ($d['warehouse_id'] ?? 0);
            if (isset($byNms[$nmsId])) {
                return $byNms[$nmsId];
            }
            if ($byCwc === null) {
                try {
                    $byCwc = collect($this->sensorFeed())->filter(fn ($s) => !empty($s['cwcCode']) && !empty($s['warehouseCode']))
                        ->pluck('warehouseCode', 'cwcCode')->all();
                } catch (\Throwable) {
                    $byCwc = [];
                }
            }
            $cwc = (string) ($d['warehouse_code'] ?? '');

            return $byCwc[$cwc] ?? ($nmsId ? 'NMS-' . $nmsId : null);
        };
    }

    /**
     * CWC code lookups for alerts: ['wh' => [WH070 => cwc], 'name' => [NORMALISED NAME => cwc]].
     * Sources: sensor master feed (WH code <-> CWC code), then NMS warehouses (warehouse_code there is
     * the CWC code) joined to warehouse_id_maps (nms_id -> location_id -> WH code), and NMS names as the
     * last fallback. Any source that is down is skipped, so callers can still answer.
     */
    public function cwcCodeMap(): array
    {
        $byWh = [];
        try {
            foreach ($this->sensorFeed() as $s) {
                if (!empty($s['cwcCode']) && !empty($s['warehouseCode'])) {
                    $byWh[strtoupper((string) $s['warehouseCode'])] = (string) $s['cwcCode'];
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $byName = [];
        $nms = collect(app(\App\Services\NmsService::class)->getWarehouses())
            ->filter(fn ($w) => is_array($w) && !empty($w['warehouse_code']));
        if ($nms->isNotEmpty()) {
            $loc = DB::table('warehouse_id_maps')->whereNotNull('location_id')->pluck('location_id', 'nms_id');
            foreach ($nms as $w) {
                $cwc = (string) $w['warehouse_code'];
                if (isset($loc[$w['warehouse_id'] ?? null])) {
                    $byWh['WH' . str_pad((string) $loc[$w['warehouse_id']], 3, '0', STR_PAD_LEFT)] ??= $cwc;
                }
                if (!empty($w['warehouse_name'])) {
                    $byName[self::normName($w['warehouse_name'])] = $cwc;
                }
            }
        }

        return ['wh' => $byWh, 'name' => $byName];
    }

    public static function normName(?string $name): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $name));
    }

    private function upstreamError(string $source, \Throwable $e): JsonResponse
    {
        report($e);

        return response()->json(['status' => false, 'message' => "{$source} is not reachable right now. Try again shortly."], 502);
    }
}
