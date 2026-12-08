<?php

namespace App\Services\AlertMail;

use App\Mail\AlertMail;
use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Models\CameraAlert;
use App\Models\SensorAlert;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends alert e-mails:
 *  - CO2/PH3 severe & critical: digest of all open alerts, every 5 minutes until closed (alerts:mail-gas)
 *  - Fire / smoke / rodent: instantly when a new camera alert is created (CameraAlertSyncService)
 *  - Unknown face: instantly when FRS reports a new unknown person (alerts:mail-unknown-face)
 *
 * A mail failure is logged and never breaks the caller, so alert sync keeps running.
 */
class AlertMailService
{
    private const TZ = 'Asia/Kolkata';

    public function sendGasDigest(): int
    {
        $alerts = SensorAlert::whereNotNull('open_key')
            ->whereIn('level', [SensorAlert::LEVEL_SEVERE, SensorAlert::LEVEL_CRITICAL])
            ->orderByRaw("CASE WHEN level = 'critical' THEN 0 ELSE 1 END")
            ->orderBy('warehouse_code')
            ->get();

        if ($alerts->isEmpty()) {
            return 0;
        }

        $critical = $alerts->where('level', SensorAlert::LEVEL_CRITICAL)->count();
        $rows = $alerts->map(fn (SensorAlert $a) => [
            'Gas'          => strtoupper($a->device_type),
            'Level'        => ucfirst($a->level),
            'Warehouse'    => trim($a->warehouse_code . ' ' . ($a->warehouse_name ?? '')),
            'Sensor'       => $a->device_label ?? $a->sensor_device_id,
            'Current'      => (string) $a->last_reading,
            'Max'          => (string) $a->max_reading,
            'Since'        => $this->time($a->start_time),
            'Last Reading' => $this->time($a->last_reading_at),
            'Status'       => ucfirst(str_replace('_', ' ', $a->status)),
        ])->values()->all();

        $sent = $this->send('gas', new AlertMail(
            "[CO2/PH3] {$alerts->count()} open alert(s) - {$critical} critical",
            'CO2 / PH3 Gas Alerts',
            "{$alerts->count()} sensor(s) are in severe/critical state ({$critical} critical). This mail is sent daily at 10:00 and 15:00 until they are closed.",
            $rows,
            $critical ? '#c0392b' : '#e67e22',
        ));

        return $sent ? $alerts->count() : 0;
    }

    public function sendCameraAlert(CameraAlert $alert): void
    {
        $type = ucfirst($alert->type);

        $this->send('camera', new AlertMail(
            trim("[{$type} ALERT] {$alert->warehouse_code} " . ($alert->warehouse_name ?? '')),
            "{$type} Detected",
            "A new {$alert->type} detection was reported by a camera. Please check and acknowledge it in Alert Management.",
            [[
                'Type'        => $type,
                'Warehouse'   => trim($alert->warehouse_code . ' ' . ($alert->warehouse_name ?? '')),
                'Camera'      => $alert->device_label ?? $alert->device_key,
                'Confidence'  => $alert->confidence === null ? '-' : $alert->confidence . '%',
                'Detected At' => $this->time($alert->first_seen_at),
            ]],
            $alert->type === 'rodent' ? '#8e44ad' : '#c0392b',
        ));
    }

    /** @param array<int, array> $logs FRS detection log rows */
    public function sendUnknownFaces(array $logs): void
    {
        if ($logs === []) {
            return;
        }

        $rows = array_map(fn (array $log) => [
            'Time'       => (string) ($log['timestamp'] ?? '-'),
            'Region'     => (string) ($log['region'] ?? '-'),
            'Warehouse'  => (string) ($log['warehouse'] ?? '-'),
            'Camera'     => (string) ($log['camera_label'] ?? '-'),
            'Confidence' => (string) ($log['confidence'] ?? '-'),
            'Image'      => (string) ($log['frame_path'] ?? $log['crop_path'] ?? '-'),
        ], $logs);

        $this->send('face', new AlertMail(
            '[UNKNOWN FACE] ' . count($logs) . ' unknown person(s) detected',
            'Unknown Face Detected',
            count($logs) . ' unknown person(s) were detected by FRS cameras.',
            $rows,
            '#2c3e50',
        ));
    }

