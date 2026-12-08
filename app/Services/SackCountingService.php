<?php
// ═══════════════════════════════════════════════════════════════
// FILE: app/Services/SackCountingService.php
// ═══════════════════════════════════════════════════════════════

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SackCountingService
{
    /**
     * Sack transactions for the given filters. Cached for two minutes per
     * filter set so re-opening or re-filtering the same range doesn't download
     * it again; failed calls return [] and are not cached.
     */
    public function fetch(array $filters = [])
    {
        $params = array_filter($filters);
        $key    = 'sack_data_' . md5(json_encode($params));

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(config('external-apis.timeout_slow', 30))
                ->get(config('external-apis.sack_data'), $params);

            if (!$response->successful()) {
                Log::error('Sack data API failed', ['status' => $response->status(), 'filters' => $params]);
                return [];
            }

            $data = $response->json() ?? [];
            Cache::put($key, $data, 120);

            return $data;
        } catch (\Throwable $e) {
            Log::error('Sack data API error', ['message' => $e->getMessage(), 'filters' => $params]);
            return [];
        }
    }
}
