<?php

namespace Tests\Feature;

use App\Http\Controllers\AlertManagementController;
use App\Models\CameraAlert;
use App\Models\User;
use App\Services\AlertMail\AlertMailService;
use App\Services\AlertFeedReader;
use App\Services\CameraAlertSyncService;
use App\Services\Sms\AlertSmsService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Runs on its own in-memory SQLite connection. It deliberately avoids the
 * database-refreshing trait, because phpunit.xml does not override the DB
 * connection and that trait would wipe the database configured in .env.
 */
class CameraAlertManagementTest extends TestCase
{
    private array $rows = [];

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
            $table->string('warehouse_name')->nullable();
            $table->string('region_name')->nullable();
        });
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_05_000002_create_camera_alerts_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_05_000003_create_sensor_alerts_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_02_06_044206_create_permission_tables.php', '--force' => true]);

        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00:00', CameraAlert::DISPLAY_TZ));

        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
            $rows = array_values(array_filter(
                $this->rows,
                function ($row) use ($query) {
                    if ($row['detection_type'] !== ($query['detection_type'] ?? '')) {
                        return false;
                    }
                    $date = Carbon::parse($row['detected_at'], AlertFeedReader::FEED_TZ)->toDateString();

                    return (!isset($query['from_date']) || $date >= $query['from_date'])
                        && (!isset($query['to_date']) || $date <= $query['to_date']);
                }
            ));

            return Http::response(['data' => $rows, 'pagination' => ['total' => count($rows), 'last_page' => 1]]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function row(string $id, string $time, string $type = 'fire', string $ip = '10.0.0.1', float $confidence = 60): array
    {
        return [
            'id' => $id, 'name' => 'G3 CAM2', 'camera_ip' => $ip, 'warehouse_code' => 'WH070',
            'warehouse_name' => 'MOHALI', 'location' => 'Godown_3', 'detection_type' => $type,
            'confidence' => $confidence, 'detected_at' => $time,
        ];
    }

    private function sync(): array
    {
        return app(CameraAlertSyncService::class)->syncAll();
    }

    private function officer(string $locationId = '70'): User
    {
        $user = User::create(['name' => 'Officer', 'email' => uniqid() . '@example.com', 'password' => 'secret']);
        $user->assignRole(Role::findOrCreate('warehouse_officer'));
        $this->actingAs($user)->withSession(['wo_location_id' => $locationId, 'wo_warehouse_id' => 16]);

        return $user;
    }

    private function alert(array $attributes = []): CameraAlert
    {
        return CameraAlert::create($attributes + [
            'type' => 'fire', 'warehouse_code' => 'WH070', 'warehouse_name' => 'MOHALI', 'device_key' => 'a',
            'device_label' => 'OWN-CAMERA', 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    public function test_sync_command_is_registered_so_the_scheduler_can_run_it(): void
    {
        $this->assertArrayHasKey('alerts:sync-camera', Artisan::all());
        $this->assertArrayHasKey('alerts:backfill-camera', Artisan::all());
    }

    public function test_first_nms_device_offline_poll_creates_alerts_without_notifying_old_outages(): void
    {
        Schema::create('alert_mail_settings', function (Blueprint $table) {
            $table->id();
        });
        DB::table('warehouse_id_maps')->insert([
            'nms_id' => 16, 'location_id' => '70', 'warehouse_name' => 'MOHALI',
        ]);
        config(['cache.default' => 'array']);
        Cache::flush();

        $devices = [
            'NVR' => [['device_id' => 'nvr-1', 'warehouse_id' => 16, 'name' => 'NVR 1']],
            'BTS' => [['device_id' => 'bts-1', 'warehouse_id' => 16, 'name' => 'BTS 1']],
            'Workstation' => [['device_id' => 'workstation-1', 'warehouse_id' => 16, 'name' => 'Workstation 1']],
        ];
        $mail = \Mockery::mock(AlertMailService::class);
        foreach ($devices as $type => $offline) {
            $mail->shouldReceive('offlineDevicesOf')->twice()->with($type)->andReturn($offline);
        }
        $mail->shouldReceive('sendDeviceOffline')->twice()->with([]);
        $this->app->instance(AlertMailService::class, $mail);

        $sms = \Mockery::mock(AlertSmsService::class);
        $sms->shouldNotReceive('sendDeviceOffline');
        $this->app->instance(AlertSmsService::class, $sms);

        $this->assertSame(0, Artisan::call('alerts:mail-device-offline'));
        $this->assertEqualsCanonicalizing(
            ['nvr', 'bts', 'workstation'],
            CameraAlert::pluck('type')->all()
        );
        $this->assertSame(['WH070'], CameraAlert::pluck('warehouse_code')->unique()->all());
        $this->assertSame(0, Artisan::call('alerts:mail-device-offline'));
        $this->assertSame(3, CameraAlert::count());
    }

    public function test_first_sync_imports_no_history(): void
    {
        $this->rows = [$this->row('old', '05 Nov 2026 09:00:00')];

        $this->sync();

        $this->assertSame(0, CameraAlert::count());
        $this->assertSame(3, DB::table('camera_alert_sync_cursors')->count());
    }

    public function test_new_detections_become_alerts_for_each_type(): void
    {
        $this->sync();

        $this->rows = [
            $this->row('f1', '05 Nov 2026 10:03:00', 'fire'),
            $this->row('s1', '05 Nov 2026 10:02:00', 'smoke'),
            $this->row('r1', '05 Nov 2026 10:01:00', 'rodent'),
        ];
        $this->sync();

        $this->assertEqualsCanonicalizing(['fire', 'smoke', 'rodent'], CameraAlert::pluck('type')->all());

        $fire = CameraAlert::where('type', 'fire')->sole();
        $this->assertSame('G3 CAM2 · Godown_3', $fire->device_label);
        $this->assertSame('2026-11-05 04:33:00', $fire->first_seen_at->utc()->toDateTimeString(), 'feed time is IST');
        $this->assertSame('2026-11-05 04:33:00', $fire->created_at->utc()->toDateTimeString());
    }

    public function test_backfill_imports_since_date_sends_notifications_and_is_repeat_safe(): void
    {
        Carbon::setTestNow(Carbon::parse('17 Dec 2026 10:00:00', AlertFeedReader::FEED_TZ));
        $this->rows = [
            $this->row('old', '15 Dec 2026 10:00:00', 'fire'),
            $this->row('f1', '16 Dec 2026 10:01:00', 'fire'),
            $this->row('s1', '16 Dec 2026 10:02:00', 'smoke'),
            $this->row('r1', '16 Dec 2026 10:03:00', 'rodent'),
        ];

        $mail = \Mockery::mock(AlertMailService::class);
        $mail->shouldReceive('sendCameraAlert')->times(3);
        $this->app->instance(AlertMailService::class, $mail);

        $sms = \Mockery::mock(AlertSmsService::class);
        $sms->shouldReceive('sendCameraAlert')->times(3);
        $this->app->instance(AlertSmsService::class, $sms);

        $this->assertSame(0, Artisan::call('alerts:backfill-camera', ['--from' => '2026-12-16', '--notify' => true]));
        $this->assertEqualsCanonicalizing(['fire', 'smoke', 'rodent'], CameraAlert::pluck('type')->all());

        $this->assertSame(0, Artisan::call('alerts:backfill-camera', ['--from' => '2026-12-16', '--notify' => true]));
        $this->assertSame(3, CameraAlert::count());
    }

    public function test_repeats_group_until_acknowledged_and_are_not_double_counted(): void
    {
        $this->sync();

        $this->rows = [$this->row('a', '05 Nov 2026 10:01:00', confidence: 50)];
        $this->sync();
        $this->sync(); // the overlap window re-reads row a

        array_unshift($this->rows, $this->row('b', '05 Nov 2026 10:02:00', confidence: 70));
        $this->sync();

        $alert = CameraAlert::sole();
        $this->assertSame(2, $alert->occurrences);
        $this->assertSame(70.0, $alert->confidence);

        $alert->update(['status' => CameraAlert::STATUS_ACKNOWLEDGED]);
        array_unshift($this->rows, $this->row('c', '05 Nov 2026 10:03:00'));
        $this->sync();

        $this->assertSame(2, CameraAlert::count());
    }

    public function test_different_cameras_get_separate_alerts(): void
    {
        $this->sync();

        $this->rows = [
            $this->row('a', '05 Nov 2026 10:02:00', ip: '10.0.0.1'),
            $this->row('b', '05 Nov 2026 10:01:00', ip: '10.0.0.2'),
        ];
        $this->sync();

        $this->assertSame(2, CameraAlert::count());
    }

    public function test_failed_feed_does_not_advance_cursor(): void
    {
        $this->sync();
        $before = DB::table('camera_alert_sync_cursors')->where('type', 'fire')->value('last_seen_at');

        Carbon::setTestNow(now()->addMinutes(10));
        Http::fake(['*' => Http::response('down', 502)]);
        $this->sync();

        $this->assertSame($before, DB::table('camera_alert_sync_cursors')->where('type', 'fire')->value('last_seen_at'));
    }

    public function test_officer_sees_only_own_warehouse_without_severity(): void
    {
        $this->officer();
        $this->alert();
        $this->alert(['warehouse_code' => 'WH999', 'device_label' => 'OTHER-WAREHOUSE']);

        $this->get('/alert-management/fire')->assertOk()
            ->assertSee('OWN-CAMERA')->assertDontSee('OTHER-WAREHOUSE')->assertDontSee('<th>Severity</th>', false);
    }

    public function test_empty_camera_page_shows_message(): void
    {
        $this->officer();

        $this->get('/alert-management/rodent')->assertOk()->assertSee('No alerts yet');
    }

    public function test_acknowledge_then_remark_persist_and_other_warehouses_are_forbidden(): void
    {
        $this->officer();
        $alert = $this->alert();
        $other = $this->alert(['warehouse_code' => 'WH999']);

        $this->postJson("/alert-management/alerts/{$other->id}/acknowledge")->assertForbidden();
        $this->assertSame(CameraAlert::STATUS_PENDING, $other->fresh()->status);

        $this->postJson("/alert-management/alerts/{$alert->id}/remark", ['remark' => 'early'])->assertStatus(409);
        $this->postJson("/alert-management/alerts/{$alert->id}/acknowledge")->assertOk();
        $this->assertSame(CameraAlert::STATUS_ACKNOWLEDGED, $alert->fresh()->status);

        $this->postJson("/alert-management/alerts/{$alert->id}/remark", ['remark' => str_repeat('word ', 101)])->assertStatus(422);
        $this->postJson("/alert-management/alerts/{$alert->id}/remark", ['remark' => 'Checked on site'])
            ->assertOk()->assertJsonPath('remark.text', 'Checked on site');
        $this->postJson("/alert-management/alerts/{$alert->id}/remark", ['remark' => 'again'])->assertStatus(409);
    }

    public function test_bell_counts_pending_camera_alerts(): void
    {
        $this->officer();
        session(['wo_location_id' => '70']);
        $this->alert();
        $this->alert(['status' => CameraAlert::STATUS_ACKNOWLEDGED]);
        $this->alert(['warehouse_code' => 'WH999']);

        $summary = AlertManagementController::summary();

        $this->assertSame(1, $summary['fire']['pending']);
        $this->assertSame(0, $summary['smoke']['pending']);
    }

    public function test_alerts_before_the_show_from_date_are_hidden(): void
    {
        config(['alerts.show_from' => '2026-12-16']);
        $scoped = new \ReflectionMethod(\App\Http\Controllers\AlertManagementController::class, 'scoped');
        $at = fn (string $ist) => Carbon::parse($ist, CameraAlert::DISPLAY_TZ)->utc();

        $this->alert(['device_key' => 'old', 'last_seen_at' => $at('2026-12-15 23:59:59')]);
        $new = $this->alert(['device_key' => 'new', 'last_seen_at' => $at('2026-12-16 00:00:00')]);
        $this->assertSame([$new->id], $scoped->invoke(null, CameraAlert::query(), null)->pluck('id')->all());

        $gas = fn (string $key, string $last) => \App\Models\SensorAlert::create([
            'sensor_device_id' => $key, 'device_type' => 'co2', 'warehouse_code' => 'WH070', 'level' => 'severe',
            'start_time' => $at('2026-12-10 10:00:00'), 'start_reading' => 1, 'max_reading' => 1,
            'max_reading_at' => $at($last), 'last_reading' => 1, 'last_reading_at' => $at($last), 'status' => 'open',
        ]);
        $gas('1', '2026-12-15 23:59:59');
        $active = $gas('2', '2026-12-16 09:00:00');
        $this->assertSame([$active->id], $scoped->invoke(null, \App\Models\SensorAlert::query(), null)->pluck('id')->all());
    }
}
