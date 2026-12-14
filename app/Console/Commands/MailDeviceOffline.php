<?php

namespace App\Console\Commands;

use App\Models\AlertMailSetting;
use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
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

            if (!$firstRun && $settings->instantEnabled($key)) {
                array_push($new, ...array_values(array_diff_key($keyed, $seen)));
            }
        }

        Cache::forever(self::CACHE_KEY, $state);

        $mail->sendDeviceOffline($new);
        $this->line(count($new) . ' newly offline device(s) mailed');

        return self::SUCCESS;
    }
}
