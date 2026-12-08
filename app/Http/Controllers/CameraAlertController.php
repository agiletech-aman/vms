<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\CameraAlertService;
use Illuminate\Pagination\LengthAwarePaginator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Support\ReportDateRange;
use Carbon\Carbon;

class CameraAlertController extends Controller
{
    private function build(
        Request $request,
        CameraAlertService $service,
        string $type,
        bool $allPages = false
    ) {
        $user           = auth()->user();
        $warehouseNames = $user->getAccessibleWarehouseNames();

        $currentPage = $allPages ? 1 : (int) $request->get('page', 1);
        $perPage     = 20;
        $location    = $request->get('location');
        $state       = $request->get('state');
        [$fromDate, $toDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));

        /* ── FETCH ALL (client-side filter breaks server pagination); cached so page clicks reuse it ── */
        $response   = $service->fetchCached(1, 9999, $location, $type, $state);
        $collection = collect($response['data'] ?? []);

        /* ── FILTER BY ACCESSIBLE WAREHOUSES ─────────────────── */
        $collection = collect(
            $this->filterByAccessibleWarehouses($collection->toArray(), $warehouseNames)
        );

        /* ── DATE FILTER (always on: current month by default, never in the future) ── */
        [$from, $to] = ReportDateRange::bounds($fromDate, $toDate);

        $collection = $collection->filter(function ($row) use ($from, $to) {
            if (empty($row['alertDateTime'])) return false;
            try {
                return Carbon::parse($row['alertDateTime'], ReportDateRange::TZ)->between($from, $to);
            } catch (\Throwable $e) {
                return false;
            }
        });

        /* ── ALERT TYPE FILTER (API alertType field unreliable) ── */
        $collection = $collection->filter(function ($row) use ($type) {
            return $this->extractAlertType($row['alertType'] ?? '') === strtolower($type);
        });

        $filtered   = $collection->sortByDesc('alertDateTime')->values();
        $totalCount = $filtered->count();

