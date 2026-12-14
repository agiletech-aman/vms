<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reads new rows from a newest-first upstream feed, tracking its position in a
 * cursor table. The first read of a feed only records the current time, so
 * history is never imported.
 */
class AlertFeedReader
{
    /** Upstream feeds send local time with no offset; the app itself runs in UTC. */
    public const FEED_TZ = 'Asia/Kolkata';

    /** Re-read this far behind the cursor to catch rows that reach the feed late. */
    private const OVERLAP_MINUTES = 5;
    private const MAX_PAGES = 50;

    /**
     * @param  callable(int $page, string $fromDate): array{0: array, 1: bool}  $fetchPage  rows, is-last-page
     * @param  callable(array $row): ?array  $normalize  must return 'id' and a UTC Carbon 'at'
     * @param  callable(array $reading): void  $apply  called oldest-first for each unseen row
     * @return int number of rows applied
     */
    public function read(string $cursorTable, string $key, callable $fetchPage, callable $normalize, callable $apply): int
    {
        $cursor = DB::table($cursorTable)->where('type', $key)->first();

        if (!$cursor) {
            $this->saveCursor($cursorTable, $key, now(), []);
            return 0;
        }

        $position = Carbon::parse($cursor->last_seen_at, 'UTC');
        $since    = $position->copy()->subMinutes(self::OVERLAP_MINUTES);
        $from     = $since->copy()->timezone(self::FEED_TZ)->toDateString();
        $seen     = json_decode($cursor->seen, true) ?: [];

        $readings = [];
        $newest   = null;
        $complete = false;

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$rows, $isLastPage] = $fetchPage($page, $from);

            // An empty page is how the upstream services report a failure, so
            // the cursor must stay put or the unread rows would be lost.
            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $reading = $normalize($row);
                if (!$reading) {
                    continue;
                }

                if ($reading['at']->lt($since)) {
                    $complete = true;
                    break 2;
                }

                $newest = !$newest || $reading['at']->gt($newest) ? $reading['at'] : $newest;

                if (!isset($seen[$reading['id']])) {
                    $seen[$reading['id']] = $reading['at']->timestamp;
                    $readings[] = $reading;
                }
            }

            if ($isLastPage) {
                $complete = true;
                break;
            }

            if ($page === self::MAX_PAGES) {
                // Accept the gap: otherwise this backlog would block the feed forever.
                Log::warning('Alert feed hit the page limit; older rows skipped', ['table' => $cursorTable, 'key' => $key]);
                $complete = true;
            }
        }

        usort($readings, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        DB::transaction(function () use ($cursorTable, $key, $readings, $apply, $complete, $newest, $position, $seen) {
            foreach ($readings as $reading) {
                $apply($reading);
            }

            $this->saveCursor($cursorTable, $key, $complete && $newest && $newest->gt($position) ? $newest : $position, $seen);
        });

        return count($readings);
    }

    private function saveCursor(string $table, string $key, Carbon $position, array $seen): void
    {
        $keepFrom = $position->copy()->subMinutes(self::OVERLAP_MINUTES)->timestamp;

        DB::table($table)->updateOrInsert(['type' => $key], [
            'last_seen_at' => $position->copy()->utc()->toDateTimeString(),
            'seen'         => json_encode(array_filter($seen, fn (int $at) => $at >= $keepFrom)),
            'updated_at'   => now(),
        ]);
    }
}
