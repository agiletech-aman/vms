<?php

namespace App\Http\Requests;

use App\Http\Controllers\AlertManagementController;
use App\Models\SensorAlert;
use App\Services\SensorAlertService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSensorAlertActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->alert()->warehouse_code === AlertManagementController::officerWarehouseCode();
    }

    public function rules(): array
    {
        $codes = app(SensorAlertService::class)->validCodes($this->alert()->device_type);

        return [
            'action_codes'   => ['required', 'array', 'min:1'],
            'action_codes.*' => ['string', 'distinct', Rule::in($codes)],
            'remarks'        => [
                Rule::requiredIf(in_array(SensorAlertService::CODE_OTHER, (array) $this->input('action_codes'), true)),
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'action_codes.required' => 'Select at least one action.',
            'action_codes.min'      => 'Select at least one action.',
            'action_codes.*.in'     => 'One of the selected actions is not valid for this sensor.',
            'remarks.required'      => 'Remarks are required when "Other" is selected.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $alert = $this->alert();

            if ($alert->isClosed()) {
                $validator->errors()->add('alert', 'This alert is already closed.');
            }

            $codes = (array) $this->input('action_codes');
            if ($alert->device_type === SensorAlert::TYPE_PH3
                && in_array(SensorAlertService::CODE_AERATION, $codes, true)
                && in_array(SensorAlertService::CODE_FUMIGATION, $codes, true)) {
                $validator->errors()->add('action_codes', '"Aeration Done" and "Fumigation in process" cannot be selected together.');
            }
        });
    }

    private function alert(): SensorAlert
    {
        return $this->route('sensorAlert');
    }
}
