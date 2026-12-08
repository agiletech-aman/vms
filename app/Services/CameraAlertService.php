<?php

// ═══════════════════════════════════════════════════════════════
// FILE: app/Services/CameraAlertService.php
// ═══════════════════════════════════════════════════════════════

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CameraAlertService
{
    private function alertsUrl(): string
    {
        return config('external-apis.camera_alerts');
    }

    private function statesUrl(): string
    {
        return config('external-apis.master_alert_states');
    }

    private function locationsUrl(string $state): string
    {
        return config('external-apis.master_alert_states') . '/' . rawurlencode($state) . '/locations';
    }

    /**
     * fetch(), cached for two minutes per filter set: reports pull the whole
     * feed and paginate locally, so moving between pages reuses one download.
     * Failed calls are not cached.
     */
    public function fetchCached(int $page, int $size, ?string $location = null, ?string $alertType = null, ?string $state = null): array
    {
        $key = 'camera_alerts_' . md5(json_encode(func_get_args()));
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $result = $this->fetch($page, $size, $location, $alertType, $state);
        if (!empty($result['data'])) {
            Cache::put($key, $result, 120);
        }

        return $result;
    }

    public function fetch(
        int $page = 1,
        int $size = 20,
        ?string $location  = null,
        ?string $alertType = null,
        ?string $state     = null
    ): array {
        try {
            $params = ['pageNumber' => $page, 'pageSize' => $size];
            if ($location)  $params['location']  = $location;
            if ($alertType) $params['alertType']  = $alertType;
            if ($state)     $params['state']      = $state;

            $timeout  = config('external-apis.timeout_default', 20);
            $response = Http::timeout($timeout)
                ->withoutVerifying()
                ->get($this->alertsUrl(), $params);

            if (!$response->successful()) {
                Log::error('Camera Alert API failed', ['status' => $response->status()]);
                return ['data' => [], 'totalCount' => 0];
            }

            return $response->json();

        } catch (\Exception $e) {
            Log::error('Camera Alert API error', ['message' => $e->getMessage()]);
            return ['data' => [], 'totalCount' => 0];
        }
    }

    /**
     * Fetch all states from /api/master-alerts/states
     * Returns a flat array: ["Bhopal", "Delhi", ...]
     */
    public function getStates(): array
    {
        try {
            $timeout  = config('external-apis.timeout_default', 20);
            $response = Http::timeout($timeout)
                ->withoutVerifying()
                ->get($this->statesUrl());

            if (!$response->successful()) {
                Log::error('States API failed', ['status' => $response->status()]);
                return [];
            }

            return $response->json() ?? [];

        } catch (\Exception $e) {
            Log::error('States API error', ['message' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Fetch locations for a specific state from /api/master-alerts/states/{state}/locations
     * Returns a flat array: ["Bhopal-1", "Burhapur-1", ...]
     */
    public function getLocationsByState(string $state): array
    {
        try {
            $timeout  = config('external-apis.timeout_default', 20);
            $response = Http::timeout($timeout)
                ->withoutVerifying()
                ->get($this->locationsUrl($state));

            if (!$response->successful()) {
                Log::error('Locations API failed', [
                    'state'  => $state,
                    'status' => $response->status(),
                ]);
                return [];
            }

            return $response->json() ?? [];

        } catch (\Exception $e) {
            Log::error('Locations API error', [
                'state'   => $state,
                'message' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * Fetch all states and ALL locations (for initial page load dropdowns).
     * Uses Http::pool() to fetch all state-location requests in parallel.
     */
    public function getLocationsAndStates(): array
    {
        $cached = Cache::get('camera_alert_locations_states');
        if ($cached !== null) {
            return $cached;
        }

        $result = $this->getLocationsAndStatesUncached();
        if (!empty($result['states'])) {
            Cache::put('camera_alert_locations_states', $result, 3600);
        }

        return $result;
    }

    private function getLocationsAndStatesUncached(): array
    {
        try {
            $timeout = config('external-apis.timeout_default', 20);

            // ── Step 1: Fetch all states ──────────────────────────────
            $statesResponse = Http::timeout($timeout)
                ->withoutVerifying()
                ->get($this->statesUrl());

            if (!$statesResponse->successful()) {
                Log::error('States API failed', ['status' => $statesResponse->status()]);
                return ['locations' => [], 'states' => []];
            }

            $states = $statesResponse->json() ?? [];

            if (empty($states)) {
                return ['locations' => [], 'states' => []];
            }

            // ── Step 2: Fetch locations for all states in parallel ────
            $responses = Http::pool(function ($pool) use ($states, $timeout) {
                foreach ($states as $index => $state) {
                    $stateId = is_array($state)
                        ? ($state['base_id'] ?? $state['id'] ?? $state['name'] ?? null)
                        : $state;

                    if (!is_scalar($stateId) || trim((string) $stateId) === '') {
                        continue;
                    }

                    $pool->as('state_' . $index)
                         ->timeout($timeout)
                         ->withoutVerifying()
                         ->get($this->locationsUrl((string) $stateId));
                }
            });

            $locations = [];

            foreach ($responses as $state => $response) {
                if (
                    $response instanceof \Illuminate\Http\Client\Response
                    && $response->successful()
                ) {
                    $locs = $response->json() ?? [];

                    foreach ($locs as $location) {
                        $locationName = is_array($location)
                            ? ($location['name'] ?? $location['locationName'] ?? $location['location'] ?? null)
                            : $location;

                        if (is_scalar($locationName) && trim((string) $locationName) !== '') {
                            $locations[] = trim((string) $locationName);
                        }
                    }
                } else {
                    Log::warning('Location fetch failed for state', ['state' => $state]);
                }
            }

            $locations = array_values(array_unique($locations));
            sort($locations);

            return [
                'states'    => $states,
                'locations' => $locations,
            ];

        } catch (\Exception $e) {
            Log::error('getLocationsAndStates error', ['message' => $e->getMessage()]);
            return ['locations' => [], 'states' => []];
        }
    }
}