    /**
     * Twice-daily Excel report (10:00 and 15:00 IST) to every active recipient of any group.
     * @return array<string, int> sheet => row count, or [] if nothing was sent
     */
    public function sendAlertReport(?string $slot = null): array
    {
        $report = app(AlertReportService::class);
        [$from, $to] = $report->window($slot);
        $sheets = $report->sheets($from, $to);
        $counts = array_map('count', $sheets);

        $period = $from->format('d M Y h:i A') . ' to ' . $to->format('d M Y h:i A');
        $summary = [];
        foreach ($counts as $title => $n) {
            $summary[] = ['Alert' => $title, 'Count' => (string) $n];
        }

        $sent = $this->send(null, new AlertMail(
            '[ALERT REPORT] ' . array_sum($counts) . ' alert(s) - ' . $period,
            'Alert Report',
            "Alerts from {$period} IST. Details are in the attached Excel file, one sheet per alert type.",
            $summary,
            '#2c3e50',
            $report->workbook($sheets),
            'alert-report-' . $to->format('Y-m-d-Hi') . '.xlsx',
        ));

        return $sent ? $counts : [];
    }

    /** Sends a test mail with the saved settings; throws so the UI can show the SMTP error. */
    public function sendTest(string $to): void
    {
        $settings = AlertMailSetting::current();
        if (!$settings->isConfigured()) {
            throw new \RuntimeException('Save SMTP host, port and from address first.');
        }

        $this->mailer($settings)->to($to)->send(new AlertMail(
            '[TEST] Alert mail is working',
            'Test Mail',
            'If you can read this, alert e-mails from ' . config('app.name') . ' are configured correctly.',
            [],
            '#27ae60',
        ));
    }

    /** @param string|null $group null = every active recipient of any group */
    private function send(?string $group, AlertMail $mail): bool
    {
        try {
            $settings = AlertMailSetting::current();
            if (!$settings->enabled || !$settings->isConfigured()) {
                Log::warning('Alert mail skipped: alert mail disabled or SMTP not configured');
                return false;
            }

            $to = $group === null
                ? AlertMailRecipient::where('active', true)
                    ->where(fn ($q) => $q->where('gas', true)->orWhere('camera', true)->orWhere('face', true))
                    ->pluck('email')->unique()->values()->all()
                : AlertMailRecipient::emailsFor($group);
            if (!$to) {
                Log::warning('Alert mail skipped: no recipients for group', ['group' => $group]);
                return false;
            }

            $this->mailer($settings)->to($to)->send($mail);
            return true;
        } catch (\Throwable $e) {
            Log::error('Alert mail failed', ['group' => $group, 'message' => $e->getMessage()]);
            return false;
        }
    }

    /** A mailer built from the settings saved in the Alert Mail module (not .env). */
    private function mailer(AlertMailSetting $s): \Illuminate\Contracts\Mail\Mailer
    {
        Config::set('mail.mailers.alert_smtp', [
            'transport'  => 'smtp',
            'host'       => $s->host,
            'port'       => $s->port,
            'encryption' => $s->encryption ?: null,
            'username'   => $s->username ?: null,
            'password'   => $s->password ?: null,
            'timeout'    => 20,
        ]);
        Mail::purge('alert_smtp'); // settings may have changed since the last send

        $mailer = Mail::mailer('alert_smtp');
        $mailer->alwaysFrom($s->from_address, $s->from_name ?: config('app.name'));

        return $mailer;
    }

    private function time($at): string
    {
        return $at ? $at->copy()->timezone(self::TZ)->format('d M Y, h:i:s A') : '-';
    }
}
