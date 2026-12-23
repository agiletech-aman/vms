<?php

namespace App\Console\Commands;

use App\Models\CameraAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Alert Management: CO2 / PH3 sensor devices offline.
 *
 * The CO2/PH3 summary API only gives offline counts per warehouse (no per-sensor list),
 * so there is one alert per warehouse and gas while any of its sensors are offline
 * (camera_alerts, type co2_sensor | ph3_sensor, device_key = CWC code).
 * The label follows the count ("3 of 16 CO2 sensors offline"); when all are back
 * online the alert closes by itself. The first run only remembers what is already
 * offline, so old outages don't flood the page.
 */
class SyncSensorDeviceAlerts extends Command
{
    protected $signature = 'alerts:sync-sensor-devices';
    protected $description = 'Create / close Alert Management alerts for offline CO2 / PH3 sensor devices';

    public const TYPES = ['co2_sensor' => 'CO2', 'ph3_sensor' => 'PH3'];

    /** type => CWC codes offline at the previous run; only codes not in it open an alert. */
    private const STATE_KEY = 'sensor_device_alerts_state';

    public function handle(): int
    {
        $resp = Http::timeout(60)->withoutVerifying()->get(config('external-apis.co2_summary'));
        if (!$resp->successful()) {
            $this->error('CO2/PH3 summary failed: HTTP ' . $resp->status());
            return self::FAILURE; // keep alerts as they are
        }
        $locations = $resp->json('locationWise') ?? [];
        $locations = is_array($locations) ? array_values($locations) : [];

        $state = Cache::get(self::STATE_KEY, []);
        $firstRun = $state === [];
        $codes = $this->warehouseCodes();
        $now = now();
        $opened = $closed = 0;

        foreach (self::TYPES as $type => $gas) {
            $offline = [];
            foreach ($locations as $loc) {
                $n = (int) ($loc["offline{$gas}"] ?? 0);
                $key = (string) ($loc['cwcCode'] ?? '');
                if ($n > 0 && $key !== '') {
                    $offline[$key] = $loc + ['_offline' => $n];
                }
            }

            $open = CameraAlert::where('type', $type)
                ->where('status', '!=', CameraAlert::STATUS_CLOSED)
                ->get()->keyBy('device_key');

            foreach ($open as $key => $alert) {
                if (!isset($offline[$key])) {
                    $alert->update(['status' => CameraAlert::STATUS_CLOSED, 'closed_at' => $now, 'closed_by' => null]);
                    $closed++;
                } else {
                    $alert->update(['last_seen_at' => $now, 'device_label' => $this->label($offline[$key], $gas)]);
                }
            }

            $previous = array_flip($state[$type] ?? []);
            $state[$type] = array_map('strval', array_keys($offline));
            if ($firstRun) {
                continue;
            }

            // Newly offline since the last run (a warehouse that comes back and drops again opens a new alert).
            $created = [];
            foreach (array_diff_key($offline, $open->all(), $previous) as $key => $loc) {
                $name = (string) ($loc['locationName'] ?? '');
                $created[] = CameraAlert::create([
                    'type'           => $type,
                    'warehouse_code' => $codes[self::norm($name)] ?? 'CWC-' . $key,
                    'warehouse_name' => $name ?: null,
                    'device_key'     => (string) $key,
                    'device_label'   => $this->label($loc, $gas),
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
        $this->line($firstRun ? 'First run: current state remembered' : "{$opened} opened, {$closed} closed");

        return self::SUCCESS;
    }

    private function label(array $loc, string $gas): string
    {
        return "{$loc['_offline']} of " . (int) ($loc["totalSensors{$gas}"] ?? 0) . " {$gas} sensors offline";
    }

    /** Warehouse name -> WH code used by every other alert (location 70 = WH070). */
    private function warehouseCodes(): array
    {
        return DB::table('warehouse_id_maps')->whereNotNull('location_id')->whereNotNull('warehouse_name')
            ->pluck('location_id', 'warehouse_name')
            ->mapWithKeys(fn ($loc, $name) => [self::norm($name) => 'WH' . str_pad((string) $loc, 3, '0', STR_PAD_LEFT)])
            ->all();
    }

    private static function norm(string $name): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($name));
    }
}
