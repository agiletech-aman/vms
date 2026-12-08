<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LynkitWarehouseService
{
    protected string $baseUrl;
    protected string $secretKey;

    public function __construct()
    {
        $this->baseUrl = config('external-apis.lynkit.base_url');
        $this->secretKey = config('external-apis.lynkit.secret_key');
    }

    protected function post(string $endpoint, array $payload): array
    {
        $response = Http::withHeaders([
            'secret_key' => $this->secretKey,
            'Content-Type' => 'application/json',
        ])->post("{$this->baseUrl}{$endpoint}", $payload);

        if ($response->failed()) {
            Log::error('Lynkit API error', [
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }

        return $response->json() ?? [
            'error' => true,
            'code' => $response->status(),
            'message' => 'Invalid or empty response from Lynkit API',
        ];
    }

    public function getGateWbActivitySeries(string $startDate, string $endDate, string $warehouseId = 'all'): array
    {
        return $this->post('/api/warehouses/gate-wb-activity-series', [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'warehouse_id' => $warehouseId,
        ]);
    }

    public function getSmartLockActivitySeries(string $startDate, string $endDate, string $warehouseId = 'all'): array
    {
        return $this->post('/api/warehouses/smart-lock-activity-series', [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'warehouse_id' => $warehouseId,
        ]);
    }
}
