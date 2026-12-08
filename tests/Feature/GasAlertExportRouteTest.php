<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GasAlertService;
use Mockery;
use Tests\TestCase;

class GasAlertExportRouteTest extends TestCase
{
    public function test_gas_alert_export_route_returns_csv_response(): void
    {
        $service = Mockery::mock(GasAlertService::class);
        $service->shouldReceive('fetchAlerts')
            ->once()
            ->andReturn(['data' => []]);

        $this->app->instance(GasAlertService::class, $service);
        $this->actingAs(User::factory()->create());

        $response = $this->get('/gas-alerts/export?deviceTypeId=30001&state=7&location=83');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }
}
