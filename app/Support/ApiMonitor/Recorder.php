<?php

namespace App\Support\ApiMonitor;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes API Monitor rows. Every public method swallows its own errors:
 * monitoring must never break a request, a job or a third-party call.
 */
class Recorder
{
    /** Re-entrancy guard: a DB error inside record() must not record itself. */
    private static bool $busy = false;

    public static function enabled(): bool
    {
        return (bool) config('api-monitor.enabled', true);
    }

    public static function record(array $row): void
    {
        if (self::$busy || !self::enabled()) {
            return;
        }
        self::$busy = true;
        try {
            DB::table('api_monitor_logs')->insert($row + ['created_at' => now()]);
        } catch (\Throwable $e) {
            self::quietLog($e);
        } finally {
            self::$busy = false;
        }
    }

    public static function recordClient(array $row): void
    {
        if (self::$busy || !self::enabled()) {
            return;
        }
        self::$busy = true;
        try {
            DB::table('api_monitor_client_events')->insert($row + ['created_at' => now()]);
        } catch (\Throwable $e) {
            self::quietLog($e);
        } finally {
            self::$busy = false;
        }
    }

    private static function quietLog(\Throwable $e): void
    {
        try {
            Log::debug('API Monitor: could not record — ' . $e->getMessage());
        } catch (\Throwable) {
        }
    }

    public static function outcome(?int $status, int $ms, bool $bad = false): string
    {
        if ($status === null || $status >= 500) {
            return 'failed';
        }
        if ($bad) {
            return 'bad';
        }

        return $ms > (int) config('api-monitor.slow_ms', 1000) ? 'slow' : 'ok';
    }

    /** "host/path" without scheme, port, query or fragment. */
    public static function endpointOf(string $url): string
    {
        $p = parse_url($url) ?: [];

        // Numeric ids / long hex ids become {id}, so /states/2/locations and /states/7/locations share one row.
        $path = preg_replace('#/(\d+|[0-9a-f]{16,}|[0-9a-f-]{36})(?=/|$)#i', '/{id}', $p['path'] ?? '/');

        return self::cut(($p['host'] ?? '') . $path, 255);
    }

    /** A 404 that only means "not in this source, read the fallback" (config api-monitor.expected_404). */
    public static function expected404(string $url, ?int $status): bool
    {
        if ($status !== 404) {
            return false;
        }
        $p = parse_url(str_contains($url, '://') ? $url : 'https://' . $url) ?: [];
        $hostPath = strtolower($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '') . ($p['path'] ?? '');
        foreach (config('api-monitor.expected_404', []) as $re) {
            if (@preg_match($re, $hostPath)) {
                return true;
            }
        }

        return false;
    }

    public static function serviceFor(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (config('api-monitor.services', []) as $key => $svc) {
            foreach ($svc['hosts'] ?? [] as $h) {
                if ($host === $h || str_ends_with($host, '.' . $h)) {
                    return $key;
                }
            }
        }

        return $host === '' ? null : 'other';
    }

    /**
     * Bad-response check for a 2xx answer, by the service rules in config/api-monitor.php.
     * @return string|null reason, or null when the answer looks fine
     */
    public static function badReason(string $url, string $body): ?string
    {
        $key = self::serviceFor($url);
        $svc = config("api-monitor.services.$key");
        $rules = $svc['rules'] ?? config('api-monitor.default_rules', []);
        $path = (string) parse_url($url, PHP_URL_PATH);
        foreach ($svc['endpoints'] ?? [] as $prefix => $extra) {
            if (str_starts_with($path, $prefix)) {
                $rules = array_merge($rules, $extra);
            }
        }

        if (!empty($rules['not_empty']) && trim($body) === '') {
            return 'Empty response body';
        }
        $needsJson = !empty($rules['json']) || !empty($rules['success_false']) || !empty($rules['error_field']) || !empty($rules['required']);
        if (!$needsJson || strlen($body) > (int) config('api-monitor.max_parse_bytes')) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return !empty($rules['json']) ? 'Invalid JSON' : null;
        }
        if (!is_array($data) || array_is_list($data)) {
            return null; // a plain list: nothing more to check
        }
        if (!empty($rules['success_false'])) {
            foreach (['success', 'status'] as $f) {
                if (array_key_exists($f, $data)) {
                    $v = $data[$f];
                    if ($v === false || (is_string($v) && in_array(strtolower($v), ['error', 'fail', 'failed', 'false'], true))) {
                        return "{$f} = " . var_export($v, true);
                    }
                }
            }
        }
        if (!empty($rules['error_field'])) {
            foreach (['error', 'errors'] as $f) {
                if (!empty($data[$f])) {
                    return "{$f} field present";
                }
            }
        }
        foreach ((array) ($rules['required'] ?? []) as $field) {
            if (!array_key_exists($field, $data)) {
                return "Missing field \"{$field}\"";
            }
        }

        return null;
    }

    /** Masks secrets / personal data and cuts to the excerpt limit. */
    public static function mask(?string $text, ?int $limit = null): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }
        $limit ??= (int) config('api-monitor.excerpt_chars', 1000);
        $text = self::cut($text, $limit * 4); // work on a bounded string
        $keys = implode('|', array_map('preg_quote', config('api-monitor.mask_keys', [])));
        if ($keys !== '') {
            // "key": "value" / "key": 123 (JSON) and key=value (query / form / text)
            $text = preg_replace('/("(?:[\w-]*(?:' . $keys . ')[\w-]*)"\s*:\s*)("(?:[^"\\\\]|\\\\.)*"|[^,}\s]+)/i', '$1"***"', $text);
            $text = preg_replace('/\b([\w-]*(?:' . $keys . ')[\w-]*)=([^&\s"\']+)/i', '$1=***', $text);
        }
        $text = preg_replace('/Bearer\s+[A-Za-z0-9._~+\/=-]+/i', 'Bearer ***', $text);
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '***@***', $text);
        $text = preg_replace('/(?<!\d)(?:\+?91[-\s]?)?[6-9]\d{9}(?!\d)/', '**********', $text);
        $text = preg_replace('/\b[A-Za-z0-9]{32,}\b/', '***', $text); // long tokens / keys

        return self::cut($text, $limit);
    }

    public static function cut(string $s, int $n): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n) : $s;
    }

    /** Whether a request path is the monitor's own traffic. */
    public static function ignored(string $path): bool
    {
        $path = trim($path, '/');
        foreach (config('api-monitor.ignore_paths', []) as $pattern) {
            if (\Illuminate\Support\Str::is($pattern, $path)) {
                return true;
            }
        }

        return false;
    }
}
