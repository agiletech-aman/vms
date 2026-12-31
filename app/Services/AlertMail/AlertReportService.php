<?php

namespace App\Services\AlertMail;

use App\Models\CameraAlert;
use App\Models\SensorAlert;
use App\Services\FrsService;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Builds the alert report workbook. It is sent at the times chosen in the Alert Mail module;
 * each run covers the period since the previous scheduled time (e.g. times 10:00 and 15:00:
 * 10:00 covers yesterday 15:00 -> today 10:00, 15:00 covers today 10:00 -> 15:00).
 * One sheet each: Fire, Smoke, Rodent, CO2, PH3 (severe/critical), Unknown Faces.
 */
class AlertReportService
{
    private const TZ = 'Asia/Kolkata';

    public function __construct(private FrsService $frs)
    {
    }

    /**
     * Report window in IST: from the previous scheduled time up to $at ("HH:MM", today).
     * With no $at, the window ends at the latest scheduled time that has passed.
     * With a single scheduled time the window is the last 24 hours.
     *
     * @param string[] $times scheduled "HH:MM" times (sorted)
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(array $times, ?string $at = null, ?CarbonImmutable $now = null): array
    {
        $now   = $now ?? CarbonImmutable::now(self::TZ);
        $day   = $now->startOfDay();
        $times = $times ?: ['10:00'];
        $at    = $at ?? collect($times)->last(fn ($t) => $t <= $now->format('H:i')) ?? end($times);

        $to = $day->setTimeFromTimeString($at);
        if ($to->gt($now)) {
            $to = $to->subDay(); // e.g. manual run before the first time of the day
        }

        $earlier = array_values(array_filter($times, fn ($t) => $t < $at));
        $from = $earlier
            ? $to->startOfDay()->setTimeFromTimeString(end($earlier))
            : $to->subDay()->startOfDay()->setTimeFromTimeString(end($times));
        if ($from->gte($to)) {
            $from = $to->subDay();
        }

        return [$from, $to];
    }

    /** @return array<string, array<int, array<string, string>>> sheet title => rows */
    public function sheets(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sheets = [];
        foreach (['fire' => 'Fire', 'smoke' => 'Smoke', 'rodent' => 'Rodent'] as $type => $title) {
            $sheets[$title] = $this->cameraRows($type, $from, $to);
        }
        $sheets['CO2'] = $this->gasRows(SensorAlert::TYPE_CO2, $from, $to);
        $sheets['PH3'] = $this->gasRows(SensorAlert::TYPE_PH3, $from, $to);
        $sheets['Unknown Faces'] = $this->faceRows($from, $to);

        return $sheets;
    }

