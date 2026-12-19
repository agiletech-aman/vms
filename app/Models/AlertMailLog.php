<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** One alert e-mail that was sent or failed. Shown on the Alert Mail Logs page. */
class AlertMailLog extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'report'     => 'Alert Report',
        'offline'    => 'Device Offline Report',
        'escalation' => 'Escalation Report',
        'gas'        => 'CO2 / PH3 Alert',
        'camera'     => 'Fire / Smoke / Rodent Alert',
        'face'       => 'Unknown Face Alert',
        'device'     => 'Device Offline (instant)',
        'test'       => 'Test Mail',
    ];

    /** Logs are kept this many days (older rows are deleted daily). */
    public const KEEP_DAYS = 90;

    protected $guarded = ['id'];

    /** Writes a log row; a logging failure never stops the mail. */
    public static function record(string $type, string $subject, array $to, ?string $error = null): void
    {
        try {
            static::create([
                'type'            => $type,
                'subject'         => mb_substr($subject, 0, 250),
                'recipients'      => implode(', ', $to),
                'recipient_count' => count($to),
                'status'          => $error === null ? 'sent' : 'failed',
                'error'           => $error === null ? null : mb_substr($error, 0, 2000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Alert mail log not saved', ['message' => $e->getMessage()]);
        }
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
