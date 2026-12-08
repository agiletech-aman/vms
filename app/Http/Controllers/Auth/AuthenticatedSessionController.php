<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Providers\RouteServiceProvider;
use App\Services\WarehouseResolverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

//    public function store(LoginRequest $request): RedirectResponse
//    {
//        $request->authenticate();
//        $request->session()->regenerate();
//
//        $user = Auth::user();
//
//        if ($user->hasRole('warehouse_officer')) {
//            $resolver = app(WarehouseResolverService::class);
//            $ids      = $resolver->resolveFilterIds($user->email);
//
//            // Fallback: use NMS warehouse_id if IoT login failed
//            $warehouseId = !empty($ids['nms_id']) ? $ids['nms_id'] : $user->warehouse_id;
//
//            // If still no warehouse_id, try to find by matching manager_email in NMS API
//            if (!$warehouseId) {
//                try {
//                    $nmsBase  = config('external-apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1');
//                    $whs      = \Illuminate\Support\Facades\Http::timeout(10)->get($nmsBase . '/warehouses')->json()['data'] ?? [];
//                    $matched  = collect($whs)->first(fn($w) => strtolower(trim($w['manager_email'] ?? '')) === strtolower(trim($user->email)));
//                    $warehouseId = $matched['warehouse_id'] ?? null;
//                    if ($warehouseId && empty($ids['warehouse_name'])) {
//                        $ids['warehouse_name'] = $matched['warehouse_name'] ?? null;
//                        $ids['region_name']    = $matched['region_name']    ?? null;
//                    }
//                } catch (\Exception $e) {}
//            }
//
//            if ($warehouseId) {
//                // Store all filter data in session
//                session([
//                    'wo_warehouse_id'    => $warehouseId,
//                    'wo_location_id'     => $ids['location_id']    ?? null,
//                    'wo_state_id'        => $ids['state_id']       ?? null,
//                    'wo_warehouse_name'  => $ids['warehouse_name'] ?? null,
//                    'wo_region_name'     => $ids['region_name']    ?? null,
//                    'wo_nms_id'          => $ids['nms_id']         ?? null,
//                    'wo_frs_id'          => $ids['frs_id']         ?? null,
//                    'wo_frs_region_id'   => $ids['region_frs_id'] ?? null,
//                    'wo_lynk_id'         => $ids['lynk_id'] ?? null,
//                ]);
//
//                Log::info('WO login session', [
//                    'email'        => $user->email,
//                    'warehouse_id' => $warehouseId,
//                    'frs_id'       => $ids['frs_id']       ?? null,
//                    'location_id'  => $ids['location_id']  ?? null,
//                    'state_id'     => $ids['state_id']     ?? null,
//                ]);
//
//                return redirect()->route('nms.pages.warehouse.detail', $warehouseId);
//            }
//        }
//
//        if ($user->hasRole('region_officer')) {
//            $resolver = app(\App\Services\RegionResolverService::class);
//            $ids      = $resolver->resolveByEmail($user->email);
//
//            $regionId = !empty($ids['region_id']) ? $ids['region_id'] : $user->region_id;
//
//            if ($regionId) {
//                session([
//                    'ro_region_id'     => $regionId,
//                    'ro_region_name'   => $ids['region_name'] ?? null,
//                ]);
//
//                // Get FRS region ID from DB
//                try {
//                    $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
//                        ->where('region_name', strtoupper($ids['region_name'] ?? ''))
//                        ->orWhere('region_name', $ids['region_name'] ?? '')
//                        ->whereNotNull('frs_region_id')
//                        ->first();
//                    if ($row?->frs_region_id) {
//                        session(['ro_frs_region_id' => $row->frs_region_id]);
//                    }
//                } catch (\Exception $e) {}
//
//                // Save to user record for future
//                try { $user->update(['region_id' => $regionId]); } catch (\Exception $e) {}
//
//                return redirect()->route('nms.pages.region.detail', $ids['region_name'] ?? $regionId);
//            }
//        }
//
//        return redirect()->intended(RouteServiceProvider::HOME);
//    }


