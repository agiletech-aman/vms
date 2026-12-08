<?php

namespace App\Services;

use App\Models\CameraAlert;
use App\Services\Fns\FnsDetectionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Creates Alert Management alerts from the live fire/smoke/rodent detection feed.
 *
 * Repeat detections from one camera update its open alert rather than adding
 * rows; once acknowledged, the next detection opens a new alert.
 */
class CameraAlertSyncService
{
    public const TYPES = ['fire', 'smoke', 'rodent'];

    public function __construct(
        private FnsDetectionService $detections,
        private AlertFeedReader $reader,
        private AlertMail\AlertMailService $mail,
    ) {
    }

    /**
     * @return array<string, int|null> detections applied per type; null if that type failed
     */
    public function syncAll(): array
    {
        $results = [];

        foreach (self::TYPES as $type) {
            // One broken type must not stop the others from syncing.
            try {
                $results[$type] = $this->reader->read(
                    'camera_alert_sync_cursors',
                    $type,
                    function (int $page, string $from) use ($type) {
                        $payload = $this->detections->fetchPage($type, $page, null, $from);

                        return [$payload['data'] ?? [], $page >= (int) ($payload['pagination']['last_page'] ?? 1)];
                    },
                    fn (array $row) => $this->normalize($row, $type),
                    fn (array $detection) => $this->apply($detection),
                );
            } catch (\Throwable $e) {
                Log::error('Camera alert sync failed', ['type' => $type, 'message' => $e->getMessage()]);
                $results[$type] = null;
            }
        }

        return $results;
    }

    private function apply(array $detection): void
    {
        $open = CameraAlert::query()
            ->where('warehouse_code', $detection['warehouse_code'])
            ->where('type', $detection['type'])
            ->where('device_key', $detection['device_key'])
            ->where('status', CameraAlert::STATUS_PENDING)
            ->first();

        if ($open) {
            $open->occurrences++;
            if ($detection['at']->gte($open->last_seen_at)) {
                $open->confidence   = $detection['confidence'];
                $open->last_seen_at = $detection['at'];
            }
            $open->save();
            return;
        }

        $alert = CameraAlert::create([
            'type'           => $detection['type'],
            'warehouse_code' => $detection['warehouse_code'],
            'warehouse_name' => $detection['warehouse_name'],
            'device_key'     => $detection['device_key'],
            'device_label'   => $detection['device_label'],
            'confidence'     => $detection['confidence'],
            'first_seen_at'  => $detection['at'],
            'last_seen_at'   => $detection['at'],
        ]);

        // Instant mail for every new fire/smoke/rodent alert (repeats on the same open alert are not re-mailed).
        $this->mail->sendCameraAlert($alert);
    }

    private function normalize(array $row, string $type): ?array
    {
        $time = $row['detected_at'] ?? null;
        $code = $row['warehouse_code'] ?? null;
        $key  = $row['camera_ip'] ?? $row['name'] ?? null;

        if (!$time || !$code || !$key || !isset($row['id'])) {
            return null;
        }

        $label = $row['name'] ?? $key;

        return [
            'id'             => (string) $row['id'],
            'at'             => Carbon::parse($time, AlertFeedReader::FEED_TZ)->utc(),
            'type'           => $type,
            'warehouse_code' => $code,
            'warehouse_name' => $row['warehouse_name'] ?? null,
            'device_key'     => $key,
            'device_label'   => empty($row['location']) ? $label : "$label · {$row['location']}",
            'confidence'     => is_numeric($row['confidence'] ?? null) ? (float) $row['confidence'] : null,
        ];
    }
}
