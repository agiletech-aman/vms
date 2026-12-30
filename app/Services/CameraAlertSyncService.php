<?php

namespace App\Services;

use App\Models\CameraAlert;
use App\Services\Fns\FnsDetectionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /**
     * Imports every detection from the given feed-local date through today.
     *
     * @return array<string, array{added: int, skipped: int}>
     */
    public function backfillFromDate(string $fromDate, bool $notify): array
    {
        try {
            $start = Carbon::createFromFormat('!Y-m-d', $fromDate, AlertFeedReader::FEED_TZ);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('--from must be a valid Y-m-d date', 0, $e);
        }

        if (!$start || $start->toDateString() !== $fromDate) {
            throw new \InvalidArgumentException('--from must be a valid Y-m-d date');
        }

        $today = now(AlertFeedReader::FEED_TZ)->startOfDay();
        if ($start->gt($today)) {
            throw new \InvalidArgumentException('--from cannot be a future date');
        }

        $results = [];

        foreach (self::TYPES as $type) {
            $added = 0;
            $skipped = 0;

            for ($day = $start->copy(); $day->lte($today); $day->addDay()) {
                $date = $day->toDateString();
                $dayStart = $day->copy()->startOfDay()->utc();
                $dayEnd = $day->copy()->endOfDay()->utc();
                $existing = DB::table('camera_alerts')
                    ->where('type', $type)
                    ->whereBetween('first_seen_at', [$dayStart, $dayEnd])
                    ->get(['warehouse_code', 'device_key', 'first_seen_at'])
                    ->mapWithKeys(fn ($row) => [
                        $this->identity($type, $row->warehouse_code, $row->device_key, Carbon::parse($row->first_seen_at, 'UTC')) => true,
                    ])
                    ->all();
                $seenIds = [];
                $page = 1;
                $lastPage = 1;

                do {
                    $payload = $this->detections->fetchPage($type, $page, null, $date, $date);
                    if (($payload['failed'] ?? false) || !is_array($payload['data'] ?? null)
                        || !is_numeric($payload['pagination']['last_page'] ?? null)) {
                        throw new \RuntimeException("Detection API response invalid for {$type} on {$date}, page {$page}");
                    }

                    $lastPage = max(1, (int) $payload['pagination']['last_page']);
                    if ($payload['data'] === [] && $page < $lastPage) {
                        throw new \RuntimeException("Detection API returned an empty page before the end for {$type} on {$date}");
                    }

                    foreach ($payload['data'] as $row) {
                        try {
                            $detection = $this->normalize($row, $type);
                        } catch (\Throwable $e) {
                            throw new \RuntimeException("Invalid {$type} detection on {$date}: " . $e->getMessage(), 0, $e);
                        }

                        if (!$detection || $detection['at']->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString() !== $date) {
                            continue;
                        }

                        $key = $this->identity($type, $detection['warehouse_code'], $detection['device_key'], $detection['at']);
                        if (isset($existing[$key]) || isset($seenIds[$detection['id']])) {
                            $skipped++;
                            continue;
                        }

                        $this->apply($detection, $notify);
                        $existing[$key] = true;
                        $seenIds[$detection['id']] = true;
                        $added++;
                    }

                    $page++;
                } while ($page <= $lastPage);
            }

            $results[$type] = ['added' => $added, 'skipped' => $skipped];
        }

        return $results;
    }

    /**
     * Every detection is its own alert (no grouping of repeat detections from the same camera).
     * AlertFeedReader passes each feed row once (it remembers row ids), so no duplicates.
     */
    private function apply(array $detection, bool $notify = true): void
    {
        $alert = CameraAlert::create([
            'type'           => $detection['type'],
            'warehouse_code' => $detection['warehouse_code'],
            'warehouse_name' => $detection['warehouse_name'],
            'device_key'     => $detection['device_key'],
            'device_label'   => $detection['device_label'],
            'confidence'     => $detection['confidence'],
            'first_seen_at'  => $detection['at'],
            'last_seen_at'   => $detection['at'],
            'created_at'     => $detection['at'],
            'updated_at'     => $detection['at'],
        ]);
        $this->storeSnapshot($alert, $detection);

        if (!$notify) {
            return;
        }

        // Instant mail for every new fire/smoke/rodent alert, i.e. for every detection.
        $this->mail->sendCameraAlert($alert);
        // Instant SMS to the managers who chose this type (SMS page), within its send hours.
        app(\App\Services\Sms\AlertSmsService::class)->sendCameraAlert($alert);
    }

    private function identity(string $type, string $warehouseCode, string $deviceKey, Carbon $at): string
    {
        return implode('|', [$type, $warehouseCode, $deviceKey, $at->copy()->utc()->toDateTimeString()]);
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

        CameraAlert::whereNull('snapshot')->whereNotIn('type', \App\Http\Controllers\AlertManagementController::DEVICE_TYPES)->orderByDesc('id')->chunkById(50, function ($alerts) use (&$checked, &$filled) {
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
                    || $detection['at']->gt($alert->last_seen_at->copy()->addSeconds(5))
                    || $detection['at']->lt($alert->first_seen_at->copy()->subSeconds(5))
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
        if ($alert->type === 'frs') { // one FRS log = one image, kept on the alert
            return ['items' => [], 'next_page' => null];
        }
        $from  = $alert->first_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        $to    = $alert->last_seen_at->copy()->timezone(AlertFeedReader::FEED_TZ)->toDateString();
        // Only this alert's own detections: every detection is now its own alert, so a wider window
        // would pull in images of the neighbouring alerts of the same camera. Few seconds for clock rounding.
        $start = $alert->first_seen_at->copy()->subSeconds(5);
        $end   = $alert->last_seen_at->copy()->addSeconds(5);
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
