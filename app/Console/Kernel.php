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
        Commands\SmokeTest::class,
        Commands\SyncSensorDeviceAlerts::class,
        Commands\CreateApiToken::class,
        Commands\SmsUnknownFaces::class,
        Commands\SmsFrsReport::class,
        Commands\SyncFrsAlerts::class,
        Commands\BackfillCameraAlerts::class,
    ];
    
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('logs:clear-old')->daily();
        // SMS to warehouse / regional managers (only when Automatic SMS is ON on the SMS page):
        // unknown face right away, FRS summary at each recipient's times.
        $schedule->command('sms:unknown-face')->everyMinute()->withoutOverlapping(10)->runInBackground();
        // API Monitor: keep the last 7 days.
        $schedule->call(function () {
            $before = now()->subDays((int) config('api-monitor.keep_days', 7));
            \Illuminate\Support\Facades\DB::table('api_monitor_logs')->where('created_at', '<', $before)->delete();
            \Illuminate\Support\Facades\DB::table('api_monitor_client_events')->where('created_at', '<', $before)->delete();
        })->hourly()->name('api-monitor:prune')->withoutOverlapping();
        // Alert Mail Logs page: keep the last 90 days.
        $schedule->call(fn () => \App\Models\AlertMailLog::where('created_at', '<', now()->subDays(\App\Models\AlertMailLog::KEEP_DAYS))->delete())
            ->daily()->name('alert-mail-logs:prune')->withoutOverlapping();
        $schedule->command('alerts:sync-frs')->everyMinute()->withoutOverlapping(10)->runInBackground();
        $schedule->command('alerts:sync-camera')->everyMinute()->withoutOverlapping(15)->runInBackground();
        $schedule->command('alerts:sync-sensor')->everyMinute()->withoutOverlapping(15)->runInBackground();
        // Excel alert report + device offline report at the IST times chosen in the Alert Mail module
        // (alerts:mail-scheduled checks every minute). Fire/smoke/rodent mails also go out instantly
        // from alerts:sync-camera.
        $schedule->command('alerts:mail-scheduled')->everyMinute()->withoutOverlapping(30)->runInBackground();
        // Sync NVR / BTS / Workstation outages to Alert Management and send instant mail for new outages.
        $schedule->command('alerts:mail-device-offline')->everyMinute()->withoutOverlapping(10)->runInBackground();
        // Alert Management: CO2 / PH3 sensor devices offline (per warehouse), opened / closed automatically.
        $schedule->command('alerts:sync-sensor-devices')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
         // run every minute (internally every 10 sec)
        $schedule->command('api:hit-data')->everyMinute()->withoutOverlapping();
 
    }

    



}


