<?php

namespace App\Console\Commands;

use App\Services\CameraAlertSyncService;
use Illuminate\Console\Command;

class SyncCameraAlerts extends Command
{
    protected $signature = 'alerts:sync-camera';
    protected $description = 'Create Alert Management alerts from new fire, smoke and rodent detections';

    public function handle(CameraAlertSyncService $sync): int
    {
        foreach ($sync->syncAll() as $type => $applied) {
            $this->line($type . ': ' . ($applied === null ? 'FAILED (see log)' : "$applied new detections"));
        }

        return self::SUCCESS;
    }
}
