<?php

namespace App\Console\Commands;

use App\Services\FrsService;
use App\Services\Sms\FrsSmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Instant SMS for new unknown faces (FRS), to SMS recipients with "Instant" on.
 * Same detection rules as the unknown-face mail; the first run only remembers what is there.
 * Runs only when Automatic SMS is ON (SMS page), and sends only within the unknown face hours
 * set on the SMS page → Timings (default 7 PM to 9 AM IST). Faces seen outside that time are remembered, not sent later.
 */
class SmsUnknownFaces extends Command
{
    protected $signature = 'sms:unknown-face';
    protected $description = 'SMS warehouse / regional managers about newly detected unknown faces';

    private const CACHE_KEY = 'sms_unknown_face_seen';

    public function handle(FrsService $frs, FrsSmsService $sms): int
    {
        if (!\App\Models\SmsSetting::alertsOn()) {
            $this->line('SMS alerts are off (turn on Automatic SMS on the SMS page)');
            return self::SUCCESS;
        }

        $today = now(FrsSmsService::TZ)->toDateString();
        $logs = $frs->fetch(['from_date' => $today, 'to_date' => $today, 'limit' => 10000])['logs'] ?? [];
        if ($logs === []) {
            return self::SUCCESS; // empty also means the API failed: keep the state
        }

        $keyed = [];
        foreach ($logs as $log) {
            if (FrsSmsService::isUnknown($log)) {
                $id = $log['id'] ?? md5(implode('|', [$log['timestamp'] ?? '', $log['warehouse'] ?? '', $log['camera_label'] ?? '', $log['crop_path'] ?? '']));
                $keyed[(string) $id] = $log;
            }
        }

        $state = Cache::get(self::CACHE_KEY);
        $seen = $state && $state['day'] === $today ? array_flip($state['seen']) : [];
        Cache::forever(self::CACHE_KEY, ['day' => $today, 'seen' => array_keys($keyed + $seen)]);
        if (!$state) {
            $this->line('First run: ' . count($keyed) . ' unknown face(s) remembered, no SMS');
            return self::SUCCESS;
        }

        $new = array_values(array_diff_key($keyed, $seen));
        if (!FrsSmsService::inUnknownFaceWindow()) {
            $this->line(count($new) . ' new unknown face(s), outside SMS hours (' . FrsSmsService::unknownFaceWindowText() . ')');
            return self::SUCCESS;
        }
        $this->line(count($new) . ' new unknown face(s), ' . $sms->sendUnknownFaces($new) . ' SMS sent');

        return self::SUCCESS;
    }
}
