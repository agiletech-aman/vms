<?php

namespace App\Console\Commands;

use App\Services\AlertMail\AlertMailService;
use Illuminate\Console\Command;

class MailGasAlerts extends Command
{
    protected $signature = 'alerts:mail-gas';
    protected $description = 'E-mail a digest of open CO2/PH3 severe and critical alerts (scheduled every 5 minutes)';

    public function handle(AlertMailService $mail): int
    {
        $this->line($mail->sendGasDigest() . ' open gas alert(s) mailed');

        return self::SUCCESS;
    }
}
