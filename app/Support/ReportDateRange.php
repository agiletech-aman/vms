<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * The date range every report queries: the current month by default, never
 * in the future, and `from` is never after `to`. Applied on the server so a
 * hand-edited URL or export link cannot bypass it; views put max on the date
 * inputs as well.
 */
final class ReportDateRange
{
    public const TZ = 'Asia/Kolkata';

    /**
     * @return array{0: string, 1: string, 2: string} from, to, latest allowed (Y-m-d)
     */
    public static function resolve(mixed $from, mixed $to): array
    {
        $max = Carbon::now(self::TZ)->startOfDay();

        $clamp = fn (Carbon $date) => $date->gt($max) ? $max->copy() : $date;
        $parse = fn (mixed $date) => is_string($date) && Carbon::hasFormat($date, 'Y-m-d')
            ? Carbon::createFromFormat('!Y-m-d', $date, self::TZ)
            : null;

        $toDate   = $clamp($parse($to) ?? $max->copy());
        $fromDate = $clamp($parse($from) ?? $toDate->copy()->startOfMonth());

        if ($fromDate->gt($toDate)) {
            $fromDate = $toDate->copy();
        }

        return [$fromDate->toDateString(), $toDate->toDateString(), $max->toDateString()];
    }

    /**
     * Resolved range keyed for views: fromDate, toDate (input values) and maxDate (input limit).
     *
     * @return array{fromDate: string, toDate: string, maxDate: string}
     */
    public static function forView(mixed $from, mixed $to): array
    {
        return array_combine(['fromDate', 'toDate', 'maxDate'], self::resolve($from, $to));
    }

    /**
     * The resolved range as inclusive instants: [start of `from` day, end of `to` day] in report time.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function bounds(string $from, string $to): array
    {
        return [
            Carbon::createFromFormat('!Y-m-d', $from, self::TZ)->startOfDay(),
            Carbon::createFromFormat('!Y-m-d', $to, self::TZ)->endOfDay(),
        ];
    }
}
