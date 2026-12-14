<?php

namespace App\Console\Commands;

use App\Services\CameraAlertSyncService;
use Illuminate\Console\Command;

class BackfillCameraSnapshots extends Command
{
    protected $signature = 'alerts:backfill-snapshots';
    protected $description = 'Fetch snapshots for fire, smoke and rodent alerts created before snapshots were kept';

    public function handle(CameraAlertSyncService $sync): int
    {
        $result = $sync->backfillSnapshots();
        $this->info("Checked {$result['checked']} alerts, filled {$result['filled']} snapshots.");

        return self::SUCCESS;
    }
}
