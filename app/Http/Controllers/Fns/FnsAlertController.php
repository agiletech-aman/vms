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
    private function build(Request $request, FnsDetectionService $service, string $type)
    {
        $user = auth()->user();
        $isWO = $user->hasRole('warehouse_officer');

        $currentPage = (int) $request->get('page', 1);
        // Current month by default, never in the future.
        [$fromDate, $toDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));

        $warehouseCode = null;
        if ($isWO) {
            $warehouseCode = WarehouseFnsCodeResolver::codeForWarehouseName(session('wo_warehouse_name', ''));
        } elseif ($request->get('warehouse')) {
            $warehouseCode = WarehouseFnsCodeResolver::codeForWarehouseName($request->get('warehouse'));
        }

        $json = $service->fetchPage($type, $currentPage, $warehouseCode, $fromDate, $toDate);
        $rows = $json['data'] ?? [];
        $pagination = $json['pagination'] ?? ['total' => 0, 'per_page' => 10, 'last_page' => 1];

        $alerts = new LengthAwarePaginator(
            $rows,
            $pagination['total'] ?? count($rows),
            $pagination['per_page'] ?? 10,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $warehouses = $isWO ? [] : $this->knownWarehouseNames();

        return [$alerts, $pagination['total'] ?? 0, $warehouses, $isWO];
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
        $user = auth()->user();
        $isWO = $user->hasRole('warehouse_officer');

        $warehouseCode = null;
        if ($isWO) {
            $warehouseCode = WarehouseFnsCodeResolver::codeForWarehouseName(session('wo_warehouse_name', ''));
        } elseif ($request->get('warehouse')) {
            $warehouseCode = WarehouseFnsCodeResolver::codeForWarehouseName($request->get('warehouse'));
        }

        [$fromDate, $toDate] = ReportDateRange::resolve($request->get('from_date'), $request->get('to_date'));

        $rows = [];
        $page = 1;
        $lastPage = 1;

        do {
            $json = $service->fetchPage($type, $page, $warehouseCode, $fromDate, $toDate);
            $rows = array_merge($rows, $json['data'] ?? []);
            $lastPage = $json['pagination']['last_page'] ?? 1;
            $page++;
        } while ($page <= $lastPage && $page <= 2000); // hard safety cap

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

            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            if ($i % 2 === 1) $sheet->getStyle("A{$r}:H{$r}")->applyFromArray($dataStyleEven);
            $sheet->getRowDimension($r)->setRowHeight(24);
        }

        $lastRow = count($rows) + 1;
        if ($lastRow >= 2) $sheet->getStyle("A1:H{$lastRow}")->applyFromArray($borderStyle);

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