<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\LynkitWarehouseService;

class NmsPagesController extends Controller
{
    private string $nmsBase;

    public function __construct()
    {
        $this->nmsBase = config('external-apis.nms_base',
            config('apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1'));
    }

    public function dashboard()
    {
        return view('nms.dashboard', ['nmsBase' => $this->nmsBase]);
    }

    public function warehouses()
    {
        return view('nms.warehouses', [
            'nmsBase'        => $this->nmsBase,
            'nmsPrimaryBase' => config('external-apis.nms_primary_base', 'https://cwcnms.in:82/api/nms/v1'),
        ]);
    }

    public function regions()
    {
        return view('nms.regions', ['nmsBase' => $this->nmsBase]);
    }

    public function regionDetail(string $region)
    {
        // Build IoT ID map: nms_warehouse_id -> iot_location_id from DB (cache-independent)
        $iotIdMap = [];
        try {
            $rows = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                ->where(function($q) use ($region) {
                    $q->where('region_name', $region)
                      ->orWhere('region_name', strtoupper($region));
                })
                ->whereNotNull('location_id')
                ->get(['nms_id', 'location_id']);

            foreach ($rows as $row) {
                $iotIdMap[$row->nms_id] = $row->location_id;
            }
        } catch (\Exception $e) {}

        return view('nms.region-detail', [
            'nmsBase'  => $this->nmsBase,
            'region'   => $region,
            'iotIdMap' => (object) $iotIdMap,
            'iotBase'  => 'https://co2ph3master.agiletech.net.in/api',
        ]);
    }

    public function warehouseDetail($id)
    {
        return view('nms.warehouse-detail', [
            'nmsBase'        => $this->nmsBase,
            'nmsPrimaryBase' => config('external-apis.nms_primary_base', 'https://cwcnms.in:82/api/nms/v1'),
            'warehouseId'    => $id,
        ]);
    }

    public function map()
    {
        return view('nms.map', ['nmsBase' => $this->nmsBase]);
    }

    public function pollHistory()
    {
        return view('nms.poll_history', ['nmsBase' => $this->nmsBase]);
    }

    public function apiMonitor(): \Illuminate\View\View
    {
        return view('nms.api-monitor', [
            'nmsBase'  => $this->nmsBase,
            'frsBase'  => config('external-apis.frs_base',  'https://frsbag.cwcnewiot.in'),
            'sackBase' => config('external-apis.sack_base', 'https://frsbag.cwcnewiot.in'),
            'iotBase'  => config('external-apis.iot_base',  'https://co2ph3master.ajeevi.in'),
        ]);
    }

    public function warehouseIot(Request $request, $id)
    {
        $service      = app(\App\Services\GasAlertService::class);
        $deviceTypeId = (int) $request->get('deviceTypeId', 30000);
        $page         = max(1, (int) $request->get('page', 1));
        $pageSize     = 20;

        // Use /devices/{nms_id} — returns latest reading per device only
        $all     = [];
        $apiPage = 1;
        do {
            $response = $service->fetchByWarehouse((int) $id, [
                'pageNumber' => $apiPage,
                'pageSize'   => 100,
            ]);
            $batch   = $response['data'] ?? [];
            $all     = array_merge($all, $batch);
            $apiPage++;
        } while (count($batch) >= 100 && $apiPage <= 10);

        // Filter by deviceTypeId client-side
        $typeLabel = $deviceTypeId === 30001 ? 'PH3' : 'CO2';
        $filtered  = array_values(array_filter($all, fn($d) => strtoupper($d['deviceType'] ?? '') === $typeLabel));

        $total     = count($filtered);
        $paginated = array_slice($filtered, ($page - 1) * $pageSize, $pageSize);

        return response()->json([
            'alerts'       => $paginated,
            'totalRecords' => $total,
            'totalPages'   => (int) ceil($total / $pageSize),
            'page'         => $page,
        ]);
    }

    /**
     * Historical CO2/PH3 readings for the warehouse-detail Gas History popup
     * (godown/compartment hourly breakdown). Bucketing and rendering happen
     * client-side in the blade — this just returns the flat reading list.
     */
    public function warehouseIotHistory(Request $request, $id)
    {
        $deviceTypeId = (int) $request->get('deviceTypeId', \App\Services\GasAlertService::DEVICE_CO2);
        $deviceTypeId = in_array($deviceTypeId, [
            \App\Services\GasAlertService::DEVICE_CO2,
            \App\Services\GasAlertService::DEVICE_PH3,
        ], true) ? $deviceTypeId : \App\Services\GasAlertService::DEVICE_CO2;

        $days     = min(90, max(1, (int) $request->get('days', 7)));
        $toDate   = now()->toDateString();
        $fromDate = now()->subDays($days - 1)->toDateString();

        $readings = app(\App\Services\GasAlertService::class)
            ->fetchHistoryByWarehouse((int) $id, $deviceTypeId, $fromDate, $toDate);

        return response()->json([
            'data'         => $readings,
            'fromDate'     => $fromDate,
            'toDate'       => $toDate,
            'deviceTypeId' => $deviceTypeId,
            'message'      => $readings === []
                ? 'The sensor provider returned no numeric historical readings for this period.'
                : null,
        ]);
    }

