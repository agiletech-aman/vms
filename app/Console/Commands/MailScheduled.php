<?php

namespace App\Console\Commands;

use App\Models\AlertMailSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Runs every minute. Sends the alert report and/or the device offline report when the
 * current IST minute is one of the times chosen in the Alert Mail module.
 */
class MailScheduled extends Command
{
    protected $signature = 'alerts:mail-scheduled';
    protected $description = 'Send the alert / device offline mails due at the current minute (times set in Alert Mail)';

    public function handle(): int
    {
        $settings = AlertMailSetting::current();
        if (!$settings->enabled) {
            return self::SUCCESS;
        }

        $now = now('Asia/Kolkata');
        $hm  = $now->format('H:i');
        $key = $now->format('Y-m-d') . ' ' . $hm;

        // Cache::add makes each mail go out once per minute even if the scheduler fires twice.
        if (in_array($hm, $settings->reportTimes(), true) && Cache::add("alert-mail:report:{$key}", 1, 7200)) {
            $this->runMail('alerts:mail-report', ['--at' => $hm]);
        }
        if (in_array($hm, $settings->offlineTimes(), true) && Cache::add("alert-mail:offline:{$key}", 1, 7200)) {
            $this->runMail('alerts:mail-offline');
        }

        return self::SUCCESS;
    }

    private function runMail(string $command, array $args = []): void
    {
        try {
            $this->call($command, $args);
        } catch (\Throwable $e) {
            Log::error("{$command} failed", ['message' => $e->getMessage()]);
            $this->error($e->getMessage());
        }
    }
}
