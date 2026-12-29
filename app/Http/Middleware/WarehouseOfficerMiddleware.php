<?php

namespace App\Http\Middleware;

use App\Services\WarehouseResolverService;
use App\Services\RegionResolverService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WarehouseOfficerMiddleware
{
    // Routes WO is allowed to access
    private const WO_ALLOWED_ROUTES = [
        'nms.pages.warehouse.detail',
        'nms.pages.warehouse.iot',
        'gas.alerts.index',
        'gas.alerts.locations',
        'gas.alerts.export',
        'alerts.fire',
        'alerts.smoke',
        'alerts.rodent',
        'alerts.locations-by-state',
        'alerts.fire.export',
        'alerts.smoke.export',
        'alerts.rodent.export',
        'fns.alerts.fire',
        'fns.alerts.smoke',
        'fns.alerts.rodent',
        'fns.alerts.fire.export',
        'fns.alerts.smoke.export',
        'fns.alerts.rodent.export',
        'alert.management',
        'alert.management.bell',
        'alert.management.export',
        'alert.management.snapshot',
        'alert.management.detections',
        'alert.management.acknowledge',
        'alert.management.remark',
        'alert.management.close',
        'alert.management.ro-remark',
        'alert.management.sensor.options',
        'alert.management.sensor.show',
        'alert.management.sensor.actions',
        'alert.management.sensor.close',
        'frs.logs',
        'sack.count',
        'sso.redirect',
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'logout',
        'admin.logout',
        'theme.toggle',
        'proxy.sack',
        'proxy.frs.logs',
        'api.dashboard.stats',
        'api.dashboard.refresh',
    ];

    // Routes RO is allowed to access
    private const RO_ALLOWED_ROUTES = [
        'nms.pages.region.detail',
        'nms.pages.warehouse.detail',
        'nms.pages.warehouse.iot',
        'gas.alerts.index',
        'gas.alerts.locations',
        'gas.alerts.export',
        'alerts.fire',
        'alerts.smoke',
        'alerts.rodent',
        'alerts.locations-by-state',
        'alerts.fire.export',
        'alerts.smoke.export',
        'alerts.rodent.export',
        'fns.alerts.fire',
        'fns.alerts.smoke',
        'fns.alerts.rodent',
        'fns.alerts.fire.export',
        'fns.alerts.smoke.export',
        'fns.alerts.rodent.export',
        'alert.management',
        'alert.management.bell',
        'alert.management.export',
        'alert.management.snapshot',
        'alert.management.detections',
        'alert.management.sensor.show',
        'alert.management.ro-remark',
        // Allowed only if the RO is given the permission (checked on the route / in the controller)
        'alert.management.acknowledge',
        'alert.management.remark',
        'alert.management.close',
        'alert.management.sensor.options',
        'alert.management.sensor.actions',
        'alert.management.sensor.close',
        'frs.logs',
        'sack.count',
        'sso.redirect',
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'logout',
        'admin.logout',
        'theme.toggle',
        'proxy.sack',
        'proxy.frs.logs',
        'api.dashboard.stats',
        'api.dashboard.refresh',
    ];

    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();
        if (!$user) return $next($request);

        $currentRoute = $request->route()->getName() ?? '';

        // ── WAREHOUSE OFFICER ────────────────────────────────
        if ($user->hasRole('warehouse_officer')) {
            // Resolve NMS warehouse ID: warehouse set in User Management first,
            // then email. Rebuilt automatically when the assignment changes.
            $warehouseId = app(WarehouseResolverService::class)->ensureSession($user);

            if (!$warehouseId) abort(403, 'No warehouse assigned, or the assigned warehouse is not linked to NMS. Contact administrator.');

            // Block non-allowed routes
            if ($currentRoute && !in_array($currentRoute, self::WO_ALLOWED_ROUTES)) {
                return redirect()->route('nms.pages.warehouse.detail', $warehouseId);
            }

            // Block access to other warehouses
            $routeId = $request->route('id');
            if ($routeId && (int) $routeId !== (int) $warehouseId) {
                return redirect()->route('nms.pages.warehouse.detail', $warehouseId);
            }

            // Inject filters
            if (in_array($currentRoute, ['gas.alerts.index', 'gas.alerts.export'])) {
                $stateId    = session('wo_state_id');
                $locationId = session('wo_location_id');
                // Fallback to DB if session empty
                if ((!$stateId || !$locationId) && $warehouseId) {
                    $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                        ->where('nms_id', $warehouseId)
                        ->first();
                    $stateId    = $stateId    ?? $row?->state_id;
                    $locationId = $locationId ?? $row?->location_id;
                }
                if ($stateId && $locationId) {
                    $request->merge(['state' => $stateId, 'location' => $locationId]);
                }
            }

            if (in_array($currentRoute, ['alerts.fire', 'alerts.smoke', 'alerts.rodent', 'alerts.fire.export', 'alerts.smoke.export', 'alerts.rodent.export'])) {
                $whName = session('wo_warehouse_name');
                if ($whName) {
                    $request->query->set('location', $whName);
                    $request->merge(['location' => $whName, 'state' => '']);
                }
            }

            if (in_array($currentRoute, ['frs.logs', 'sack.count'])) {
                $frsId       = session('wo_frs_id');
                $frsRegionId = session('wo_frs_region_id');
                // Fallback to DB
                if ((!$frsId || !$frsRegionId) && $warehouseId) {
                    $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                        ->where('nms_id', $warehouseId)->first();
                    $frsId       = $frsId       ?? $row?->frs_id;
                    $frsRegionId = $frsRegionId ?? $row?->region_frs_id;
                }
                $mergeData = [];
                if ($frsId)       $mergeData['warehouse_id'] = $frsId;
                if ($frsRegionId) $mergeData['region_id']    = $frsRegionId;
                if ($mergeData)   $request->merge($mergeData);
            }

            return $next($request);
        }

        // ── OTHER REGION-LEVEL ROLES (RO Technical / Business / Engineer) ──
        // Only their region is set for the pages to filter on; their menu comes from permissions.
        if (!$user->hasRole('region_officer') && $user->isRegionOfficer()) {
            $user->ensureRegionSession();
            if (in_array($currentRoute, ['frs.logs', 'sack.count']) && !$request->get('warehouse_id') && session('ro_frs_region_id')) {
                $request->merge(['region_id' => session('ro_frs_region_id')]);
            }

            return $next($request);
        }

        // ── REGION OFFICER ───────────────────────────────────
        if ($user->hasRole('region_officer')) {
            // Resolve region ID
            $regionId = $user->region_id ?? session('ro_region_id');
            if (!$regionId) {
                $resolver = app(RegionResolverService::class);
                $ids      = $resolver->resolveByEmail($user->email);
                $regionId = $ids['region_id'] ?? null;
                if ($regionId) {
                    session([
                        'ro_region_id'   => $regionId,
                        'ro_region_name' => $ids['region_name'] ?? null,
                    ]);
                    // Also set frs_region_id from DB
                    $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                        ->where('region_name', $ids['region_name'] ?? '')
                        ->orWhere('region_name', strtoupper($ids['region_name'] ?? ''))
                        ->whereNotNull('frs_region_id')
                        ->first();
                    if ($row?->frs_region_id) {
                        session(['ro_frs_region_id' => $row->frs_region_id]);
                    }
                }
            }

            if (!$regionId) abort(403, 'No region assigned. Contact administrator.');

            // Block non-allowed routes — redirect to their region detail
            if ($currentRoute && !in_array($currentRoute, self::RO_ALLOWED_ROUTES)) {
                return redirect()->route('nms.pages.region.detail', session('ro_region_name') ?? $regionId);
            }

            // Inject region filter for FRS and sack (only when no warehouse selected)
            if (in_array($currentRoute, ['frs.logs', 'sack.count'])) {
                if (!$request->get('warehouse_id')) {
                    $frsRegionId = session('ro_frs_region_id');
                    // Fallback to DB
                    if (!$frsRegionId) {
                        $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                            ->where('region_name', session('ro_region_name'))
                            ->orWhere('region_name', strtoupper(session('ro_region_name') ?? ''))
                            ->whereNotNull('frs_region_id')
                            ->first();
                        if ($row?->frs_region_id) {
                            $frsRegionId = $row->frs_region_id;
                            session(['ro_frs_region_id' => $frsRegionId]);
                        }
                    }
                    if ($frsRegionId) $request->merge(['region_id' => $frsRegionId]);
                }
            }

            // Inject gas alerts state filter
            if (in_array($currentRoute, ['gas.alerts.index', 'gas.alerts.export'])) {
                $stateId = Cache::get('ro_state_id_' . $regionId);
                // Fallback: get from any warehouse in this region via DB
                if (!$stateId) {
                    $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                        ->where('region_name', session('ro_region_name'))
                        ->whereNotNull('state_id')
                        ->first();
                    if ($row?->state_id) {
                        $stateId = $row->state_id;
                        Cache::put('ro_state_id_' . $regionId, $stateId, 86400 * 30);
                    }
                }
                if ($stateId && !$request->get('state')) {
                    $request->merge(['state' => $stateId]);
                }
            }

            // Inject region name for fire/smoke/rodent (state filter)
            if (in_array($currentRoute, ['alerts.fire', 'alerts.smoke', 'alerts.rodent', 'alerts.fire.export', 'alerts.smoke.export', 'alerts.rodent.export'])) {
                $regionName = session('ro_region_name');
                if ($regionName && !$request->get('state')) {
                    $request->merge(['state_name' => $regionName]);
                }
            }

            return $next($request);
        }

        return $next($request);
    }
}