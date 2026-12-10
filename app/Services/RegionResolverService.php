<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /* ==================================================================
     |  Region Officer scope (used by login and middleware)
     | ================================================================== */

    /**
     * Make sure the session holds the logged-in Region Officer's region and
     * return ['region_id' => NMS id, 'region_name' => NMS name] or null.
     *
     * The region set in User Management wins. If it was changed since the
     * session was built, the session is rebuilt, so edits apply right away.
     */
    public function ensureSession($user): ?array
    {
        $source = (string) ($user->region_id ?? '');

        if (session('ro_region_id') && session('ro_source') === $source) {
            return ['region_id' => session('ro_region_id'), 'region_name' => session('ro_region_name')];
        }

        $failKey = 'ro_scope_failed_' . $user->id . '_' . $source;
        if (Cache::has($failKey)) {
            return null;
        }

        $ids = $this->resolveForUser($user);
        if (empty($ids['region_id'])) {
            Cache::put($failKey, true, 300);
            return null;
        }

        session([
            'ro_region_id'     => $ids['region_id'],
            'ro_region_name'   => $ids['region_name'] ?? null,
            'ro_frs_region_id' => $this->frsRegionId($ids['region_name'] ?? null),
            'ro_source'        => $source,
            'ro_resolved_by'   => $ids['source'] ?? null,
        ]);

        Log::info('RO scope resolved', [
            'email'           => $user->email,
            'source'          => $ids['source'] ?? null,
            'region'          => $ids['region_name'] ?? null,
            'local_region_id' => $user->region_id,
        ]);

        return ['region_id' => $ids['region_id'], 'region_name' => $ids['region_name'] ?? null];
    }

    /**
     * Region for a user: the one assigned in User Management, otherwise
     * the NMS region whose manager_email matches (old behaviour).
     */
    public function resolveForUser($user): array
    {
        $byEmail = $this->resolveByEmail($user->email);

        if ($user->region_id) {
            $local = DB::table('regions')->where('id', $user->region_id)->first();

            // Older logins wrote the NMS region id into users.region_id. If the
            // stored id equals the email's NMS id but names a different local
            // region, it's one of those leftovers: trust the email instead.
            $leftover = $local && $byEmail
                && (string) $byEmail['region_id'] === (string) $user->region_id
                && $this->norm($local->name ?? '') !== $this->norm($byEmail['region_name'] ?? '');

            if ($local && !empty($local->name) && !$leftover) {
                $nms = $this->nmsRegionByName($local->name);
                if (!$nms) {
                    Log::warning('Assigned region not found in NMS by name', ['email' => $user->email, 'region' => $local->name]);
                }
                return [
                    'region_id'   => $nms['region_id']   ?? $local->id,
                    'region_name' => $nms['region_name'] ?? $local->name,
                    'source'      => 'assigned',
                ];
            }
        }

        return $byEmail ? $byEmail + ['source' => 'email'] : [];
    }

    /* ==================================================================
     |  Email based lookup (old behaviour, still used as fallback)
     | ================================================================== */

    public function resolveByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));

        return Cache::remember('ro_ids_' . md5($email), 86400, function () use ($email) {
            foreach ($this->nmsRegions() as $r) {
                if (strtolower(trim($r['manager_email'] ?? '')) === $email) {
                    return [
                        'region_id'   => $r['region_id'],
                        'region_name' => $r['region_name'],
                    ];
                }
            }
            return null;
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
