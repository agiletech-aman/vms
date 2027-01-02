<?php

namespace Tests\Feature;

use App\Http\Controllers\AlertManagementController;
use App\Models\CameraAlert;
use App\Models\SensorAlert;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Region-level roles see only alerts left without action for 24+ hours.
 * Own in-memory SQLite connection, like the other alert tests.
 */
class RegionOverdueAlertsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array', 'alerts.show_from' => null]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('warehouse_id_maps', function (Blueprint $table) {
            $table->unsignedInteger('nms_id')->primary();
            $table->string('location_id')->nullable();
            $table->string('warehouse_name')->nullable();
            $table->string('region_name')->nullable();
        });
        foreach (['2026_11_05_000002_create_camera_alerts_tables', '2026_11_05_000003_create_sensor_alerts_tables', '2026_02_06_044206_create_permission_tables'] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/$migration.php", '--force' => true]);
        }
        foreach (['camera_alerts', 'sensor_alerts'] as $name) {
            foreach (['ro_remark' => 'text', 'ro_remark_by' => 'unsignedBigInteger', 'ro_remark_at' => 'timestamp', 'closed_by' => 'unsignedBigInteger', 'closed_at' => 'timestamp'] as $column => $kind) {
                if (!Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->{$kind}($column)->nullable());
                }
            }
        }
        if (!Schema::hasColumn('sensor_alerts', 'start_reading')) {
            Schema::table('sensor_alerts', fn (Blueprint $table) => $table->double('start_reading')->nullable());
        }
        if (!Schema::hasColumn('roles', 'scope')) {
            Schema::table('roles', fn (Blueprint $table) => $table->string('scope')->nullable());
        }
        DB::table('warehouse_id_maps')->insert(['nms_id' => 16, 'location_id' => '70', 'warehouse_name' => 'MOHALI', 'region_name' => 'CHANDIGARH']);

        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00:00', CameraAlert::DISPLAY_TZ));
        Http::fake(['*' => Http::response([])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function regionRoles(): array
    {
        return [['region_officer'], ['ro_bussiness'], ['ro_engineer'], ['ro_technical']];
    }

    private function login(string $role, ?string $scope, array $session): void
    {
        $user = User::create(['name' => $role, 'email' => uniqid() . '@example.com', 'password' => 'secret']);
        $model = Role::findOrCreate($role, 'web');
        $model->forceFill(['scope' => $scope])->save();
        foreach (['view_alert_management', 'view_am_fire', 'view_am_co2', 'remark_camera_alerts', 'export_alert_management', 'view_my_dashboard'] as $permission) {
            $model->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $user->assignRole($model);
        $this->actingAs($user)->withSession($session);
        session($session);
    }

    private function camera(string $label, int $hours, array $extra = []): CameraAlert
    {
        return CameraAlert::create($extra + [
            'type' => 'fire', 'warehouse_code' => 'WH070', 'warehouse_name' => 'MOHALI', 'device_key' => $label, 'device_label' => $label,
            'first_seen_at' => now()->subHours($hours), 'last_seen_at' => now(), 'status' => CameraAlert::STATUS_PENDING,
        ]);
    }

    private function sensor(string $label, int $hours, string $status = SensorAlert::STATUS_OPEN): void
    {
        SensorAlert::create([
            'sensor_device_id' => $label, 'open_key' => $label, 'device_type' => 'co2', 'level' => 'severe', 'warehouse_code' => 'WH070',
            'device_label' => $label, 'start_time' => now()->subHours($hours), 'max_reading' => 900, 'max_reading_at' => now(),
            'last_reading' => 700, 'last_reading_at' => now(), 'status' => $status,
        ]);
    }

    private function seedAlerts(): array
    {
        $this->sensor('GAS-OLD', 25);
        $this->sensor('GAS-NEW', 23);
        $this->sensor('GAS-ACTED', 25, SensorAlert::STATUS_ACTION_TAKEN);

        return [
            'old'    => $this->camera('CAM-OLD', 24),
            'new'    => $this->camera('CAM-NEW', 23),
            'wm'     => $this->camera('CAM-REMARKED', 30, ['remark' => 'Visitor']),
            'closed' => $this->camera('CAM-CLOSED', 30, ['status' => CameraAlert::STATUS_CLOSED]),
            'ro'     => $this->camera('CAM-ROREMARK', 30, ['ro_remark' => 'Seen']),
        ];
    }

    /** @dataProvider regionRoles */
    public function test_region_roles_see_only_alerts_without_action_for_24_hours(string $role): void
    {
        $alerts = $this->seedAlerts();
        $this->login($role, 'region', ['ro_region_id' => 5, 'ro_region_name' => 'Chandigarh']);

        $this->get('/alert-management/fire')->assertOk()
            ->assertSee('CAM-OLD')->assertSee('CAM-ROREMARK')->assertSee('RO Remark')->assertDontSee('RM Remark')->assertDontSee('WM Remarks')
            ->assertDontSee('CAM-NEW')->assertDontSee('CAM-REMARKED')->assertDontSee('CAM-CLOSED');
        $this->get('/alert-management/co2')->assertOk()
            ->assertDontSee('WM Remarks')->assertSee('GAS-OLD')->assertDontSee('GAS-NEW')->assertDontSee('GAS-ACTED');

        $csv = $this->get('/alert-management/fire/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('CAM-OLD', $csv);
        $this->assertStringContainsString('RO Remark By', $csv);
        $this->assertStringNotContainsString('CAM-NEW', $csv);

        $summary = AlertManagementController::summary();
        $this->assertSame(2, $summary['fire']['pending']);
        $this->assertSame(1, $summary['co2']['pending']);

        // the Regional Manager route guard does not allow the Alert Dashboard
        if ($role !== 'region_officer') {
            $this->get('/my-dashboard')->assertOk()
                ->assertSee('<option value="all" selected>', false)
                ->assertSee('CAM-OLD')->assertDontSee('CAM-NEW');
        }

        // a hidden alert cannot be remarked by id either
        $body = ['kind' => 'camera', 'type' => 'fire', 'option' => AlertManagementController::RO_REMARK_OPTIONS[0], 'remark' => 'checked'];
        $this->postJson('/alert-management/ro-remark', $body + ['ids' => [$alerts['new']->id]])->assertOk()->assertJson(['saved' => 0]);
        $this->postJson('/alert-management/ro-remark', $body + ['ids' => [$alerts['old']->id]])->assertOk()->assertJson(['saved' => 1]);
    }

    public function test_corporate_role_works_like_ro_over_every_warehouse(): void
    {
        $this->seedAlerts();
        $this->camera('CAM-FAR', 30, ['warehouse_code' => 'WH999']);
        $this->login('co_engineer', null, []);

        $this->get('/alert-management/fire')->assertOk()
            ->assertSee('CAM-OLD')->assertSee('CAM-FAR')->assertDontSee('CAM-NEW')->assertDontSee('CAM-REMARKED');
        $this->assertSame('ro', AlertManagementController::remarkStyle());
        $this->get('/my-dashboard')->assertOk()->assertSee('CAM-FAR');
    }

    public function test_plain_user_role_does_not_get_every_warehouse(): void
    {
        $this->seedAlerts();
        $this->login('user', null, []);

        $this->assertSame([], AlertManagementController::visibleWarehouseCodes());
        $this->get('/alert-management/fire')->assertForbidden();
    }

    public function test_warehouse_officer_and_admin_still_see_every_alert(): void
    {
        $this->seedAlerts();
        foreach ([['warehouse_officer', 'warehouse', ['wo_location_id' => '70', 'wo_warehouse_id' => 16]], ['admin', null, []]] as [$role, $scope, $session]) {
            $this->login($role, $scope, $session);
            $this->get('/alert-management/fire')->assertOk()
                ->assertSee('CAM-OLD')->assertSee('CAM-NEW')->assertSee('CAM-REMARKED')->assertSee('CAM-CLOSED')->assertSee('WM Remarks');
            $this->get('/alert-management/co2')->assertOk()->assertSee('GAS-NEW')->assertSee('GAS-ACTED');
        }
    }

    public function test_alerts_api_sends_urls_and_no_warehouse_code(): void
    {
        $this->camera('CAM-1', 2);
        $this->sensor('SEN-1', 2);

        $res = $this->getJson('/api/alert-management/alerts?warehouse=WH070')->assertOk()
            ->assertJsonPath('urls.uat', 'https://unified.agiletech.net.in')
            ->assertJsonPath('urls.production', 'https://vss.cwcnewiot.in')
            ->assertJsonCount(2, 'data');
        foreach ($res->json('data') as $row) {
            $this->assertArrayNotHasKey('warehouse_code', $row);
            $this->assertArrayHasKey('cwc_code', $row);
        }
    }

    public function test_counts_api_sends_urls_and_no_warehouse_code(): void
    {
        $this->camera('CAM-1', 2);
        $this->sensor('SEN-1', 2);

        $res = $this->getJson('/api/alert-management/counts')->assertOk()
            ->assertJsonPath('urls.uat', 'https://unified.agiletech.net.in')
            ->assertJsonPath('urls.production', 'https://vss.cwcnewiot.in')
            ->assertJsonPath('total.total', 2)
            ->assertJsonPath('warehouse_count', 1)
            ->assertJsonPath('warehouses.0.warehouse_name', 'MOHALI');
        $this->assertArrayNotHasKey('warehouse_code', $res->json('warehouses.0'));
        $this->assertArrayHasKey('cwc_code', $res->json('warehouses.0'));
    }
}
