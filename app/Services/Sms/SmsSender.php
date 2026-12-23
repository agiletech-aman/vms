<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one SMS through the Leeway transactional API (credentials in .env, config services.leeway_sms)
 * and writes it to sms_logs. Never throws: a failed SMS is logged and returned as failed.
 * Messages longer than 160 characters are refused, never cut silently.
 */
class SmsSender
{
    public const MAX = 160;

    /**
     * @param string $kind test | manual | unknown_face | frs_report (also picks the DLT template id)
     * @return array{ok: bool, http_status: ?int, response: string, request: array}
     */
    public function send(string $phone, string $message, string $kind, ?int $recipientId = null): array
    {
        $cfg = config('services.leeway_sms');
        $message = trim(preg_replace('/\s+/u', ' ', $message));
        $result = ['ok' => false, 'http_status' => null, 'response' => '', 'request' => []];

        if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
            $result['response'] = 'Invalid mobile number';
        } elseif ($message === '' || mb_strlen($message) > self::MAX) {
            $result['response'] = 'Message must be 1 to ' . self::MAX . ' characters (now ' . mb_strlen($message) . ')';
        } elseif (empty($cfg['username']) || empty($cfg['password']) || empty($cfg['senderid'])) {
            $result['response'] = 'SMS credentials are missing in .env (LEEWAY_SMS_*)';
        } else {
            $params = [
                'username'  => $cfg['username'],
                'password'  => $cfg['password'],
                'mobile'    => $phone,
                'message'   => $message,
                'senderid'  => $cfg['senderid'],
                'peid'      => $cfg['peid'],
                'contentid' => ($cfg['templates'][$kind] ?? null) ?: $cfg['contentid'],
                'tm_id'     => $cfg['tm_id'],
            ];
            // What the test section shows: everything except the password.
            $result['request'] = ['url' => $cfg['url']] + array_merge($params, ['password' => '********']);

            try {
                $res = Http::timeout(15)->get($cfg['url'], $params);
                $body = trim($res->body());
                $result['http_status'] = $res->status();
                $result['response'] = mb_substr($body, 0, 500);
                // HTTP 2xx without an error word in the answer counts as sent.
                $result['ok'] = $res->successful() && !preg_match('/error|invalid|fail|denied|incorrect/i', $body);
            } catch (\Throwable $e) {
                $result['response'] = mb_substr('Could not reach SMS API: ' . $e->getMessage(), 0, 500);
                Log::warning('Leeway SMS failed', ['mobile' => $phone, 'error' => $e->getMessage()]);
            }
        }

        try {
            DB::table('sms_logs')->insert([
                'kind'         => $kind,
                'recipient_id' => $recipientId,
                'phone'        => mb_substr($phone, 0, 10),
                'message'      => mb_substr($message, 0, 160),
                'status'       => $result['ok'] ? 'sent' : 'failed',
                'http_status'  => $result['http_status'],
                'response'     => mb_substr($result['response'], 0, 500),
                'user_id'      => app()->runningInConsole() ? null : auth()->id(),
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('SMS log write failed: ' . $e->getMessage());
        }

        return $result;
    }

    /** Fits text into 160 characters: cuts $flexible (e.g. a list of names) first, then the end. */
    public static function fit(string $before, string $flexible, string $after): string
    {
        $room = self::MAX - mb_strlen($before) - mb_strlen($after);
        if (mb_strlen($flexible) > $room) {
            $flexible = $room > 3 ? rtrim(mb_substr($flexible, 0, $room - 3)) . '...' : '';
        }

        return mb_substr($before . $flexible . $after, 0, self::MAX);
    }
}
