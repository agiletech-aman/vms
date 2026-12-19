<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Models\CameraAlert;
use App\Models\SensorAlert;
use App\Services\AlertMail\AlertMailService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Recipient scope: "All Data" recipients get every warehouse's alerts, warehouse
 * managers only their own. Runs on its own in-memory SQLite connection (see
 * CameraAlertManagementTest for why the database-refreshing trait is not used).
 */
class AlertMailRecipientScopeTest extends TestCase
{
    /** local warehouses id => [name, NMS location id] */
    private const WAREHOUSES = [1 => ['MOHALI', 1], 2 => ['HUBLI', 2], 3 => ['NASHIK', 3]];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('region_id')->default(1);
            $table->string('location')->default('');
            $table->string('warehouse');
            $table->timestamps();
        });
        Schema::create('warehouse_id_maps', function (Blueprint $table) {
            $table->unsignedInteger('nms_id')->primary();
            $table->string('location_id')->nullable();
            $table->string('warehouse_name')->nullable();
            $table->timestamps();
        });
        Schema::create('alert_mail_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('encryption', 10)->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->json('report_times')->nullable();
            $table->json('offline_times')->nullable();
            $table->json('offline_types')->nullable();
            $table->timestamps();
        });
        Schema::create('alert_mail_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('scope', 20)->default('all');
            $table->json('warehouse_ids')->nullable();
            $table->boolean('gas')->default(true);
            $table->boolean('camera')->default(true);
            $table->boolean('face')->default(true);
            $table->boolean('offline')->default(true);
            $table->boolean('escalation')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('users', fn (Blueprint $table) => $table->id());
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_19_000002_create_alert_mail_logs_table.php', '--force' => true]);
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_05_000002_create_camera_alerts_tables.php', '--force' => true]);
        Schema::create('sensor_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('sensor_device_id');
            $table->string('open_key')->nullable()->unique();
            $table->string('device_type', 10);
            $table->string('level', 20);
            $table->string('status', 20)->default('open');
            $table->string('warehouse_code', 20);
            $table->string('warehouse_name')->nullable();
            $table->string('device_label')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->decimal('max_reading', 12, 2)->default(0);
            $table->timestamp('max_reading_at')->nullable();
            $table->decimal('last_reading', 12, 2)->default(0);
            $table->timestamp('last_reading_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        foreach (self::WAREHOUSES as $id => [$name, $location]) {
            DB::table('warehouses')->insert(['id' => $id, 'warehouse' => $name]);
            DB::table('warehouse_id_maps')->insert(['nms_id' => 100 + $id, 'location_id' => (string) $location, 'warehouse_name' => $name]);
            // One open CO2 alert per warehouse: WH001, WH002, WH003.
            SensorAlert::create([
                'sensor_device_id' => "S{$id}", 'open_key' => "S{$id}", 'device_type' => 'co2',
                'level' => 'severe', 'warehouse_code' => sprintf('WH%03d', $location), 'warehouse_name' => $name,
                'start_time' => now(), 'max_reading' => 900, 'max_reading_at' => now(),
                'last_reading' => 900, 'last_reading_at' => now(),
            ]);
        }

        AlertMailSetting::create(['enabled' => true, 'host' => 'smtp.test', 'port' => 587, 'from_address' => 'alerts@test.local']);
        Mail::fake();
    }

    private function recipient(string $email, string $scope = 'all', ?array $warehouseIds = null): AlertMailRecipient
    {
        return AlertMailRecipient::create(['email' => $email, 'scope' => $scope, 'warehouse_ids' => $warehouseIds]);
    }

    /** @return string[] warehouse codes in the gas digest mailed to $email */
    private function gasWarehousesMailedTo(string $email): array
    {
        $codes = [];
        Mail::assertSent(AlertMail::class, function (AlertMail $mail) use ($email, &$codes) {
            if ($mail->hasTo($email)) {
                foreach ($mail->rows as $row) {
                    $codes[] = strtok($row['Warehouse'], ' ');
                }
            }
            return true;
        });
        sort($codes);

        return $codes;
    }

    public function test_admin_recipient_gets_every_warehouse(): void
    {
        $this->recipient('admin@test.local');

        app(AlertMailService::class)->sendGasDigest();

        $this->assertSame(['WH001', 'WH002', 'WH003'], $this->gasWarehousesMailedTo('admin@test.local'));
    }

    public function test_warehouse_manager_gets_only_their_warehouse(): void
    {
        $this->recipient('admin@test.local');
        $this->recipient('mohali@test.local', 'warehouse', [1]);

        app(AlertMailService::class)->sendGasDigest();

        $this->assertSame(['WH001'], $this->gasWarehousesMailedTo('mohali@test.local'));
        $this->assertSame(['WH001', 'WH002', 'WH003'], $this->gasWarehousesMailedTo('admin@test.local'));
    }

    public function test_warehouse_manager_without_warehouses_gets_no_mail(): void
    {
        $this->recipient('nobody@test.local', 'warehouse', []);
        $this->recipient('null@test.local', 'warehouse', null);

        app(AlertMailService::class)->sendGasDigest();

        Mail::assertNothingSent();
    }

    public function test_two_warehouses_get_both_but_not_the_third(): void
    {
        $this->recipient('two@test.local', 'warehouse', [1, 2]);

        app(AlertMailService::class)->sendGasDigest();

        $this->assertSame(['WH001', 'WH002'], $this->gasWarehousesMailedTo('two@test.local'));
    }

    public function test_camera_alert_goes_only_to_that_warehouses_manager(): void
    {
        $this->recipient('mohali@test.local', 'warehouse', [1]);
        $this->recipient('hubli@test.local', 'warehouse', [2]);

        $alert = new CameraAlert(['type' => 'fire', 'warehouse_code' => 'WH002', 'warehouse_name' => 'HUBLI', 'device_key' => 'cam']);
        app(AlertMailService::class)->sendCameraAlert($alert);

        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('hubli@test.local'));
        Mail::assertNotSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('mohali@test.local'));
    }

    public function test_query_scope_helper_limits_to_assigned_codes(): void
    {
        $manager = $this->recipient('two@test.local', 'warehouse', [2, 3]);
        $empty   = $this->recipient('none@test.local', 'warehouse', []);
        $admin   = $this->recipient('admin@test.local');

        $codes = fn (AlertMailRecipient $r) => $r->applyWarehouseScope(SensorAlert::query())->orderBy('warehouse_code')->pluck('warehouse_code')->all();

        $this->assertSame(['WH002', 'WH003'], $codes($manager));
        $this->assertSame([], $codes($empty));
        $this->assertSame(['WH001', 'WH002', 'WH003'], $codes($admin));
    }

    public function test_escalation_report_lists_only_alerts_open_for_24_hours_per_manager(): void
    {
        config(['alerts.show_from' => null]);
        $now = now();
        // Gas alerts from setUp started now: too new. Make WH001's 25 h old and WH002's 25 h old but closed.
        SensorAlert::where('warehouse_code', 'WH001')->update(['start_time' => $now->copy()->subHours(25)]);
        SensorAlert::where('warehouse_code', 'WH002')->update(['start_time' => $now->copy()->subHours(25), 'status' => 'closed']);
        $fire = fn (string $code, int $hours, array $extra = []) => CameraAlert::create($extra + [
            'type' => 'fire', 'warehouse_code' => $code, 'device_key' => "cam-$code-$hours", 'status' => 'Pending',
            'first_seen_at' => $now->copy()->subHours($hours), 'last_seen_at' => $now->copy()->subHours($hours),
        ]);
        $fire('WH002', 30);                                                   // open 30 h: escalated
        $fire('WH002', 23);                                                   // only 23 h
        $fire('WH003', 30, ['status' => 'Acknowledged', 'remark' => 'done']); // closed with a remark

        AlertMailRecipient::create(['email' => 'admin@test.local', 'escalation' => true]);
        AlertMailRecipient::create(['email' => 'mohali@test.local', 'scope' => 'warehouse', 'warehouse_ids' => [1], 'escalation' => true]);
        AlertMailRecipient::create(['email' => 'nashik@test.local', 'scope' => 'warehouse', 'warehouse_ids' => [3], 'escalation' => true]);
        AlertMailRecipient::create(['email' => 'off@test.local']);

        $counts = app(AlertMailService::class)->sendEscalationReport();

        $this->assertSame(1, $counts['Fire']);
        $this->assertSame(1, $counts['CO2']);
        $summary = function (string $email) {
            $rows = null;
            Mail::assertSent(AlertMail::class, function (AlertMail $m) use ($email, &$rows) {
                if ($m->hasTo($email)) { $rows = array_column($m->rows, 'Open 24+ hours', 'Alert'); }
                return true;
            });
            return $rows;
        };
        $this->assertSame(['Fire' => '1', 'CO2' => '1'], $summary('admin@test.local'));
        $this->assertSame(['CO2' => '1'], $summary('mohali@test.local'));
        Mail::assertNotSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('nashik@test.local') || $m->hasTo('off@test.local'));
    }

    public function test_escalation_report_is_not_sent_when_nothing_is_24_hours_old(): void
    {
        AlertMailRecipient::create(['email' => 'admin@test.local', 'escalation' => true]);

        $this->assertSame([], app(AlertMailService::class)->sendEscalationReport());
        Mail::assertNothingSent();
    }

    public function test_each_sent_mail_is_logged_with_its_recipients(): void
    {
        $this->recipient('admin@test.local');
        $this->recipient('mohali@test.local', 'warehouse', [1]);

        app(AlertMailService::class)->sendGasDigest();

        $logs = \App\Models\AlertMailLog::orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['gas', 'gas'], $logs->pluck('type')->all());
        $this->assertSame(['sent', 'sent'], $logs->pluck('status')->all());
        $this->assertEqualsCanonicalizing(['admin@test.local', 'mohali@test.local'], $logs->pluck('recipients')->all());
        $this->assertStringStartsWith('[CO2/PH3]', $logs[0]->subject);
    }
}
