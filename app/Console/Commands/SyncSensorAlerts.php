<?php

namespace App\Console\Commands;

use App\Services\SensorAlertSyncService;
use Illuminate\Console\Command;

class SyncSensorAlerts extends Command
{
    protected $signature = 'alerts:sync-sensor';
    protected $description = 'Create CO2/PH3 alerts from new severe and critical readings, and close recovered CO2 alerts';

    public function handle(SensorAlertSyncService $sync): int
    {
        foreach ($sync->syncAll() as $key => $count) {
            $this->line($key . ': ' . ($count ?? 'FAILED (see log)'));
        }

        return self::SUCCESS;
    }
}
