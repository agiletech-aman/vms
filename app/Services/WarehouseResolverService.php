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

    /**
     * Resolve NMS warehouse_id from email.
     * Used by middleware and sidebar.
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
            $data = [
                'nms_id'         => $row->nms_id,
                'frs_id'         => $row->frs_id,
                'lynk_id'        => $row->lynk_id ?? null,
                'location_id'    => $row->location_id,
                'state_id'       => $row->state_id,
                'region_frs_id'  => $row->region_frs_id,
                'warehouse_name' => $row->warehouse_name,
                'region_name'    => $row->region_name,
            ];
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
}