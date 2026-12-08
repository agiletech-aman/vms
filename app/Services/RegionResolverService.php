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
}
