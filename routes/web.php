<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\WarehouseActivityController;
use App\Http\Controllers\NvrController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\LiveStreamController;
use App\Http\Controllers\NmsCameraController;
use App\Http\Controllers\NmsAreaController;
use App\Http\Controllers\MasterAlertController;
use App\Http\Controllers\SackController;
use App\Http\Controllers\FrsController;
use App\Http\Controllers\IotDropdownController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\CameraAlertController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\RegionWarehousesController;
use App\Http\Controllers\NmsPagesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CctvRedirectController;
use App\Http\Controllers\GasAlertController;
use App\Http\Controller\Fns\FnsAlertController;


Route::get('/', function () {
    return auth()->check()
        ? redirect('/dashboard')
        : redirect('/login');
});

Route::get('/smart-lock/today', [NmsPagesController::class, 'getSmartLockActivityToday']);
Route::get('/gate-wb-activity/today', [NmsPagesController::class, 'getGateWbActivityToday']);


// ----------------------------------------------------
// Authenticated Routes
// ----------------------------------------------------
// Alert snapshot linked from alert e-mails: no login, the signed URL is the permission.
Route::get('/alert-image/{alert}', [\App\Http\Controllers\AlertManagementController::class, 'mailSnapshot'])
    ->middleware(['signed', 'throttle:120,1'])->name('alert.image');

// One-time dashboard link from POST /api/dashboard-link: logs the manager in.
Route::get('/dashboard-link/{token}', [\App\Http\Controllers\Auth\DashboardLinkController::class, 'open'])
    ->middleware(['signed', 'throttle:30,1'])->name('dashboard.link');

