<?php

namespace App\Http\Controllers\Fns;

use App\Http\Controllers\Controller;
use App\Services\Fns\FnsDetectionService;
use App\Services\Fns\WarehouseFnsCodeResolver;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Carbon\Carbon;

class FnsAlertController extends Controller
{
    /**
     * Works out what the current user may see.
     * Returns [$isWO, $dropdownWarehouseNames, $codes]
     *   $codes === null  -> no restriction (admin / superadmin, no warehouse picked)
     *   $codes === []    -> nothing allowed (RO with no resolvable warehouses)
     *   $codes = [...]   -> only these FNS warehouse codes
     */
    private function scope(Request $request): array
    {
        $user = auth()->user();
        $isWO = $user->hasRole('warehouse_officer');
        $isRO = !$isWO && $user->isRegionOfficer();
        if ($isRO) { $user->ensureRegionSession(); }

        if ($isWO) {
            $code = WarehouseFnsCodeResolver::codeForWarehouseName(session('wo_warehouse_name', ''));
            return [true, [], $code ? [$code] : null];
        }

        $selected = trim((string) $request->get('warehouse', ''));

        if ($isRO) {
            $allowed = $this->regionWarehouseNames();

            // Only honour the dropdown choice if it belongs to this RO's region
            $names = ($selected !== '' && in_array($selected, $allowed, true)) ? [$selected] : $allowed;

            $codes = array_values(array_unique(array_filter(array_map(
                fn($n) => WarehouseFnsCodeResolver::codeForWarehouseName($n),
                $names
            ))));

            return [false, $allowed, $codes];
        }

        // Admin / superadmin
        $code = $selected !== '' ? WarehouseFnsCodeResolver::codeForWarehouseName($selected) : null;
        return [false, $this->knownWarehouseNames(), $code ? [$code] : null];
    }

    /**
     * Warehouse names (as stored in warehouse_id_maps) that belong to the logged-in RO's region.
     * Uses the same NMS lookup + cache key as CameraAlertController.
     */
    private function regionWarehouseNames(): array
    {
        $region = session('ro_region_name');
        if (!$region) return [];

        $nmsNames = \Illuminate\Support\Facades\Cache::remember('ro_warehouse_names_' . md5($region), 3600, function () use ($region) {
            try {
                $nmsBase = config('external-apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1');
                $whs = \Illuminate\Support\Facades\Http::timeout(10)
                    ->get($nmsBase . '/warehouses?region=' . urlencode($region))
                    ->json()['data'] ?? [];
                return array_map(fn($w) => strtoupper(trim($w['warehouse_name'])), $whs);
            } catch (\Exception $e) { return []; }
        });

        if (empty($nmsNames)) return [];

        return array_values(array_filter(
            $this->knownWarehouseNames(),
            fn($n) => in_array(strtoupper(trim($n)), $nmsNames, true)
        ));
    }

    /**
     * Fetch every row for several warehouse codes (RO with no single warehouse selected),
     * newest first. Cached briefly so paging through results doesn't refetch everything.
     */
    private function fetchAllForCodes(FnsDetectionService $service, string $type, array $codes, ?string $fromDate, ?string $toDate): array
    {
        sort($codes);
        $key = 'fns_multi_' . md5(json_encode([$type, $codes, $fromDate, $toDate]));

        return \Illuminate\Support\Facades\Cache::remember($key, 120, function () use ($service, $type, $codes, $fromDate, $toDate) {
            $rows = [];
            foreach ($codes as $code) {
                $page = 1;
                do {
                    $json = $service->fetchPage($type, $page, $code, $fromDate, $toDate);
                    $rows = array_merge($rows, $json['data'] ?? []);
                    $lastPage = $json['pagination']['last_page'] ?? 1;
                    $page++;
                } while ($page <= $lastPage && $page <= 2000);
            }

            usort($rows, fn($a, $b) => strcmp((string) ($b['detected_at'] ?? ''), (string) ($a['detected_at'] ?? '')));
            return $rows;
        });
    }

    private function build(Request $request, FnsDetectionService $service, string $type)
    {
        [$isWO, $warehouses, $codes] = $this->scope($request);

        $currentPage = max(1, (int) $request->get('page', 1));
        $fromDate    = $request->get('from_date');
        $toDate      = $request->get('to_date');
        $perPage     = 10;
        $opts        = ['path' => $request->url(), 'query' => $request->query()];

        if (is_array($codes) && count($codes) === 0) {
            // Restricted user with nothing resolvable -> show nothing, never everything
            $alerts = new LengthAwarePaginator([], 0, $perPage, $currentPage, $opts);
            return [$alerts, 0, $warehouses, $isWO];
        }

        if ($codes === null || count($codes) === 1) {
            // Single warehouse (or unrestricted admin view): pass straight through to the API's pagination
            $json = $service->fetchPage($type, $currentPage, $codes[0] ?? null, $fromDate, $toDate);
            $rows = $json['data'] ?? [];
            $pagination = $json['pagination'] ?? ['total' => 0, 'per_page' => $perPage, 'last_page' => 1];

            $alerts = new LengthAwarePaginator(
                $rows,
                $pagination['total'] ?? count($rows),
                $pagination['per_page'] ?? $perPage,
                $currentPage,
                $opts
            );
            return [$alerts, $pagination['total'] ?? 0, $warehouses, $isWO];
        }

        // Several warehouses (RO, "All Warehouses"): merge and paginate locally
        $all = $this->fetchAllForCodes($service, $type, $codes, $fromDate, $toDate);
        $alerts = new LengthAwarePaginator(
            array_slice($all, ($currentPage - 1) * $perPage, $perPage),
            count($all),
            $perPage,
            $currentPage,
            $opts
        );

        return [$alerts, count($all), $warehouses, $isWO];
    }

