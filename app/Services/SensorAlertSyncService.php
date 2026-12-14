<?php

namespace App\Services;

use App\Models\SensorAlert;
use App\Models\SensorAlertReading;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Creates CO2/PH3 alerts from live severe and critical readings. A sensor has at
 * most one non-closed alert, which tracks its max and latest reading.
 */
class SensorAlertSyncService
{
    private const LEVELS = [SensorAlert::LEVEL_SEVERE, SensorAlert::LEVEL_CRITICAL];
    private const TYPES = ['CO2' => SensorAlert::TYPE_CO2, 'PH3' => SensorAlert::TYPE_PH3];
    private const PAGE_SIZE = 500;

    public function __construct(
        private GasAlertService $gas,
        private AlertFeedReader $reader,
        private SensorAlertService $alerts,
    ) {
    }

    /**
     * @return array<string, int|null> readings applied per level (null if it failed)
     */
    public function syncAll(): array
    {
        $results = [];

        foreach (self::LEVELS as $level) {
            // One broken feed must not stop the other from syncing.
            try {
                $results[$level] = $this->reader->read(
                    'sensor_alert_sync_cursors',
                    $level,
                    fn (int $page, string $from) => $this->fetchPage($level, $page, $from),
                    fn (array $row) => $this->normalize($row, $level),
                    fn (array $reading) => $this->apply($reading),
                );
            } catch (\Throwable $e) {
                Log::error('Sensor alert sync failed', ['level' => $level, 'message' => $e->getMessage()]);
                $results[$level] = null;
            }
        }

        return $results;
    }

    /** No deviceTypeId: one call returns both gases, and rows are routed by their own deviceType. */
    private function fetchPage(string $level, int $page, string $from): array
    {
        $payload = $this->gas->fetchAlerts([
            'alertType'  => $level,
            'fromDate'   => $from,
            'pageNumber' => $page,
            'pageSize'   => self::PAGE_SIZE,
        ]);

        $rows = $payload['data'] ?? [];

        return [$rows, count($rows) < self::PAGE_SIZE || $page * self::PAGE_SIZE >= (int) ($payload['totalCount'] ?? 0)];
    }

    private function normalize(array $row, string $level): ?array
    {
        $type = self::TYPES[strtoupper(trim((string) ($row['deviceType'] ?? '')))] ?? null;
        $time = $row['recordTime'] ?? $row['regDate'] ?? null;
        $code = $row['warehouseCode'] ?? null;
        $key  = $row['deviceCode'] ?? null;

        if (!$type || !$time || !$code || !$key || !isset($row['id']) || !is_numeric($row['deviceValue'] ?? null)) {
            return null;
        }

        $place = trim(($row['shadName'] ?? '') . ' ' . ($row['columnName'] ?? ''));

        return [
            // Upstream can refresh a row's time under the same id, which is a new reading.
            'id'             => $row['id'] . '@' . $time,
            'at'             => Carbon::parse($time, AlertFeedReader::FEED_TZ)->utc(),
            'device_type'    => $type,
            'level'          => $level,
            'sensor_device'  => $key,
            'warehouse_code' => $code,
            'warehouse_name' => $row['locationName'] ?? $row['location'] ?? null,
            'nms_id'         => isset($row['nms_id']) ? (int) $row['nms_id'] : null,
            'device_label'   => trim(($row['deviceName'] ?? $key) . ($place !== '' ? " · $place" : '')),
            'value'          => (float) $row['deviceValue'],
        ];
    }

    private function apply(array $reading): void
    {
        // A late reading from before an alert was closed must not reopen it.
        $alreadyClosed = SensorAlert::where('sensor_device_id', $reading['sensor_device'])
            ->where('closed_at', '>=', $reading['at'])
            ->exists();
        if ($alreadyClosed) {
            return;
        }

        $alert = SensorAlert::where('open_key', $reading['sensor_device'])->first();

        if (!$alert) {
            $alert = SensorAlert::create([
                'sensor_device_id' => $reading['sensor_device'],
                'open_key'         => $reading['sensor_device'],
                'device_type'      => $reading['device_type'],
                'level'            => $reading['level'],
                'warehouse_code'   => $reading['warehouse_code'],
                'warehouse_name'   => $reading['warehouse_name'],
                'nms_id'           => $reading['nms_id'],
                'device_label'     => $reading['device_label'],
                'start_time'       => $reading['at'],
                'start_reading'    => $reading['value'],
                'max_reading'    => $reading['value'],
                'max_reading_at'   => $reading['at'],
                'last_reading'     => $reading['value'],
                'last_reading_at'  => $reading['at'],
            ]);
            $this->record($alert, $reading);
            return;
        }

        if ($reading['level'] === SensorAlert::LEVEL_CRITICAL) {
            $alert->level = SensorAlert::LEVEL_CRITICAL;
        }
        if ($reading['at']->lt($alert->start_time)) {
            $alert->start_time    = $reading['at'];
            $alert->start_reading = $reading['value'];
        }
        if ($reading['value'] > $alert->max_reading) {
            $alert->max_reading    = $reading['value'];
            $alert->max_reading_at = $reading['at'];
        }
        if ($reading['at']->gte($alert->last_reading_at)) {
            $alert->last_reading    = $reading['value'];
            $alert->last_reading_at = $reading['at'];
        }
        $alert->save();
        $this->record($alert, $reading);
    }

    /** Keeps the reading for the alert's trend graph; a repeat of the same time is ignored. */
    private function record(SensorAlert $alert, array $reading): void
    {
        SensorAlertReading::insertOrIgnore([
            'alert_id' => $alert->id,
            'value'    => $reading['value'],
            'level'    => $reading['level'],
            'read_at'  => $reading['at'],
        ]);
    }
}
