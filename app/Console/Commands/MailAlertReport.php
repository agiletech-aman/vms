<?php

namespace App\Console\Commands;

use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;

class MailAlertReport extends Command
{
    protected $signature = 'alerts:mail-report {--slot= : 10 (yesterday 15:00-today 10:00) or 15 (today 10:00-15:00); default from current time}';
    protected $description = 'E-mail the Excel alert report (fire, smoke, rodent, CO2, PH3, unknown faces)';

    public function handle(AlertMailService $mail): int
    {
        $slot = $this->option('slot');
        if ($slot !== null && !in_array($slot, ['10', '15'], true)) {
            $this->error('--slot must be 10 or 15');
            return self::INVALID;
        }

        $counts = $mail->sendAlertReport($slot);
        if ($counts === []) {
            $this->warn('Report not sent (check alert mail settings, recipients and storage/logs/laravel.log)');
            return self::FAILURE;
        }

        foreach ($counts as $sheet => $n) {
            $this->line("{$sheet}: {$n}");
        }
        $this->info('Alert report mailed');

        return self::SUCCESS;
    }
}
