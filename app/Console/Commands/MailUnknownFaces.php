<?php

namespace App\Console\Commands;

use App\Services\AlertMail\AlertMailService;
use App\Services\FrsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Polls today's FRS detection log and mails unknown faces not mailed before.
 * The first run only remembers what is already there, so history is never mailed.
 */
class MailUnknownFaces extends Command
{
    protected $signature = 'alerts:mail-unknown-face';
    protected $description = 'E-mail newly detected unknown faces from the FRS feed';

    private const CACHE_KEY = 'alert_mail_unknown_face_seen';

    public function handle(FrsService $frs, AlertMailService $mail): int
    {
        $today = now('Asia/Kolkata')->toDateString();
        $logs  = $frs->fetch(['from_date' => $today, 'to_date' => $today, 'limit' => 10000])['logs'] ?? [];

        if ($logs === []) {
            // Empty also means the API failed: keep the previous state.
            $this->line('No FRS logs returned');
            return self::SUCCESS;
        }

        $keyed = [];
        foreach ($logs as $log) {
            $isUnknown = array_key_exists('name', $log)
                ? empty($log['name']) || strtolower((string) $log['name']) === 'unknown'
                : strtolower((string) ($log['person_type'] ?? '')) === 'unknown';
            if (!$isUnknown) {
                continue;
            }
            $id = $log['id'] ?? md5(implode('|', [
                $log['timestamp'] ?? '', $log['warehouse'] ?? '', $log['camera_label'] ?? '', $log['crop_path'] ?? '',
            ]));
            $keyed[(string) $id] = $log;
        }

        $state = Cache::get(self::CACHE_KEY);
        $seen  = $state && $state['day'] === $today ? array_flip($state['seen']) : [];
        Cache::forever(self::CACHE_KEY, ['day' => $today, 'seen' => array_keys($keyed + $seen)]);

        if (!$state) {
            $this->line('First run: ' . count($keyed) . ' existing unknown face(s) recorded, none mailed');
            return self::SUCCESS;
        }

        $new = array_values(array_diff_key($keyed, $seen));
        $mail->sendUnknownFaces($new);
        $this->line(count($new) . ' new unknown face(s) mailed');

        return self::SUCCESS;
    }
}
