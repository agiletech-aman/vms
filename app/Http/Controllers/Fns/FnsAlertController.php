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
use App\Support\ReportDateRange;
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
        $isRO = !$isWO && $user->hasRole('region_officer');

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

    /**
     * Export-only fetch: walks every page but keeps just the columns the sheet needs.
     * The API rows carry snapshot_base64 images, so holding full rows for a whole
     * date range exhausts memory. Rows are slimmed as each page arrives.
     */
    private function fetchLeanForExport(FnsDetectionService $service, string $type, ?array $codes, ?string $fromDate, ?string $toDate): array
    {
        $keep = ['detected_at', 'name', 'camera_ip', 'warehouse_name', 'location', 'confidence'];
        $rows = [];

        // Thousands of rows = hundreds of API calls; don't let the 30s default kill it.
        @set_time_limit(1800);
        // A 50-row API page is ~64 MB raw (≈1.3 MB image per row); a parallel batch holds several at once.
        @ini_set('memory_limit', '1536M');

        // Parallel API calls per batch. Memory is now safe (images stripped before decode),
        // so this is limited only by how much load the FNS API tolerates. Override in config.
        $concurrency = (int) config('external-apis.fns.export_concurrency', 4);
        $started = microtime(true);
        $pagesFetched = 0;
        $fail = fn() => abort(502, 'FNS alerts API failed while exporting. Please try again or narrow the date range.');

        foreach ($codes ?? [null] as $code) {
            // Page 1 tells us how many pages there are.
            $first = $service->fetchPageSlim($type, 1, $code, $fromDate, $toDate, $keep);
            if (!empty($first['failed'])) $fail();

            $lastPage = min((int) ($first['pagination']['last_page'] ?? 1), 2000); // hard safety cap
            $byPage   = [1 => $first['data'] ?? []];
            unset($first);

            // Remaining pages in parallel batches; images are stripped before decoding.
            foreach (array_chunk(range(2, max(2, $lastPage)), $concurrency) as $batch) {
                if ($lastPage < 2) break;

                $got = $service->fetchPagesConcurrently($type, $batch, $code, $fromDate, $toDate, $keep);

                foreach ($batch as $p) {
                    if (!array_key_exists($p, $got)) {
                        // One sequential retry for a page that failed in the batch.
                        $retry = $service->fetchPageSlim($type, $p, $code, $fromDate, $toDate, $keep);
                        if (!empty($retry['failed'])) $fail();
                        $got[$p] = $retry['data'] ?? [];
                        unset($retry);
                    }
                    $byPage[$p] = $got[$p];
                }
                unset($got);
                gc_collect_cycles();
            }

            $pagesFetched += $lastPage;

            ksort($byPage); // keep the API's ordering
            foreach ($byPage as $pageRows) {
                array_push($rows, ...$pageRows);
            }
            unset($byPage);
        }

        if (is_array($codes) && count($codes) > 1) {
            usort($rows, fn($a, $b) => strcmp((string) ($b['detected_at'] ?? ''), (string) ($a['detected_at'] ?? '')));
        }

        \Illuminate\Support\Facades\Log::info('FNS export fetch timing', [
            'type'        => $type,
            'rows'        => count($rows),
            'pages'       => $pagesFetched,
            'concurrency' => $concurrency,
            'seconds'     => round(microtime(true) - $started, 1),
            'peak_mb'     => round(memory_get_peak_usage(true) / 1048576),
        ]);

        return $rows;
    }

    private function build(Request $request, FnsDetectionService $service, string $type)
    {
        [$isWO, $warehouses, $codes] = $this->scope($request);

        $currentPage = max(1, (int) $request->get('page', 1));
        // Current month by default, never in the future.
        [$fromDate, $toDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));
        $perPage = 10;
        $opts    = ['path' => $request->url(), 'query' => $request->query()];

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
        return view('fns-alerts.fire', compact('alerts', 'total', 'warehouses', 'isWO')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    public function smoke(Request $request, FnsDetectionService $service)
    {
        [$alerts, $total, $warehouses, $isWO] = $this->build($request, $service, 'smoke');
        return view('fns-alerts.smoke', compact('alerts', 'total', 'warehouses', 'isWO')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    public function rodent(Request $request, FnsDetectionService $service)
    {
        [$alerts, $total, $warehouses, $isWO] = $this->build($request, $service, 'rodent');
        return view('fns-alerts.rodent', compact('alerts', 'total', 'warehouses', 'isWO')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    // ── Excel export — walks every page for the current filters only (type/warehouse/date-scoped, not the whole feed) ──

    private function exportExcel(string $type, Request $request, FnsDetectionService $service)
    {
        [, , $codes] = $this->scope($request);

        [$fromDate, $toDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));

        $rows = (is_array($codes) && count($codes) === 0)
            ? [] // restricted user with no warehouses -> empty export
            : $this->fetchLeanForExport($service, $type, $codes, $fromDate, $toDate);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(ucfirst($type) . ' Alerts');

        $headerStyle = [
            'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF4B5563']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ];
        $dataStyleEven = ['fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FFF9FAFB']]];
        $borderStyle = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFE2E8F0']]]];

        $headers = ['#', 'Date & Time', 'Camera Name', 'Camera IP', 'Warehouse', 'Location', 'Confidence', 'Alert Type'];
        foreach ($headers as $i => $heading) {
            $cell = Coordinate::stringFromColumnIndex($i + 1) . '1';
            $sheet->setCellValue($cell, $heading);
            $sheet->getStyle($cell)->applyFromArray($headerStyle);
        }
        $sheet->getRowDimension(1)->setRowHeight(32);

        foreach ($rows as $i => $row) {
            $r = $i + 2;
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValue("B{$r}", Carbon::parse($row['detected_at'])->format('d-m-Y H:i:s'));
            $sheet->setCellValue("C{$r}", $row['name'] ?? '-');
            $sheet->setCellValue("D{$r}", $row['camera_ip'] ?? '-');
            $sheet->setCellValue("E{$r}", $row['warehouse_name'] ?? '-');
            $sheet->setCellValue("F{$r}", $row['location'] ?? '-');
            $sheet->setCellValue("G{$r}", isset($row['confidence']) ? number_format($row['confidence'], 2) . '%' : '-');
            $sheet->setCellValue("H{$r}", ucfirst($type));

            if ($i % 2 === 1) $sheet->getStyle("A{$r}:H{$r}")->applyFromArray($dataStyleEven);
        }

        $sheet->getDefaultRowDimension()->setRowHeight(24);
        $sheet->getRowDimension(1)->setRowHeight(32);

        $lastRow = count($rows) + 1;
        if ($lastRow >= 2) {
            $sheet->getStyle("A1:H{$lastRow}")->applyFromArray($borderStyle);
            foreach (["A2:A{$lastRow}", "G2:G{$lastRow}", "H2:H{$lastRow}"] as $range) {
                $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
        }

        foreach (['A' => 6, 'B' => 22, 'C' => 26, 'D' => 18, 'E' => 24, 'F' => 24, 'G' => 14, 'H' => 14] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:H1');

        $tmpFile = tempnam(sys_get_temp_dir(), 'fns_alert_export_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpFile);

        return response()->download($tmpFile, "fns_{$type}_alerts_" . now()->format('Ymd_His') . '.xlsx')->deleteFileAfterSend(true);
    }

    public function exportFire(Request $request, FnsDetectionService $service)   { return $this->exportExcel('fire', $request, $service); }
    public function exportSmoke(Request $request, FnsDetectionService $service)  { return $this->exportExcel('smoke', $request, $service); }
    public function exportRodent(Request $request, FnsDetectionService $service) { return $this->exportExcel('rodent', $request, $service); }
}