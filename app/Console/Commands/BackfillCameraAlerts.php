<?php

namespace App\Console\Commands;

use App\Services\CameraAlertSyncService;
use Illuminate\Console\Command;

class BackfillCameraAlerts extends Command
{
    protected $signature = 'alerts:backfill-camera {--from= : First detection date to import (Y-m-d)} {--notify : Send email and SMS for newly created alerts}';

    protected $description = 'Backfill fire, smoke and rodent alerts from the detection feed';

    public function handle(CameraAlertSyncService $sync): int
    {
        $from = (string) $this->option('from');
        if ($from === '') {
            $this->error('Provide --from=YYYY-MM-DD');

            return self::FAILURE;
        }

        try {
            $results = $sync->backfillFromDate($from, (bool) $this->option('notify'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($results as $type => $counts) {
            $this->line("{$type}: {$counts['added']} added, {$counts['skipped']} already present");
        }

        return self::SUCCESS;
    }
}
