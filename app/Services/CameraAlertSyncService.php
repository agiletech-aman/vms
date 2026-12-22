<?php

namespace App\Services;

use App\Models\CameraAlert;
use App\Services\Fns\FnsDetectionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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
            // Several cameras can share one IP (NVR channels): the label tells them apart.
            ->where('device_label', $detection['device_label'])
            ->where('status', CameraAlert::STATUS_PENDING)
            ->first();

        if ($open) {
            $open->occurrences++;
            if ($detection['at']->gte($open->last_seen_at)) {
                $open->confidence   = $detection['confidence'];
                $open->last_seen_at = $detection['at'];
                $open->save();
                $this->storeSnapshot($open, $detection);
            } else {
                $open->save();
            }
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
        $this->storeSnapshot($alert, $detection);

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
            'snapshot_base64' => $row['snapshot_base64'] ?? null,
            'snapshot_mime'   => $row['snapshot_mime_type'] ?? null,
            'snapshot_url'    => $row['snapshot_url'] ?? null,
        ];
    }

    /**
     * Fills in the snapshot of alerts created before snapshots were kept, from
     * the camera's latest detection between the alert's first and last sighting.
     *
     * @return array{checked: int, filled: int}
     */
    /**
     * Fills in the snapshot of alerts created before snapshots were kept.
     *
     * @return array{checked: int, filled: int}
     */
    public function backfillSnapshots(): array
    {
        $checked = $filled = 0;

        CameraAlert::whereNull('snapshot')->orderByDesc('id')->chunkById(50, function ($alerts) use (&$checked, &$filled) {
            foreach ($alerts as $alert) {
                $checked++;
                $filled += $this->fillSnapshot($alert) ? 1 : 0;
            }
        });

        return ['checked' => $checked, 'filled' => $filled];
    }

    /**
     * Looks up the camera's latest detection between the alert's first and last
     * sighting and keeps its image. A miss is remembered for 15 minutes so page
     * views do not keep asking the feed.
     */
    public function fillSnapshot(CameraAlert $alert, int $maxPages = 20): bool
    {
        if ($alert->snapshot) {
            return true;
        }
        $missKey = 'camera_alert_snapshot_miss:' . $alert->id;
        if (rescue(fn () => Cache::has($missKey), false, false) || !$alert->first_seen_at || !$alert->last_seen_at) {
            return false;
        }

        $from = $alert->first_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        $to   = $alert->last_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        $best = null;

        for ($page = 1, $last = 1; $page <= $last && $page <= $maxPages; $page++) {
            $payload = $this->detections->fetchPage($alert->type, $page, $alert->warehouse_code, $from, $to);
            $last    = (int) ($payload['pagination']['last_page'] ?? 1);

            foreach ($payload['data'] ?? [] as $row) {
                $detection = $this->normalize($row, $alert->type);
                if (!$detection || !$this->sameCamera($detection, $alert)
                    || $detection['at']->gt($alert->last_seen_at->copy()->addMinute())
                    || $detection['at']->lt($alert->first_seen_at->copy()->subMinute())
                    || (!$detection['snapshot_base64'] && !$detection['snapshot_url'])) {
                    continue;
                }
                if (!$best || $detection['at']->gt($best['at'])) {
                    $best = $detection;
                }
            }
            unset($payload);
        }

        if ($best) {
            $this->storeSnapshot($alert, $best);
        }
        if (!$alert->snapshot) {
            // A cache that cannot be written (e.g. wrong folder owner) must not break the image request.
            rescue(fn () => Cache::put($missKey, true, now()->addMinutes(15)), null, false);
            return false;
        }

        return true;
    }

    /**
     * One batch of the camera's detections during the alert, for its image
     * gallery, read live from the feed (nothing is stored). Reads feed pages
     * from $page until it has $want images or has read $maxPages pages.
     *
     * @return array{items: list<array{at: string, confidence: ?float, image: string}>, next_page: ?int}
     */
    public function detectionImages(CameraAlert $alert, int $page = 1, int $want = 12, int $maxPages = 4): array
    {
        $from  = $alert->first_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        $to    = $alert->last_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        $start = $alert->first_seen_at->copy()->subMinute();
        $end   = $alert->last_seen_at->copy()->addMinute();
        $items = [];
        $last  = $page;

        for ($read = 0; $page <= $last && $read < $maxPages && count($items) < $want; $page++, $read++) {
            $payload = $this->detections->fetchPage($alert->type, $page, $alert->warehouse_code, $from, $to, 20);
            $last    = (int) ($payload['pagination']['last_page'] ?? 1);

            foreach ($payload['data'] ?? [] as $row) {
                $d = $this->normalize($row, $alert->type);
                if (!$d || !$this->sameCamera($d, $alert) || $d['at']->lt($start) || $d['at']->gt($end)) {
                    continue;
                }
                $image = $this->imageSource($d);
                if ($image === null) {
                    continue;
                }
                $items[] = [
                    'at'         => $d['at']->copy()->timezone(CameraAlert::DISPLAY_TZ)->format('d M Y, h:i:s A'),
                    'ts'         => $d['at']->getTimestamp(),
                    'confidence' => $d['confidence'],
                    'image'      => $image,
                ];
            }
            unset($payload);
        }

        usort($items, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return ['items' => $items, 'next_page' => $page <= $last ? $page : null];
    }

    /** Same camera as the alert: same IP/key and same camera name + location. */
    private function sameCamera(array $detection, CameraAlert $alert): bool
    {
        return $detection['device_key'] === $alert->device_key
            && $detection['device_label'] === $alert->device_label;
    }

    /** A data: URI for a base64 image, else the absolute snapshot URL, else null. */
    private function imageSource(array $detection): ?string
    {
        $data = trim((string) $detection['snapshot_base64']);
        $mime = strtolower((string) ($detection['snapshot_mime'] ?: 'image/jpeg'));
        if (preg_match('/\Adata:(image\/[a-z]+);base64,(.*)\z/is', $data, $m)) {
            [$mime, $data] = [strtolower($m[1]), $m[2]];
        }
        $data = preg_replace('/\s+/', '', $data);
        if ($data !== '' && isset(self::MIME_EXT[$mime]) && base64_decode($data, true) !== false) {
            return "data:$mime;base64,$data";
        }

        $url = trim((string) $detection['snapshot_url']);
        if ($url === '') {
            return null;
        }

        return preg_match('/^https?:\/\//i', $url)
            ? $url
            : rtrim((string) config('external-apis.fns.base_url'), '/') . '/' . ltrim($url, '/');
    }

    private const MIME_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /**
     * Keeps the detection's image on the alert: a base64 image is written to the
     * local disk (camera-alerts/{id}.ext), otherwise the remote URL is stored.
     * A failure only loses the picture, never the alert.
     */
    private function storeSnapshot(CameraAlert $alert, array $detection): void
    {
        try {
            $data = trim((string) $detection['snapshot_base64']);
            $mime = strtolower((string) ($detection['snapshot_mime'] ?: 'image/jpeg'));
            if (preg_match('/\Adata:(image\/[a-z]+);base64,(.*)\z/is', $data, $m)) {
                [$mime, $data] = [strtolower($m[1]), $m[2]];
            }
            $bytes = $data !== '' ? base64_decode(preg_replace('/\s+/', '', $data), true) : false;

            if ($bytes !== false && isset(self::MIME_EXT[$mime])) {
                // Unique per detection: a leftover file of an older alert with the same id can never be shown.
                $path = 'camera-alerts/' . $alert->id . '-' . substr(sha1($detection['id'] . '|' . $bytes), 0, 12)
                    . '.' . self::MIME_EXT[$mime];
                // The local disk has 'throw' => false: a failed write returns false instead of throwing.
                if (!Storage::disk('local')->put($path, $bytes)) {
                    throw new \RuntimeException("Could not write $path (check storage/app/camera-alerts permissions)");
                }
                $old = $alert->snapshot;
                $alert->update(['snapshot' => $path]);
                if ($old && $old !== $path && !str_starts_with($old, 'http')) {
                    Storage::disk('local')->delete($old);
                }
                return;
            }

            $url = trim((string) $detection['snapshot_url']);
            if ($url !== '') {
                if (!preg_match('/^https?:\/\//i', $url)) {
                    $url = rtrim((string) config('external-apis.fns.base_url'), '/') . '/' . ltrim($url, '/');
                }
                $alert->update(['snapshot' => $url]);
            }
        } catch (\Throwable $e) {
            Log::warning('Camera alert snapshot not saved', ['alert' => $alert->id, 'message' => $e->getMessage()]);
        }
    }
}
