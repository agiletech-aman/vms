<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** In-memory SQLite, without the database-refreshing trait (see SensorAlertManagementTest). */
class DashboardLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array',
            'services.dashboard_link.key' => 'test-key']);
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
            $table->string('region_name')->nullable();
            $table->string('frs_region_id')->nullable();
        });
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_02_06_044206_create_permission_tables.php', '--force' => true]);

        Http::fake(['*' => Http::response(['data' => [
            ['region_id' => 7, 'region_name' => 'BHOPAL', 'manager_email' => 'ro@example.com'],
        ]])]);
    }

    private function user(string $email, string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::create(['name' => $role, 'email' => $email, 'password' => bcrypt('secret123')]);
        $user->assignRole($role);

        return $user;
    }

    private function ask(array $data, ?string $key = 'test-key')
    {
        return $this->postJson('/api/dashboard-link', $data, $key === null ? [] : ['X-API-Key' => $key]);
    }

    public function test_regional_manager_gets_a_one_time_link_that_opens_their_dashboard(): void
    {
        $ro = $this->user('ro@example.com', 'region_officer');

        $res = $this->ask(['email' => 'ro@example.com'])
            ->assertOk()->assertJson(['status' => true, 'role' => 'region_officer']);
        $link = $res->json('link');
        $this->assertGuest();

        $this->withSession(['lynkit_pwd' => encrypt('someone-else')])->get($link)->assertRedirect(route('alert.management', 'fire'));
        $this->assertSame('BHOPAL', session('ro_region_name'));
        $this->assertAuthenticatedAs($ro);
        $this->assertNull(session('lynkit_pwd'));

        auth()->logout();
        $this->get($link)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_optional_type_opens_that_alert_page(): void
    {
        $this->user('ro@example.com', 'region_officer');

        $link = $this->ask(['email' => 'ro@example.com', 'type' => 'co2'])->json('link');
        $this->get($link)->assertRedirect(route('alert.management', 'co2'));

        $this->ask(['email' => 'ro@example.com', 'type' => 'xyz'])->assertStatus(422);
    }

    public function test_wrong_key_other_roles_and_tampered_links_are_refused(): void
    {
        $this->user('ro@example.com', 'region_officer');
        $this->user('admin@example.com', 'admin');

        $this->ask(['email' => 'ro@example.com'], 'wrong')->assertStatus(401);
        $this->ask(['email' => 'ro@example.com', 'password' => 'secret123'], null)->assertStatus(401);
        $this->ask(['email' => 'nobody@example.com'])->assertStatus(404);
        $this->ask(['email' => 'admin@example.com'])->assertStatus(403);
        $this->ask([])->assertStatus(422);

        $link = $this->ask(['email' => 'ro@example.com'])->json('link');
        $this->get($link . 'x')->assertStatus(403);
        $this->assertGuest();
    }

    public function test_api_is_off_until_a_key_is_configured(): void
    {
        config(['services.dashboard_link.key' => null]);
        $this->user('ro@example.com', 'region_officer');

        $this->ask(['email' => 'ro@example.com'], '')->assertStatus(503);
        $this->ask(['email' => 'ro@example.com'], null)->assertStatus(503);
    }

    public function test_login_form_still_sends_regional_manager_to_region_page(): void
    {
        $this->user('ro@example.com', 'region_officer');

        $this->post('/login', ['email' => 'ro@example.com', 'password' => 'secret123'])
            ->assertRedirect(route('nms.pages.region.detail', 'BHOPAL'));
    }
}
