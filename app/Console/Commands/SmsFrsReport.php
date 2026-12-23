<?php

namespace App\Console\Commands;

use App\Services\Sms\FrsSmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Runs every minute: sends the FRS summary SMS to recipients whose day and time match now (IST).
 * Runs only when SMS_ALERTS_ENABLED=true.
 */
class SmsFrsReport extends Command
{
    protected $signature = 'sms:frs-report';
    protected $description = 'SMS the FRS summary (known / unknown faces) at each recipient\'s times';

    public function handle(FrsSmsService $sms): int
    {
        if (!config('services.leeway_sms.alerts_enabled')) {
            return self::SUCCESS;
        }
        $now = now(FrsSmsService::TZ);
        $at = $now->format('H:i');
        // Once per minute even if the scheduler fires twice.
        if (!Cache::add('sms-frs-report:' . $now->format('Y-m-d H:i'), 1, 7200)) {
            return self::SUCCESS;
        }
        $this->line($sms->sendReports($at) . ' FRS report SMS sent');

        return self::SUCCESS;
    }
}
