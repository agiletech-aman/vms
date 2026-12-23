<?php

namespace App\Console\Commands;

use App\Models\AlertMailSetting;
use App\Models\CameraAlert;
use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Polls the NMS offline list for NVR / BTS / Workstation and mails devices that
 * went offline since the previous run. A device that comes back online and drops
 * again is mailed again. The first run only remembers what is already offline.
 */
class MailDeviceOffline extends Command
{
    protected $signature = 'alerts:mail-device-offline';
    protected $description = 'E-mail NVR / BTS / Workstation devices that just went offline';

    private const CACHE_KEY = 'alert_mail_device_offline_seen';

    public function handle(AlertMailService $mail): int
    {
        $settings = AlertMailSetting::current();
        $state = Cache::get(self::CACHE_KEY, []);
        $new = [];

        foreach (AlertMailSetting::INSTANT_DEVICE_TYPES as $key => $type) {
            try {
                $devices = $mail->offlineDevicesOf($type);
            } catch (\Throwable $e) {
                // API failure: keep the previous state so nothing is re-mailed later.
                Log::error('Device offline poll failed', ['type' => $type, 'message' => $e->getMessage()]);
                continue;
            }

            $keyed = [];
            foreach ($devices as $d) {
                $id = (string) ($d['device_id'] ?? $d['id'] ?? md5(($d['name'] ?? '') . '|' . ($d['ip_address'] ?? '')));
                $keyed[$id] = $d;
            }

            $firstRun = !array_key_exists($type, $state);
            $seen = array_flip($state[$type] ?? []);
            $state[$type] = array_keys($keyed); // devices back online drop out, so a later drop mails again

            try {
                $this->syncAlerts($key, $keyed, $firstRun);
            } catch (\Throwable $e) {
                Log::error('Device offline alert sync failed', ['type' => $type, 'message' => $e->getMessage()]);
            }

            if (!$firstRun && $settings->instantEnabled($key)) {
                array_push($new, ...array_values(array_diff_key($keyed, $seen)));
            }
        }

        Cache::forever(self::CACHE_KEY, $state);

        $mail->sendDeviceOffline($new);
        $this->line(count($new) . ' newly offline device(s) mailed');

        return self::SUCCESS;
    }

    /**
     * Alert Management: one alert per offline spell of a device (camera_alerts, type nvr|bts|workstation).
     * A newly offline device opens a Pending alert; while it stays offline last_seen_at moves on;
     * when it is back online the alert closes by itself (closed_by = null). The first run only
     * remembers what is already offline, like the mail.
     * @param array<string, array> $offline device id => NMS row
     */
    private function syncAlerts(string $type, array $offline, bool $firstRun): void
    {
        $now  = now();
        $open = CameraAlert::where('type', $type)
            ->where('status', '!=', CameraAlert::STATUS_CLOSED)
            ->get()->keyBy('device_key');

        // Back online: close.
        foreach ($open as $deviceKey => $alert) {
            if (!isset($offline[$deviceKey])) {
                $alert->update(['status' => CameraAlert::STATUS_CLOSED, 'closed_at' => $now, 'closed_by' => null]);
            }
        }

        // Still offline: keep last_seen_at current.
        $still = array_intersect_key($offline, $open->all());
        if ($still !== []) {
            CameraAlert::where('type', $type)->where('status', '!=', CameraAlert::STATUS_CLOSED)
                ->whereIn('device_key', array_map('strval', array_keys($still)))
                ->update(['last_seen_at' => $now]);
        }

        if ($firstRun) {
            return;
        }

        $new = array_diff_key($offline, $open->all());
        if ($new === []) {
            return;
        }

        // NMS warehouse id -> WH code used by every other alert (location 70 = WH070).
        $locations = DB::table('warehouse_id_maps')
            ->whereIn('nms_id', array_filter(array_map(fn ($d) => (int) ($d['warehouse_id'] ?? 0), $new)))
            ->pluck('location_id', 'nms_id');

        $created = [];
        foreach ($new as $deviceKey => $d) {
            $nmsId    = (int) ($d['warehouse_id'] ?? 0);
            $location = $locations[$nmsId] ?? null;
            $label    = trim(($d['name'] ?? strtoupper($type)) . (empty($d['ip_address']) ? '' : ' · ' . $d['ip_address']));

            $created[] = CameraAlert::create([
                'type'           => $type,
                'warehouse_code' => $location ? 'WH' . str_pad((string) $location, 3, '0', STR_PAD_LEFT) : 'NMS-' . $nmsId,
                'warehouse_name' => $d['warehouse_name'] ?? null,
                'device_key'     => (string) $deviceKey,
                'device_label'   => $label,
                'occurrences'    => 1,
                'first_seen_at'  => $now,
                'last_seen_at'   => $now,
                'status'         => CameraAlert::STATUS_PENDING,
            ]);
        }

        // Instant SMS: one per manager listing the devices that just went offline.
        app(\App\Services\Sms\AlertSmsService::class)->sendDeviceOffline($created);
    }
}
