<?php

namespace App\Services\AlertMail;

use App\Mail\AlertMail;
use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Models\CameraAlert;
use App\Models\SensorAlert;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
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
     * Excel alert report, sent at the report times chosen in the module, to every active
     * recipient of the gas / camera / face groups.
     * @param string|null $at "HH:MM" end of the window; null = latest scheduled time already passed
     * @return array<string, int> sheet => row count, or [] if nothing was sent
     */
    public function sendAlertReport(?string $at = null): array
    {
        $report = app(AlertReportService::class);
        [$from, $to] = $report->window(AlertMailSetting::current()->reportTimes(), $at);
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

    /**
     * Device offline report (NMS): the device types chosen in the module, one Excel sheet each,
     * to recipients of the "offline" group.
     * @return array<string, int> type => offline count, or [] if nothing was sent
     */
    public function sendOfflineReport(): array
    {
        $types = AlertMailSetting::current()->offlineTypes();
        if ($types === []) {
            Log::warning('Offline mail skipped: no device type selected');
            return [];
        }

        $sheets = [];
        $counts = [];
        foreach ($types as $type) {
            if (isset(AlertMailSetting::SENSOR_TYPES[$type])) {
                $sheets[$type] = $this->offlineSensorRows(AlertMailSetting::SENSOR_TYPES[$type]);
                $counts[$type] = array_sum(array_map(fn ($r) => (int) $r['Offline'], $sheets[$type]));
                continue;
            }
            $devices = $this->offlineDevices($type);
            $sheets[$type] = array_map(fn (array $d) => [
                'Device'      => (string) ($d['name'] ?? '-'),
                'Type'        => (string) ($d['type'] ?? $type),
                'Brand'       => (string) ($d['brand'] ?? '-'),
                'IP Address'  => (string) ($d['ip_address'] ?? '-'),
                'Region'      => (string) ($d['region_name'] ?? '-'),
                'Warehouse'   => (string) ($d['warehouse_name'] ?? '-'),
                'Last Polled' => $this->nmsTime($d['last_polled'] ?? null),
                'Severity'    => ucfirst((string) ($d['severity'] ?? '-')),
            ], $devices);
            $counts[$type] = count($sheets[$type]);

            if ($type === 'NVR') {
                // Camera-wise detail: how many and which cameras behind each NVR are offline.
                [$nvrSummary, $cameras] = $this->nvrCameraRows(array_flip(array_map(fn ($d) => (int) ($d['device_id'] ?? 0), $devices)));
                $sheets['NVR Camera Summary'] = $nvrSummary;
                $sheets['Offline Cameras'] = $cameras;
                $counts['Cameras (behind NVRs)'] = count($cameras);
            }
        }

        $summary = [];
        foreach ($counts as $type => $n) {
            $summary[] = ['Device Type' => $type, 'Offline' => (string) $n];
        }
        $now = now(self::TZ);

        $sent = $this->send('offline', new AlertMail(
            '[DEVICE OFFLINE] ' . array_sum($counts) . ' device(s) offline - ' . $now->format('d M Y h:i A'),
            'Device Offline Report',
            'Devices offline as of ' . $now->format('d M Y, h:i A') . ' IST. The full list is in the attached Excel file, one sheet per device type.',
            $summary,
            '#d35400',
            app(AlertReportService::class)->workbook($sheets),
            'device-offline-' . $now->format('Y-m-d-Hi') . '.xlsx',
        ));

        return $sent ? $counts : [];
    }

    /** @return array<int, array> offline devices of one type, straight from NMS (not cached) */
    private function offlineDevices(string $type): array
    {
        $base = rtrim(config('external-apis.nms_base', config('apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1')), '/');

        $resp = Http::timeout(60)->withoutVerifying()
            ->get($base . '/alerts/offline', ['type' => $type, 'limit' => 500]); // API max is 500 per call
        if (!$resp->successful()) {
            throw new \RuntimeException("NMS offline list failed for {$type}: HTTP " . $resp->status());
        }

        return array_values(array_filter(
            $resp->json('data') ?? [],
            fn ($d) => is_array($d) && strcasecmp((string) ($d['type'] ?? $type), $type) === 0,
        ));
    }

    /**
     * All NMS cameras grouped by NVR.
     * @param array<int, int> $nvrOffline offline NVR ids (as keys)
     * @return array{0: array, 1: array} [summary of NVRs that have offline cameras, offline camera list]
     */
    private function nvrCameraRows(array $nvrOffline): array
    {
        $base = rtrim(config('external-apis.nms_base', config('apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1')), '/');
        $resp = Http::timeout(120)->withoutVerifying()->get($base . '/cameras'); // whole list in one call
        if (!$resp->successful()) {
            throw new \RuntimeException('NMS camera list failed: HTTP ' . $resp->status());
        }

        $clean = fn ($v) => ($v === null || $v === '' || $v === '—') ? '-' : (string) $v;
        $nvrs = [];
        $offline = [];
        foreach ($resp->json('data') ?? [] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $id = (int) ($c['nvr_id'] ?? 0);
            $nvrStatus = isset($nvrOffline[$id]) ? 'Offline' : 'Online';
            $nvrs[$id] ??= [
                'Region'           => $clean($c['region_name'] ?? null),
                'Warehouse'        => $clean($c['warehouse_name'] ?? null),
                'NVR'              => $clean($c['nvr_name'] ?? null),
                'NVR Status'       => $nvrStatus,
                'Total Cameras'    => 0,
                'Online Cameras'   => 0,
                'Offline Cameras'  => 0,
                'Offline Channels' => [],
            ];
            $nvrs[$id]['Total Cameras']++;

            if (strcasecmp((string) ($c['status'] ?? ''), 'online') === 0) {
                $nvrs[$id]['Online Cameras']++;
                continue;
            }
            $nvrs[$id]['Offline Cameras']++;
            $nvrs[$id]['Offline Channels'][] = $clean($c['channel'] ?? null);

            $offline[] = [
                'Region'     => $clean($c['region_name'] ?? null),
                'Warehouse'  => $clean($c['warehouse_name'] ?? null),
                'NVR'        => $clean($c['nvr_name'] ?? null),
                'NVR Status' => $nvrStatus,
                'Channel'    => $clean($c['channel'] ?? null),
                'Camera'     => $clean($c['camera_name'] ?? null),
                'IP'         => $clean($c['ip'] ?? null),
                'Resolution' => $clean($c['resolution'] ?? null),
            ];
        }

        $summary = [];
        foreach ($nvrs as $n) {
            if ($n['Offline Cameras'] > 0) {
                $n['Offline Channels'] = implode(', ', $n['Offline Channels']);
                $summary[] = array_map('strval', $n);
            }
        }

        $byPlace = fn ($a, $b) => [$a['Region'], $a['Warehouse'], $a['NVR']] <=> [$b['Region'], $b['Warehouse'], $b['NVR']];
        usort($summary, $byPlace);
        usort($offline, fn ($a, $b) => $byPlace($a, $b) ?: ((int) $a['Channel'] <=> (int) $b['Channel']));

        return [$summary, $offline];
    }

    /**
     * Warehouses with offline CO2 or PH3 sensors, from the CO2/PH3 summary API (counts per warehouse).
     * @param string $gas 'CO2' or 'PH3'
     */
    private function offlineSensorRows(string $gas): array
    {
        $resp = Http::timeout(60)->withoutVerifying()->get(config('external-apis.co2_summary'));
        if (!$resp->successful()) {
            throw new \RuntimeException("CO2/PH3 summary failed: HTTP " . $resp->status());
        }

        $rows = [];
        foreach ($resp->json('locationWise') ?? [] as $loc) {
            $offline = (int) ($loc["offline{$gas}"] ?? 0);
            if ($offline <= 0) {
                continue;
            }
            $rows[] = [
                'State'     => (string) ($loc['state'] ?? '-'),
                'Warehouse' => (string) ($loc['locationName'] ?? '-'),
                'CWC Code'  => (string) ($loc['cwcCode'] ?? '-'),
                'Total'     => (string) ($loc["totalSensors{$gas}"] ?? 0),
                'Online'    => (string) ($loc["online{$gas}"] ?? 0),
                'Offline'   => (string) $offline,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['State'], $a['Warehouse']] <=> [$b['State'], $b['Warehouse']]);

        return $rows;
    }

    private function nmsTime(?string $at): string
    {
        try {
            return $at ? \Carbon\Carbon::parse($at)->timezone(self::TZ)->format('d M Y, h:i:s A') : '-';
        } catch (\Throwable) {
            return $at;
        }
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