Route::middleware(['auth', 'warehouse.officer'])->group(function () {

    /* DASHBOARD AJAX API */
    Route::prefix('api/dashboard')->group(function () {
        Route::get('/stats',    [DashboardApiController::class, 'getStats'])->name('api.dashboard.stats');
        Route::post('/refresh', [DashboardApiController::class, 'refreshStats'])->name('api.dashboard.refresh');
    });

    Route::get('/api/nms/strip-summary', [DashboardController::class, 'nmsStripSummary']);

    /* DASHBOARD */
    Route::get('/dashboard', [AdminController::class, 'Dashboard'])
        ->name('dashboard');
    /* ALERT DASHBOARD — builds itself from the user's permissions */
    Route::get('/my-dashboard', [\App\Http\Controllers\MyDashboardController::class, 'index'])
        ->middleware('permission:view_my_dashboard|view_dashboard|view_alert_management')
        ->name('my-dashboard');

    Route::get('/admin/logout', [AdminController::class, 'destroy'])
        ->name('admin.logout');

    /* Access comes from the Roles & Permissions module (super admin always passes). */
    Route::group([], function () {
        Route::get('/users',              [UserManagementController::class, 'index'])->middleware('permission:view_users|manage_users')->name('users.index');
        Route::get('/users/export',       [UserManagementController::class, 'export'])->middleware('permission:view_users|manage_users')->name('users.export');
        Route::get('/users/create',       [UserManagementController::class, 'create'])->middleware('permission:create_users|manage_users')->name('users.create');
        Route::post('/users',             [UserManagementController::class, 'store'])->middleware('permission:create_users|manage_users')->name('users.store');
        Route::get('/users/{user}/edit',  [UserManagementController::class, 'edit'])->middleware('permission:edit_users|manage_users')->name('users.edit');
        Route::delete('/users/{user}',    [UserManagementController::class, 'destroy'])->middleware('permission:delete_users|manage_users')->name('users.destroy');
        Route::post('/users/{user}/update', [UserManagementController::class, 'update'])->middleware('permission:edit_users|manage_users')->name('users.update');

        /* ROLES & PERMISSIONS — role-wise, module-wise matrix (config/permissions.php) */
        Route::middleware('permission:manage_permissions|manage_roles')->group(function () {
        Route::get('/roles-permissions',  [\App\Http\Controllers\RolePermissionController::class, 'index'])->name('roles-permissions.index');
        Route::post('/roles-permissions', [\App\Http\Controllers\RolePermissionController::class, 'update'])->name('roles-permissions.update');
        Route::post('/roles-permissions/roles', [\App\Http\Controllers\RolePermissionController::class, 'storeRole'])->name('roles-permissions.roles.store');
        Route::delete('/roles-permissions/roles/{role}', [\App\Http\Controllers\RolePermissionController::class, 'destroyRole'])->name('roles-permissions.roles.destroy');
        });

        /* ALERT MAIL — sender SMTP + recipients */
        Route::get('/alert-mail',                          [\App\Http\Controllers\AlertMailController::class, 'index'])->middleware('permission:view_alert_mail')->name('alert-mail.index');
        Route::get('/alert-mail/who-gets-what',            [\App\Http\Controllers\AlertMailController::class, 'whoGetsWhat'])->middleware('permission:view_alert_mail')->name('alert-mail.who');
        Route::get('/alert-mail/logs',                     [\App\Http\Controllers\AlertMailController::class, 'logs'])->middleware('permission:view_alert_mail_logs')->name('alert-mail.logs');
        Route::post('/alert-mail/settings',                [\App\Http\Controllers\AlertMailController::class, 'saveSettings'])->middleware('permission:manage_alert_mail_smtp')->name('alert-mail.settings');
        Route::post('/alert-mail/schedule',                [\App\Http\Controllers\AlertMailController::class, 'saveSchedule'])->middleware('permission:manage_alert_mail_schedule')->name('alert-mail.schedule');
        Route::post('/alert-mail/instant',                 [\App\Http\Controllers\AlertMailController::class, 'saveInstant'])->middleware('permission:manage_alert_mail_instant')->name('alert-mail.instant');
        Route::post('/alert-mail/send-now',                [\App\Http\Controllers\AlertMailController::class, 'sendNow'])->middleware('permission:send_alert_mail_now')->name('alert-mail.send-now');
        Route::post('/alert-mail/test',                    [\App\Http\Controllers\AlertMailController::class, 'test'])->middleware('permission:send_alert_mail_now')->name('alert-mail.test');
        Route::post('/alert-mail/recipients',              [\App\Http\Controllers\AlertMailController::class, 'storeRecipients'])->middleware('permission:manage_alert_recipients')->name('alert-mail.recipients.store');
        Route::post('/alert-mail/recipients/bulk',         [\App\Http\Controllers\AlertMailController::class, 'bulkRecipients'])->middleware('permission:manage_alert_recipients')->name('alert-mail.recipients.bulk');
        Route::post('/alert-mail/recipients/{recipient}',  [\App\Http\Controllers\AlertMailController::class, 'updateRecipient'])->middleware('permission:manage_alert_recipients')->name('alert-mail.recipients.update');
        Route::delete('/alert-mail/recipients/{recipient}',[\App\Http\Controllers\AlertMailController::class, 'destroyRecipient'])->middleware('permission:manage_alert_recipients')->name('alert-mail.recipients.destroy');
    });

    /* ALERT MAILS — read-only info page: admin + superadmin */
    Route::get('/alert-mails', [\App\Http\Controllers\ScheduleController::class, 'index'])
        ->middleware('permission:view_alert_mail_schedule')
        ->name('alert-mails.info');
    // What actually goes now (same page, not in the sidebar)
    Route::get('/alert-mails/actual', [\App\Http\Controllers\ScheduleController::class, 'actual'])
        ->middleware('permission:view_alert_mail_schedule')->name('alert-mails.actual');
    Route::post('/alert-mails/actual/save', [\App\Http\Controllers\ScheduleController::class, 'saveActual'])
        ->middleware('permission:view_alert_mail_schedule')->name('alert-mails.actual.save');
    Route::post('/alert-mails/actual/apply-plan', [\App\Http\Controllers\ScheduleController::class, 'applyPlan'])
        ->middleware('permission:view_alert_mail_schedule')->name('alert-mails.actual.apply-plan');
    Route::post('/alert-mails/actual/clear-many', [\App\Http\Controllers\ScheduleController::class, 'clearActualMany'])
        ->middleware('permission:view_alert_mail_schedule')->name('alert-mails.actual.clear-many');
    Route::post('/alert-mails/actual/clear', [\App\Http\Controllers\ScheduleController::class, 'clearActual'])
        ->middleware('permission:view_alert_mail_schedule')->name('alert-mails.actual.clear');
    Route::middleware('permission:manage_schedule_plan')->group(function () {
        Route::post('/alert-mails/plan', [\App\Http\Controllers\ScheduleController::class, 'store'])->name('schedule-plan.store');
        Route::post('/alert-mails/plan/copy-actual', [\App\Http\Controllers\ScheduleController::class, 'copyActual'])->name('schedule-plan.copy');
        Route::post('/alert-mails/plan/{plan}', [\App\Http\Controllers\ScheduleController::class, 'update'])->whereNumber('plan')->name('schedule-plan.update');
        Route::delete('/alert-mails/plan/{plan}', [\App\Http\Controllers\ScheduleController::class, 'destroy'])->whereNumber('plan')->name('schedule-plan.destroy');
    });

    /* PROFILE */
    Route::get('/profile',    [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile',  [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::post('/toggle-theme', function (Request $request) {
        session(['theme' => $request->input('theme', 'light')]);
        return response()->json(['success' => true]);
    })->name('theme.toggle');

    /* REGION MASTER */
    Route::controller(RegionController::class)->group(function () {
        Route::get('/all/region',         'index')->middleware('permission:view_regions')->name('all.region');
        Route::get('/add/region',         'create')->middleware('permission:manage_regions')->name('add.region');
        Route::post('/store/region',      'store')->middleware('permission:manage_regions')->name('store.region');
        Route::get('/edit/region/{id}',   'edit')->middleware('permission:manage_regions')->name('edit.region');
        Route::post('/update/region/{id}','update')->middleware('permission:manage_regions')->name('update.region');
        Route::get('/delete/region/{id}', 'destroy')->middleware('permission:manage_regions')->name('delete.region');
    });

    /* CAMERA NETWORK */
    Route::get('/cameras/region/{region}',                    [RegionWarehousesController::class, 'index'])->name('cameras.region');
    Route::get('/cameras/{region}/{warehouse}/details',       [RegionWarehousesController::class, 'show'])->name('cameras.warehouse.details');
    Route::get('/cameras/region/{region}/warehouses',         [CameraController::class, 'getWarehousesByRegion'])->name('cameras.region.warehouses');

    /* NMS */
    Route::prefix('nms')->name('nms.pages.')->middleware('permission:view_nms')->group(function () {
    Route::get('/',                    [NmsPagesController::class, 'dashboard'])->name('dashboard');
    Route::get('/warehouses',          [NmsPagesController::class, 'warehouses'])->name('warehouses');
    Route::get('/warehouses/{id}',     [NmsPagesController::class, 'warehouseDetail'])->name('warehouse.detail');
    Route::get('/map',                 [NmsPagesController::class, 'map'])->name('map');
    Route::get('/regions',             [NmsPagesController::class, 'regions'])->name('regions');
    Route::get('/regions/{region}',    [NmsPagesController::class, 'regionDetail'])->name('region.detail');
    Route::get('/api-monitor',         [NmsPagesController::class, 'apiMonitor'])->name('api.monitor');
    Route::get('/poll-history',        [NmsPagesController::class, 'pollHistory'])->name('poll-history');
    // warehouse.iot, warehouse.iot.history, warehouse.gate-wb-activity and
    // warehouse.smart-lock-activity are registered further below in a plain
    // ['auth'] group — the warehouse.officer middleware was rejecting these
    // AJAX/fetch routes with a 302 redirect loop, so they're kept outside it.
});


    /* WAREHOUSE ACTIVITY */
    Route::get('/warehouse/{id}/activity', [WarehouseActivityController::class, 'index'])
        ->name('warehouse.activity')->where('id', '[0-9]+');

    Route::get('/api/proxy/sack',      [WarehouseActivityController::class, 'proxySack'])->name('proxy.sack');
    Route::get('/api/proxy/frs-logs',  [WarehouseActivityController::class, 'proxyFrsLogs'])->name('proxy.frs.logs');

    /* FIRE / SMOKE / RODENT */
    Route::get('/alerts/fire',   [CameraAlertController::class, 'fire'])->middleware('permission:view_reports')->name('alerts.fire');
    Route::get('/alerts/smoke',  [CameraAlertController::class, 'smoke'])->middleware('permission:view_reports')->name('alerts.smoke');
    Route::get('/alerts/rodent', [CameraAlertController::class, 'rodent'])->middleware('permission:view_reports')->name('alerts.rodent');
    Route::get('/alerts/locations-by-state', [CameraAlertController::class, 'locationsByState'])->name('alerts.locations-by-state');
    Route::get('/alerts/smoke/export',  [CameraAlertController::class, 'exportSmoke'])->name('alerts.smoke.export');
    Route::get('/alerts/fire/export',   [CameraAlertController::class, 'exportFire'])->name('alerts.fire.export');
    Route::get('/alerts/rodent/export', [CameraAlertController::class, 'exportRodent'])->name('alerts.rodent.export');

    /* MASTER ALERT REPORTS */
    Route::get('/alerts',               [MasterAlertController::class, 'index'])->middleware('permission:view_reports')->name('alerts.index');
    Route::get('/alerts/locations/{state}', [MasterAlertController::class, 'locationsByState'])->middleware('permission:view_reports')->name('alerts.locations');
    Route::get('/alerts/export',        [MasterAlertController::class, 'exportExcel'])->middleware('permission:view_reports')->name('alerts.export');

    /* GAS ALERTS */
    Route::prefix('gas-alerts')->name('gas.alerts.')->middleware('permission:view_gas_alerts')->group(function () {
        Route::get('/',                  [GasAlertController::class, 'index'])->name('index');
        Route::get('/locations/{state}', [GasAlertController::class, 'locationsByState'])->name('locations');
        Route::get('/export',            [GasAlertController::class, 'export'])->name('export');
    });

    /* FRS */
    Route::get('/frs-logs', [FrsController::class, 'index'])->middleware('permission:view_frs')->name('frs.logs');
    Route::get('/iot/frs/regions',     [IotDropdownController::class, 'frsRegions']);
    Route::get('/iot/frs/warehouses',  [IotDropdownController::class, 'frsWarehouses']);

    /* SACK COUNTING */
    Route::get('/sack-count', [SackController::class, 'index'])->middleware('permission:view_sack')->name('sack.count');
    Route::get('/api/sack/region-summary', [SackController::class, 'regionSummary']);
    Route::get('/iot/sack/regions',    [IotDropdownController::class, 'sackRegions']);
    Route::get('/iot/sack/warehouses', [IotDropdownController::class, 'sackWarehouses']);

    /* FNS ALERTS */
Route::middleware(['auth'])->prefix('fns-alerts')->name('fns.alerts.')->group(function () {
    Route::get('/fire',   [\App\Http\Controllers\Fns\FnsAlertController::class, 'fire'])->middleware('permission:view_fire_alerts')->name('fire');
    Route::get('/smoke',  [\App\Http\Controllers\Fns\FnsAlertController::class, 'smoke'])->middleware('permission:view_smoke_alerts')->name('smoke');
    Route::get('/rodent', [\App\Http\Controllers\Fns\FnsAlertController::class, 'rodent'])->middleware('permission:view_rodent_alerts')->name('rodent');

    Route::get('/fire/export',   [\App\Http\Controllers\Fns\FnsAlertController::class, 'exportFire'])->middleware('permission:view_fire_alerts')->name('fire.export');
    Route::get('/smoke/export',  [\App\Http\Controllers\Fns\FnsAlertController::class, 'exportSmoke'])->middleware('permission:view_smoke_alerts')->name('smoke.export');
    Route::get('/rodent/export', [\App\Http\Controllers\Fns\FnsAlertController::class, 'exportRodent'])->middleware('permission:view_rodent_alerts')->name('rodent.export');
});

    /* ALERT MANAGEMENT — view + export: WO, RO and corporate office (superadmin/admin) */
Route::middleware(['auth', 'permission:view_alert_management'])->group(function () {
    Route::get('/alert-management/{type}', [\App\Http\Controllers\AlertManagementController::class, 'show'])
        ->where('type', 'fire|rodent|smoke|frs|co2|ph3|devices|nvr|bts|workstation|co2_sensor|ph3_sensor')
        ->name('alert.management');
    Route::get('/alert-management/{type}/export', [\App\Http\Controllers\AlertManagementController::class, 'export'])
        ->where('type', 'fire|rodent|smoke|frs|co2|ph3|devices|nvr|bts|workstation|co2_sensor|ph3_sensor')
        ->name('alert.management.export');
    Route::get('/alert-management/sensor-alerts/{sensorAlert}', [\App\Http\Controllers\SensorAlertController::class, 'show'])
        ->whereNumber('sensorAlert')
        ->name('alert.management.sensor.show');
    Route::get('/alert-management/alerts/{alert}/snapshot', [\App\Http\Controllers\AlertManagementController::class, 'snapshot'])
        ->whereNumber('alert')
        ->name('alert.management.snapshot');
    Route::get('/alert-management/alerts/{alert}/detections', [\App\Http\Controllers\AlertManagementController::class, 'detections'])
        ->whereNumber('alert')
        ->name('alert.management.detections');
    Route::get('/alert-management/bell', [\App\Http\Controllers\AlertManagementController::class, 'bell'])
        ->name('alert.management.bell');
});

    /* ALERT MANAGEMENT — RO remark (single or bulk): permission based, not role based */
Route::middleware(['auth', 'permission:remark_camera_alerts|remark_device_alerts|act_sensor_alerts'])->group(function () {
    Route::post('/alert-management/ro-remark', [\App\Http\Controllers\AlertManagementController::class, 'roRemark'])
        ->name('alert.management.ro-remark');
});

    /* ALERT MANAGEMENT — actions: permission based (each action is checked again in the controller) */
Route::middleware(['auth', 'permission:remark_camera_alerts|auto_close_camera_alerts|remark_device_alerts|auto_close_device_alerts|act_sensor_alerts|auto_close_sensor_alerts'])->group(function () {
    Route::post('/alert-management/alerts/{alert}/acknowledge', [\App\Http\Controllers\AlertManagementController::class, 'acknowledge'])
        ->name('alert.management.acknowledge');
    Route::post('/alert-management/alerts/{alert}/remark', [\App\Http\Controllers\AlertManagementController::class, 'remark'])
        ->name('alert.management.remark');
    Route::post('/alert-management/alerts/{alert}/close', [\App\Http\Controllers\AlertManagementController::class, 'close'])
        ->name('alert.management.close');

    Route::get('/alert-management/sensor-alerts/options', [\App\Http\Controllers\SensorAlertController::class, 'options'])
        ->name('alert.management.sensor.options');
    Route::post('/alert-management/sensor-alerts/{sensorAlert}/actions', [\App\Http\Controllers\SensorAlertController::class, 'storeAction'])
        ->name('alert.management.sensor.actions');
    Route::post('/alert-management/sensor-alerts/{sensorAlert}/close', [\App\Http\Controllers\SensorAlertController::class, 'close'])
        ->name('alert.management.sensor.close');
});

    /* SSO REDIRECT */
    Route::get('/sso-redirect/{target}', function ($target) {
        $allowed = [
            'new'    => 'https://new.cwcnewcctv.in',
            'analog' => 'https://analog.cwcnewcctv.in',
            // New CCTV portal for warehouses found in the primary NMS (cwcnms.in:82)
            'newiot' => rtrim(config('external-apis.cctv_primary_url', 'https://cwcnewiot.in/newcctv'), '/'),
        ];
        if (!array_key_exists($target, $allowed)) abort(404);
        $secret = config('services.sso.secret');
        if (!is_string($secret) || trim($secret) === '') {
            \Illuminate\Support\Facades\Log::error('CCTV SSO redirect blocked: SSO_SHARED_SECRET is not configured', [
                'target' => $target,
            ]);
            abort(503, 'CCTV single sign-on is not configured on this server.');
        }

        $email   = auth()->user()->email;
        $payload = json_encode(['email' => $email, 'exp' => time() + 120]);
        $b64     = base64_encode($payload);
        $sig     = hash_hmac('sha256', $b64, $secret);
        return redirect($allowed[$target] . '/sso-login?token=' . urlencode($b64 . '.' . $sig));
    })->name('sso.redirect');

});

