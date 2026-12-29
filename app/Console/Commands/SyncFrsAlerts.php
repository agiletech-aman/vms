<?php

namespace App\Console\Commands;

use App\Models\CameraAlert;
use App\Services\FrsService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Alert Management: one alert per Unknown face detected by FRS
 * (camera_alerts, type frs, device_key = camera label, snapshot = FRS frame image).
 *
 * The FRS log id is remembered, so each detection opens one alert only. The first run
 * only remembers the latest id, so today's earlier detections don't flood the page.
 * The Unknown face SMS keeps its own sender (FrsSmsService); nothing is sent from here.
 */
class SyncFrsAlerts extends Command
{
    protected $signature = 'alerts:sync-frs {--from= : Backfill every Unknown face from this date (Y-m-d) till today}';
    protected $description = 'Create Alert Management alerts for Unknown faces detected by FRS';

    private const CURSOR_KEY = 'frs_alert_sync_last_id';

    public function handle(): int
    {
        if ($this->option('from')) {
            return $this->backfill((string) $this->option('from'));
        }

        $today = now('Asia/Kolkata')->toDateString();
        $resp = Http::timeout((int) config('external-apis.timeout_slow', 60))->withoutVerifying()
            ->get(rtrim((string) config('external-apis.frs_base'), '/') . '/detection_logs',
                ['from_date' => $today, 'to_date' => $today, 'limit' => 2000]);
        $logs = $resp->successful() ? $resp->json('logs') : null;
        if (!is_array($logs)) {
            $this->error('FRS detection logs failed: HTTP ' . $resp->status());
            return self::FAILURE;
        }

        $maxId = (int) collect($logs)->max('id');
        $last = Cache::get(self::CURSOR_KEY);
        if ($last === null) {
            Cache::forever(self::CURSOR_KEY, $maxId);
            $this->line('First run: latest FRS id remembered');
            return self::SUCCESS;
        }

        $new = collect($logs)
            ->filter(fn ($l) => (int) ($l['id'] ?? 0) > (int) $last && self::isUnknown($l))
            ->sortBy('id');
        $codes = $new->isEmpty() ? [] : $this->warehouseCodes();

        foreach ($new as $l) {
            $at = Carbon::parse($l['timestamp'] ?? now())->utc();
            $cam = trim((string) ($l['camera_label'] ?? '')) ?: 'FRS camera';
            $where = implode(' / ', array_filter([
                str_replace('_', ' ', (string) ($l['godown'] ?? '')),
                str_replace('_', ' ', (string) ($l['compartment'] ?? '')),
            ]));
            $image = FrsService::imageUrl($l['frame_path'] ?? $l['crop_path'] ?? null);

            CameraAlert::create([
                'type'           => 'frs',
                'warehouse_code' => $codes[(int) ($l['warehouse_id'] ?? 0)] ?? 'FRS-' . ($l['warehouse_id'] ?? '0'),
                'warehouse_name' => $l['warehouse'] ?? null,
                'device_key'     => $cam,
                'device_label'   => $where !== '' ? "{$cam} · {$where}" : $cam,
                'confidence'     => is_numeric($l['confidence'] ?? null) ? round($l['confidence'] * 100, 2) : null,
                'occurrences'    => 1,
                'first_seen_at'  => $at,
                'last_seen_at'   => $at,
                'status'         => CameraAlert::STATUS_PENDING,
                'snapshot'       => $image !== '-' ? $image : null,
            ]);
        }

        Cache::forever(self::CURSOR_KEY, max((int) $last, $maxId));
        $this->line($new->count() . ' opened');

        return self::SUCCESS;
    }

