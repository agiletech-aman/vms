<?php

namespace Tests\Feature;

use App\Http\Controllers\AlertManagementController;
use App\Models\AlertAction;
use App\Models\SensorAlert;
use App\Models\User;
use App\Services\AlertFeedReader;
use App\Services\SensorAlertSyncService;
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
 * Runs on its own in-memory SQLite connection. It deliberately avoids the
 * database-refreshing trait, because phpunit.xml does not override the DB
 * connection and that trait would wipe the database configured in .env.
 */
class SensorAlertManagementTest extends TestCase
{
    private array $rows = [];
    private array $devices = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('warehouse_id_maps', function (Blueprint $table) {
            $table->unsignedInteger('nms_id')->primary();
            $table->string('location_id')->nullable();
            $table->string('region_name')->nullable();
            $table->string('warehouse_name')->nullable();
        });
        foreach (['2026_11_05_000002_create_camera_alerts_tables', '2026_11_05_000003_create_sensor_alerts_tables', '2026_02_06_044206_create_permission_tables'] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/$migration.php", '--force' => true]);
        }

        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00:00', AlertFeedReader::FEED_TZ));

        Http::fake(function ($request) {
            $url = $request->url();
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);

            if (str_contains($url, '/devices/')) {
                return Http::response(['data' => $this->devices]);
            }
            if (str_contains($url, 'master-alerts')) {
                $rows = array_values(array_filter(
                    $this->rows,
                    fn ($row) => strtolower($row['alertType']) === ($query['alertType'] ?? '')
                ));

                return Http::response(['totalCount' => count($rows), 'data' => $rows]);
            }

            return Http::response([]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function row(int $id, string $level, string $time, float $value, string $gas = 'CO2', string $device = 'SENSOR-1'): array
    {
        return [
            'id' => $id, 'deviceCode' => $device, 'deviceName' => "$gas-4", 'deviceType' => $gas, 'shadName' => 'G3',
            'columnName' => 'CC', 'locationName' => 'MOHALI', 'warehouseCode' => 'WH070', 'nms_id' => 16,
            'deviceValue' => $value, 'alertType' => strtoupper($level), 'recordTime' => $time,
        ];
    }

    private function device(float $reading, string $level = 'severe', string $time = '2026-11-05T10:30:00.000', string $code = 'SENSOR-1'): array
    {
        return ['code' => $code, 'latestReading' => $reading, 'latestReadingTime' => $time, 'level' => $level, 'status' => 'online'];
    }

    private function sync(): array
    {
        return app(SensorAlertSyncService::class)->syncAll();
    }

    private function officer(string $locationId = '70'): User
    {
        $user = User::create(['name' => 'Officer', 'email' => uniqid() . '@example.com', 'password' => 'secret']);
        $user->assignRole(Role::findOrCreate('warehouse_officer'));
        $this->actingAs($user)->withSession(['wo_location_id' => $locationId, 'wo_warehouse_id' => 16]);

        return $user;
    }

    private function alert(string $type = 'co2', array $attributes = []): SensorAlert
    {
        $device = $attributes['sensor_device_id'] ?? 'SENSOR-' . uniqid();

        return SensorAlert::create($attributes + [
            'sensor_device_id' => $device,
            'open_key'         => $device,
            'device_type'      => $type,
            'level'            => 'severe',
            'warehouse_code'   => 'WH070',
            'nms_id'           => 16,
            'device_label'     => 'OWN-SENSOR',
            'start_time'       => now()->subHour(),
            'max_reading'      => 900,
            'max_reading_at'   => now()->subMinutes(30),
            'last_reading'     => 700,
            'last_reading_at'  => now()->subMinutes(5),
        ]);
    }

    private function act(SensorAlert $alert, array $body)
    {
        return $this->postJson("/alert-management/sensor-alerts/{$alert->id}/actions", $body);
    }

    private function close(SensorAlert $alert)
    {
        return $this->postJson("/alert-management/sensor-alerts/{$alert->id}/close");
    }

    // ── Creating alerts from readings ───────────────────────

    public function test_sync_command_is_registered_so_the_scheduler_can_run_it(): void
    {
        $this->assertArrayHasKey('alerts:sync-sensor', Artisan::all());
    }

    public function test_first_sync_imports_no_history(): void
    {
        $this->rows = [$this->row(1, 'severe', '2026-11-05T09:00:00.000', 610)];

        $this->sync();

        $this->assertSame(0, SensorAlert::count());
    }

    public function test_severe_and_critical_readings_for_both_gases_open_alerts(): void
    {
        $this->sync();

        $this->rows = [
            $this->row(2, 'critical', '2026-11-05T10:02:00.000', 70, 'PH3', 'PH3-A'),
            $this->row(1, 'severe', '2026-11-05T10:01:00.000', 610, 'CO2', 'CO2-A'),
        ];
        $this->sync();

        $ph3 = SensorAlert::where('device_type', 'ph3')->sole();
        $this->assertSame('critical', $ph3->level);
        $this->assertSame('open', $ph3->status);
        $this->assertSame('2026-11-05 04:32:00', $ph3->start_time->utc()->toDateTimeString(), 'feed time is IST');
        $this->assertSame('severe', SensorAlert::where('device_type', 'co2')->sole()->level);
    }

    public function test_one_sensor_keeps_one_alert_tracking_max_and_escalation(): void
    {
        $this->sync();

        $this->rows = [
            $this->row(3, 'severe', '2026-11-05T10:03:00.000', 620),
            $this->row(2, 'critical', '2026-11-05T10:02:00.000', 950),
            $this->row(1, 'severe', '2026-11-05T10:01:00.000', 610),
        ];
        $this->sync();
        $this->sync(); // the overlap window re-reads the same rows

        $alert = SensorAlert::sole();
        $this->assertSame('critical', $alert->level);
        $this->assertSame(950.0, $alert->max_reading);
        $this->assertSame('2026-11-05 04:32:00', $alert->max_reading_at->utc()->toDateTimeString());
        $this->assertSame(620.0, $alert->last_reading);
    }

    public function test_database_refuses_a_second_non_closed_alert_for_a_sensor(): void
    {
        $this->alert('co2', ['sensor_device_id' => 'SAME']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->alert('co2', ['sensor_device_id' => 'SAME']);
    }

    public function test_co2_closes_when_reading_returns_to_normal_but_ph3_does_not(): void
    {
        $co2 = $this->alert('co2', ['sensor_device_id' => 'CO2-A']);
        $ph3 = $this->alert('ph3', ['sensor_device_id' => 'PH3-A']);
        $this->sync();

        $this->devices = [
            $this->device(500, 'normal', '2026-11-05T10:30:00.000', 'CO2-A'),
            $this->device(5, 'normal', '2026-11-05T10:30:00.000', 'PH3-A'),
        ];
        $this->sync();

        $this->assertSame('closed', $co2->fresh()->status);
        $this->assertNull($co2->fresh()->closed_by);
        $this->assertSame('open', $ph3->fresh()->status);
    }

    public function test_normal_status_older_than_the_last_reading_does_not_close(): void
    {
        $alert = $this->alert('co2', ['sensor_device_id' => 'CO2-A']);
        $this->sync();

        $this->devices = [$this->device(500, 'normal', '2026-11-05T09:00:00.000', 'CO2-A')];
        $this->sync();

        $this->assertSame('open', $alert->fresh()->status);
    }

    public function test_late_reading_does_not_reopen_a_closed_alert_but_a_new_one_does(): void
    {
        $this->sync();
        $this->rows = [$this->row(1, 'severe', '2026-11-05T09:58:00.000', 610)];
        $this->sync();
        SensorAlert::sole()->update(['status' => 'closed', 'open_key' => null, 'closed_at' => now()]);

        array_unshift($this->rows, $this->row(2, 'severe', '2026-11-05T09:59:00.000', 615));
        $this->sync();
        $this->assertSame(1, SensorAlert::count());

        array_unshift($this->rows, $this->row(3, 'severe', '2026-11-05T10:01:00.000', 620));
        $this->sync();
        $this->assertSame(2, SensorAlert::count());
    }

    // ── Options ─────────────────────────────────────────────

    public function test_options_are_served_per_device_type(): void
    {
        $this->officer();

        $this->getJson('/alert-management/sensor-alerts/options?deviceType=co2')->assertOk()
            ->assertJsonCount(4, 'options')
            ->assertJsonPath('options.3.code', 'other')
            ->assertJsonPath('options.3.requires_remarks', true);

        $this->getJson('/alert-management/sensor-alerts/options?deviceType=ph3')->assertOk()
            ->assertJsonCount(3, 'options')
            ->assertJsonPath('options.1.code', 'fumigation_in_process')
            ->assertJsonPath('options.2.helper_text', 'If PH3 concentration is high, confirm fumigation efficacy by checking MLCL cover and sealing');

        $this->getJson('/alert-management/sensor-alerts/options?deviceType=nope')->assertStatus(422);
    }

    // ── Taking action ───────────────────────────────────────

    public function test_valid_co2_action_with_multiple_options(): void
    {
        $this->officer();
        $alert = $this->alert('co2');

        $this->act($alert, ['action_codes' => ['aeration_done', 'infestation_checked_satisfactory']])
            ->assertCreated()->assertJsonPath('status', 'action_taken');

        $this->assertSame('action_taken', $alert->fresh()->status);
        $this->assertSame(['aeration_done', 'infestation_checked_satisfactory'], AlertAction::sole()->action_codes);
    }

    public function test_valid_ph3_action(): void
    {
        $this->officer();
        $alert = $this->alert('ph3');

        $this->act($alert, ['action_codes' => ['fumigation_in_process']])->assertCreated();

        $this->assertSame('action_taken', $alert->fresh()->status);
    }

    public function test_at_least_one_action_is_required(): void
    {
        $this->officer();

        $this->act($this->alert(), ['action_codes' => []])->assertStatus(422)->assertJsonValidationErrors('action_codes');
    }

    public function test_code_from_the_other_device_type_is_rejected(): void
    {
        $this->officer();

        $this->act($this->alert('co2'), ['action_codes' => ['fumigation_in_process']])->assertStatus(422);
        $this->act($this->alert('ph3'), ['action_codes' => ['fumigation_initiated']])->assertStatus(422);
    }

    public function test_other_without_remarks_fails_and_with_remarks_passes(): void
    {
        $this->officer();
        $alert = $this->alert('co2');

        $this->act($alert, ['action_codes' => ['other']])->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->act($alert, ['action_codes' => ['other'], 'remarks' => '   '])->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->act($alert, ['action_codes' => ['other'], 'remarks' => 'Vent opened'])->assertCreated();

        $this->assertSame('Vent opened', AlertAction::sole()->remarks);
    }

    public function test_ph3_contradictory_options_are_rejected(): void
    {
        $this->officer();

        $this->act($this->alert('ph3'), ['action_codes' => ['aeration_done', 'fumigation_in_process']])
            ->assertStatus(422)->assertJsonValidationErrors('action_codes');
    }

    public function test_readings_are_computed_on_the_server_and_client_values_are_ignored(): void
    {
        $this->officer();
        $alert = $this->alert('co2', ['sensor_device_id' => 'SENSOR-1']);
        $this->devices = [$this->device(777)];

        $this->act($alert, [
            'action_codes'    => ['aeration_done'],
            'max_reading'     => 1,
            'max_reading_at'  => '2000-01-01 00:00:00',
            'current_reading' => 2,
            'start_time'      => '2000-01-01 00:00:00',
        ])->assertCreated();

        $action = AlertAction::sole();
        $this->assertSame(900.0, $action->max_reading);
        $this->assertSame(777.0, $action->current_reading);
        $this->assertSame($alert->start_time->toDateTimeString(), $action->start_time->toDateTimeString());
        $this->assertSame($alert->max_reading_at->toDateTimeString(), $action->max_reading_at->toDateTimeString());
    }

    public function test_current_reading_falls_back_to_last_synced_when_upstream_is_down(): void
    {
        $this->officer();
        $alert = $this->alert('co2', ['sensor_device_id' => 'SENSOR-1']);
        Http::fake(['*' => Http::response('down', 502)]);

        $this->act($alert, ['action_codes' => ['aeration_done']])->assertCreated();

        $this->assertSame(700.0, AlertAction::sole()->current_reading);
    }

    public function test_action_form_returns_server_computed_values_and_options(): void
    {
        $this->officer();
        $alert = $this->alert('ph3', ['sensor_device_id' => 'SENSOR-1']);
        $this->devices = [$this->device(55)];

        $this->getJson("/alert-management/sensor-alerts/{$alert->id}")->assertOk()
            ->assertJsonPath('max_reading', 900)
            ->assertJsonPath('current_reading', 55)
            ->assertJsonPath('current_is_live', true)
            ->assertJsonCount(3, 'options');
    }

    // ── Closing ─────────────────────────────────────────────

    public function test_co2_closes_after_an_action_but_not_before(): void
    {
        $user = $this->officer();
        $alert = $this->alert('co2');

        $this->close($alert)->assertStatus(422);

        $this->act($alert, ['action_codes' => ['aeration_done']])->assertCreated();
        $this->close($alert)->assertOk()->assertJsonPath('status', 'closed');

        $fresh = $alert->fresh();
        $this->assertSame('closed', $fresh->status);
        $this->assertNull($fresh->open_key);
        $this->assertSame($user->id, $fresh->closed_by);
        $this->assertNotNull($fresh->closed_at);
    }

    public function test_ph3_close_is_blocked_during_fumigation_until_aeration(): void
    {
        $this->officer();
        $alert = $this->alert('ph3');

        $this->act($alert, ['action_codes' => ['fumigation_in_process']])->assertCreated();
        $this->close($alert)->assertStatus(422)->assertJsonValidationErrors('alert');

        // Another kind of action does not end the fumigation.
        $this->act($alert, ['action_codes' => ['other'], 'remarks' => 'Still sealed'])->assertCreated();
        $this->close($alert)->assertStatus(422);

        $this->act($alert, ['action_codes' => ['aeration_done']])->assertCreated();
        $this->close($alert)->assertOk();
    }

    public function test_aeration_from_before_the_fumigation_does_not_allow_closing(): void
    {
        $this->officer();
        $alert = $this->alert('ph3');

        $this->act($alert, ['action_codes' => ['aeration_done']])->assertCreated();
        $this->act($alert, ['action_codes' => ['fumigation_in_process']])->assertCreated();

        $this->close($alert)->assertStatus(422);
    }

    public function test_closed_alert_rejects_new_actions_and_opens_a_new_alert_on_next_reading(): void
    {
        $this->officer();
        $alert = $this->alert('co2');
        $this->act($alert, ['action_codes' => ['aeration_done']])->assertCreated();
        $this->close($alert)->assertOk();

        $this->act($alert->fresh(), ['action_codes' => ['aeration_done']])->assertStatus(422)->assertJsonValidationErrors('alert');
        $this->close($alert->fresh())->assertStatus(422);

        $this->alert('co2', ['sensor_device_id' => $alert->sensor_device_id]);
        $this->assertSame(2, SensorAlert::where('sensor_device_id', $alert->sensor_device_id)->count());
    }

    // ── Access and pages ────────────────────────────────────

    public function test_other_warehouses_alerts_are_forbidden(): void
    {
        $this->officer();
        $other = $this->alert('co2', ['warehouse_code' => 'WH999']);

        $this->getJson("/alert-management/sensor-alerts/{$other->id}")->assertForbidden();
        $this->act($other, ['action_codes' => ['aeration_done']])->assertForbidden();
        $this->close($other)->assertForbidden();

        $this->assertSame('open', $other->fresh()->status);
    }

    public function test_page_lists_own_alerts_with_latest_action_and_filters_by_level(): void
    {
        $this->officer();
        $severe = $this->alert('co2', ['device_label' => 'OWN-SEVERE']);
        $this->alert('co2', ['device_label' => 'OWN-CRITICAL', 'level' => 'critical']);
        $this->alert('ph3', ['device_label' => 'OWN-PH3']);
        $this->alert('co2', ['device_label' => 'OTHER-WAREHOUSE', 'warehouse_code' => 'WH999']);
        $this->act($severe, ['action_codes' => ['aeration_done']])->assertCreated();

        $this->get('/alert-management/co2')->assertOk()
            ->assertSee('OWN-SEVERE')->assertSee('OWN-CRITICAL')->assertSee('Aeration Done')
            ->assertDontSee('OWN-PH3')->assertDontSee('OTHER-WAREHOUSE');

        $this->get('/alert-management/co2?level=critical')->assertOk()
            ->assertSee('OWN-CRITICAL')->assertDontSee('OWN-SEVERE');
    }

    public function test_page_marks_compartment_closed_during_fumigation(): void
    {
        $this->officer();
        $alert = $this->alert('ph3');
        $this->act($alert, ['action_codes' => ['fumigation_in_process']])->assertCreated();

        $this->get('/alert-management/ph3')->assertOk()->assertSee('Compartment closed')->assertDontSee('am-btn-close-alert js-close', false);
    }

    public function test_empty_page_shows_message(): void
    {
        $this->officer();

        $this->get('/alert-management/ph3')->assertOk()->assertSee('No alerts yet');
    }

    public function test_bell_counts_open_alerts_only(): void
    {
        $this->officer();
        session(['wo_location_id' => '70']);
        $this->alert('co2');
        $this->alert('co2', ['status' => 'action_taken']);
        $this->alert('ph3', ['warehouse_code' => 'WH999']);

        $summary = AlertManagementController::summary();

        $this->assertSame(1, $summary['co2']['pending']);
        $this->assertSame(0, $summary['ph3']['pending']);
    }

    // ── Read-only access: region officer and corporate office ──

    private function viewer(string $role, array $session = []): User
    {
        $user = User::create(['name' => ucfirst($role), 'email' => uniqid() . '@example.com', 'password' => 'secret']);
        $user->assignRole(Role::findOrCreate($role));
        $this->actingAs($user)->withSession($session);

        return $user;
    }

    public function test_region_officer_sees_only_their_regions_alerts_read_only(): void
    {
        DB::table('warehouse_id_maps')->insert([
            ['nms_id' => 16, 'location_id' => '70', 'region_name' => 'CHANDIGARH', 'warehouse_name' => 'Region warehouse A'],
            ['nms_id' => 17, 'location_id' => '71', 'region_name' => 'Chandigarh', 'warehouse_name' => 'Region warehouse B'],
            ['nms_id' => 18, 'location_id' => '72', 'region_name' => 'Chandigarh', 'warehouse_name' => 'Warehouse without alerts'],
            ['nms_id' => 19, 'location_id' => '999', 'region_name' => 'DELHI', 'warehouse_name' => 'Other region warehouse'],
        ]);
        $this->viewer('region_officer', ['ro_region_id' => 5, 'ro_region_name' => 'Chandigarh']);
        $own   = $this->alert('co2', ['device_label' => 'REGION-A']);
        $this->alert('co2', ['device_label' => 'REGION-B', 'warehouse_code' => 'WH071']);
        $other = $this->alert('co2', ['device_label' => 'OTHER-REGION', 'warehouse_code' => 'WH999']);

        $this->get('/alert-management/co2')->assertOk()
            ->assertSee('REGION-A')->assertSee('REGION-B')->assertDontSee('OTHER-REGION')
            ->assertSee('value="WH072"', false)->assertSee('Warehouse without alerts')->assertDontSee('Other region warehouse')
            ->assertSee('View only')->assertDontSee('ri-tools-line')->assertDontSee('am-btn-close-alert js-close', false);

        $this->getJson("/alert-management/sensor-alerts/{$own->id}")->assertOk();
        $this->getJson("/alert-management/sensor-alerts/{$other->id}")->assertForbidden();

        // Blocked before the controller: the RO route guard redirects, the role check forbids.
        $this->assertContains($this->act($own, ['action_codes' => ['aeration_done']])->status(), [302, 403]);
        $this->assertContains($this->close($own)->status(), [302, 403]);
        $this->assertSame('open', $own->fresh()->status);
        $this->assertSame(0, AlertAction::count());

        $csv = $this->get('/alert-management/co2/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('REGION-A', $csv);
        $this->assertStringContainsString('REGION-B', $csv);
        $this->assertStringNotContainsString('OTHER-REGION', $csv);
    }

    public function test_alert_dashboard_shows_warehouse_and_region_coverage_for_selected_period(): void
    {
        config(['alerts.show_from' => null]);
        DB::table('warehouse_id_maps')->insert([
            ['nms_id' => 16, 'location_id' => '70', 'region_name' => 'North'],
            ['nms_id' => 17, 'location_id' => '71', 'region_name' => 'North'],
            ['nms_id' => 18, 'location_id' => '72', 'region_name' => 'South'],
        ]);
        $user = $this->viewer('admin');
        $user->givePermissionTo(
            Permission::findOrCreate('view_dashboard', 'web'),
            Permission::findOrCreate('view_am_co2', 'web')
        );

        $this->alert('co2', ['sensor_device_id' => 'DASH-TODAY', 'created_at' => now()]);
        $this->alert('co2', [
            'sensor_device_id' => 'DASH-3D', 'warehouse_code' => 'WH071',
            'created_at' => now()->subDays(3), 'status' => 'closed', 'open_key' => null,
        ]);
        $this->alert('co2', [
            'sensor_device_id' => 'DASH-10D', 'warehouse_code' => 'WH072',
            'created_at' => now()->subDays(10),
        ]);

        $this->get('/my-dashboard?period=7')->assertOk()
            ->assertSee('class="md-coverage-val">2</div>', false)
            ->assertSee('title="Regions: North">1</div>', false)
            ->assertSee('<option value="7" selected>7 days</option>', false);
        $this->get('/my-dashboard?period=30')->assertOk()
            ->assertSee('class="md-coverage-val">3</div>', false)
            ->assertSee('title="Regions: North, South">2</div>', false);
    }

    public function test_alert_dashboard_period_dropdown_keeps_the_requested_numeric_period_selected(): void
    {
        $user = $this->viewer('admin');
        $user->givePermissionTo(
            Permission::findOrCreate('view_dashboard', 'web'),
            Permission::findOrCreate('view_am_co2', 'web')
        );

        $this->get('/my-dashboard?period=7')->assertOk()
            ->assertSee('<option value="7" selected>7 days</option>', false);
    }

    public function test_corporate_office_sees_all_warehouses_read_only_and_can_export(): void
    {
        DB::table('warehouse_id_maps')->insert([
            ['nms_id' => 16, 'location_id' => '70', 'region_name' => 'North', 'warehouse_name' => 'North warehouse'],
            ['nms_id' => 17, 'location_id' => '999', 'region_name' => 'South', 'warehouse_name' => 'South warehouse'],
        ]);
        $this->viewer('admin');
        $alert = $this->alert('ph3', ['device_label' => 'WH-A-SENSOR', 'level' => 'critical']);
        $this->alert('ph3', ['device_label' => 'WH-B-SENSOR', 'warehouse_code' => 'WH999']);

        $this->get('/alert-management/ph3')->assertOk()
            ->assertSee('WH-A-SENSOR')->assertSee('WH-B-SENSOR')->assertSee('All regions')
            ->assertSee('North warehouse')->assertSee('South warehouse')
            ->assertSee('View only')->assertDontSee('ri-tools-line');

        $this->get('/alert-management/ph3?region=North')->assertOk()
            ->assertSee('WH-A-SENSOR')->assertDontSee('WH-B-SENSOR')
            ->assertSee('value="North" selected', false)
            ->assertSee('North warehouse')->assertDontSee('South warehouse');

        $this->act($alert, ['action_codes' => ['aeration_done']])->assertForbidden();

        $response = $this->get('/alert-management/ph3/export?level=critical')->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('WH-A-SENSOR', $csv);
        $this->assertStringNotContainsString('WH-B-SENSOR', $csv);
    }

    public function test_plain_users_cannot_open_alert_management(): void
    {
        $this->viewer('user');

        $this->get('/alert-management/co2')->assertForbidden();
        $this->get('/alert-management/co2/export')->assertForbidden();
    }

    public function test_warehouse_officer_keeps_actions_and_can_export(): void
    {
        $this->officer();
        $this->alert('co2', ['device_label' => 'OWN-SENSOR-X']);

        $this->get('/alert-management/co2')->assertOk()->assertSee('ri-tools-line')->assertDontSee('View only');
        $this->assertStringContainsString('OWN-SENSOR-X', $this->get('/alert-management/co2/export')->streamedContent());
    }
}