public function store(LoginRequest $request): RedirectResponse
{
    $request->authenticate();
    $request->session()->regenerate();
        session(['lynkit_pwd' => encrypt($request->password)]);
    $user = Auth::user();

    if ($user->hasRole('warehouse_officer')) {
        $resolver = app(WarehouseResolverService::class);
        $ids      = $resolver->resolveFilterIds($user->email);

        // If lynk_id missing (stale DB/cache row), force a fresh IoT API call to backfill it
        if (empty($ids['lynk_id'])) {
            $fresh = $resolver->loginToIot($user->email);
            if ($fresh && !empty($fresh['lynk_id'])) {
                $ids = $fresh;
                Log::info('WO lynk_id backfilled via live IoT call', [
                    'email'    => $user->email,
                    'lynk_id'  => $fresh['lynk_id'],
                ]);
            }
        }

        // Fallback: use NMS warehouse_id if IoT login failed
        $warehouseId = !empty($ids['nms_id']) ? $ids['nms_id'] : $user->warehouse_id;

        // If still no warehouse_id, try to find by matching manager_email in NMS API
        if (!$warehouseId) {
            try {
                $nmsBase  = config('external-apis.nms_base', 'https://nms.cwcnewcctv.in/api/nms/v1');
                $whs      = \Illuminate\Support\Facades\Http::timeout(10)->get($nmsBase . '/warehouses')->json()['data'] ?? [];
                $matched  = collect($whs)->first(fn($w) => strtolower(trim($w['manager_email'] ?? '')) === strtolower(trim($user->email)));
                $warehouseId = $matched['warehouse_id'] ?? null;
                if ($warehouseId && empty($ids['warehouse_name'])) {
                    $ids['warehouse_name'] = $matched['warehouse_name'] ?? null;
                    $ids['region_name']    = $matched['region_name']    ?? null;
                }
            } catch (\Exception $e) {}
        }

        if ($warehouseId) {
            // Store all filter data in session
            session([
                'wo_warehouse_id'    => $warehouseId,
                'wo_location_id'     => $ids['location_id']    ?? null,
                'wo_state_id'        => $ids['state_id']       ?? null,
                'wo_warehouse_name'  => $ids['warehouse_name'] ?? null,
                'wo_region_name'     => $ids['region_name']    ?? null,
                'wo_nms_id'          => $ids['nms_id']         ?? null,
                'wo_frs_id'          => $ids['frs_id']         ?? null,
                'wo_frs_region_id'   => $ids['region_frs_id']  ?? null,
                'wo_lynk_id'         => $ids['lynk_id']        ?? null,
            ]);

            Log::info('WO login session', [
                'email'        => $user->email,
                'warehouse_id' => $warehouseId,
                'frs_id'       => $ids['frs_id']       ?? null,
                'location_id'  => $ids['location_id']  ?? null,
                'state_id'     => $ids['state_id']     ?? null,
                'lynk_id'      => $ids['lynk_id']      ?? null,
            ]);

            return redirect()->route('nms.pages.warehouse.detail', $warehouseId);
        }
    }

    if ($user->hasRole('region_officer')) {
        $resolver = app(\App\Services\RegionResolverService::class);
        $ids      = $resolver->resolveByEmail($user->email);
        $regionId = !empty($ids['region_id']) ? $ids['region_id'] : $user->region_id;

        if ($regionId) {
            session([
                'ro_region_id'     => $regionId,
                'ro_region_name'   => $ids['region_name'] ?? null,
            ]);

            // Get FRS region ID from DB
            try {
                $row = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
                    ->where('region_name', strtoupper($ids['region_name'] ?? ''))
                    ->orWhere('region_name', $ids['region_name'] ?? '')
                    ->whereNotNull('frs_region_id')
                    ->first();
                if ($row?->frs_region_id) {
                    session(['ro_frs_region_id' => $row->frs_region_id]);
                }
            } catch (\Exception $e) {}

            // Save to user record for future
            try { $user->update(['region_id' => $regionId]); } catch (\Exception $e) {}

            return redirect()->route('nms.pages.region.detail', $ids['region_name'] ?? $regionId);
        }
    }

    return redirect()->intended(RouteServiceProvider::HOME);
}

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}
