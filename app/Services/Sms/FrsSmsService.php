<?php

namespace App\Services\Sms;

use App\Models\SmsRecipient;
use App\Services\FrsService;
use Carbon\CarbonImmutable;

/**
 * FRS SMS for warehouse / regional managers (sms_recipients):
 *  - instant: new unknown faces, one SMS per recipient per run (sms:unknown-face, every minute)
 *  - report:  FRS summary (known / unknown faces) for the time since the previous send time,
 *             at each recipient's own days and times (sms:frs-report, every minute)
 * Every SMS fits in 160 characters.
 */
class FrsSmsService
{
    public const TZ = 'Asia/Kolkata';

    public function __construct(private FrsService $frs, private SmsSender $sms)
    {
    }

    /** Whether a time (IST) is inside the unknown face SMS hours (SMS page → Settings). */
    public static function inUnknownFaceWindow(?CarbonImmutable $at = null): bool
    {
        return \App\Models\SmsSetting::current()->allows('unknown_face', $at);
    }

    /** "07:00 PM to 09:00 AM" */
    public static function unknownFaceWindowText(): string
    {
        return \App\Models\SmsSetting::current()->windowText('unknown_face');
    }

    public static function isUnknown(array $log): bool
    {
        return array_key_exists('name', $log)
            ? empty($log['name']) || strtolower((string) $log['name']) === 'unknown'
            : strtolower((string) ($log['person_type'] ?? '')) === 'unknown';
    }

    /** "Unknown face at SHAMLI, G1 Gate Cam, 23 Dec 10:05 AM. Please check FRS. -CWC" (or a count for many). */
    public static function unknownFaceText(array $logs): string
    {
        $places = array_values(array_unique(array_filter(array_map(fn ($l) => trim((string) ($l['warehouse'] ?? '')), $logs))));
        $times = array_filter(array_map(fn ($l) => self::time($l['timestamp'] ?? null), $logs));
        sort($times);
        $first = $times ? reset($times) : null;
        $last = $times ? end($times) : null;

        if (count($logs) === 1) {
            $camera = trim((string) ($logs[0]['camera_label'] ?? ''));
            return SmsSender::fit('Unknown face at ', ($places[0] ?? 'your warehouse') . ($camera ? ', ' . $camera : ''),
                ($first ? ', ' . $first->format('d M h:i A') : '') . '. Please check FRS. -CWC');
        }

        $window = $first ? ' ' . $first->format('d M h:i A') . ($last && $last->ne($first) ? '-' . $last->format('h:i A') : '') : '';

        return SmsSender::fit(count($logs) . ' unknown faces at ', implode(', ', $places) ?: 'your warehouses',
            $window . '. Please check FRS. -CWC');
    }

    /** "FRS 10:00 AM-06:00 PM 23 Dec, SHAMLI: Known 12, Unknown 3. -CWC" */
    public static function reportText(string $place, CarbonImmutable $from, CarbonImmutable $to, int $known, int $unknown): string
    {
        $span = $from->isSameDay($to)
            ? $from->format('h:i A') . '-' . $to->format('h:i A d M')
            : $from->format('d M h:i A') . '-' . $to->format('d M h:i A');

        return SmsSender::fit("FRS {$span}, ", $place, ": Known {$known}, Unknown {$unknown}. -CWC");
    }

    /** Sends the instant SMS for these new unknown-face logs. @return int SMS sent */
    public function sendUnknownFaces(array $logs): int
    {
        if ($logs === []) {
            return 0;
        }
        $sent = 0;
        foreach (SmsRecipient::for('unknown_face') as $r) {
            $mine = array_values(array_filter($logs, fn ($l) => $r->allowsWarehouse($l['warehouse'] ?? null)
                && self::inUnknownFaceWindow(self::time($l['timestamp'] ?? null) ?? CarbonImmutable::now(self::TZ))));
            if ($mine !== []) {
                $sent += $this->sms->send($r->phone, self::unknownFaceText($mine), 'unknown_face', $r->id)['ok'] ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * FRS summary for recipients due at $at ("HH:MM" IST today), or only $onlyIds.
     * Window: from the recipient's previous send time to now.
     * @return int SMS sent
     */
    public function sendReports(string $at, ?array $onlyIds = null): int
    {
        $now = CarbonImmutable::now(self::TZ);
        $due = SmsRecipient::where('active', true)
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->get()
            ->filter(fn (SmsRecipient $r) => $r->wants('frs_report'))
            ->filter(fn (SmsRecipient $r) => $onlyIds !== null || ($r->sendsOn($now) && in_array($at, $r->reportTimes(), true)));
        if ($due->isEmpty()) {
            return 0;
        }

        // One FRS fetch covering every due recipient's window.
        $windows = $due->mapWithKeys(fn (SmsRecipient $r) => [$r->id => self::window($r->reportTimes(), $at, $now)]);
        $earliest = $windows->min(fn ($w) => $w[0]);
        $logs = $this->frs->fetch([
            'from_date' => $earliest->toDateString(),
            'to_date'   => $now->toDateString(),
            'limit'     => 10000,
        ])['logs'] ?? [];

        $sent = 0;
        foreach ($due as $r) {
            [$from, $to] = $windows[$r->id];
            $known = $unknown = 0;
            foreach ($logs as $l) {
                $t = self::time($l['timestamp'] ?? null);
                if (!$t || $t->lt($from) || $t->gt($to) || !$r->allowsWarehouse($l['warehouse'] ?? null)) {
                    continue;
                }
                self::isUnknown($l) ? $unknown++ : $known++;
            }
            $text = self::reportText($r->placeLabel(), $from, $to, $known, $unknown);
            $sent += $this->sms->send($r->phone, $text, 'frs_report', $r->id)['ok'] ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Data window for a send at $at: from the previous send time (today, or the last one
     * yesterday) to $at. @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function window(array $times, string $at, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $to = $now->startOfDay()->setTimeFromTimeString($at);
        if ($to->gt($now)) {
            $to = $now; // manual "send now" before the time
        }
        $earlier = array_values(array_filter($times, fn ($t) => $t < $at));
        $from = $earlier
            ? $to->startOfDay()->setTimeFromTimeString(end($earlier))
            : $to->subDay()->startOfDay()->setTimeFromTimeString(end($times) ?: $at);
        if ($from->gte($to)) {
            $from = $to->subDay();
        }

        return [$from, $to];
    }

    private static function time($value): ?CarbonImmutable
    {
        try {
            return $value ? CarbonImmutable::parse($value, self::TZ)->setTimezone(self::TZ) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
