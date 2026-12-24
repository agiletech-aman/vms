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
        'frs_report'     => ['FRS summary (scheduled)', false],
    ];

    protected $guarded = ['id'];

    protected $casts = ['windows' => 'array', 'alerts_enabled' => 'boolean', 'alerts_changed_at' => 'datetime'];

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