/* ----------------------------------------------------
   NMS AJAX ENDPOINTS — auth only, no warehouse.officer
   (iot / iot/history / gate-wb / smart-lock activity endpoints are called
   via fetch() from the warehouse detail page; kept outside the stricter
   warehouse.officer middleware, which was rejecting these routes with a
   302 redirect loop)
---------------------------------------------------- */
Route::middleware(['auth'])->prefix('nms')->name('nms.pages.')->group(function () {
    Route::get('/warehouses/{id}/iot', [NmsPagesController::class, 'warehouseIot'])
        ->name('warehouse.iot');
    Route::get('/warehouses/{id}/iot/history', [NmsPagesController::class, 'warehouseIotHistory'])
        ->name('warehouse.iot.history');
    Route::get('/warehouses/{id}/gate-wb-activity', [NmsPagesController::class, 'warehouseGateWbActivity'])
        ->name('warehouse.gate-wb-activity');
    Route::get('/warehouses/{id}/smart-lock-activity', [NmsPagesController::class, 'warehouseSmartLockActivity'])
        ->name('warehouse.smart-lock-activity');
});

Route::get('/cctv/{portal}', [CctvRedirectController::class, 'redirect'])
    ->name('cctv.redirect')
    ->where('portal', 'new|analog');

require __DIR__ . '/auth.php';
// Smart Operations (Lynkit gate / weighbridge / smart lock): Warehouse Manager only.
Route::middleware(['auth', 'role:warehouse_officer'])->group(function () {
    Route::get('/redirect/gate', [\App\Http\Controllers\LynkitRedirectController::class, 'gate'])->name('lynkit.gate');
    Route::get('/redirect/smartlock', [\App\Http\Controllers\LynkitRedirectController::class, 'smartlock'])->name('lynkit.smartlock');
});
// Static SMS module
Route::middleware(['auth'])->prefix('sms')->name('sms.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SmsController::class, 'index'])->middleware('permission:view_sms')->name('index');
    Route::post('/send', [\App\Http\Controllers\SmsController::class, 'send'])->middleware('permission:send_sms')->name('send');
    Route::post('/clear', [\App\Http\Controllers\SmsController::class, 'clear'])->middleware('permission:clear_sms_history')->name('clear');
    Route::post('/sender', [\App\Http\Controllers\SmsController::class, 'saveSender'])->middleware('permission:send_sms')->name('sender');
    Route::post('/settings', [\App\Http\Controllers\SmsController::class, 'saveSettings'])->middleware('permission:send_sms')->name('settings');
    Route::post('/alerts-toggle', [\App\Http\Controllers\SmsController::class, 'toggleAlerts'])->middleware('permission:send_sms')->name('alerts.toggle');
    Route::post('/test', [\App\Http\Controllers\SmsController::class, 'test'])->middleware('permission:send_sms')->name('test');
    Route::post('/recipients', [\App\Http\Controllers\SmsController::class, 'storeRecipient'])->middleware('permission:send_sms')->name('recipients.store');
    Route::post('/recipients/bulk', [\App\Http\Controllers\SmsController::class, 'bulkRecipients'])->middleware('permission:send_sms')->name('recipients.bulk');
    Route::post('/recipients/{recipient}', [\App\Http\Controllers\SmsController::class, 'updateRecipient'])->middleware('permission:send_sms')->name('recipients.update');
    Route::delete('/recipients/{recipient}', [\App\Http\Controllers\SmsController::class, 'destroyRecipient'])->middleware('permission:send_sms')->name('recipients.destroy');
    Route::post('/recipients/{recipient}/report-now', [\App\Http\Controllers\SmsController::class, 'sendReportNow'])->middleware('permission:send_sms')->name('recipients.report-now');
});

/* API MONITOR — page + live data for superadmin only; browser events from any logged-in user.
   These paths are never logged themselves (config api-monitor.ignore_paths). */
Route::middleware(['auth', 'permission:view_nms_api_monitor'])->group(function () {
    Route::get('/monitor',      [\App\Http\Controllers\ApiMonitorController::class, 'index'])->name('monitor.index');
    Route::get('/monitor/data', [\App\Http\Controllers\ApiMonitorController::class, 'data'])->name('monitor.data');
    Route::post('/monitor/call', [\App\Http\Controllers\ApiMonitorController::class, 'call'])->middleware('throttle:120,1')->name('monitor.call');
});
Route::post('/monitor/client', [\App\Http\Controllers\ApiMonitorController::class, 'client'])
    ->middleware(['auth', 'throttle:60,1'])->name('monitor.client');
