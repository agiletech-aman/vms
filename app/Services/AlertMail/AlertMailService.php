<?php

namespace App\Services\AlertMail;

use App\Mail\AlertMail;
use App\Models\AlertMailLog;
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
        if (!$this->instantOn('gas')) {
            return 0;
        }

        $alerts = SensorAlert::whereNotNull('open_key')
            ->whereIn('level', [SensorAlert::LEVEL_SEVERE, SensorAlert::LEVEL_CRITICAL])
            ->orderByRaw("CASE WHEN level = 'critical' THEN 0 ELSE 1 END")
            ->orderBy('warehouse_code')
            ->get();

        if ($alerts->isEmpty()) {
            return 0;
        }

        $sent = $this->deliver('gas', function (?AlertMailRecipient $r) use ($alerts) {
            $mine = $r ? $alerts->filter(fn (SensorAlert $a) => $r->allowsWarehouse($a->warehouse_code, $a->warehouse_name)) : $alerts;

            return $mine->isEmpty() ? null : $this->gasDigestMail($mine);
        });

        return $sent ? $alerts->count() : 0;
    }

    private function gasDigestMail(\Illuminate\Support\Collection $alerts): AlertMail
    {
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

        return new AlertMail(
            "[CO2/PH3] {$alerts->count()} open alert(s) - {$critical} critical",
            'CO2 / PH3 Gas Alerts',
            "{$alerts->count()} sensor(s) are in severe/critical state ({$critical} critical). This mail is sent daily at 10:00 and 15:00 until they are closed.",
            $rows,
            $critical ? '#c0392b' : '#e67e22',
        );
    }

    public function sendCameraAlert(CameraAlert $alert): void
    {
        if (!$this->instantOn($alert->type)) {
            return;
        }

        $type = ucfirst($alert->type);

        $mail = new AlertMail(
            trim("[{$type} ALERT] {$alert->warehouse_code} " . ($alert->warehouse_name ?? '')),
            "{$type} Detected",
            "A new {$alert->type} detection was reported by a camera. Please check and acknowledge it in Alert Management.",
            [[
                'Type'        => $type,
                'Warehouse'   => trim($alert->warehouse_code . ' ' . ($alert->warehouse_name ?? '')),
                'Camera'      => $alert->device_label ?? $alert->device_key,
                'Confidence'  => $alert->confidence === null ? '-' : $alert->confidence . '%',
                'Detected At' => $this->time($alert->first_seen_at),
                'Image'       => $alert->imageUrl(),
            ]],
            $alert->type === 'rodent' ? '#8e44ad' : '#c0392b',
        );

        $this->deliver('camera', fn (?AlertMailRecipient $r) =>
            !$r || $r->allowsWarehouse($alert->warehouse_code, $alert->warehouse_name) ? $mail : null);
    }

    /**
     * Instant mail for NVR / BTS / Workstation devices that just went offline, to the "device" group.
     * @param array<int, array> $devices NMS offline rows (name, type, warehouse_name, region_name, ip_address, last_polled)
     */
    public function sendDeviceOffline(array $devices): void
    {
        if ($devices === []) {
            return;
        }

        $this->deliver('device', function (?AlertMailRecipient $r) use ($devices) {
            $mine = $r ? array_values(array_filter($devices, fn (array $d) => $r->allowsWarehouse($d['warehouse_name'] ?? null))) : $devices;

            return $mine === [] ? null : $this->deviceOfflineMail($mine);
        });
    }

    private function deviceOfflineMail(array $devices): AlertMail
    {
        $rows = array_map(fn (array $d) => [
            'Device'      => (string) ($d['name'] ?? '-'),
            'Type'        => (string) ($d['type'] ?? '-'),
            'Region'      => (string) ($d['region_name'] ?? '-'),
            'Warehouse'   => (string) ($d['warehouse_name'] ?? '-'),
            'IP Address'  => (string) ($d['ip_address'] ?? '-'),
            'Last Polled' => $this->nmsTime($d['last_polled'] ?? null),
        ], $devices);

        $types = implode(' / ', array_unique(array_map(fn ($d) => (string) ($d['type'] ?? 'Device'), $devices)));
        $first = $devices[0]['warehouse_name'] ?? '';

        return new AlertMail(
            count($devices) === 1
                ? trim("[{$types} OFFLINE] " . ($devices[0]['name'] ?? '') . ' ' . $first)
                : '[DEVICE OFFLINE] ' . count($devices) . " {$types} device(s) went offline",
            'Device Offline',
            count($devices) . ' device(s) just went offline. Please check them in NMS.',
            $rows,
            '#d35400',
        );
    }

    /** @return array<int, array> offline devices of one NMS type (NVR / BTS / Workstation) */
    public function offlineDevicesOf(string $type): array
    {
        return $this->offlineDevices($type);
    }

    /** @param array<int, array> $logs FRS detection log rows */
    public function sendUnknownFaces(array $logs): void
    {
        if ($logs === [] || !$this->instantOn('face')) {
            return;
        }

        $this->deliver('face', function (?AlertMailRecipient $r) use ($logs) {
            $mine = $r ? array_values(array_filter($logs, fn (array $log) => $r->allowsWarehouse($log['warehouse'] ?? null))) : $logs;

            return $mine === [] ? null : $this->unknownFacesMail($mine);
        });
    }

    private function unknownFacesMail(array $logs): AlertMail
    {
        $rows = array_map(fn (array $log) => [
            'Time'       => (string) ($log['timestamp'] ?? '-'),
            'Region'     => (string) ($log['region'] ?? '-'),
            'Warehouse'  => (string) ($log['warehouse'] ?? '-'),
            'Camera'     => (string) ($log['camera_label'] ?? '-'),
            'Confidence' => (string) ($log['confidence'] ?? '-'),
            'Image'      => \App\Services\FrsService::imageUrl($log['frame_path'] ?? $log['crop_path'] ?? null),
        ], $logs);

        return new AlertMail(
            '[UNKNOWN FACE] ' . count($logs) . ' unknown person(s) detected',
            'Unknown Face Detected',
            count($logs) . ' unknown person(s) were detected by FRS cameras.',
            $rows,
            '#2c3e50',
        );
    }

    /**
     * Excel alert report, sent at the report times chosen in the module, to every active
     * recipient of the gas / camera / face groups.
     * @param string|null $at "HH:MM" end of the window; null = latest scheduled time already passed
     * @return array<string, int> sheet => row count, or [] if nothing was sent
     */
    public function sendAlertReport(?string $at = null, ?array $onlyIds = null): array
    {
        $report = app(AlertReportService::class);
        $recipients = AlertMailRecipient::where('active', true)
            ->where('report', true)
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->get();

        // Each recipient's window runs from its own previous report time, so recipients
        // are handled in batches that share the same report times.
        $counts = [];
        $sent = 0;
        $built = [];
        // Batches share report times and report length (last N days, or since the previous send).
        foreach ($recipients->groupBy(fn (AlertMailRecipient $r) => implode(',', $r->reportTimes()) . '|' . $r->periodKey()) as $batch) {
            [$from, $to] = $report->window($batch->first()->reportTimes(), $at);
            [$from, $to] = $batch->first()->reportWindow($from, $to);
            $key = $from->toIso8601String() . '|' . $to->toIso8601String();
            $sheets = $built[$key] ??= $report->sheets($from, $to);
            $counts = array_map('count', $sheets);
            $period = $from->format('d M Y h:i A') . ' to ' . $to->format('d M Y h:i A');

            // Sent even when a recipient's sheets are empty, as before: it confirms there were no alerts.
            $sent += $this->deliver(null, function (?AlertMailRecipient $r, ?AlertMailRecipient $sample = null) use ($sheets, $period, $report, $to) {
                $who = $r ?? $sample;
                $mine = $this->sheetsFor($r, array_intersect_key($sheets, array_flip($who->reportSheets())));
                if ($mine === []) {
                    return null;
                }
                $summary = [];
                foreach ($mine as $title => $rows) {
                    $summary[] = ['Alert' => $title, 'Count' => (string) count($rows)];
                }

                return new AlertMail(
                    '[ALERT REPORT] ' . array_sum(array_map('count', $mine)) . ' alert(s) - ' . $period,
                    'Alert Report',
                    "Alerts from {$period} IST. Details are in the attached Excel file, one sheet per alert type.",
                    $summary,
                    '#2c3e50',
                    $report->workbook($mine),
                    'alert-report-' . $to->format('Y-m-d-Hi') . '.xlsx',
                );
            }, fn (AlertMailRecipient $r) => implode(',', $r->reportSheets()), $batch->pluck('id')->all());
        }

        return $sent ? $counts : [];
    }

    /**
     * Device offline report (NMS): the device types chosen in the module, one Excel sheet each,
     * to recipients of the "offline" group.
     * @return array<string, int> type => offline count, or [] if nothing was sent
     */
    public function sendOfflineReport(?array $onlyIds = null): array
    {
        // Every device type (the per-type choice was removed from the Alert Mail page).
        $types = AlertMailSetting::OFFLINE_TYPES;
        if ($types === []) {
            Log::warning('Offline mail skipped: no device type selected');
            return [];
        }

        $sheets = [];
        foreach ($types as $type) {
            if (isset(AlertMailSetting::SENSOR_TYPES[$type])) {
                $sheets[$type] = $this->offlineSensorRows(AlertMailSetting::SENSOR_TYPES[$type]);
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

            if ($type === 'NVR') {
                // Camera-wise detail: how many and which cameras behind each NVR are offline.
                [$nvrSummary, $cameras] = $this->nvrCameraRows(array_flip(array_map(fn ($d) => (int) ($d['device_id'] ?? 0), $devices)));
                $sheets['NVR Camera Summary'] = $nvrSummary;
                $sheets['Offline Cameras'] = $cameras;
            }
        }

        $now = now(self::TZ);
        $counts = $this->offlineCounts($types, $sheets);

        $sent = $this->deliver('offline', function (?AlertMailRecipient $r) use ($types, $sheets, $now) {
            $mine = $this->sheetsFor($r, $sheets);
            $mineCounts = $this->offlineCounts($types, $mine);
            $summary = [];
            foreach ($mineCounts as $type => $n) {
                $summary[] = ['Device Type' => $type, 'Offline' => (string) $n];
            }

            return new AlertMail(
                '[DEVICE OFFLINE] ' . array_sum($mineCounts) . ' device(s) offline - ' . $now->format('d M Y h:i A'),
                'Device Offline Report',
                'Devices offline as of ' . $now->format('d M Y, h:i A') . ' IST. The full list is in the attached Excel file, one sheet per device type.',
                $summary,
                '#d35400',
                app(AlertReportService::class)->workbook($mine),
                'device-offline-' . $now->format('Y-m-d-Hi') . '.xlsx',
            );
        }, null, $onlyIds);

        return $sent ? $counts : [];
    }

    /**
     * Escalation report: alerts still open 24 hours after they started, sent at the recipient's
     * report times to recipients with "Escalation Report" on, each seeing only their warehouses.
     * Nothing is sent when no alert is that old.
     * @return array<string, int> sheet => count, or [] if nothing was sent
     */
    public function sendEscalationReport(?array $onlyIds = null): array
    {
        $now = now(self::TZ);
        $sheets = app(AlertReportService::class)->escalationSheets($now->toImmutable());
        $counts = array_map('count', $sheets);
        if (array_sum($counts) === 0) {
            return [];
        }

        $sent = $this->deliver('escalation', function (?AlertMailRecipient $r) use ($sheets, $now) {
            $mine = array_filter($this->sheetsFor($r, $sheets));
            if ($mine === []) {
                return null;
            }
            $summary = [];
            foreach ($mine as $title => $rows) {
                $summary[] = ['Alert' => $title, 'Open 24+ hours' => (string) count($rows)];
            }
            $total = array_sum(array_map('count', $mine));

            return new AlertMail(
                "[ESCALATION] {$total} alert(s) open for more than 24 hours - " . $now->format('d M Y h:i A'),
                'Escalation Report',
                "{$total} alert(s) were raised more than 24 hours ago and are still not closed, as of " . $now->format('d M Y, h:i A') . ' IST. Please close them in Alert Management. Details are in the attached Excel file.',
                $summary,
                '#c0392b',
                app(AlertReportService::class)->workbook($mine),
                'escalation-' . $now->format('Y-m-d-Hi') . '.xlsx',
            );
        }, null, $onlyIds);

        return $sent ? $counts : [];
    }

    /** Offline count per device type (sensor sheets hold a count per warehouse). */
    private function offlineCounts(array $types, array $sheets): array
    {
        $counts = [];
        foreach ($types as $type) {
            $rows = $sheets[$type] ?? [];
            $counts[$type] = isset(AlertMailSetting::SENSOR_TYPES[$type])
                ? array_sum(array_map(fn ($r) => (int) $r['Offline'], $rows))
                : count($rows);
            if ($type === 'NVR') {
                $counts['Cameras (behind NVRs)'] = count($sheets['Offline Cameras'] ?? []);
            }
        }

        return $counts;
    }

    /**
     * Report sheets cut down to the recipient's warehouses (null = all data).
     * Rows are matched on whichever of Warehouse / Warehouse Name / CWC Code they carry.
     */
    private function sheetsFor(?AlertMailRecipient $r, array $sheets): array
    {
        if (!$r) {
            return $sheets;
        }

        return array_map(fn (array $rows) => array_values(array_filter($rows, fn (array $row) => $r->allowsWarehouse(
            $row['Warehouse'] ?? null, $row['Warehouse Name'] ?? null, $row['CWC Code'] ?? null,
        ))), $sheets);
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

        $subject = '[TEST] Alert mail is working';
        try {
            $this->mailer($settings)->to($to)->bcc($this->bccFor((array) $to))->send(new AlertMail(
                $subject,
                'Test Mail',
                'If you can read this, alert e-mails from ' . config('app.name') . ' are configured correctly.',
                [],
                '#27ae60',
            ));
        } catch (\Throwable $e) {
            AlertMailLog::record('test', $subject, [$to], $e->getMessage());
            throw $e;
        }
        AlertMailLog::record('test', $subject, [$to]);
    }

    /**
     * Sends one alert mail to the recipients of a group, each seeing only their data.
     *
     * $build(null) makes the full-data mail, which goes out once to every "All Data"
     * recipient together. Each warehouse recipient gets $build($recipient), built from
     * their warehouses only; null means nothing for them, so no mail. A warehouse
     * recipient with no warehouses never receives anything.
     *
     * @param string|null $group null = every active recipient of the gas, camera or face groups
     * @param callable(?AlertMailRecipient, ?AlertMailRecipient): ?AlertMail $build
     * @param callable(AlertMailRecipient): string|null $adminKey splits All Data recipients into batches
     * @param int[]|null $onlyIds only these recipients (null = everyone in the group)
     * @return int mails sent
     */
    private function deliver(?string $group, callable $build, ?callable $adminKey = null, ?array $onlyIds = null): int
    {
        try {
            $settings = AlertMailSetting::current();
            if (!$settings->enabled || !$settings->isConfigured()) {
                Log::warning('Alert mail skipped: alert mail disabled or SMTP not configured');
                return 0;
            }

            $recipients = AlertMailRecipient::where('active', true)
                ->where($group ?? 'report', true) // null = the scheduled alert report
                ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
                ->get();
            if ($recipients->isEmpty()) {
                Log::warning('Alert mail skipped: no recipients for group', ['group' => $group]);
                return 0;
            }
        } catch (\Throwable $e) {
            Log::error('Alert mail failed', ['group' => $group, 'message' => $e->getMessage()]);
            return 0;
        }

        [$admins, $managers] = $recipients->partition(fn (AlertMailRecipient $r) => $r->seesAll());
        $sent = 0;

        $batches = [];
        // All Data recipients share one mail; $adminKey splits them when their mails differ
        // (e.g. which report sheets they get). $build gets one of the batch as its second argument.
        foreach ($admins->groupBy(fn (AlertMailRecipient $r) => $adminKey ? $adminKey($r) : '') as $batch) {
            $batches[] = [$batch->pluck('email')->unique()->values()->all(), fn () => $build(null, $batch->first())];
        }
        foreach ($managers as $r) {
            $batches[] = [[$r->email], fn () => $build($r)];
        }

        // The same e-mail may be in several rows (each with its own schedule). Instant alerts
        // (gas / camera / face) go to it once; scheduled reports go once per row on purpose.
        $instant = in_array($group, ['gas', 'camera', 'face', 'device'], true);
        $mailed = [];

        foreach ($batches as [$to, $make]) {
            if ($instant) {
                $to = array_values(array_diff($to, $mailed));
                if ($to === []) {
                    continue;
                }
            }
            try {
                $mail = $make();
                if ($mail === null) {
                    continue;
                }
                if ($instant) {
                    array_push($mailed, ...$to);
                }
                $this->mailer($settings)->to($to)->bcc($this->bccFor((array) $to))->send($mail);
                $sent++;
                AlertMailLog::record($group ?? 'report', $mail->subjectLine, $to);
            } catch (\Throwable $e) {
                // One bad recipient must not stop the others.
                Log::error('Alert mail failed', ['group' => $group, 'to' => $to, 'message' => $e->getMessage()]);
                AlertMailLog::record($group ?? 'report', isset($mail) ? $mail->subjectLine : '(mail not built)', $to, $e->getMessage());
            }
        }

        return $sent;
    }

    /** Every alert mail is also sent (BCC) to this address. */
    public const ALWAYS_BCC = 'noreply@agiletech.net.in';

    /** BCC list for a mail, skipped when that address is already a direct recipient. */
    private function bccFor(array $to): array
    {
        $to = array_map(fn ($a) => strtolower(trim((string) $a)), $to);

        return in_array(self::ALWAYS_BCC, $to, true) ? [] : [self::ALWAYS_BCC];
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

    /** Instant mail toggle from the Alert Mail page; a settings read failure never blocks the mail. */
    private function instantOn(string $key): bool
    {
        try {
            return AlertMailSetting::current()->instantEnabled($key);
        } catch (\Throwable) {
            return true;
        }
    }

    private function time($at): string
    {
        return $at ? $at->copy()->timezone(self::TZ)->format('d M Y, h:i:s A') : '-';
    }
}
