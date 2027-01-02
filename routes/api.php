<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\Api\DashboardApiController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/**
 * Dashboard API Routes with Filtering
 */
Route::prefix('dashboard')->group(function () {
    // Get dashboard stats with optional filters (region, warehouse, days)
    Route::get('/stats', [DashboardApiController::class, 'getStats']);
});

/**
 * Warehouses API
 */
Route::get('/warehouses', [DashboardApiController::class, 'getWarehouses']);





/**
 * Alert Management counts, warehouse-wise: pending / open / closed per type
 * (fire, rodent, smoke, frs, co2, ph3, nvr, bts, workstation, co2_sensor, ph3_sensor).
 * Optional: ?type=fire,co2 &start_date=YYYY-MM-DD &end_date=YYYY-MM-DD &region=NAME &warehouse=WH070|name &cwc_code=1721
 */
Route::get('/alert-management/counts', [\App\Http\Controllers\AlertManagementController::class, 'counts']);

/**
 * Alert Management details, newest first. Same filters as /counts, plus
 * ?status=pending|open|closed &page=1 &per_page=100 (max 500).
 */
Route::get('/alert-management/alerts', [\App\Http\Controllers\AlertManagementController::class, 'alerts']);

/**
 * Direct dashboard link for warehouse / regional managers: X-API-Key header + email -> one-time link (5 min).
 * The key is DASHBOARD_LINK_KEY in .env; no password is needed.
 */
Route::post('/dashboard-link', [\App\Http\Controllers\Auth\DashboardLinkController::class, 'create'])
    ->middleware('throttle:30,1');

/**
 * Warehouse-wise APIs (Sanctum bearer token: php artisan api:token <email>).
 * Each user gets only the warehouses Alert Management shows them.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::get('/open-alerts',    [\App\Http\Controllers\Api\WarehouseApiController::class, 'openAlerts']);
    Route::get('/sensor-alerts',  [\App\Http\Controllers\Api\WarehouseApiController::class, 'sensorAlerts']);
    Route::get('/sensor-devices', [\App\Http\Controllers\Api\WarehouseApiController::class, 'sensorDevices']);
    Route::get('/camera-alerts',  [\App\Http\Controllers\Api\WarehouseApiController::class, 'cameraAlerts']);
    Route::get('/devices',        [\App\Http\Controllers\Api\WarehouseApiController::class, 'devices']);
});
