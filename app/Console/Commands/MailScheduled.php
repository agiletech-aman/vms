<?php

namespace App\Console\Commands;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Runs every minute. Sends the alert report and/or the device offline report to the
 * recipients whose days and times (their own, or the Alert Mail defaults) match the current IST minute.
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

        // Each recipient has its own days and times (or the defaults); only those due now get the mail.
        // Cache::add makes each mail go out once per minute even if the scheduler fires twice.
        $recipients = AlertMailRecipient::where('active', true)->get()->filter(fn (AlertMailRecipient $r) => $r->sendsOn($now));

        $reportIds = $recipients
            ->filter(fn (AlertMailRecipient $r) => $r->reportSheets() !== [] && in_array($hm, $r->reportTimes(), true))
            ->pluck('id')->all();
        if ($reportIds && Cache::add("alert-mail:report:{$key}", 1, 7200)) {
            $this->runMail('alert report', fn (AlertMailService $m) => $m->sendAlertReport($hm, $reportIds));
        }

        $offlineIds = $recipients
            ->filter(fn (AlertMailRecipient $r) => $r->offline && in_array($hm, $r->offlineTimes(), true))
            ->pluck('id')->all();
        if ($offlineIds && Cache::add("alert-mail:offline:{$key}", 1, 7200)) {
            $this->runMail('offline report', fn (AlertMailService $m) => $m->sendOfflineReport($offlineIds));
        }

        $escalationIds = $recipients
            ->filter(fn (AlertMailRecipient $r) => $r->escalation && in_array($hm, $r->reportTimes(), true))
            ->pluck('id')->all();
        if ($escalationIds && Cache::add("alert-mail:escalation:{$key}", 1, 7200)) {
            $this->runMail('escalation report', fn (AlertMailService $m) => $m->sendEscalationReport($escalationIds));
        }

        return self::SUCCESS;
    }

    private function runMail(string $what, callable $send): void
    {
        try {
            $counts = $send(app(AlertMailService::class));
            $this->line($counts === [] ? "{$what}: not sent" : "{$what}: sent");
        } catch (\Throwable $e) {
            Log::error("Scheduled {$what} failed", ['message' => $e->getMessage()]);
            $this->error($e->getMessage());
        }
    }
}
