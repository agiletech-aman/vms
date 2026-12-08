<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\FrsService;
use Illuminate\Pagination\Paginator;
use App\Support\ReportDateRange;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class FrsController extends Controller
{
    private const PER_PAGE = 10;

    /**
     * Days fetched from the API in parallel per round while walking the date
     * range (the FRS server starts dropping connections above ~3 at once).
     * The first round is just the newest day — usually enough for page 1.
     */
    private const DAYS_PER_BATCH = 3;

    private const CROP_BASE = 'https://frsbag.cwcnewiot.in/frs/';

    public function index(Request $request, FrsService $service)
    {
        // Current month by default, never in the future.
        [$fromDate, $toDate, $maxDate] = ReportDateRange::resolve($request->from_date, $request->to_date);

        $page = max(1, (int) $request->get('page', 1));

        /*
        | Page-wise loading: walk the range newest day first and stop as soon as
        | this page (plus one row, to know whether a next page exists) is filled,
        | instead of downloading the whole range on every request.
        */
        $logs   = [];
        $skip   = ($page - 1) * self::PER_PAGE;
        $needed = self::PER_PAGE + 1;

        foreach ($this->matchingLogs($request, $service, $fromDate, $toDate) as $log) {
            if ($skip > 0) {
                $skip--;
                continue;
            }
            $logs[] = $log;
            if (count($logs) >= $needed) {
                break;
            }
        }

        $paginatedLogs = new Paginator($logs, self::PER_PAGE, $page, [
            'path'  => $request->url(),
            'query' => $request->query(),
        ]);

        return view('iot.frs', [
            'paginatedLogs' => $paginatedLogs,
            'fromDate'      => $fromDate,
            'toDate'        => $toDate,
            'maxDate'       => $maxDate,
            'failedDays'    => $service->failedDays,
        ]);
    }

    /**
     * CSV of every log matching the current filters, streamed day by day so a
     * wide range never has to be held in memory (or in the page) at once.
     */
    public function export(Request $request, FrsService $service)
    {
        set_time_limit(0);

        [$fromDate, $toDate] = ReportDateRange::resolve($request->from_date, $request->to_date);
        $filename = 'FRS_Logs_' . $fromDate . '_to_' . $toDate . '.csv';

        return response()->streamDownload(function () use ($request, $service, $fromDate, $toDate) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
            fputcsv($out, ['#', 'Date & Time', 'Name', 'CPF Code', 'Cadre', 'Status', 'Confidence',
                'Region', 'Warehouse', 'Camera', 'Crop Image URL', 'Frame Image URL']);

            $i = 0;
            foreach ($this->matchingLogs($request, $service, $fromDate, $toDate) as $log) {
                fputcsv($out, [
                    ++$i,
                    !empty($log['timestamp']) ? Carbon::parse($log['timestamp'])->format('d-m-Y H:i:s') : '-',
                    $log['name'] ?? 'Unknown',
                    $log['cpf_code'] ?? '-',
                    $log['cadre'] ?? '-',
                    ucfirst($log['status'] ?? 'unknown'),
                    isset($log['confidence']) ? round($log['confidence'] * 100, 2) . '%' : '0%',
                    $log['region'] ?? '-',
                    $log['warehouse'] ?? '-',
                    $log['camera_label'] ?? '-',
                    !empty($log['crop_path']) ? self::CROP_BASE . ltrim($log['crop_path'], '/') : '-',
                    !empty($log['frame_path']) ? self::CROP_BASE . ltrim($log['frame_path'], '/') : '-',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Every log the current user may see for the request's filters, newest
     * first. Lazily fetched DAYS_PER_BATCH days at a time, so a caller that
     * stops early never downloads the rest of the range.
     *
     * @return \Generator<int, array>
     */
    private function matchingLogs(Request $request, FrsService $service, string $fromDate, string $toDate): \Generator
    {
        $filters = $this->apiFilters($request);
        $keep    = $this->rowFilter($request);

        $days = array_reverse(array_map(
            fn (Carbon $d) => $d->toDateString(),
            CarbonPeriod::create($fromDate, $toDate)->toArray()
        ));

        $batches = $days === [] ? [] : [[array_shift($days)], ...array_chunk($days, self::DAYS_PER_BATCH)];

        foreach ($batches as $batch) {
            foreach ($service->fetchDays($filters, $batch) as $dayLogs) {
                usort($dayLogs, fn ($a, $b) => strcmp($b['timestamp'] ?? '', $a['timestamp'] ?? ''));
                foreach ($dayLogs as $log) {
                    if (!empty($log['timestamp']) && $keep($log)) {
                        yield $log;
                    }
                }
            }
        }
    }

    /** Region/warehouse filters sent to the API, with RO/WO mapping applied. */
    private function apiFilters(Request $request): array
    {
        $user        = auth()->user();
        $regionId    = $request->region_id;
        $warehouseId = $request->warehouse_id;

        if ($user->hasRole('region_officer')) {
            if (!$warehouseId) {
                $regionId = session('ro_frs_region_id') ?: $regionId;
            } else {
                $regionId    = null;
                $warehouseId = \App\Services\WarehouseIdMapService::frsWhId((int) $warehouseId) ?: $warehouseId;
            }
        }

        return array_filter([
            'region_id'    => $regionId,
            'warehouse_id' => $warehouseId,
        ]);
    }

    /** Access-control + search filter applied to each row (search covers all records, not one page). */
    private function rowFilter(Request $request): \Closure
    {
        $user   = auth()->user();
        $search = strtolower(trim((string) $request->get('search', '')));

        $restricted = !($user->hasRole('superadmin') || $user->hasRole('admin')
            || $user->hasRole('warehouse_officer') || $user->hasRole('region_officer'));
        $accessible = $restricted
            ? array_flip(array_map(fn ($w) => strtoupper(trim($w)), $user->getAccessibleWarehouseNames()))
            : [];

        return function (array $log) use ($restricted, $accessible, $search): bool {
            if ($restricted) {
                $warehouse = strtoupper(trim($log['warehouse'] ?? ''));
                if ($warehouse === '' || !isset($accessible[$warehouse])) {
                    return false;
                }
            }

            if ($search === '') {
                return true;
            }

            foreach (['timestamp', 'name', 'cpf_code', 'cadre', 'status', 'region', 'warehouse', 'camera_label', 'confidence'] as $field) {
                if (str_contains(strtolower((string) ($log[$field] ?? '')), $search)) {
                    return true;
                }
            }

            return false;
        };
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
