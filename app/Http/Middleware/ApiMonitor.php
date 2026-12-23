<?php

namespace App\Http\Middleware;

use App\Support\ApiMonitor\Recorder;
use Closure;
use Illuminate\Http\Request;

/**
 * Logs every web / API request for the API Monitor after the response is sent
 * (terminate), so it adds nothing to response time and can never change a response.
 * Stored: method, route pattern, status, duration, exception message, user id, time.
 * Never stored: query string, headers, request or response bodies.
 */
class ApiMonitor
{
    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('_api_monitor_start', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        try {
            if (!Recorder::enabled() || Recorder::ignored($request->path())) {
                return;
            }
            $start = $request->attributes->get('_api_monitor_start') ?? (defined('LARAVEL_START') ? LARAVEL_START : microtime(true));
            $ms = (int) round((microtime(true) - $start) * 1000);
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            $route = $request->route();
            // Route pattern keeps the list small (alerts/{alert}); unmatched URLs share one row.
            $endpoint = $route ? $route->uri() : '(no route)';
            $exception = $response->exception ?? null;

            Recorder::record([
                'kind'        => 'inbound',
                'source'      => $request->is('api/*') || $request->expectsJson() ? 'api' : 'web',
                'method'      => $request->method(),
                'endpoint'    => Recorder::cut($endpoint, 255),
                'status'      => $status,
                'duration_ms' => $ms,
                'outcome'     => Recorder::outcome($status, $ms),
                'error'       => $exception ? Recorder::mask(class_basename($exception) . ': ' . $exception->getMessage(), 500) : null,
                'excerpt'     => null,
                'user_id'     => $request->user()?->id,
                'page'        => null,
            ]);
        } catch (\Throwable) {
            // never break the app
        }
    }
}