    /**
     * One FRS call per day (the API has no paging, so a high limit), Unknown faces only.
     * An entry already saved (same warehouse, camera and time) is skipped, so it can be run again.
     * Moves the live cursor forward so the every-minute sync doesn't add them twice.
     */
    private function backfill(string $from): int
    {
        try {
            $day = Carbon::createFromFormat('Y-m-d', $from, 'Asia/Kolkata')->startOfDay();
        } catch (\Throwable) {
            $this->error('--from must be Y-m-d');
            return self::FAILURE;
        }
        $end   = now('Asia/Kolkata')->startOfDay();
        $codes = $this->warehouseCodes();
        $limit = 20000;
        $maxId = 0;
        $total = 0;

        for (; $day->lte($end); $day->addDay()) {
            $d = $day->toDateString();
            $resp = Http::timeout(300)->withoutVerifying()
                ->get(rtrim((string) config('external-apis.frs_base'), '/') . '/detection_logs',
                    ['from_date' => $d, 'to_date' => $d, 'limit' => $limit]);
            $logs = $resp->successful() ? $resp->json('logs') : null;
            if (!is_array($logs)) {
                $this->error("{$d}: FRS failed HTTP " . $resp->status() . ' (run again with --from=' . $d . ')');
                return self::FAILURE;
            }
            if (count($logs) >= $limit) {
                $this->warn("{$d}: {$limit} entries returned, some may be missing");
            }
            $maxId = max($maxId, (int) collect($logs)->max('id'));

            $rows = collect($logs)->filter(fn ($l) => self::isUnknown($l))
                ->map(fn ($l) => $this->row($l, $codes))->keyBy(fn ($r) => self::key($r));

            // already saved for this day: one query
            $saved = DB::table('camera_alerts')->where('type', 'frs')
                ->whereBetween('first_seen_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])
                ->get(['warehouse_code', 'device_key', 'first_seen_at'])
                ->map(fn ($r) => self::key((array) $r))->flip();

            $new = $rows->reject(fn ($r, $k) => isset($saved[$k]))->values();
            foreach ($new->chunk(500) as $chunk) {
                DB::table('camera_alerts')->insert($chunk->all());
            }
            $total += $new->count();
            $this->line("{$d}: " . $new->count() . ' added, ' . ($rows->count() - $new->count()) . ' already there');
        }

        Cache::forever(self::CURSOR_KEY, max((int) Cache::get(self::CURSOR_KEY, 0), $maxId));
        $this->info("Done: {$total} added");

        return self::SUCCESS;
    }

    private function row(array $l, array $codes): array
    {
        $at  = Carbon::parse($l['timestamp'] ?? now())->utc();
        $cam = trim((string) ($l['camera_label'] ?? '')) ?: 'FRS camera';
        $where = implode(' / ', array_filter([
            str_replace('_', ' ', (string) ($l['godown'] ?? '')),
            str_replace('_', ' ', (string) ($l['compartment'] ?? '')),
        ]));
        $image = FrsService::imageUrl($l['frame_path'] ?? $l['crop_path'] ?? null);
        $now = now();

        return [
            'type'           => 'frs',
            'warehouse_code' => $codes[(int) ($l['warehouse_id'] ?? 0)] ?? 'FRS-' . ($l['warehouse_id'] ?? '0'),
            'warehouse_name' => $l['warehouse'] ?? null,
            'device_key'     => $cam,
            'device_label'   => $where !== '' ? "{$cam} · {$where}" : $cam,
            'confidence'     => is_numeric($l['confidence'] ?? null) ? round($l['confidence'] * 100, 2) : null,
            'occurrences'    => 1,
            'first_seen_at'  => $at,
            'last_seen_at'   => $at,
            'status'         => CameraAlert::STATUS_PENDING,
            'snapshot'       => $image !== '-' ? $image : null,
            'created_at'     => $now,
            'updated_at'     => $now,
        ];
    }

    private static function key(array $r): string
    {
        return $r['warehouse_code'] . '|' . $r['device_key'] . '|' . Carbon::parse($r['first_seen_at'], 'UTC')->format('Y-m-d H:i:s');
    }

    private static function isUnknown(array $l): bool
    {
        $name = strtolower(trim((string) ($l['name'] ?? '')));
        return $name === '' || $name === 'unknown' || strtolower((string) ($l['status'] ?? '')) === 'unknown';
    }

    /** FRS warehouse id -> WH code used by every other alert (location 70 = WH070). */
    private function warehouseCodes(): array
    {
        return DB::table('warehouse_id_maps')->whereNotNull('frs_id')->whereNotNull('location_id')
            ->pluck('location_id', 'frs_id')
            ->mapWithKeys(fn ($loc, $frs) => [(int) $frs => 'WH' . str_pad((string) $loc, 3, '0', STR_PAD_LEFT)])
            ->all();
    }
}
