<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        Commands\SyncCameraAlerts::class,
        Commands\SyncSensorAlerts::class,
        Commands\MailGasAlerts::class,
        Commands\MailUnknownFaces::class,
        Commands\MailAlertReport::class,
    ];
    
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('logs:clear-old')->daily();
        $schedule->command('alerts:sync-camera')->everyMinute()->withoutOverlapping(15)->runInBackground();
        $schedule->command('alerts:sync-sensor')->everyMinute()->withoutOverlapping(15)->runInBackground();
        // Excel alert report at 10:00 (yesterday 15:00-10:00) and 15:00 (10:00-15:00) IST.
        // Replaces the old alerts:mail-gas / alerts:mail-unknown-face schedules (still runnable by hand).
        // (Fire/smoke/rodent mails also go out instantly from alerts:sync-camera.)
        $schedule->command('alerts:mail-report')->twiceDaily(10, 15)->timezone('Asia/Kolkata')->withoutOverlapping(30)->runInBackground();
         // run every minute (internally every 10 sec)
        $schedule->command('api:hit-data')->everyMinute()->withoutOverlapping();
 
    }

    



}


