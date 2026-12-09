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
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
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
}
