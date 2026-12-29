<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A planned message on the Schedule page (who, when, what time, which data, Mail / SMS). */
class SchedulePlan extends Model
{
    public const KINDS = ['Instant', 'Scheduled'];
    public const CHANNELS = ['mail' => 'Mail', 'sms' => 'SMS', 'both' => 'Mail + SMS'];

    /**
     * Which data, per type. Value = its data period: null means it is chosen (REPORT_PERIODS),
     * a string is fixed for that data.
     */
    public const DATA = [
        'Instant' => [
            'Fire alert (with photo)'          => 'That alert only',
            'Smoke alert (with photo)'         => 'That alert only',
            'Rodent alert (with photo)'        => 'That alert only',
            'Unknown face (FRS, with photo)'   => 'That alert only',
            'CO2 / PH3 severe & critical'      => 'That alert only',
            'Device offline (NVR / BTS / Workstation / CO2 & PH3 sensor)' => 'That alert only',
        ],
        'Scheduled' => [
            'Alert Report (Excel: Fire, Smoke, Rodent, CO2, PH3, Unknown faces)' => null,
            'Device Offline Report'            => 'Live status at send time',
            'Escalation Report (alerts open 24+ hours)' => 'Alerts open 24+ hours at send time',
        ],
    ];

    /** Data period choices for the Alert Report. */
    public const REPORT_PERIODS = [
        'Since previous send', 'Last 24 hours', 'Today (midnight to send time)',
        'Yesterday (full day)', 'Last 7 days', 'Last 30 days', 'Custom',
    ];

    /** Data period text for these data items; $chosen is used for the Alert Report. */
    public static function periodFor(string $kind, array $items, ?string $chosen): string
    {
        $parts = [];
        foreach ($items as $i) {
            $fixed = array_key_exists($i, self::DATA[$kind] ?? []) ? self::DATA[$kind][$i] : 'That alert only';
            $parts[] = $fixed ?? ($chosen ?: self::REPORT_PERIODS[0]);
        }

        return implode(' · ', array_values(array_unique($parts)));
    }

    protected $guarded = ['id'];

    /** @return string[] data lines */
    public function dataLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->data))));
    }
}