    // ── Lynkit: Gate & Weighbridge Activity ─────────────────────────


/**

* Hamesha AAJ ki date ka data, fixed warehouse_id = 154 ke liye

* lynkit se gate & weighbridge activity series fetch karta hai.

* (WarehouseController ke andar rakho)

*/

public function getGateWbActivityToday(Request $request, $id = null)
{
    $user = auth()->user();

    if ($user && $user->hasRole('warehouse_officer')) {
        $lynkId = session('wo_lynk_id');
    } else {
        $id = $id ?? $request->query('warehouse_id');
        $lynkId = DB::table('warehouse_id_maps')->where('nms_id', $id)->value('lynk_id');
    }

    if (!$lynkId) {
        return response()->json([
            'success' => false,
            'message' => 'lynk_id not found.',
        ], 400);
    }

    $today = now()->format('Y-m-d');

    $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'secret_key'   => env('LYNKIT_SECRET_KEY'),
        ])
        ->post('https://cwcunified.lynkit.in/api/warehouses/gate-wb-activity-series', [
            'start_date'   => $today,
            'end_date'     => $today,
            'warehouse_id' => $lynkId,
        ]);

    if (!$response->successful()) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch gate and weighbridge activity series',
            'status'  => $response->status(),
        ], 502);
    }

    $data = $response->json();

    return response()->json([
        'success' => true,
        'data'    => $data['data'] ?? null,
    ]);
}


    // ── Lynkit: Smart Lock Activity ──────────────────────────────────
    public function getSmartLockActivityToday(Request $request, $id = null)
    {
        $user = auth()->user();

        if ($user && $user->hasRole('warehouse_officer')) {
            $lynkId = session('wo_lynk_id');
        } else {
            $id = $id ?? $request->query('warehouse_id');
            $lynkId = DB::table('warehouse_id_maps')->where('nms_id', $id)->value('lynk_id');
        }

        if (!$lynkId) {
            return response()->json([
                'success' => false,
                'message' => 'lynk_id not found.',
            ], 400);
        }

        $today = now()->format('Y-m-d');

        $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'secret_key'   => env('LYNKIT_SECRET_KEY'),
            ])
            ->post('https://betacwcuniversal.lynkit.in/api/warehouses/smart-lock-activity-series', [
                'start_date'   => $today,
                'end_date'     => $today,
                'warehouse_id' => $lynkId,
            ]);

        if (!$response->successful()) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch smart lock activity series',
                'status'  => $response->status(),
            ], 502);
        }

        $data = $response->json();

        return response()->json([
            'success' => true,
            'data'    => $data['data'] ?? null,
        ]);
    }

    /**
     * Gate & Weighbridge activity for the warehouse-detail page's Gate/
     * Weighbridge KPI tiles (fetch()'d from the blade as
     * /nms/warehouses/{id}/gate-wb-activity — no query params sent, so this
     * always defaults to today, same as getGateWbActivityToday above).
     *
     * Kept separate from getGateWbActivityToday(): that one is used by
     * /gate-wb-activity/today, returns {success, data, message}, and reads
     * the warehouse id from session/query for the warehouse_officer role.
     * The blade JS here always sends the id via the route and expects
     * {error, data, message} instead — reshaping this method's response to
     * match getGateWbActivityToday's shape would break that older caller.
     */
    public function warehouseGateWbActivity(Request $request, $id)
    {
        $lynkId = DB::table('warehouse_id_maps')->where('nms_id', $id)->value('lynk_id');

        if (!$lynkId) {
            return response()->json([
                'error'   => true,
                'message' => 'lynk_id not found for this warehouse.',
            ]);
        }

        $startDate = $request->get('start_date') ?? now()->format('Y-m-d');
        $endDate   = $request->get('end_date') ?? $startDate;

        $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'secret_key'   => env('LYNKIT_SECRET_KEY'),
            ])
            ->post('https://cwcunified.lynkit.in/api/warehouses/gate-wb-activity-series', [
                'start_date'   => $startDate,
                'end_date'     => $endDate,
                'warehouse_id' => $lynkId,
            ]);

        if (!$response->successful()) {
            return response()->json([
                'error'   => true,
                'message' => 'Failed to fetch gate and weighbridge activity series',
                'status'  => $response->status(),
            ]);
        }

        return response()->json([
            'error' => false,
            'data'  => $response->json('data'),
        ]);
    }

    /**
     * Smart Lock activity for the warehouse-detail page's Smart Lock KPI
     * tile. Same rationale as warehouseGateWbActivity() above — kept
     * separate from getSmartLockActivityToday() so as not to change that
     * older endpoint's response shape or id-resolution behavior.
     */
    public function warehouseSmartLockActivity(Request $request, $id)
    {
        $lynkId = DB::table('warehouse_id_maps')->where('nms_id', $id)->value('lynk_id');

        if (!$lynkId) {
            return response()->json([
                'error'   => true,
                'message' => 'lynk_id not found for this warehouse.',
            ]);
        }

        $startDate = $request->get('start_date') ?? now()->format('Y-m-d');
        $endDate   = $request->get('end_date') ?? $startDate;

        $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'secret_key'   => env('LYNKIT_SECRET_KEY'),
            ])
            ->post('https://betacwcuniversal.lynkit.in/api/warehouses/smart-lock-activity-series', [
                'start_date'   => $startDate,
                'end_date'     => $endDate,
                'warehouse_id' => $lynkId,
            ]);

        if (!$response->successful()) {
            return response()->json([
                'error'   => true,
                'message' => 'Failed to fetch smart lock activity series',
                'status'  => $response->status(),
            ]);
        }

        return response()->json([
            'error' => false,
            'data'  => $response->json('data'),
        ]);
    }
}