<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class WarehouseIdMapService
{
    /**
     * Get full map row by NMS warehouse_id
     */
    public static function byNmsId(int $nmsId): ?object
    {
        return Cache::remember('wh_map_nms_' . $nmsId, 86400, function () use ($nmsId) {
            return DB::table('warehouse_id_maps')->where('nms_id', $nmsId)->first();
        });
    }

    /**
     * Get FRS warehouse_id from NMS warehouse_id
     */
    public static function frsWhId(int $nmsId): ?int
    {
        $row = static::byNmsId($nmsId);
        return $row?->frs_id ? (int) $row->frs_id : null;
    }

    /**
     * Get IoT location_id (for gas alerts) from NMS warehouse_id
     */
    public static function locationId(int $nmsId): ?int
    {
        $row = static::byNmsId($nmsId);
        return $row?->location_id ? (int) $row->location_id : null;
    }

    /**
     * Get IoT state_id (for gas alerts) from NMS warehouse_id
     */
    public static function stateId(int $nmsId): ?int
    {
        $row = static::byNmsId($nmsId);
        return $row?->state_id ? (int) $row->state_id : null;
    }

    /**
     * Get FRS region_id from NMS warehouse_id
     */
    public static function frsRegionId(int $nmsId): ?int
    {
        $row = static::byNmsId($nmsId);
        return $row?->frs_region_id ? (int) $row->frs_region_id : null;
    }

    /**
     * Get by manager email
     */
    public static function byEmail(string $email): ?object
    {
        $email = strtolower(trim($email));
        return Cache::remember('wh_map_email_' . md5($email), 86400, function () use ($email) {
            return DB::table('warehouse_id_maps')->where('manager_email', $email)->first();
        });
    }

    /**
     * Invalidate cache for a warehouse
     */
    public static function invalidate(int $nmsId): void
    {
        $row = DB::table('warehouse_id_maps')->where('nms_id', $nmsId)->first();
        Cache::forget('wh_map_nms_' . $nmsId);
        if ($row?->manager_email) {
            Cache::forget('wh_map_email_' . md5($row->manager_email));
        }
    }
}