    /**
     * Alerts started more than 24 hours before $now and still not closed:
     * fire / smoke / rodent without a remark, CO2 / PH3 not closed.
     * Alerts with no activity since config('alerts.show_from') are left out, as in Alert Management.
     * @return array<string, array<int, array<string, string>>> sheet title => rows
     */
    public function escalationSheets(CarbonImmutable $now): array
    {
        $cutoff = $this->db($now->subHours(24));
        $from = config('alerts.show_from')
            ? $this->db(CarbonImmutable::parse(config('alerts.show_from'), self::TZ)->startOfDay())
            : null;
        $openFor = fn ($at) => $at ? (string) (int) floor($at->diffInMinutes($now, true) / 60) : '-';

        $sheets = [];
        foreach (['fire' => 'Fire', 'smoke' => 'Smoke', 'rodent' => 'Rodent'] as $type => $title) {
            $sheets[$title] = CameraAlert::where('type', $type)
                ->where('status', '!=', CameraAlert::STATUS_CLOSED)
                ->where('first_seen_at', '<=', $cutoff)
                ->when($from, fn ($q) => $q->where('last_seen_at', '>=', $from))
                ->orderBy('first_seen_at')
                ->with('roRemarkAuthor:id,name')
                ->get()
                ->map(fn (CameraAlert $a) => [
                    'Detected At'    => $this->time($a->first_seen_at),
                    'Open For (hrs)' => $openFor($a->first_seen_at),
                    'Warehouse'      => (string) $a->warehouse_code,
                    'Warehouse Name' => (string) ($a->warehouse_name ?? ''),
                    'Camera'         => (string) ($a->device_label ?? $a->device_key),
                    'Status'         => (string) $a->status,
                    'RO Remark'      => (string) ($a->ro_remark ?? ''),
                    'RO Remark By'   => (string) ($a->roRemarkAuthor?->name ?? ''),
                    'RO Remark At'   => $this->time($a->ro_remark_at),
                    'Image'          => $a->imageUrl(),
                ])->values()->all();
        }
        foreach ([SensorAlert::TYPE_CO2 => 'CO2', SensorAlert::TYPE_PH3 => 'PH3'] as $type => $title) {
            $sheets[$title] = SensorAlert::where('device_type', $type)
                ->where('status', '!=', SensorAlert::STATUS_CLOSED)
                ->where('start_time', '<=', $cutoff)
                ->when($from, fn ($q) => $q->where('last_reading_at', '>=', $from))
                ->orderBy('start_time')
                ->with('roRemarkAuthor:id,name')
                ->get()
                ->map(fn (SensorAlert $a) => [
                    'Started At'     => $this->time($a->start_time),
                    'Open For (hrs)' => $openFor($a->start_time),
                    'Level'          => ucfirst($a->level),
                    'Warehouse'      => (string) $a->warehouse_code,
                    'Warehouse Name' => (string) ($a->warehouse_name ?? ''),
                    'Sensor'         => (string) ($a->device_label ?? $a->sensor_device_id),
                    'Max Reading'    => (string) $a->max_reading,
                    'Last Reading'   => (string) $a->last_reading,
                    'Status'         => ucfirst(str_replace('_', ' ', $a->status)),
                    'RO Remark'      => (string) ($a->ro_remark ?? ''),
                    'RO Remark By'   => (string) ($a->roRemarkAuthor?->name ?? ''),
                    'RO Remark At'   => $this->time($a->ro_remark_at),
                ])->values()->all();
        }

        return $sheets;
    }

