<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\FrsService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class FrsController extends Controller
{
    public function index(Request $request, FrsService $service)
    {
        $user         = auth()->user();
        $isWO         = $user->hasRole('warehouse_officer');
        $isRO         = $user->isRegionOfficer();
        if ($isRO) { $user->ensureRegionSession(); }
        $isSuperAdmin = $user->hasRole('superadmin') || $user->hasRole('admin');

        $regionId    = $request->region_id;
        $warehouseId = $request->warehouse_id;
        $fromDate    = $request->from_date;
        $toDate      = $request->to_date;
        $search      = trim($request->get('search', ''));

        /*
        |--------------------------------------------------------------------------
        | RO FILTER HANDLING
        |--------------------------------------------------------------------------
        */
        if ($isRO) {
            $frsRegionId = session('ro_frs_region_id');

            if (!$warehouseId) {
                if ($frsRegionId) {
                    $regionId = $frsRegionId;
                }
            } else {
                $regionId = null;

                $frsWhId = \App\Services\WarehouseIdMapService::frsWhId(
                    (int) $warehouseId
                );

                if ($frsWhId) {
                    $warehouseId = $frsWhId;
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | API FILTERS
        |--------------------------------------------------------------------------
        */
        // A single date acts as both ends of the range.
        if ($fromDate && !$toDate) {
            $toDate = $fromDate;
        } elseif ($toDate && !$fromDate) {
            $fromDate = $toDate;
        }

        // Send dates to the API so the range is fetched from the source,
        // not cut out of only the latest 10,000 records.
        $filters = array_filter([
            'region_id'    => $regionId,
            'warehouse_id' => $warehouseId,
            'from_date'    => $fromDate,
            'to_date'      => $toDate,
            'limit'        => 10000,
        ]);

        /*
        |--------------------------------------------------------------------------
        | FETCH FRS LOGS
        |--------------------------------------------------------------------------
        */
        $response = $service->fetch($filters);

        $logs = collect(
            $response['logs'] ?? $response['data'] ?? []
        );

        Log::info('FRS Fetch', [
            'filters'   => $filters,
            'api_count' => $logs->count(),
            'search'    => $search,
        ]);

        /*
        |--------------------------------------------------------------------------
        | ACCESSIBLE WAREHOUSE FILTER
        |--------------------------------------------------------------------------
        |
        | Keep existing access control.
        |
        */
        if (!$isSuperAdmin && !$isWO && !$isRO) {

            $warehouseNames = $user->getAccessibleWarehouseNames();

            $accessibleUpper = array_map(
                fn($w) => strtoupper(trim($w)),
                $warehouseNames
            );

            $logs = $logs->filter(function ($log) use ($accessibleUpper) {

                $warehouse = strtoupper(
                    trim($log['warehouse'] ?? '')
                );

                return $warehouse &&
                    in_array($warehouse, $accessibleUpper);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | DATE FILTER
        |--------------------------------------------------------------------------
        */
        if ($fromDate && $toDate) {

            // FRS timestamps are IST (+05:30); app timezone is UTC, so build
            // day boundaries in IST or early-morning records get dropped.
            $from = Carbon::parse($fromDate, 'Asia/Kolkata')->startOfDay();
            $to   = Carbon::parse($toDate, 'Asia/Kolkata')->endOfDay();

            $logs = $logs->filter(function ($log) use ($from, $to) {

                if (empty($log['timestamp'])) {
                    return false;
                }

                try {
                    return Carbon::parse($log['timestamp'])
                        ->between($from, $to);
                } catch (\Throwable $e) {
                    return false;
                }
            });
        }

        /*
        |--------------------------------------------------------------------------
        | SEARCH ALL RECORDS
        |--------------------------------------------------------------------------
        |
        | IMPORTANT:
        | Search is performed BEFORE pagination.
        |
        | Therefore searching will search all fetched FRS logs,
        | not just the current page.
        |
        */
        if ($search !== '') {

            $searchLower = strtolower($search);

            $logs = $logs->filter(function ($log) use ($searchLower) {

                $fields = [
                    $log['timestamp']     ?? '',
                    $log['name']          ?? '',
                    $log['cpf_code']      ?? '',
                    $log['cadre']         ?? '',
                    $log['status']        ?? '',
                    $log['region']        ?? '',
                    $log['warehouse']     ?? '',
                    $log['camera_label']  ?? '',
                    $log['confidence']    ?? '',
                ];

                foreach ($fields as $field) {

                    if (
                        str_contains(
                            strtolower((string) $field),
                            $searchLower
                        )
                    ) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        /*
        |--------------------------------------------------------------------------
        | SORT
        |--------------------------------------------------------------------------
        */
        $logs = $logs
            ->sortByDesc('timestamp')
            ->values();

        /*
        |--------------------------------------------------------------------------
        | EXPORT DATA
        |--------------------------------------------------------------------------
        */
        $base = 'https://frsbag.cwcnewiot.in/frs/';

        $allLogsForExport = $logs->map(function ($log) use ($base) {

            // Unknown persons: no image in export either
            $isUnknown = strtolower($log['status'] ?? 'unknown') === 'unknown';

            $cropUrl = $isUnknown ? 'No Image' : (!empty($log['crop_path'])
                ? $base . ltrim($log['crop_path'], '/')
                : '');

            $frameUrl = $isUnknown ? 'No Image' : (!empty($log['frame_path'])
                ? $base . ltrim($log['frame_path'], '/')
                : '');

            return [
                'datetime'   => !empty($log['timestamp'])
                    ? Carbon::parse($log['timestamp'])->format('d-m-Y H:i:s')
                    : '-',

                'name'       => $log['name'] ?? 'Unknown',

                'cpf_code'   => $log['cpf_code'] ?? '-',

                'cadre'      => $log['cadre'] ?? '-',

                'status'     => ucfirst(
                    $log['status'] ?? 'unknown'
                ),

                'confidence' => isset($log['confidence'])
                    ? round($log['confidence'] * 100, 2) . '%'
                    : '0%',

                'region'     => $log['region'] ?? '-',

                'warehouse'  => $log['warehouse'] ?? '-',

                'camera'     => $log['camera_label'] ?? '-',

                'crop_url'   => $cropUrl,

                'frame_url'  => $frameUrl,
            ];
        })->values()->toArray();

        /*
        |--------------------------------------------------------------------------
        | PAGINATION
        |--------------------------------------------------------------------------
        */
        $perPage = 10;

        $page = max(
            1,
            (int) $request->get('page', 1)
        );

        $total = $logs->count();

        $paginatedLogs = new LengthAwarePaginator(
            $logs->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | VIEW
        |--------------------------------------------------------------------------
        */
        return view('iot.frs', [
            'paginatedLogs'    => $paginatedLogs,
            'total'            => $total,
            'allLogsForExport' => $allLogsForExport,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGIONS
    |--------------------------------------------------------------------------
    */
    public function regions(FrsService $service)
    {
        return response()->json(
            $service->regions()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | WAREHOUSES
    |--------------------------------------------------------------------------
    */
    public function warehouses(FrsService $service)
    {
        return response()->json(
            $service->warehouses()
        );
    }
}
