<?php

namespace App\Services;

use App\Models\AlertAction;
use App\Models\SensorAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The action-taking flow for CO2/PH3 alerts: options, submitting actions, closing.
 */
class SensorAlertService
{
    public const CODE_AERATION    = 'aeration_done';
    public const CODE_FUMIGATION  = 'fumigation_in_process';
    public const CODE_OTHER       = 'other';

    private const OPTIONS = [
        SensorAlert::TYPE_CO2 => [
            ['code' => self::CODE_AERATION, 'label' => 'Aeration Done'],
            ['code' => 'infestation_checked_satisfactory', 'label' => 'Checked for Infestation and Found Satisfactory'],
            ['code' => 'fumigation_initiated', 'label' => 'Spray / Fumigation Carried Out / Initiated'],
            ['code' => self::CODE_OTHER, 'label' => 'Other', 'requires_remarks' => true],
        ],
        SensorAlert::TYPE_PH3 => [
            ['code' => self::CODE_AERATION, 'label' => 'Aeration Done'],
            ['code' => self::CODE_FUMIGATION, 'label' => 'Fumigation in process for entire compartment, hence compartment is closed till completion of fumigation'],
            [
                'code'             => self::CODE_OTHER,
                'label'            => 'Others',
                'requires_remarks' => true,
                'helper_text'      => 'If PH3 concentration is high, confirm fumigation efficacy by checking MLCL cover and sealing',
            ],
        ],
    ];

    public function __construct(private GasAlertService $gas)
    {
    }

    public function options(string $deviceType): array
    {
        return array_map(fn (array $option) => $option + [
            'requires_remarks' => false,
            'helper_text'      => null,
        ], self::OPTIONS[$deviceType] ?? []);
    }

    public function validCodes(string $deviceType): array
    {
        return array_column(self::OPTIONS[$deviceType] ?? [], 'code');
    }

    public function labelsFor(string $deviceType, array $codes): array
    {
        $labels = array_column(self::OPTIONS[$deviceType] ?? [], 'label', 'code');

        return array_map(fn (string $code) => $labels[$code] ?? $code, $codes);
    }

    /**
     * The sensor's latest reading from upstream, or the last one synced if
     * upstream cannot be reached.
     *
     * @return array{value: float, at: ?Carbon, live: bool}
     */
    public function currentReading(SensorAlert $alert): array
    {
        $device = $alert->nms_id ? ($this->gas->devicesForWarehouse($alert->nms_id)[$alert->sensor_device_id] ?? null) : null;

        if ($device && is_numeric($device['latestReading'] ?? null)) {
            return [
                'value' => (float) $device['latestReading'],
                'at'    => empty($device['latestReadingTime'])
                    ? null
                    : Carbon::parse($device['latestReadingTime'], AlertFeedReader::FEED_TZ)->utc(),
                'live'  => true,
            ];
        }

        return ['value' => $alert->last_reading, 'at' => $alert->last_reading_at, 'live' => false];
    }

    /**
     * All reading fields come from the server; nothing here is taken from the client.
     */
    public function submitAction(SensorAlert $alert, array $codes, ?string $remarks, int $userId): AlertAction
    {
        $current = $this->currentReading($alert);

        return DB::transaction(function () use ($alert, $codes, $remarks, $userId, $current) {
            $action = $alert->actions()->create([
                'action_codes'    => array_values(array_unique($codes)),
                'remarks'         => $remarks,
                'start_time'      => $alert->start_time,
                'max_reading'     => $alert->max_reading,
                'max_reading_at'  => $alert->max_reading_at,
                'current_reading' => $current['value'],
                'taken_by'        => $userId,
            ]);

            $alert->update(['status' => SensorAlert::STATUS_ACTION_TAKEN]);

            return $action;
        });
    }

    /**
     * True while a PH3 compartment is under fumigation: a fumigation action has
     * been submitted with no aeration after it. An aeration from before the
     * fumigation does not count.
     */
    public function isFumigationPending(SensorAlert $alert): bool
    {
        if ($alert->device_type !== SensorAlert::TYPE_PH3) {
            return false;
        }

        $pending = false;
        foreach ($alert->actions as $action) {
            if (in_array(self::CODE_FUMIGATION, $action->action_codes, true)) {
                $pending = true;
            } elseif (in_array(self::CODE_AERATION, $action->action_codes, true)) {
                $pending = false;
            }
        }

        return $pending;
    }

    public function closeBlockReason(SensorAlert $alert): ?string
    {
        if ($alert->isClosed()) {
            return 'This alert is already closed.';
        }
        if ($alert->status === SensorAlert::STATUS_OPEN) {
            return 'Take an action on this alert before closing it.';
        }
        if ($this->isFumigationPending($alert)) {
            return 'Fumigation is in process. Submit "Aeration Done" before closing this alert.';
        }

        return null;
    }

    /**
     * @param  int|null  $userId  null when the reading returned to normal on its own
     */
    public function close(SensorAlert $alert, ?int $userId, ?Carbon $at = null): void
    {
        $alert->update([
            'status'    => SensorAlert::STATUS_CLOSED,
            'open_key'  => null,
            'closed_at' => $at ?? now(),
            'closed_by' => $userId,
        ]);
    }
}