    /** Writes the workbook and returns its binary contents. */
    public function workbook(array $sheets): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);

        foreach ($sheets as $title => $rows) {
            $sheet = $book->createSheet();
            $sheet->setTitle($title);

            if ($rows === []) {
                $sheet->setCellValue('A1', 'No alerts in this period');
                continue;
            }

            $sheet->fromArray(array_keys($rows[0]), null, 'A1');
            $sheet->fromArray(array_map('array_values', $rows), null, 'A2', true);

            // Image URLs become clickable links.
            foreach ($sheet->getRowIterator(2) as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $v = $cell->getValue();
                    if (is_string($v) && str_starts_with($v, 'http')) {
                        $cell->getHyperlink()->setUrl($v);
                        $cell->getStyle()->getFont()->setUnderline(true)->getColor()->setARGB('FF0563C1');
                    }
                }
            }

            $lastCol = $sheet->getHighestColumn();
            $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
            $sheet->setAutoFilter("A1:{$lastCol}1");
            $sheet->freezePane('A2');
            foreach (range(1, count($rows[0])) as $i) {
                $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($book))->save('php://output');
        return (string) ob_get_clean();
    }

    private function cameraRows(string $type, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return CameraAlert::where('type', $type)
            ->whereBetween('first_seen_at', [$this->db($from), $this->db($to)])
            ->orderBy('first_seen_at')
            ->with('roRemarkAuthor:id,name')
            ->get()
            ->map(fn (CameraAlert $a) => [
                'Detected At'  => $this->time($a->first_seen_at),
                'Last Seen'    => $this->time($a->last_seen_at),
                'Warehouse'    => (string) $a->warehouse_code,
                'Warehouse Name' => (string) ($a->warehouse_name ?? ''),
                'Camera'       => (string) ($a->device_label ?? $a->device_key),
                'Confidence'   => $a->confidence === null ? '-' : $a->confidence . '%',
                'Occurrences'  => (string) $a->occurrences,
                'Status'       => (string) $a->status,
                'Remark'       => (string) ($a->remark ?? ''),
                'RO Remark'      => (string) ($a->ro_remark ?? ''),
                'RO Remark By'   => (string) ($a->roRemarkAuthor?->name ?? ''),
                'RO Remark At'   => $this->time($a->ro_remark_at),
                'Image'        => $a->imageUrl(),
            ])->values()->all();
    }

    /** Severe/critical alerts that were active at any point in the window. */
    private function gasRows(string $type, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return SensorAlert::where('device_type', $type)
            ->whereIn('level', [SensorAlert::LEVEL_SEVERE, SensorAlert::LEVEL_CRITICAL])
            ->where('start_time', '<=', $this->db($to))
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $this->db($from)))
            ->orderByRaw("CASE WHEN level = 'critical' THEN 0 ELSE 1 END")
            ->orderBy('start_time')
            ->with('roRemarkAuthor:id,name')
            ->get()
            ->map(fn (SensorAlert $a) => [
                'Level'          => ucfirst($a->level),
                'Warehouse'      => (string) $a->warehouse_code,
                'Warehouse Name' => (string) ($a->warehouse_name ?? ''),
                'Sensor'         => (string) ($a->device_label ?? $a->sensor_device_id),
                'Started At'     => $this->time($a->start_time),
                'Max Reading'    => (string) $a->max_reading,
                'Max At'         => $this->time($a->max_reading_at),
                'Last Reading'   => (string) $a->last_reading,
                'Last Reading At'=> $this->time($a->last_reading_at),
                'Status'         => ucfirst(str_replace('_', ' ', $a->status)),
                'Closed At'      => $this->time($a->closed_at),
                'RO Remark'      => (string) ($a->ro_remark ?? ''),
                'RO Remark By'   => (string) ($a->roRemarkAuthor?->name ?? ''),
                'RO Remark At'   => $this->time($a->ro_remark_at),
            ])->values()->all();
    }

    private function faceRows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $logs = $this->frs->fetch([
            'from_date' => $from->toDateString(),
            'to_date'   => $to->toDateString(),
            'limit'     => 10000,
        ])['logs'] ?? [];

        $rows = [];
        foreach ($logs as $log) {
            $isUnknown = array_key_exists('name', $log)
                ? empty($log['name']) || strtolower((string) $log['name']) === 'unknown'
                : strtolower((string) ($log['person_type'] ?? '')) === 'unknown';
            if (!$isUnknown || empty($log['timestamp'])) {
                continue;
            }
            try {
                $at = CarbonImmutable::parse($log['timestamp'], self::TZ)->timezone(self::TZ);
            } catch (\Throwable) {
                continue;
            }
            if ($at->lt($from) || $at->gt($to)) {
                continue;
            }
            $rows[] = [
                'Time'       => $at->format('d M Y, h:i:s A'),
                'Region'     => (string) ($log['region'] ?? '-'),
                'Warehouse'  => (string) ($log['warehouse'] ?? '-'),
                'Camera'     => (string) ($log['camera_label'] ?? '-'),
                'Confidence' => (string) ($log['confidence'] ?? '-'),
                'Image'      => \App\Services\FrsService::imageUrl($log['frame_path'] ?? $log['crop_path'] ?? null),
                '_sort'      => $at->timestamp,
            ];
        }
        usort($rows, fn ($a, $b) => $a['_sort'] <=> $b['_sort']);

        return array_map(function ($r) { unset($r['_sort']); return $r; }, $rows);
    }

    /** IST window bound -> DB timezone (app timezone, UTC) string. */
    private function db(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    private function time($at): string
    {
        return $at ? $at->copy()->timezone(self::TZ)->format('d M Y, h:i:s A') : '-';
    }
}
