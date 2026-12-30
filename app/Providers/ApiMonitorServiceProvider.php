<?php

namespace App\Providers;

use App\Support\ApiMonitor\Recorder;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

/**
 * API Monitor, third-party calls. Every outgoing call in this project goes through the
 * Laravel Http facade (no raw cURL / Guzzle client / SDK was found), so the Http client
 * events cover all of them:
 *   RequestSending   -> start time
 *   ResponseReceived -> status, duration, bad-response rules (config/api-monitor.php)
 *   ConnectionFailed -> failed / timeout
 * A small Guzzle middleware only remembers why a connection failed (timeout or not),
 * since ConnectionFailed carries no exception in Laravel 10. Nothing is re-sent.
 *
 * Code that later uses raw Guzzle / cURL can log through ApiMonitorServiceProvider::logCall().
 */
class ApiMonitorServiceProvider extends ServiceProvider
{
    /** @var array<string, float[]> "METHOD url" => start times (stack: same URL can run in parallel) */
    private static array $started = [];

    /** @var array<string, string> "METHOD url" => last connection error */
    private static array $errors = [];

    /** True while the monitor page makes a manual call: log it although the page itself is ignored. */
    public static bool $manual = false;

    public function boot(): void
    {
        if (!Recorder::enabled()) {
            return;
        }

        Event::listen(RequestSending::class, function (RequestSending $e) {
            try {
                self::$started[self::key($e->request->method(), $e->request->url())][] = microtime(true);
            } catch (\Throwable) {
            }
        });

        Event::listen(ResponseReceived::class, function (ResponseReceived $e) {
            try {
                $url = $e->request->url();
                $status = $e->response->status();
                $ms = self::elapsed($e->request->method(), $url, $e->response->transferStats?->getTransferTime());
                if (Recorder::expected404($url, $status)) {
                    return; // not in the primary NMS: the fallback source is read, nothing failed
                }
                $body = $e->response->body();
                $bad = $e->response->successful() ? Recorder::badReason($url, $body) : null;

                self::logCall($e->request->method(), $url, $status, $ms, $bad === null ? null : 'Bad response: ' . $bad,
                    $e->response->successful() && $bad === null ? null : $body, $bad !== null);
            } catch (\Throwable) {
            }
        });

        Event::listen(ConnectionFailed::class, function (ConnectionFailed $e) {
            try {
                $method = $e->request->method();
                $url = $e->request->url();
                $key = self::key($method, $url);
                $error = self::$errors[$key] ?? 'Connection failed';
                unset(self::$errors[$key]);

                self::logCall($method, $url, null, self::elapsed($method, $url), $error, null, false,
                    self::isTimeout($error) ? 'timeout' : 'failed');
            } catch (\Throwable) {
            }
        });

        // Only remembers the reason of a connection error; the request itself is untouched.
        try {
            Http::globalMiddleware(fn (callable $handler) => function ($request, array $options) use ($handler) {
                return $handler($request, $options)->then(null, function ($reason) use ($request) {
                    try {
                        self::$errors[self::key($request->getMethod(), (string) $request->getUri())] = $reason instanceof \Throwable ? $reason->getMessage() : 'Connection failed';
                    } catch (\Throwable) {
                    }

                    return Create::rejectionFor($reason);
                });
            });
        } catch (\Throwable) {
        }
    }

    /**
     * Common logging entry for any outgoing call (Http facade events, or a future raw Guzzle / cURL / SDK wrapper).
     * @param string|null $failedBody response body, stored masked and cut, only for failed / bad answers
     */
    public static function logCall(string $method, string $url, ?int $status, int $ms, ?string $error = null,
                                   ?string $failedBody = null, bool $bad = false, ?string $outcome = null): void
    {
        $page = null;
        try {
            $page = app()->runningInConsole()
                ? 'console:' . (($_SERVER['argv'][1] ?? null) ?: 'artisan')
                : (request()->route()?->uri() ?? request()->path());
        } catch (\Throwable) {
        }
        if (self::$manual) {
            $page = 'monitor (manual call)';
        } elseif (!app()->runningInConsole() && $page !== null && Recorder::ignored($page)) {
            return;
        }

        $outcome ??= Recorder::outcome($status, $ms, $bad);
        if ($status !== null && $status >= 400 && $status < 500 && $outcome !== 'bad') {
            $outcome = 'failed'; // a 4xx from a third party is a failed call
        }

        Recorder::record([
            'kind'        => 'outbound',
            'source'      => self::$manual ? 'monitor' : (app()->runningInConsole() ? 'console' : 'web'),
            'service'     => Recorder::serviceFor($url),
            'method'      => strtoupper($method),
            'endpoint'    => Recorder::endpointOf($url),
            'status'      => $status,
            'duration_ms' => max(0, $ms),
            'outcome'     => $outcome,
            'error'       => $error ? Recorder::mask($error, 500) : null,
            'excerpt'     => $failedBody !== null && in_array($outcome, ['failed', 'bad'], true) ? Recorder::mask($failedBody) : null,
            'user_id'     => app()->runningInConsole() ? null : auth()->id(),
            'page'        => $page ? Recorder::cut($page, 255) : null,
        ]);
    }

    private static function key(string $method, string $url): string
    {
        return strtoupper($method) . ' ' . $url;
    }

    private static function elapsed(string $method, string $url, ?float $transferSeconds = null): int
    {
        $key = self::key($method, $url);
        $start = isset(self::$started[$key]) ? array_shift(self::$started[$key]) : null;
        if (empty(self::$started[$key])) {
            unset(self::$started[$key]);
        }
        if ($transferSeconds !== null) {
            return (int) round($transferSeconds * 1000);
        }

        return $start ? (int) round((microtime(true) - $start) * 1000) : 0;
    }

    private static function isTimeout(string $error): bool
    {
        return (bool) preg_match('/cURL error 28|timed out|timeout/i', $error);
    }
}
