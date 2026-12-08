<?php

namespace App\Console\Commands;

use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;

class MailOfflineReport extends Command
{
    protected $signature = 'alerts:mail-offline';
    protected $description = 'E-mail the device offline report (NVR / Embedded PC / BTS / Workstation, as selected in Alert Mail)';

    public function handle(AlertMailService $mail): int
    {
        $counts = $mail->sendOfflineReport();
        if ($counts === []) {
            $this->warn('Offline report not sent (check alert mail settings, device types, recipients and storage/logs/laravel.log)');
            return self::FAILURE;
        }

        foreach ($counts as $type => $n) {
            $this->line("{$type}: {$n}");
        }
        $this->info('Offline report mailed');

        return self::SUCCESS;
    }
}
