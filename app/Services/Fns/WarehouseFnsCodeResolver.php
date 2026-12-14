<?php

namespace App\Services\Fns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class WarehouseFnsCodeResolver
{
    public static function codeForWarehouseName(string $warehouseName): ?string
    {
        $locationId = Cache::remember('fns_location_id_' . md5($warehouseName), now()->addHours(6), function () use ($warehouseName) {
            return DB::table('warehouse_id_maps')
                ->where('warehouse_name', $warehouseName)
                ->value('location_id');
        });

        return $locationId ? 'WH' . str_pad((string) $locationId, 3, '0', STR_PAD_LEFT) : null;
    }
}