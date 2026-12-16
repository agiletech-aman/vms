<?php
namespace App\Services;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WarehouseResolverService
{
    private string $iotBase;

    public function __construct()
    {
        $this->iotBase = config('external-apis.master_alerts_base',
            config('apis.iot_base', 'https://co2ph3master.agiletech.net.in/api'));
    }

    /* ==================================================================
     |  Warehouse Officer scope (used by login, middleware, dashboard)
     | ================================================================== */

    /**
     * Make sure the session holds the logged-in Warehouse Officer's IDs and
     * return their NMS warehouse id (or null if nothing could be found).
     *
     * The warehouse set in User Management wins. If it was changed since the
     * session was built, the session is rebuilt, so edits apply right away.
     */
    public function ensureSession($user): ?int
    {
        $source = (string) ($user->warehouse_id ?? '');

        if (session('wo_warehouse_id') && (string) session('wo_source', '') === $source) {
            return (int) session('wo_warehouse_id');
        }

        // Nothing was found a moment ago: don't hit the APIs again on every request
        $failKey = 'wo_scope_failed_' . $user->id . '_' . $source;
        if (Cache::has($failKey)) {
            return null;
        }

        $ids = $this->resolveForUser($user);
        if (empty($ids['nms_id'])) {
            Cache::put($failKey, true, 300);
            return null;
        }

        session([
            'wo_warehouse_id'   => (int) $ids['nms_id'],
            'wo_location_id'    => $ids['location_id']    ?? null,
            'wo_state_id'       => $ids['state_id']       ?? null,
            'wo_warehouse_name' => $ids['warehouse_name'] ?? null,
            'wo_region_name'    => $ids['region_name']    ?? null,
            'wo_nms_id'         => $ids['nms_id']         ?? null,
            'wo_frs_id'         => $ids['frs_id']         ?? null,
            'wo_frs_region_id'  => $ids['region_frs_id']  ?? null,
            'wo_lynk_id'        => $ids['lynk_id']        ?? null,
            'wo_source'         => $source,
            'wo_resolved_by'    => $ids['source']         ?? null,
        ]);

        Log::info('WO scope resolved', [
            'email'       => $user->email,
            'source'      => $ids['source'] ?? null,
            'nms_id'      => $ids['nms_id'],
            'local_wh_id' => $user->warehouse_id,
        ]);

        return (int) $ids['nms_id'];
    }

    /**
     * All IDs for a user: from the warehouse assigned in User Management,
     * otherwise from their email (old behaviour).
     */
    public function resolveForUser($user): array
    {
        if ($user->warehouse_id) {
            $ids = $this->idsForLocalWarehouse((int) $user->warehouse_id);
            if ($ids) {
                return $ids + ['source' => 'assigned'];
            }
            Log::warning('Assigned warehouse is not linked to NMS (no warehouse_id_maps row) - falling back to email', [
                'email' => $user->email, 'warehouse_id' => $user->warehouse_id,
            ]);
        }

        return $this->resolveByEmailFull($user->email);
    }

    /**
     * Map a row of the local `warehouses` table to its NMS / IoT / FRS IDs
     * through warehouse_id_maps (by an nms_id column if the table has one,
     * otherwise by warehouse name).
     */
    public function idsForLocalWarehouse(int $localId): ?array
    {
        $row = $this->mapRowForLocalWarehouse($localId);
        return $row ? $this->rowToIds($row) : null;
    }

    /**
     * IDs of local warehouses that are linked to an NMS warehouse.
     * Used by User Management to warn about unlinked warehouses.
     */
    public function linkedLocalWarehouseIds(): array
    {
        $mapNames = DB::table('warehouse_id_maps')->whereNotNull('warehouse_name')->pluck('warehouse_name')
            ->map(fn ($n) => $this->norm($n))->flip();
        $mapNms   = DB::table('warehouse_id_maps')->whereNotNull('nms_id')->pluck('nms_id')
            ->map(fn ($n) => (string) $n)->flip();

        $linked = [];
        foreach (DB::table('warehouses')->get() as $wh) {
            if ((!empty($wh->nms_id) && isset($mapNms[(string) $wh->nms_id]))
                || (!empty($wh->warehouse) && isset($mapNames[$this->norm($wh->warehouse)]))) {
                $linked[] = (int) $wh->id;
            }
        }
        return $linked;
    }

    /* ==================================================================
     |  Email based lookup (old behaviour, still used as fallback)
     | ================================================================== */

    /**
     * Resolve NMS warehouse_id from email.
     */
    public function resolveByEmail(string $email): ?int
    {
        $email = strtolower(str_replace(' ', '', trim($email)));
        $row   = DB::table('warehouse_id_maps')->where('manager_email', $email)->first();
        return $row?->nms_id ? (int) $row->nms_id : null;
    }

    /**
     * Get all filter IDs for a WO email.
     * Returns array with nms_id, frs_id, lynk_id, location_id, state_id, region_frs_id, warehouse_name, region_name.
     */
    public function resolveFilterIds(string $email): array
    {
        $email    = strtolower(str_replace(' ', '', trim($email)));
        $cacheKey = 'wo_ids_' . $email;

        // Check cache first
        $cached = Cache::get($cacheKey);
        if ($cached) return $cached;

        // Read from DB
        $row = DB::table('warehouse_id_maps')->where('manager_email', $email)->first();
        if ($row && $row->location_id) {
            $data = $this->rowToIds($row);
            Cache::put($cacheKey, $data, 86400 * 7);
            return $data;
        }

        // Fallback: live IoT API call
        return $this->loginToIot($email) ?? [];
    }

