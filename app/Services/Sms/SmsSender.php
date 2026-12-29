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
     * Approved DLT templates. The SMS text must match one exactly; each variable is at most 30 characters.
     * The template id sent with an SMS is picked from its text (templateIdFor), so test / manual SMS work too.
     *  - device:    "CWC Device Offline"   (config services.leeway_sms.template_ids.device)
     *  - detection: "CWC Detection Alert"  (config services.leeway_sms.template_ids.detection)
     */
    public const TEMPLATE = 'Dear User, %s at %s is offline since %s. Check power/network and update the reason on alerts page. CWCSMS';

    public const DETECTION_TEMPLATE = 'Dear User, %s detected at %s. Please check the alert and update the reason on portal. CWCSMS';

    /** Fills the detection template: "$what detected at $where"; the place may carry the time when it fits. */
    public static function detection(string $what, string $where, ?string $at = null): string
    {
        $where = self::squash($where);
        if ($at !== null && mb_strlen($where . ', ' . $at) <= self::VAR_MAX) {
            $where .= ', ' . $at;
        }
        $room = self::MAX - mb_strlen(sprintf(self::DETECTION_TEMPLATE, '', ''));
        $where = self::cut($where, self::VAR_MAX);
        $what = self::cut($what, min(self::VAR_MAX, $room - mb_strlen($where)));

        return sprintf(self::DETECTION_TEMPLATE, $what, $where);
    }

    /** DLT template id for this text: the template it matches, else the default content id. */
    public static function templateIdFor(string $message): ?string
    {
        $cfg = \App\Models\SmsSetting::senderConfig();
        $ids = (array) ($cfg['template_ids'] ?? []);
        foreach (['detection' => self::DETECTION_TEMPLATE, 'device' => self::TEMPLATE] as $key => $tpl) {
            $re = '/^' . str_replace('%s', '.{1,' . self::VAR_MAX . '}', preg_quote($tpl, '/')) . '$/u';
            if (!empty($ids[$key]) && preg_match($re, $message)) {
                return (string) $ids[$key];
            }
        }

        return ($cfg['contentid'] ?? null) ?: null;
    }

    public const VAR_MAX = 30;

    /** Fills the template: $what at $where ... since $since; cuts the variables so the SMS stays within 160. */
    public static function template(string $what, string $where, string $since): string
    {
        $since = self::cut($since, self::VAR_MAX);
        $room = self::MAX - mb_strlen(sprintf(self::TEMPLATE, '', '', '')) - mb_strlen($since);
        $where = self::cut($where, min(self::VAR_MAX, max(10, $room - min(mb_strlen(self::squash($what)), self::VAR_MAX))));
        $what = self::cut($what, min(self::VAR_MAX, $room - mb_strlen($where)));

        return sprintf(self::TEMPLATE, $what, $where, $since);
    }

    private static function squash(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function cut(string $s, int $max): string
    {
        $s = self::squash($s);

        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, max(1, $max - 2))) . '..';
    }

    /**
     * @param string $kind test | manual | unknown_face | frs_report (also picks the DLT template id)
     * @return array{ok: bool, http_status: ?int, response: string, request: array}
     */
    public function send(string $phone, string $message, string $kind, ?int $recipientId = null): array
    {
        $cfg = \App\Models\SmsSetting::senderConfig();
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
                'contentid' => self::templateIdFor($message), // id of the approved template the text matches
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
