<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\SackCountingService;
use App\Services\WarehouseIdMapService;
use App\Support\ReportDateRange;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class SackController extends Controller
{
    public function index(Request $request, SackCountingService $service)
    {
        $user         = auth()->user();
        $isWO         = $user->hasRole('warehouse_officer');
        $isRO         = $user->hasRole('region_officer');
        $isSuperAdmin = $user->hasRole('superadmin') || $user->hasRole('admin');

        $regionId    = $request->get('region_id');
        $warehouseId = $request->get('warehouse_id');
        // Current month by default, never in the future.
        [$fromDate, $toDate, $maxDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));

        // For WO: get region_id from session if not in request
        if ($isWO && !$regionId) {
            $regionId = session('wo_frs_region_id');
        }

        // For RO: resolve frs warehouse_id from NMS warehouse_id via DB
        if ($isRO && $warehouseId) {
            // Check if drill table sent sack_wh_name (FRS warehouse_id, not NMS)
            $roSackWhName = $request->get('sack_wh_name');
            if (!$roSackWhName) {
                $nmsWhId  = (int) $warehouseId;
                $roWhRow  = WarehouseIdMapService::byNmsId($nmsWhId);
                $frsWhId  = WarehouseIdMapService::frsWhId($nmsWhId);
                $frsRegId = WarehouseIdMapService::frsRegionId($nmsWhId);
                if ($frsWhId)  $warehouseId = $frsWhId;
                if ($frsRegId) $regionId    = $frsRegId;
            }
        }

        $roWhRow    = null;
        $roSackWhName = null; // direct warehouse name from drill table click
        $records    = collect();
        $totalCount = 0;

        if ($warehouseId) {

            // For WO without region_id, try to find it from the sack warehouses list
            if (!$regionId) {
                $whList   = Cache::get('sack_active_warehouses', []);
                $matched  = collect($whList)->firstWhere('warehouse_id', $warehouseId);
                $regionId = $matched['region_id'] ?? null;
            }

            $filters = array_filter([
                'region_id'    => $regionId,
                'warehouse_id' => $warehouseId,
                'from_date'    => $fromDate,
                'to_date'      => $toDate,
                'limit'        => 999999,
            ]);

            $response = $service->fetch($filters);
            $records  = collect(is_array($response) ? $response : ($response['logs'] ?? []));
            $records  = $records->filter(fn ($row) => !empty($row['DateTime_of_action']));

            // Skip warehouse name filter for WO and RO (already filtered by warehouse_id)
            if (!$isSuperAdmin && !$isWO && !$isRO) {
                $warehouseNames  = $user->getAccessibleWarehouseNames();
                $accessibleUpper = array_map(fn ($w) => strtoupper(trim($w)), $warehouseNames);
                $records = $records->filter(function ($row) use ($accessibleUpper) {
                    $warehouse = $row['warehouse_code'] ?? $row['warehouse_name'] ?? $row['warehouse'] ?? null;
                    if (!$warehouse) return false;
                    return in_array(strtoupper(trim($warehouse)), $accessibleUpper);
                });
            }

            // For RO with specific warehouse: filter by name since sack API ignores numeric warehouse_id
            if ($isRO && !empty($roWhRow->warehouse_name)) {
                $roWhName = strtoupper(trim($roWhRow->warehouse_name));
                $records = $records->filter(function ($row) use ($roWhName) {
                    $wh = strtoupper(trim($row['warehouse_code'] ?? $row['official_warehouse'] ?? $row['warehouse'] ?? ''));
                    return $wh === $roWhName;
                });
            }

            [$from, $to] = ReportDateRange::bounds($fromDate, $toDate);
            $records = $records->filter(function ($row) use ($from, $to) {
                try {
                    $dt = Carbon::parse($row['DateTime_of_action'])->setTimezone(ReportDateRange::TZ);
                    return $dt->between($from, $to);
                } catch (\Exception $e) { return false; }
            });

            $records = $records
                ->groupBy(function ($item) {
                    $date = Carbon::parse($item['DateTime_of_action'])->setTimezone('Asia/Kolkata')->format('Y-m-d');
                    return $date . '_' . ($item['region_name'] ?? '') . '_' . ($item['warehouse_code'] ?? '')
                        . '_' . ($item['godown_name'] ?? '') . '_' . ($item['compartment_name'] ?? '');
                })
                ->map(function ($group) {
                    $latest = $group->sortByDesc(fn ($item) => Carbon::parse($item['DateTime_of_action'])->timestamp)->first();
                    $dt     = Carbon::parse($latest['DateTime_of_action'])->setTimezone('Asia/Kolkata');

                    // Individual IN/OUT transactions for this day + compartment (oldest first)
                    $transactions = $group
                        ->sortBy(fn ($item) => Carbon::parse($item['DateTime_of_action'])->timestamp)
                        ->map(fn ($item) => [
                            'region'      => $item['region_name']      ?? $item['region']    ?? '-',
                            'warehouse'   => $item['warehouse_code']   ?? $item['warehouse'] ?? '-',
                            'godown'      => $item['godown_name']      ?? '-',
                            'compartment' => $item['compartment_name'] ?? '-',
                            'action'      => $item['action_taken']     ?? $item['Action_taken'] ?? '-',
                            'bags'        => (int) ($item['number_of_bags'] ?? $item['Number_Of_Bag'] ?? 0),
                            'datetime'    => Carbon::parse($item['DateTime_of_action'])->setTimezone('Asia/Kolkata')->format('d-m-Y h:i:s A'),
                        ])
                        ->values()
                        ->all();

                    return [
                        'transactions'  => $transactions,
                        'date'          => $dt->format('d-m-Y'),
                        'timestamp'     => $dt->timestamp,
                        'region'        => $latest['region_name']      ?? '-',
                        'warehouse'     => $latest['warehouse_code']   ?? '-',
                        'camera_label'  => $latest['camera_label']     ?? '-',
                        'godown'        => $latest['godown_name']      ?? '-',
                        'compartment'   => $latest['compartment_name'] ?? '-',
                        'Day_Total_In'  => $latest['Day_Total_In']     ?? 0,
                        'Day_Total_Out' => $latest['Day_Total_Out']    ?? 0,
                    ];
                })
                ->sortByDesc('timestamp')
                ->values();

            $totalCount = $records->count();
        }

        return view('iot.sack', [
            'records'  => $records,
            'total'    => $totalCount,
            'fromDate' => $fromDate,
            'toDate'   => $toDate,
            'maxDate'  => $maxDate,
        ]);
    }

    /**
     * GET /api/sack/region-summary
     */
    public function regionSummary()
    {
        try {
            $data = Cache::remember('sack_region_count_with_wh', 300, function () {
                $url = config('external-apis.sack_region_count', 'https://frsbag.cwcnewiot.in/sack/region-sack-count');
                $response = Http::timeout(15)->withoutVerifying()->withHeaders(['Accept' => 'application/json'])->get($url);
                if (!$response->successful()) {
                    Log::warning('Sack region count failed', ['status' => $response->status()]);
                    return [];
                }
                $raw = $response->json();
                if (!is_array($raw)) return [];
                $merged = [];
                foreach ($raw as $row) {
                    $name = trim($row['region'] ?? '');
                    if (!$name || in_array($name, ['Default_Region', 'gh'])) continue;
                    $key = strtoupper($name);
                    if (!isset($merged[$key])) {
                        $merged[$key] = [
                            'region'         => $key,
                            'region_id'      => $row['region_id'] ?? null,
                            'total_in_bags'  => (int) ($row['total_in_bags']  ?? 0),
                            'total_out_bags' => (int) ($row['total_out_bags'] ?? 0),
                            'net_bags'       => (int) ($row['net_bags']       ?? 0),
                            'last_action_at' => $row['last_action_at']        ?? null,
                            'warehouses'     => $row['warehouses']            ?? [],
                        ];
                    } else {
                        $merged[$key]['total_in_bags']  += (int) ($row['total_in_bags']  ?? 0);
                        $merged[$key]['total_out_bags'] += (int) ($row['total_out_bags'] ?? 0);
                        $merged[$key]['net_bags']       += (int) ($row['net_bags']       ?? 0);
                        $existing = $merged[$key]['warehouses'] ?? [];
                        $incoming = $row['warehouses'] ?? [];
                        $merged[$key]['warehouses'] = array_merge($existing, $incoming);
                        $existingTs = $merged[$key]['last_action_at'];
                        $incomingTs = $row['last_action_at'] ?? null;
                        if ($incomingTs && (!$existingTs || $incomingTs > $existingTs)) {
                            $merged[$key]['last_action_at'] = $incomingTs;
                        }
                    }
                }
                $result = array_values($merged);
                usort($result, fn ($a, $b) => ($b['total_in_bags'] + $b['total_out_bags']) - ($a['total_in_bags'] + $a['total_out_bags']));
                Log::info('Sack region summary loaded', ['regions' => count($result)]);
                return $result;
            });
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            Log::error('Sack region summary error', ['message' => $e->getMessage()]);
            return response()->json(['success' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
    }

    public function regions(): \Illuminate\Http\JsonResponse
    {
        $regions = Cache::remember('sack_active_regions', 300, function () {
            $url = config('external-apis.sack_region_count', 'https://frsbag.cwcnewiot.in/sack/region-sack-count');
            $response = Http::timeout(15)->withoutVerifying()->get($url);
            if (!$response->successful()) return [];
            $raw = $response->json();
            if (!is_array($raw)) return [];
            return collect($raw)
                ->filter(fn($r) => !empty($r['region']) && !in_array($r['region'], ['Default_Region', 'gh']))
                ->filter(fn($r) => ($r['total_in_bags'] ?? 0) + ($r['total_out_bags'] ?? 0) > 0)
                ->map(fn($r) => ['id' => $r['region_id'] ?? null, 'region_id' => $r['region_id'] ?? null, 'region_name' => $r['region'], 'name' => $r['region']])
                ->values()->toArray();
        });
        return response()->json($regions);
    }

    public function warehouses(): \Illuminate\Http\JsonResponse
    {
        $warehouses = Cache::remember('sack_active_warehouses', 300, function () {
            $url = config('external-apis.sack_region_count', 'https://frsbag.cwcnewiot.in/sack/region-sack-count');
            $response = Http::timeout(15)->withoutVerifying()->get($url);
            if (!$response->successful()) return [];
            $raw = $response->json();
            if (!is_array($raw)) return [];
            $result = [];
            foreach ($raw as $region) {
                foreach ($region['warehouses'] ?? [] as $wh) {
                    if (($wh['total_in_bags'] ?? 0) + ($wh['total_out_bags'] ?? 0) == 0) continue;
                    $result[] = [
                        'id'             => $wh['warehouse_id'],
                        'warehouse_id'   => $wh['warehouse_id'],
                        'warehouse_name' => $wh['warehouse_name'],
                        'name'           => $wh['warehouse_name'],
                        'region_id'      => $region['region_id'] ?? null,
                        'region_name'    => $region['region']    ?? null,
                    ];
                }
            }
            return $result;
        });
        return response()->json($warehouses);
    }
}
