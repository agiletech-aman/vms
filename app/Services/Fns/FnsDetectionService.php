<?php

namespace App\Services\Fns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FnsDetectionService
{
    private function url(string $type = ''): string
    {
        $path = config("external-apis.fns.detections_ai_path_by_type.$type")
            ?: config('external-apis.fns.detections_ai_path', '/api/fns/detections/ai');

        return rtrim(config('external-apis.fns.base_url'), '/') . $path;
    }

    /**
     * Straight passthrough to the live API's own pagination/filtering.
     * Returns the raw decoded response: ['success','message','data','pagination'].
     */
    public function fetchPage(
        string $type,
        int $page = 1,
        ?string $warehouseCode = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $params = ['detection_type' => $type, 'page' => $page];
        if ($warehouseCode) $params['warehouse_code'] = $warehouseCode;
        if ($fromDate)      $params['from_date'] = $fromDate;
        if ($toDate)        $params['to_date'] = $toDate;

        $timeout = config('external-apis.timeout_default', 20);

        try {
            $response = Http::timeout($timeout)->withoutVerifying()->get($this->url($type), $params);

            if (!$response->successful()) {
                Log::error('FNS detections API failed', ['params' => $params, 'status' => $response->status()]);
                return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
            }

            $json = $response->json();

            if (!is_array($json)) {
                Log::error('FNS detections API returned an invalid response', ['params' => $params]);
                return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
            }

            return $json;

        } catch (\Exception $e) {
            Log::error('FNS detections API error', ['params' => $params, 'message' => $e->getMessage()]);
            return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
        }
    }
}