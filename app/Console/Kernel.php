<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        Commands\SyncCameraAlerts::class,
        Commands\BackfillCameraSnapshots::class,
        Commands\SyncSensorAlerts::class,
        Commands\MailGasAlerts::class,
        Commands\MailUnknownFaces::class,
        Commands\MailAlertReport::class,
        Commands\MailOfflineReport::class,
        Commands\MailScheduled::class,
        Commands\MailDeviceOffline::class,
        Commands\ImportAlertRecipients::class,
    ];
    
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('logs:clear-old')->daily();
        $schedule->command('alerts:sync-camera')->everyMinute()->withoutOverlapping(15)->runInBackground();
        $schedule->command('alerts:sync-sensor')->everyMinute()->withoutOverlapping(15)->runInBackground();
        // Excel alert report + device offline report at the IST times chosen in the Alert Mail module
        // (alerts:mail-scheduled checks every minute). Fire/smoke/rodent mails also go out instantly
        // from alerts:sync-camera.
        $schedule->command('alerts:mail-scheduled')->everyMinute()->withoutOverlapping(30)->runInBackground();
        // Instant mail when an NVR / BTS / Workstation goes offline (Alert Mail module toggles + "device" recipients).
        $schedule->command('alerts:mail-device-offline')->everyMinute()->withoutOverlapping(10)->runInBackground();
         // run every minute (internally every 10 sec)
        $schedule->command('api:hit-data')->everyMinute()->withoutOverlapping();
 
    }

    



}