    public function loginToIot(string $email): ?array
    {
        $email    = strtolower(str_replace(' ', '', trim($email)));
        $cacheKey = 'wo_ids_' . $email;

        try {
            $resp = Http::timeout(10)->post($this->iotBase . '/warehouse/login', [
                'email'    => $email,
                'password' => 'CWC@0001',
            ])->json();

            if (!empty($resp['success']) && !empty($resp['warehouse'])) {
                $wh   = $resp['warehouse'];
                $data = [
                    'nms_id'         => $wh['nms_id']               ?? null,
                    'frs_id'         => $wh['frs_id']                ?? null,
                    'lynk_id'        => $wh['lynk_id']               ?? null,
                    'location_id'    => $wh['id']                    ?? null,
                    'state_id'       => $wh['region']['id']          ?? $wh['region_id'] ?? null,
                    'region_frs_id'  => $wh['region_frs_id']         ?? null,
                    'warehouse_name' => $wh['warehouse_name']        ?? null,
                    'region_name'    => $wh['region']['region_name'] ?? null,
                ];

                // Save to cache and DB
                Cache::put($cacheKey, $data, 86400 * 7);
                DB::table('warehouse_id_maps')->updateOrInsert(
                    ['nms_id' => $data['nms_id']],
                    array_merge($data, ['manager_email' => $email, 'updated_at' => now(), 'created_at' => now()])
                );
                return $data;
            }
            return null;
        } catch (\Exception $e) {
            Log::error('IoT warehouse login error', ['email' => $email, 'msg' => $e->getMessage()]);
            return null;
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * Email lookup with every fallback the login used to do:
     * warehouse_id_maps / cache -> IoT login (also backfills lynk_id) -> NMS manager_email.
     */
    private function resolveByEmailFull(string $email): array
    {
        $ids = $this->resolveFilterIds($email);

        // lynk_id missing (stale DB/cache row): force a fresh IoT call to backfill it
        if (empty($ids['lynk_id'])) {
            $fresh = $this->loginToIot($email);
            if ($fresh && !empty($fresh['lynk_id'])) {
                $ids = $fresh;
            }
        }

        // Still nothing: any warehouse_id_maps row for this email, even one without a location_id
        if (empty($ids['nms_id'])) {
            $row = DB::table('warehouse_id_maps')
                ->where('manager_email', strtolower(str_replace(' ', '', trim($email))))
                ->whereNotNull('nms_id')
                ->first();
            if ($row) {
                $ids = $this->rowToIds($row);
            }
        }

        // Still nothing: match manager_email in the NMS warehouses API
        if (empty($ids['nms_id'])) {
            try {
                $nmsBase = config('external-apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1');
                $whs     = Http::timeout(10)->get($nmsBase . '/warehouses')->json()['data'] ?? [];
                $matched = collect($whs)->first(fn ($w) => strtolower(trim($w['manager_email'] ?? '')) === strtolower(trim($email)));
                if (!empty($matched['warehouse_id'])) {
                    $ids['nms_id']         = $matched['warehouse_id'];
                    $ids['warehouse_name'] = $ids['warehouse_name'] ?? ($matched['warehouse_name'] ?? null);
                    $ids['region_name']    = $ids['region_name']    ?? ($matched['region_name']    ?? null);
                }
            } catch (\Exception $e) {
                Log::error('NMS warehouse email lookup failed', ['email' => $email, 'msg' => $e->getMessage()]);
            }
        }

        return !empty($ids['nms_id']) ? $ids + ['source' => 'email'] : [];
    }

    private function mapRowForLocalWarehouse(int $localId): ?object
    {
        $wh = DB::table('warehouses')->where('id', $localId)->first();
        if (!$wh) return null;

        if (!empty($wh->nms_id)) {
            $row = DB::table('warehouse_id_maps')->where('nms_id', $wh->nms_id)->first();
            if ($row) return $row;
        }

        if (!empty($wh->warehouse)) {
            return DB::table('warehouse_id_maps')
                ->whereRaw('LOWER(TRIM(warehouse_name)) = ?', [$this->norm($wh->warehouse)])
                ->first();
        }

        return null;
    }

    private function rowToIds(object $row): array
    {
        return [
            'nms_id'         => $row->nms_id ?? null,
            'frs_id'         => $row->frs_id ?? null,
            'lynk_id'        => $row->lynk_id ?? null,
            'location_id'    => $row->location_id ?? null,
            'state_id'       => $row->state_id ?? null,
            'region_frs_id'  => $row->region_frs_id ?? $row->frs_region_id ?? null,
            'warehouse_name' => $row->warehouse_name ?? null,
            'region_name'    => $row->region_name ?? null,
            'manager_email'  => $row->manager_email ?? null,
        ];
    }

    private function norm(?string $s): string
    {
        return strtolower(trim((string) $s));
    }
}
