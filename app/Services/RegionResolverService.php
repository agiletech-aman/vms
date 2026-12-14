<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RegionResolverService
{
    private string $nmsBase;

    public function __construct()
    {
        $this->nmsBase = config('external-apis.nms_base',
            config('apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1'));
    }

    public function resolveByEmail(string $email): ?array
    {
        $email    = strtolower(trim($email));
        $cacheKey = 'ro_ids_' . md5($email);

        return Cache::remember($cacheKey, 86400, function () use ($email) {
            try {
                $resp   = Http::timeout(10)->get($this->nmsBase . '/regions')->json();
                $regions = $resp['data'] ?? [];

                foreach ($regions as $r) {
                    if (strtolower(trim($r['manager_email'] ?? '')) === $email) {
                        return [
                            'region_id'   => $r['region_id'],
                            'region_name' => $r['region_name'],
                        ];
                    }
                }
                return null;
            } catch (\Exception $e) {
                Log::error('RegionResolver error', ['email' => $email, 'msg' => $e->getMessage()]);
                return null;
            }
        });
    }

    /** @return array<int, array{region_name: string, manager_email: string}> NMS regions, sorted by name */
    public function regions(): array
    {
        return collect($this->nmsRegions())
            ->filter(fn ($r) => !empty($r['region_name']))
            ->map(fn ($r) => [
                'region_name'   => (string) $r['region_name'],
                'manager_email' => strtolower(trim((string) ($r['manager_email'] ?? ''))),
            ])
            ->sortBy('region_name')
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------ */

    private function nmsRegions(): array
    {
        $cached = Cache::get('nms_regions_list');
        if (is_array($cached)) return $cached;

        try {
            $regions = Http::timeout(10)->get($this->nmsBase . '/regions')->json()['data'] ?? [];
            if ($regions) Cache::put('nms_regions_list', $regions, 3600);
            return $regions;
        } catch (\Exception $e) {
            Log::error('RegionResolver error', ['msg' => $e->getMessage()]);
            return [];
        }
    }

    private function nmsRegionByName(string $name): ?array
    {
        foreach ($this->nmsRegions() as $r) {
            if ($this->norm($r['region_name'] ?? '') === $this->norm($name)) {
                return ['region_id' => $r['region_id'], 'region_name' => $r['region_name']];
            }
        }
        return null;
    }

    private function frsRegionId(?string $regionName): ?int
    {
        if (!$regionName) return null;
        try {
            $row = DB::table('warehouse_id_maps')
                ->whereRaw('LOWER(TRIM(region_name)) = ?', [$this->norm($regionName)])
                ->whereNotNull('frs_region_id')
                ->first();
            return $row?->frs_region_id ? (int) $row->frs_region_id : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function norm(?string $s): string
    {
        return strtolower(trim((string) $s));
    }
}
