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
    protected $signature = 'alerts:sync-frs';
    protected $description = 'Create Alert Management alerts for Unknown faces detected by FRS';

    private const CURSOR_KEY = 'frs_alert_sync_last_id';

    public function handle(): int
    {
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
