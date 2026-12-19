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
 * Alert Management counts: open / acknowledged / closed per type (fire, rodent, smoke, co2, ph3).
 * Optional ?warehouse_code=
 */
Route::get('/alert-management/counts', [\App\Http\Controllers\AlertManagementController::class, 'counts']);

/**
 * Direct dashboard link for warehouse / regional managers: email + password -> one-time link (5 min).
 */
Route::post('/dashboard-link', [\App\Http\Controllers\Auth\DashboardLinkController::class, 'create'])
    ->middleware('throttle:5,1');