        if ($allPages) {
            $alerts = new LengthAwarePaginator(
                $filtered, $totalCount, max($totalCount, 1), 1,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $pageItems = $filtered->forPage($currentPage, $perPage)->values();
            $alerts = new LengthAwarePaginator(
                $pageItems, $totalCount, $perPage, $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        /* ── DROPDOWNS ────────────────────────────────────────── */
        $dropdown  = $service->getLocationsAndStates();
        $locations = $dropdown['locations'];
        $states    = $dropdown['states'];

        if ($user->isWarehouseOfficer()) {
            $woName = session('wo_warehouse_name');
            $locations = $woName ? [$woName] : $locations;
        } elseif ($user->isRegionOfficer()) {
            $roRegionName = session('ro_region_name');
            $cacheKey = 'ro_warehouse_names_' . md5($roRegionName ?? '');
            $roNames = \Illuminate\Support\Facades\Cache::get($cacheKey, []);
            if (!empty($roNames)) {
                $locations = array_values(array_filter($locations, fn($l) => in_array(strtoupper(trim($l)), $roNames)));
            }
        }

        return [$alerts, $totalCount, $locations, $states];
    }

    /**
     * Parse alertType field: "{'Fire': 1}" -> "fire"
     */
    private function extractAlertType(string $raw): string
    {
        if (preg_match("/'([A-Za-z]+)'/", $raw, $m)) {
            return strtolower($m[1]);
        }
        return '';
    }

    /**
     * Filter alerts by accessible warehouses.
     * SuperAdmin and Admin see everything. RO and WO see only their warehouses.
     */
    private function filterByAccessibleWarehouses(array $data, array $warehouseNames): array
    {
        $user = auth()->user();

        if ($user->hasRole('superadmin') || $user->hasRole('admin')) {
            return $data;
        }

        if ($user->hasRole('warehouse_officer')) {
            return $data;
        }

        if ($user->hasRole('region_officer')) {
            $roRegionName = session('ro_region_name');
            if (!$roRegionName) return $data;

            $cacheKey = 'ro_warehouse_names_' . md5($roRegionName);
            $roWarehouseNames = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($roRegionName) {
                try {
                    $nmsBase = config('external-apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1');
                    $whs = \Illuminate\Support\Facades\Http::timeout(10)
                        ->get($nmsBase . '/warehouses?region=' . urlencode($roRegionName))
                        ->json()['data'] ?? [];
                    return array_map(fn($w) => strtoupper(trim($w['warehouse_name'])), $whs);
                } catch (\Exception $e) { return []; }
            });

            if (empty($roWarehouseNames)) return $data;

            return collect($data)->filter(function ($item) use ($roWarehouseNames) {
                $location = strtoupper(trim($item['locationName'] ?? $item['location'] ?? ''));
                return $location && in_array($location, $roWarehouseNames);
            })->values()->toArray();
        }

        if (empty($warehouseNames)) return $data;

        return collect($data)
            ->filter(function ($item) use ($warehouseNames) {
                $location = $item['locationName'] ?? $item['location'] ?? null;
                return $location && in_array($location, $warehouseNames);
            })
            ->values()
            ->toArray();
    }

    // ── Alert type views ────────────────────────────────────────

    public function fire(Request $request, CameraAlertService $service)
    {
        [$alerts, $total, $locations, $states] =
            $this->build($request, $service, 'fire');

        return view('alerts.fire', compact('alerts', 'total', 'locations', 'states')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    public function smoke(Request $request, CameraAlertService $service)
    {
        [$alerts, $total, $locations, $states] =
            $this->build($request, $service, 'smoke');

        return view('alerts.smoke', compact('alerts', 'total', 'locations', 'states')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    public function rodent(Request $request, CameraAlertService $service)
    {
        [$alerts, $total, $locations, $states] =
            $this->build($request, $service, 'rodent');

        return view('alerts.rodent', compact('alerts', 'total', 'locations', 'states')
            + ReportDateRange::forView($request->get('from_date'), $request->get('to_date')));
    }

    // ── AJAX: locations for a given state ───────────────────────

    public function locationsByState(Request $request, CameraAlertService $service)
    {
        $state = $request->get('state', '');

        if (empty($state)) {
            return response()->json([]);
        }

        return response()->json($service->getLocationsByState($state));
    }

    // ── Excel Export (shared helper) ────────────────────────────

    private function exportExcel(array $rows, string $filename, string $alertType)
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(ucfirst($alertType) . ' Alerts');

        $headerStyle = [
            'font' => [
                'bold'  => true,
                'size'  => 11,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType'   => 'solid',
                'startColor' => ['argb' => 'FF4B5563'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ];

        $dataStyleEven = [
            'fill' => [
                'fillType'   => 'solid',
                'startColor' => ['argb' => 'FFF9FAFB'],
            ],
        ];

        $borderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color'       => ['argb' => 'FFE2E8F0'],
                ],
            ],
        ];

        $headers = ['#', 'Date & Time', 'Camera Name', 'Location', 'Alert Type'];
        foreach ($headers as $colIndex => $heading) {
            $col  = Coordinate::stringFromColumnIndex($colIndex + 1);
            $cell = $col . '1';
            $sheet->setCellValue($cell, $heading);
            $sheet->getStyle($cell)->applyFromArray($headerStyle);
        }
        $sheet->getRowDimension(1)->setRowHeight(32);

        foreach ($rows as $i => $row) {
            $r = $i + 2;

            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValue("B{$r}", Carbon::parse($row['alertDateTime'])->format('d-m-Y H:i:s'));
            $sheet->setCellValue("C{$r}", $row['cameraName']   ?? '-');
            $sheet->setCellValue("D{$r}", $row['locationName'] ?? '-');
            $sheet->setCellValue("E{$r}", ucfirst($this->extractAlertType($row['alertType'] ?? '')) ?: ucfirst($alertType));

            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            );
            $sheet->getStyle("E{$r}")->getAlignment()->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            );

            if ($i % 2 === 1) {
                $sheet->getStyle("A{$r}:E{$r}")->applyFromArray($dataStyleEven);
            }

            $sheet->getRowDimension($r)->setRowHeight(24);
        }

        $lastRow = count($rows) + 1;
        if ($lastRow >= 2) {
            $sheet->getStyle("A1:E{$lastRow}")->applyFromArray($borderStyle);
        }

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(30);
        $sheet->getColumnDimension('D')->setWidth(30);
        $sheet->getColumnDimension('E')->setWidth(16);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:E1");

        $tmpFile = tempnam(sys_get_temp_dir(), 'alert_export_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpFile);

        return response()->download($tmpFile, $filename)->deleteFileAfterSend(true);
    }

    // ── Export actions ──────────────────────────────────────────

    public function exportSmoke(Request $request, CameraAlertService $service)
    {
        [$alerts] = $this->build($request, $service, 'smoke', true);
        return $this->exportExcel(
            $alerts->getCollection()->toArray(),
            'smoke_alerts_' . now()->format('Ymd_His') . '.xlsx',
            'smoke'
        );
    }

    public function exportFire(Request $request, CameraAlertService $service)
    {
        [$alerts] = $this->build($request, $service, 'fire', true);
        return $this->exportExcel(
            $alerts->getCollection()->toArray(),
            'fire_alerts_' . now()->format('Ymd_His') . '.xlsx',
            'fire'
        );
    }

    public function exportRodent(Request $request, CameraAlertService $service)
    {
        [$alerts] = $this->build($request, $service, 'rodent', true);
        return $this->exportExcel(
            $alerts->getCollection()->toArray(),
            'rodent_alerts_' . now()->format('Ymd_His') . '.xlsx',
            'rodent'
        );
    }
}