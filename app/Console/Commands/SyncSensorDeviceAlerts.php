<?php

namespace App\Console\Commands;

use App\Models\CameraAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Alert Management: CO2 / PH3 sensor devices offline.
 *
 * One alert per offline sensor (camera_alerts, type co2_sensor | ph3_sensor,
 * device_key = sensor device_code), from the IoT /devices list. When a sensor is back
 * online its alert stays open until it is closed with a remark. The first run only
 * remembers what is already offline, so old outages don't flood the page.
 * Older combined alerts ("3 of 16 CO2 sensors offline", device_key = CWC code) are closed once.
 */
class SyncSensorDeviceAlerts extends Command
{
    protected $signature = 'alerts:sync-sensor-devices';
    protected $description = 'Create Alert Management alerts for offline CO2 / PH3 sensor devices';

    public const TYPES = ['co2_sensor' => 'CO2', 'ph3_sensor' => 'PH3'];

    /** type => sensor codes offline at the previous run; only codes not in it open an alert. */
    private const STATE_KEY = 'sensor_device_alerts_state_v2';

    public function handle(): int
    {
        $base = rtrim((string) config('external-apis.fns.base_url'), '/');
        $resp = Http::timeout(90)->withoutVerifying()->get($base . '/api/devices', ['per_page' => 10000]);
        if (!$resp->successful() || !is_array($resp->json('data.data'))) {
            $this->error('IoT devices list failed: HTTP ' . $resp->status());
            return self::FAILURE; // keep alerts as they are
        }
        $devices = $resp->json('data.data');

        $state = Cache::get(self::STATE_KEY, []);
        $firstRun = $state === [];
        $now = now();
        $opened = 0;

        foreach (self::TYPES as $type => $gas) {
            // Old combined per-warehouse alerts: replaced by per-sensor alerts.
            CameraAlert::where('type', $type)->where('status', '!=', CameraAlert::STATUS_CLOSED)
                ->where('device_key', 'not like', $gas . '\\_%')
                ->update(['status' => CameraAlert::STATUS_CLOSED, 'closed_at' => $now]);

            $offline = [];
            foreach ($devices as $d) {
                $code = (string) ($d['device_code'] ?? '');
                if (strtoupper((string) ($d['device_type'] ?? '')) === $gas
                    && strtolower((string) ($d['status'] ?? '')) === 'offline' && $code !== '') {
                    $offline[$code] = $d;
                }
            }

            $open = CameraAlert::where('type', $type)
                ->where('status', '!=', CameraAlert::STATUS_CLOSED)
                ->get()->keyBy('device_key');

            // Still offline: refresh last seen. Back online: stays Pending until a remark closes it.
            $still = array_values(array_intersect(array_keys($offline), $open->keys()->all()));
            if ($still) {
                CameraAlert::where('type', $type)->where('status', '!=', CameraAlert::STATUS_CLOSED)
                    ->whereIn('device_key', $still)->update(['last_seen_at' => $now]);
            }

            $previous = array_flip($state[$type] ?? []);
            $state[$type] = array_map('strval', array_keys($offline));
            if ($firstRun) {
                continue;
            }

            // Newly offline since the last run (a sensor that comes back and drops again opens a new alert).
            $created = [];
            foreach (array_diff_key($offline, $open->all(), $previous) as $code => $d) {
                $created[] = CameraAlert::create([
                    'type'           => $type,
                    'warehouse_code' => $d['warehouse_code'] ?: null,
                    'warehouse_name' => $d['warehouse'] ?: null,
                    'device_key'     => (string) $code,
                    'device_label'   => $this->label($d),
                    'occurrences'    => 1,
                    'first_seen_at'  => $now,
                    'last_seen_at'   => $now,
                    'status'         => CameraAlert::STATUS_PENDING,
                ]);
                $opened++;
            }
            // Instant SMS to managers who chose "Device offline".
            app(\App\Services\Sms\AlertSmsService::class)->sendDeviceOffline($created);
        }

        Cache::forever(self::STATE_KEY, $state);
        $this->line($firstRun ? 'First run: current state remembered' : "{$opened} opened");

        return self::SUCCESS;
    }

    /** "CO2-1 (G5 / CA) · 192.168.148.11" */
    private function label(array $d): string
    {
        $where = implode(' / ', array_filter([$d['godown'] ?? '', $d['compartment'] ?? '']));
        $ip = $d['ip_address'] ?? $d['device_ip'] ?? '';
        return trim(($d['device_name'] ?: $d['device_code']) . ($where ? " ({$where})" : '') . ($ip ? " · {$ip}" : ''));
    }
}
