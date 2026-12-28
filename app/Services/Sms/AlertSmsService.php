<?php

namespace App\Services\Sms;

use App\Models\CameraAlert;
use App\Models\SmsRecipient;
use App\Models\SmsSetting;
use Carbon\CarbonImmutable;

/**
 * Instant SMS for new alerts, to SMS recipients who chose that type and whose
 * warehouses / region the alert belongs to, within the send hours set on the SMS page:
 *  - fire / smoke / rodent: one SMS per new alert
 *  - device offline (NVR / BTS / Workstation / CO2 & PH3 sensor devices): one SMS per
 *    recipient per sync run, listing the devices that just went offline
 * Only when Automatic SMS is ON (SMS page). Never throws: alert sync must keep running.
 */
class AlertSmsService
{
    private const LABELS = [
        'nvr' => 'NVR', 'bts' => 'BTS', 'workstation' => 'Workstation',
        'co2_sensor' => 'CO2 sensor', 'ph3_sensor' => 'PH3 sensor',
    ];

    public function __construct(private SmsSender $sms)
    {
    }

    public static function enabled(): bool
    {
        return SmsSetting::alertsOn();
    }

    /** Template: "Fire alert (G1 Cam 3)" at "SHAMLI" ... since "23 Dec 10:05 PM". */
    public static function cameraText(CameraAlert $alert): string
    {
        $at = CarbonImmutable::parse($alert->first_seen_at ?? now())->setTimezone(SmsSetting::TZ);
        $cam = trim((string) $alert->device_label);

        // Detection template: "Fire (G1 Cam 3) detected at SHAMLI, 24 Dec 04:06 PM"
        return SmsSender::detection(ucfirst($alert->type) . ($cam !== '' ? " ({$cam})" : ''),
            $alert->warehouse_name ?: $alert->warehouse_code, $at->format('d M h:i A'));
    }

    /** One device: "NVR (NVR - CP PLUS)" at "SHAMLI"; several: "3 devices (2 NVR, 1 BTS)" at "SHAMLI, JAGADHARI". */
    public static function deviceText(array $alerts): string
    {
        $first = min(array_map(fn ($a) => CarbonImmutable::parse($a->first_seen_at ?? now())->getTimestamp(), $alerts));
        $since = CarbonImmutable::createFromTimestamp($first)->setTimezone(SmsSetting::TZ)->format('d M h:i A');

        if (count($alerts) === 1) {
            $a = $alerts[0];
            $label = self::LABELS[$a->type] ?? strtoupper($a->type);
            if (in_array($a->type, ['co2_sensor', 'ph3_sensor'], true)) {
                // "3 of 16 CO2 sensors offline" -> "3 of 16 CO2 sensors"
                $what = trim(preg_replace('/\s*offline\s*$/i', '', (string) $a->device_label)) ?: $label;
            } else {
                $name = trim(explode('·', (string) $a->device_label)[0]); // drop the IP address
                $what = $name !== '' && strcasecmp($name, $label) !== 0 ? "{$label} ({$name})" : $label;
            }
            $where = $a->warehouse_name ?: $a->warehouse_code;
        } else {
            $kinds = array_count_values(array_map(fn ($a) => self::LABELS[$a->type] ?? strtoupper($a->type), $alerts));
            $what = count($alerts) . ' devices (' . implode(', ', array_map(fn ($k, $n) => "{$n} {$k}", array_keys($kinds), $kinds)) . ')';
            $where = implode(', ', array_values(array_unique(array_map(fn ($a) => $a->warehouse_name ?: $a->warehouse_code, $alerts))));
        }

        return SmsSender::template($what, $where, $since);
    }


    public function sendCameraAlert(CameraAlert $alert): void
    {
        try {
            if (!self::enabled() || !in_array($alert->type, ['fire', 'smoke', 'rodent'], true)
                || !SmsSetting::current()->allows($alert->type)) {
                return;
            }
            $text = self::cameraText($alert);
            foreach (SmsRecipient::for($alert->type) as $r) {
                if ($r->allowsWarehouse($alert->warehouse_code, $alert->warehouse_name)) {
                    foreach ($r->phones() as $phone) {
                        $this->sms->send($phone, $text, 'camera_alert', $r->id);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @param CameraAlert[] $alerts device alerts just opened in this run */
    public function sendDeviceOffline(array $alerts): void
    {
        try {
            if ($alerts === [] || !self::enabled() || !SmsSetting::current()->allows('device_offline')) {
                return;
            }
            foreach (SmsRecipient::for('device_offline') as $r) {
                $mine = array_values(array_filter($alerts, fn (CameraAlert $a) => $r->allowsWarehouse($a->warehouse_code, $a->warehouse_name)));
                if ($mine !== []) {
                    $text = self::deviceText($mine);
                    foreach ($r->phones() as $phone) {
                        $this->sms->send($phone, $text, 'device_offline', $r->id);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
