<?php

namespace App\Http\Requests;

use App\Http\Controllers\AlertManagementController;
use App\Models\SensorAlert;
use App\Services\SensorAlertService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CloseSensorAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->alert()->warehouse_code === AlertManagementController::officerWarehouseCode();
    }

    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $reason = app(SensorAlertService::class)->closeBlockReason($this->alert());

            if ($reason) {
                $validator->errors()->add('alert', $reason);
            }
        });
    }

    private function alert(): SensorAlert
    {
        return $this->route('sensorAlert');
    }
}
