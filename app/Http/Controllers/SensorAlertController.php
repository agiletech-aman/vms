<?php

namespace App\Http\Controllers;

use App\Http\Requests\CloseSensorAlertRequest;
use App\Http\Requests\StoreSensorAlertActionRequest;
use App\Models\SensorAlert;
use App\Services\SensorAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SensorAlertController extends Controller
{
    public function __construct(private SensorAlertService $alerts)
    {
    }

    public function options(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deviceType' => ['required', Rule::in([SensorAlert::TYPE_CO2, SensorAlert::TYPE_PH3])],
        ]);

        return response()->json(['options' => $this->alerts->options($validated['deviceType'])]);
    }

    /** The server-computed values for the Take Action form. */
    public function show(SensorAlert $sensorAlert): JsonResponse
    {
        abort_unless(AlertManagementController::canViewAlert($sensorAlert->warehouse_code), 403);

        $sensorAlert->load(['actions.author:id,name', 'readings']);
        $current = $this->alerts->currentReading($sensorAlert);

        return response()->json([
            'id'                 => $sensorAlert->id,
            'device_type'        => $sensorAlert->device_type,
            'level'              => $sensorAlert->level,
            'status'             => $sensorAlert->status,
            'device'             => $sensorAlert->device_label,
            'start_time'         => AlertManagementController::formatTime($sensorAlert->start_time),
            'start_reading'      => $sensorAlert->start_reading,
            'max_reading'        => $sensorAlert->max_reading,
            'max_reading_at'     => AlertManagementController::formatTime($sensorAlert->max_reading_at),
            // The last reading recorded while the alert was open; only final once it is closed.
            'end_reading'        => $sensorAlert->isClosed() ? $sensorAlert->last_reading : null,
            'end_reading_at'     => $sensorAlert->isClosed() ? AlertManagementController::formatTime($sensorAlert->last_reading_at) : null,
            'closed_at'          => AlertManagementController::formatTime($sensorAlert->closed_at),
            'current_reading'    => $current['value'],
            'current_reading_at' => AlertManagementController::formatTime($current['at']),
            'current_is_live'    => $current['live'],
            'trend'              => $this->trend($sensorAlert, $current),
            'compartment_closed' => $this->alerts->isFumigationPending($sensorAlert),
            'close_block_reason' => $this->alerts->closeBlockReason($sensorAlert),
            'options'            => $this->alerts->options($sensorAlert->device_type),
            'history'            => $sensorAlert->actions->map(fn ($action) => [
                'actions' => $this->alerts->labelsFor($sensorAlert->device_type, $action->action_codes),
                'remarks' => $action->remarks,
                'by'      => $action->author?->name ?? 'Unknown',
                'at'      => AlertManagementController::formatTime($action->created_at),
            ])->values(),
        ]);
    }

    /**
     * Points for the reading graph: every stored reading, or for alerts synced
     * before readings were stored, the start / max / last readings. The current
     * reading is added at the end when it is newer.
     *
     * @return list<array{t: int, v: float}> t in epoch milliseconds
     */
    private function trend(SensorAlert $alert, array $current): array
    {
        $points = $alert->readings->map(fn ($r) => [$r->read_at, $r->value])->all();

        if (!$points) {
            $points = array_filter([
                [$alert->start_time, $alert->start_reading],
                [$alert->max_reading_at, $alert->max_reading],
                [$alert->last_reading_at, $alert->last_reading],
            ], fn ($p) => $p[0] && $p[1] !== null);
        }
        if ($current['at'] && $current['at']->gt($alert->last_reading_at)) {
            $points[] = [$current['at'], $current['value']];
        }

        return collect($points)
            ->map(fn ($p) => ['t' => $p[0]->getTimestampMs(), 'v' => (float) $p[1]])
            ->unique('t')->sortBy('t')->values()->all();
    }

    public function storeAction(StoreSensorAlertActionRequest $request, SensorAlert $sensorAlert): JsonResponse
    {
        abort_unless($request->user()->can('act_sensor_alerts'), 403, 'You do not have permission for this action.');

        if ($sensorAlert->ro_remark !== null) {
            return response()->json(['message' => 'Regional Manager has already remarked on this alert; WM remark is closed.'], 409);
        }

        $validated = $request->validated();

        $action = $this->alerts->submitAction(
            $sensorAlert,
            $validated['action_codes'],
            $validated['remarks'] ?? null,
            $request->user()->id,
        );

        // Auto close after remark when the user has that permission and nothing blocks closing.
        $sensorAlert->refresh();
        if ($request->user()->can('auto_close_sensor_alerts') && $this->alerts->closeBlockReason($sensorAlert) === null) {
            $this->alerts->close($sensorAlert, $request->user()->id);
        }

        return response()->json([
            'status' => $sensorAlert->status,
            'action' => [
                'id'              => $action->id,
                'action_codes'    => $action->action_codes,
                'remarks'         => $action->remarks,
                'start_time'      => $action->start_time?->toIso8601String(),
                'max_reading'     => $action->max_reading,
                'max_reading_at'  => $action->max_reading_at?->toIso8601String(),
                'current_reading' => $action->current_reading,
            ],
        ], 201);
    }

    public function close(CloseSensorAlertRequest $request, SensorAlert $sensorAlert): JsonResponse
    {
        abort_unless($request->user()->can('auto_close_sensor_alerts'), 403, 'You do not have permission for this action.');
        $this->alerts->close($sensorAlert, $request->user()->id);

        return response()->json(['status' => $sensorAlert->status]);
    }
}
