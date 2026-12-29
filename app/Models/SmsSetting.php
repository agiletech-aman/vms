<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * SMS send hours per instant type, edited on the SMS page (Settings tab).
 * A window may run overnight (19:00 to 09:00); the same time twice means all day.
 */
class SmsSetting extends Model
{
    public const TZ = 'Asia/Kolkata';

    /** SMS types: key => [label, instant?] */
    public const TYPES = [
        'fire'           => ['Fire alert', true],
        'smoke'          => ['Smoke alert', true],
        'rodent'         => ['Rodent alert', true],
        'device_offline' => ['Device offline (NVR / BTS / Workstation / CO2 & PH3 sensor)', true],
        'unknown_face'   => ['Unknown face', true],
    ];

    protected $guarded = ['id'];

    protected $casts = ['sender' => 'array', 'windows' => 'array', 'alerts_enabled' => 'boolean', 'alerts_changed_at' => 'datetime'];

    /** Sender fields editable on the SMS page; username / password stay in .env only. */
    public const SENDER_FIELDS = [
        'senderid'           => 'Sender ID',
        'peid'               => 'PE ID (DLT entity)',
        'tm_id'              => 'TM ID',
        'template_device'    => 'DLT template · Device offline',
        'template_detection' => 'DLT template · Detection alert',
        'contentid'          => 'Default content ID',
    ];

    /** config('services.leeway_sms') with the values saved on the SMS page put over it. */
    public static function senderConfig(): array
    {
        $cfg = (array) config('services.leeway_sms');
        try {
            $v = static::query()->value('sender'); // cast: array (or a JSON string on older drivers)
            $saved = is_array($v) ? $v : (array) json_decode((string) $v, true);
        } catch (\Throwable $e) {
            $saved = [];
        }
        foreach (['senderid', 'peid', 'tm_id', 'contentid'] as $k) {
            if (!empty($saved[$k])) {
                $cfg[$k] = $saved[$k];
            }
        }
        foreach (['device', 'detection'] as $k) {
            if (!empty($saved['template_' . $k])) {
                $cfg['template_ids'][$k] = $saved['template_' . $k];
            }
        }

        return $cfg;
    }

    /** Automatic SMS (instant alerts, unknown face, FRS summary) on / off, switched on the SMS page. */
    public static function alertsOn(): bool
    {
        try {
            return (bool) static::query()->value('alerts_enabled'); // fresh read: the scheduler runs long
        } catch (\Throwable) {
            return false; // table / column not migrated yet: send nothing
        }
    }

    /** Defaults: everything all day, unknown face 7 PM to 9 AM, until changed on the SMS page. */
    public static function defaults(): array
    {
        return [
            'fire'           => ['00:00', '00:00'],
            'smoke'          => ['00:00', '00:00'],
            'rodent'         => ['00:00', '00:00'],
            'device_offline' => ['00:00', '00:00'],
            'unknown_face'   => ['19:00', '09:00'], // change on the SMS page → Timings
        ];
    }

    public static function current(): self
    {
        static $cached = null;

        return $cached ??= (static::first() ?? new static(['windows' => []]));
    }

    /** @return array{0: string, 1: string} */
    public function window(string $type): array
    {
        $w = ($this->windows ?? [])[$type] ?? null;

        return is_array($w) && count($w) === 2 ? array_values($w) : (self::defaults()[$type] ?? ['00:00', '00:00']);
    }

    public function allows(string $type, ?CarbonImmutable $at = null): bool
    {
        [$from, $to] = $this->window($type);
        if ($from === $to) {
            return true;
        }
        $hm = ($at ?? CarbonImmutable::now(self::TZ))->setTimezone(self::TZ)->format('H:i');

        return $from < $to ? ($hm >= $from && $hm < $to) : ($hm >= $from || $hm < $to);
    }

    public function windowText(string $type): string
    {
        [$from, $to] = $this->window($type);
        if ($from === $to) {
            return 'All day';
        }
        $f = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A');

        return $f($from) . ' to ' . $f($to);
    }
}
