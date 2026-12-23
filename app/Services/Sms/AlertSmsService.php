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
 * Only when SMS_ALERTS_ENABLED=true. Never throws: alert sync must keep running.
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
        return (bool) config('services.leeway_sms.alerts_enabled');
    }

    /** "Fire alert at SHAMLI, G1 Cam 3, 23 Dec 10:05 PM. Please check. -CWC" */
    public static function cameraText(CameraAlert $alert): string
    {
        $at = CarbonImmutable::parse($alert->first_seen_at ?? now())->setTimezone(SmsSetting::TZ);

        return SmsSender::fit(ucfirst($alert->type) . ' alert at ',
            trim(($alert->warehouse_name ?: $alert->warehouse_code) . ($alert->device_label ? ', ' . $alert->device_label : '')),
            ', ' . $at->format('d M h:i A') . '. Please check. -CWC');
    }

    /** One device: "NVR offline at SHAMLI (NVR - CP PLUS), 23 Dec 10:05 PM. Please check. -CWC"; several: a count. */
    public static function deviceText(array $alerts): string
    {
        $at = CarbonImmutable::now(SmsSetting::TZ)->format('d M h:i A');
        if (count($alerts) === 1) {
            $a = $alerts[0];
            $label = self::LABELS[$a->type] ?? strtoupper($a->type);

            return SmsSender::fit("{$label} offline at ", trim(($a->warehouse_name ?: $a->warehouse_code) . ($a->device_label ? ' (' . $a->device_label . ')' : '')),
                ", {$at}. Please check. -CWC");
        }

        $places = array_values(array_unique(array_map(fn ($a) => $a->warehouse_name ?: $a->warehouse_code, $alerts)));
        $kinds = array_count_values(array_map(fn ($a) => self::LABELS[$a->type] ?? strtoupper($a->type), $alerts));
        $what = implode(', ', array_map(fn ($k, $n) => "{$n} {$k}", array_keys($kinds), $kinds));

        return SmsSender::fit(count($alerts) . " devices offline ({$what}) at ", implode(', ', $places), ", {$at}. Please check. -CWC");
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
                    $this->sms->send($r->phone, $text, 'camera_alert', $r->id);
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
                    $this->sms->send($r->phone, self::deviceText($mine), 'device_offline', $r->id);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