    private function knownWarehouseNames(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('fns_warehouse_dropdown_names', now()->addHours(6), function () {
            return \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                ->whereNotNull('warehouse_name')
                ->orderBy('warehouse_name')
                ->pluck('warehouse_name')
                ->toArray();
        });
    }

    public function fire(Request $request, FnsDetectionService $service)
    {
        [$alerts, $total, $warehouses, $isWO] = $this->build($request, $service, 'fire');
        return view('fns-alerts.fire', compact('alerts', 'total', 'warehouses', 'isWO'));
    }

    public function smoke(Request $request, FnsDetectionService $service)
    {
        [$alerts, $total, $warehouses, $isWO] = $this->build($request, $service, 'smoke');
        return view('fns-alerts.smoke', compact('alerts', 'total', 'warehouses', 'isWO'));
    }

    public function rodent(Request $request, FnsDetectionService $service)
    {
        [$alerts, $total, $warehouses, $isWO] = $this->build($request, $service, 'rodent');
        return view('fns-alerts.rodent', compact('alerts', 'total', 'warehouses', 'isWO'));
    }

    // ── Excel export — walks every page for the current filters only (type/warehouse/date-scoped, not the whole feed) ──

    private function exportExcel(string $type, Request $request, FnsDetectionService $service)
    {
        @set_time_limit(0);

        [, , $codes] = $this->scope($request);

        $fromDate = $request->get('from_date');
        $toDate   = $request->get('to_date');

        $tmpFile = tempnam(sys_get_temp_dir(), 'fns_alert_export_') . '.xlsx';

        $writer = new \OpenSpout\Writer\XLSX\Writer();
        $writer->openToFile($tmpFile);
        $writer->getCurrentSheet()->setName(ucfirst($type) . ' Alerts');

        $headerStyle = (new \OpenSpout\Common\Entity\Style\Style())
            ->withFontBold(true)
            ->withFontColor(\OpenSpout\Common\Entity\Style\Color::WHITE)
            ->withBackgroundColor('4B5563');

        $writer->addRow(\OpenSpout\Common\Entity\Row::fromValuesWithStyle(
            ['#', 'Date & Time', 'Camera Name', 'Camera IP', 'Warehouse', 'Location', 'Confidence', 'Alert Type'],
            $headerStyle
        ));

        $n   = 0;
        $max = 10000; // export cap: max 10,000 rows

        $write = function (array $row) use (&$n, $writer, $type): void {
            $n++;
            $dt = !empty($row['detected_at'])
                ? Carbon::parse($row['detected_at'])->format('d-m-Y H:i:s')
                : '-';
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                $n,
                $dt,
                $row['name'] ?? '-',
                $row['camera_ip'] ?? '-',
                $row['warehouse_name'] ?? '-',
                $row['location'] ?? '-',
                isset($row['confidence']) ? number_format($row['confidence'], 2) . '%' : '-',
                ucfirst($type),
            ]));
        };

        if (is_array($codes) && count($codes) === 0) {
            // restricted user with no warehouses -> header-only export
        } elseif (is_array($codes) && count($codes) > 1) {
            $rows = $this->fetchAllForCodes($service, $type, $codes, $fromDate, $toDate);
            foreach ($rows as $row) {
                if ($n >= $max) break;
                $write($row);
            }
            unset($rows);
        } else {
            $page = 1;
            do {
                $json     = $service->fetchPage($type, $page, $codes[0] ?? null, $fromDate, $toDate);
                $lastPage = $json['pagination']['last_page'] ?? 1;
                foreach (($json['data'] ?? []) as $row) {
                    if ($n >= $max) break 2;
                    $write($row);
                }
                unset($json);
                $page++;
            } while ($page <= $lastPage && $page <= 2000);
        }

        $writer->close();

        return response()->download($tmpFile, "fns_{$type}_alerts_" . now()->format('Ymd_His') . '.xlsx')->deleteFileAfterSend(true);
    }

    public function exportFire(Request $request, FnsDetectionService $service)   { return $this->exportExcel('fire', $request, $service); }
    public function exportSmoke(Request $request, FnsDetectionService $service)  { return $this->exportExcel('smoke', $request, $service); }
    public function exportRodent(Request $request, FnsDetectionService $service) { return $this->exportExcel('rodent', $request, $service); }
}