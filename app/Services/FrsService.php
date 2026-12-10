<?php
// ═══════════════════════════════════════════════════════════════
// FILE: app/Services/FrsService.php
// ═══════════════════════════════════════════════════════════════

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FrsService
{
    /** Where FRS serves its crop / frame images (same base as the FRS page). */
    public const IMAGE_BASE = 'https://frsbag.cwcnewiot.in/frs/';

    /** Full URL of an FRS image path, or '-' when there is none. */
    public static function imageUrl(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '-';
        }

        return str_starts_with($path, 'http') ? $path : self::IMAGE_BASE . ltrim($path, '/');
    }

    private function baseUrl(): string
    {
        return config('external-apis.frs_base');
    }

    public function regions(): array
    {
        try {
            $timeout = config('external-apis.timeout_fast', 10);
            $response = Http::timeout($timeout)->get($this->baseUrl() . '/master_regions');

            if (!$response->successful()) {
                Log::error('FRS Regions API failed', ['status' => $response->status()]);
                return [];
            }
            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::error('FRS Regions API error', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function warehouses(): array
    {
        try {
            $timeout = config('external-apis.timeout_fast', 10);
            $response = Http::timeout($timeout)->get($this->baseUrl() . '/master_warehouses');

            if (!$response->successful()) {
                Log::error('FRS Warehouse API failed', ['status' => $response->status()]);
                return [];
            }
            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::error('FRS Warehouse API error', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function fetch(array $filters = []): array
{
    try {
        // A 10,000-record response is roughly 6.5 MB and can take more than
        // the fast 10-second API timeout. Use the slow timeout so an
        // intermittent network delay does not turn a valid response into an
        // empty table.
        $timeout  = config('external-apis.timeout_slow', 30);
        $params   = array_filter($filters); // remove nulls/empty strings

        $response = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout($timeout)
            ->get($this->baseUrl() . '/detection_logs', $params);

        if (!$response->successful()) {
            Log::error('FRS Detection Log API failed', [
                'status'  => $response->status(),
                'filters' => $params,
            ]);
            return ['logs' => []];
        }

        $data = $response->json();

        Log::info('FRS API Response', [
            'filters'    => $params,
            'log_count'  => count($data['logs'] ?? []),
            'keys'       => array_keys($data ?? []),
        ]);

        return $data ?? ['logs' => []];

    } catch (\Exception $e) {
        Log::error('FRS Detection Log API error', ['message' => $e->getMessage()]);
        return ['logs' => []];
    }
}

    /**
     * Detection logs for each given day (Y-m-d), newest first, keyed by day.
     *
     * The upstream API has no paging — only day-level from_date/to_date — and a
     * wide range is tens of MB. So callers walk the range one day at a time:
     * days are fetched in parallel, and each day is cached (past days don't
     * change; today is refreshed every minute), so moving between pages or
     * re-running the same filter doesn't hit the API again.
     *
     * @param  string[] $days
     * @return array<string, array<int, array>>
     */
    public function fetchDays(array $filters, array $days): array
    {
        $params  = array_filter($filters + ['limit' => 10000]);
        $today   = now(\App\Support\ReportDateRange::TZ)->toDateString();
        $key     = fn (string $day) => 'frs_day_' . md5(json_encode($params) . $day);
        $result  = [];
        $missing = [];

        foreach ($days as $day) {
            $cached = Cache::get($key($day));
            if ($cached !== null) {
                $result[$day] = $cached;
            } else {
                $missing[] = $day;
            }
        }

        if ($missing !== []) {
            $timeout   = 20; // one parallel try + one solo retry: a bad day costs ~40 s at most, not minutes
            $url       = $this->baseUrl() . '/detection_logs';
            $responses = Http::pool(fn ($pool) => array_map(
                fn ($day) => $pool->as($day)->acceptJson()->connectTimeout(5)->timeout($timeout)
                    ->get($url, $params + ['from_date' => $day, 'to_date' => $day]),
                $missing
            ));

            foreach ($missing as $day) {
                $response = $responses[$day] ?? null;
                if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
                    // The FRS server drops connections under parallel load — retry this day on its own.
                    try {
                        $response = Http::acceptJson()->connectTimeout(10)->timeout($timeout)
                            ->get($url, $params + ['from_date' => $day, 'to_date' => $day]);
                    } catch (\Throwable $e) {
                        $response = null;
                    }
                }
                if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
                    Log::error('FRS Detection Log API failed', ['day' => $day, 'filters' => $params]);
                    $result[$day] = []; // not cached, so the next request retries this day
                    $this->failedDays[] = $day;
                    continue;
                }

                $logs = array_map(fn ($log) => array_intersect_key($log, self::LOG_FIELDS), $response->json('logs') ?? []);
                Cache::put($key($day), $logs, $day === $today ? 60 : 3600);
                $result[$day] = $logs;
            }
        }

        return $result;
    }

    /** Days (Y-m-d) that fetchDays() could not load in this request — shown to the user as a warning. */
    public array $failedDays = [];

    /** The fields the FRS report and its export use — the rest of each row is dropped before caching. */
    private const LOG_FIELDS = [
        'timestamp' => 1, 'name' => 1, 'cpf_code' => 1, 'cadre' => 1, 'status' => 1, 'confidence' => 1,
        'region' => 1, 'warehouse' => 1, 'camera_label' => 1, 'crop_path' => 1, 'frame_path' => 1,
    ];

    public function unknownCount(): int
    {
        try {
            $response = $this->fetch();
            $logs = collect($response['logs'] ?? []);

            return $logs->filter(function ($log) {
                if (isset($log['name'])) {
                    return empty($log['name']) || strtolower($log['name']) === 'unknown';
                }
                if (isset($log['person_type'])) {
                    return strtolower($log['person_type']) === 'unknown';
                }
                return false;
            })->count();
        } catch (\Exception $e) {
            Log::error('FRS Unknown Count error', ['message' => $e->getMessage()]);
            return 0;
        }
    }
}

