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

    /**
     * DLT template "CWC Device Offline" (ID in SMS_TEMPLATE_DEVICE_OFFLINE). The text must match it exactly:
     * "Dear User, {#alp#} at {#alp#} is offline since {#alp#}. Check power/network and update the reason on alerts page. CWCSMS"
     * Each variable is kept to 30 characters and the whole SMS to 160.
     */
    public const DEVICE_TEMPLATE = 'Dear User, %s at %s is offline since %s. Check power/network and update the reason on alerts page. CWCSMS';

    private const VAR_MAX = 30;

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

        // Fixed text + time take ~115 characters; split what is left between device and place.
        $room = SmsSender::MAX - mb_strlen(sprintf(self::DEVICE_TEMPLATE, '', '', '')) - mb_strlen($since);
        $where = self::cut($where, min(self::VAR_MAX, max(10, $room - min(mb_strlen($what), self::VAR_MAX))));
        $what = self::cut($what, min(self::VAR_MAX, $room - mb_strlen($where)));

        return sprintf(self::DEVICE_TEMPLATE, $what, $where, $since);
    }

    private static function cut(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s));

        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, max(1, $max - 2))) . '..';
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
