<?php

namespace App\Console\Commands;

use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;

class MailAlertReport extends Command
{
    protected $signature = 'alerts:mail-report {--at= : HH:MM report time the window ends at (window starts at the previous report time); default: latest report time already passed}';
    protected $description = 'E-mail the Excel alert report (fire, smoke, rodent, CO2, PH3, unknown faces)';

    public function handle(AlertMailService $mail): int
    {
        $at = $this->option('at');
        if ($at !== null) {
            if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $at)) {
                $this->error('--at must be HH:MM');
                return self::INVALID;
            }
            $at = sprintf('%05s', $at);
        }

        $counts = $mail->sendAlertReport($at);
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
