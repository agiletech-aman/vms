<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertMailSetting extends Model
{
    /** Device types that can be included in the device offline mail (NMS types + IoT gas sensors). */
    public const OFFLINE_TYPES = ['NVR', 'Embedded PC', 'BTS', 'Workstation', 'CO2 Sensor', 'PH3 Sensor'];

    /** Sensor types: offline counts per warehouse from the CO2/PH3 summary API (no per-sensor list exists). */
    public const SENSOR_TYPES = ['CO2 Sensor' => 'CO2', 'PH3 Sensor' => 'PH3'];

    /** Instant alert mails that can be switched on/off: key => label. */
    public const INSTANT_MAILS = [
        'fire'   => 'Fire Alert',
        'smoke'  => 'Smoke Alert',
        'rodent' => 'Rodent Alert',
        'gas'    => 'CO2 / PH3 Gas Digest',
        'face'   => 'Unknown Face',
        'nvr'         => 'NVR Offline',
        'bts'         => 'BTS Offline',
        'workstation' => 'Workstation Offline',
    ];

    /** Instant device-offline toggle key => NMS device type. */
    public const INSTANT_DEVICE_TYPES = ['nvr' => 'NVR', 'bts' => 'BTS', 'workstation' => 'Workstation'];

    protected $guarded = ['id'];

    protected $casts = [
        'enabled'       => 'boolean',
        'port'          => 'integer',
        'password'      => 'encrypted',
        'report_times'  => 'array',
        'offline_times' => 'array',
        'offline_types' => 'array',
        'instant_mails' => 'array',
    ];

    /** Whether an instant alert mail (fire / smoke / rodent / gas / face) is switched on. Null = all on. */
    public function instantEnabled(string $key): bool
    {
        return $this->instant_mails === null || in_array(strtolower($key), $this->instant_mails, true);
    }

    protected $hidden = ['password'];

    public static function current(): self
    {
        return static::first() ?? new static([
            'port'          => 587,
            'encryption'    => 'tls',
            'enabled'       => false,
            'report_times'  => ['10:00', '15:00'],
            'offline_times' => ['10:00'],
            'offline_types' => self::OFFLINE_TYPES,
        ]);
    }

    public function isConfigured(): bool
    {
        return $this->host && $this->port && $this->from_address;
    }

    /** @return string[] sorted unique "HH:MM" times (IST) */
    public function reportTimes(): array
    {
        return self::normalizeTimes($this->report_times ?? []);
    }

    /** @return string[] sorted unique "HH:MM" times (IST) */
    public function offlineTimes(): array
    {
        return self::normalizeTimes($this->offline_times ?? []);
    }

    /** @return string[] */
    public function offlineTypes(): array
    {
        return array_values(array_intersect(self::OFFLINE_TYPES, $this->offline_types ?? []));
    }

    /** @param array<int, string|null> $times @return string[] */
    public static function normalizeTimes(array $times): array
    {
        $out = [];
        foreach ($times as $t) {
            if (is_string($t) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($t), $m)) {
                $out[] = sprintf('%02d:%02d', $m[1], $m[2]);
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }
}
