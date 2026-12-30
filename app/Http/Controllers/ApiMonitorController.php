<?php

namespace App\Http\Controllers;

use App\Support\ApiMonitor\Recorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * API Monitor (/monitor): live view of server requests, third-party calls and
 * browser errors. Its own requests are never logged (config api-monitor.ignore_paths).
 */
class ApiMonitorController extends Controller
{
    private const RANGES = ['15m' => 15, '1h' => 60, '24h' => 1440];

    /** Trend bucket size in seconds per range. */
    private const BUCKETS = ['15m' => 30, '1h' => 60, '24h' => 1800];

    public function index()
    {
        return view('admin.api-monitor', ['slowMs' => (int) config('api-monitor.slow_ms', 1000)]);
    }

    public function data(Request $request): JsonResponse
    {
        $range = array_key_exists($request->query('range'), self::RANGES) ? $request->query('range') : '15m';
        $since = now()->subMinutes(self::RANGES[$range]);
        $slow = (int) config('api-monitor.slow_ms', 1000);
        $logs = fn () => DB::table('api_monitor_logs')->where('created_at', '>=', $since);
        $events = fn () => DB::table('api_monitor_client_events')->where('created_at', '>=', $since);

        // ── Table: one row per API ────────────────────────────────────────
        $groups = $logs()
            ->select('kind', 'method', 'endpoint', 'source')
            ->selectRaw('max(service) as service, count(*) as calls, round(avg(duration_ms)) as avg_ms, max(duration_ms) as max_ms,
                sum(outcome in ("failed","bad","timeout")) as errors, max(id) as last_id')
            ->groupBy('kind', 'method', 'endpoint', 'source')
            ->get();
        $last = DB::table('api_monitor_logs')->whereIn('id', $groups->pluck('last_id'))->get()->keyBy('id');

        $dashboard = collect(config('api-monitor.dashboard_apis', []))->map(fn ($a) => strtoupper($a[0]) . ' ' . $a[1])->flip();
        $services = config('api-monitor.services', []);
        $rows = [];
        foreach ($groups as $g) {
            $l = $last[$g->last_id] ?? null;
            $key = $g->method . ' ' . $g->endpoint;
            $third = $g->kind === 'outbound';
            $rows[$key . '|' . $g->source] = [
                'api'         => $g->endpoint,
                'method'      => $g->method,
                'kind'        => $g->kind,
                'source'      => $g->source,
                'service'     => $third ? ($services[$g->service]['label'] ?? ($g->service ?: 'Other')) : null,
                'calls'       => (int) $g->calls,
                'avg_ms'      => (int) $g->avg_ms,
                'max_ms'      => (int) $g->max_ms,
                'errors'      => (int) $g->errors,
                'last_status' => $l?->status,
                'last_called' => $l ? \Carbon\Carbon::parse($l->created_at)->toIso8601String() : null,
                'last_error'  => $l?->error,
                'excerpt'     => $l?->excerpt,
                'state'       => self::state($l?->outcome, (int) $g->avg_ms, $slow),
                'dashboard'   => isset($dashboard[$key]),
                'third'       => $third,
                'callable'    => false,
            ];
        }

        // Known APIs that were not called in this range.
        $called = collect($rows)->map(fn ($r) => $r['method'] . ' ' . $r['api'])->flip();
        foreach ($this->catalog() as [$method, $api, $third]) {
            $key = $method . ' ' . $api;
            if (!isset($called[$key])) {
                $rows[$key . '|none'] = [
                    'api' => $api, 'method' => $method, 'kind' => $third ? 'outbound' : 'inbound', 'source' => null,
                    'service' => $third ? ($services[Recorder::serviceFor('https://' . $api)]['label'] ?? 'Other') : null,
                    'calls' => 0, 'avg_ms' => null, 'max_ms' => null, 'errors' => 0, 'last_status' => null,
                    'last_called' => null, 'last_error' => null, 'excerpt' => null, 'state' => 'none',
                    'dashboard' => isset($dashboard[$key]), 'third' => $third, 'callable' => false,
                ];
                $called[$key] = true;
            }
        }
        $allowed = $this->callableList();
        foreach ($rows as &$r) {
            $r['callable'] = isset($allowed[$r['method'] . ' ' . $r['api']]);
        }
        unset($r);
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$b['errors'], $b['calls']] <=> [$a['errors'], $a['calls']]);

        // ── Cards ─────────────────────────────────────────────────────────
        $totals = $logs()->selectRaw('count(*) as n, round(avg(duration_ms)) as avg_ms, sum(outcome in ("failed","bad","timeout")) as errors')->first();
        $slowest = collect($rows)->where('calls', '>', 0)->sortByDesc('avg_ms')->first();
        $dashLoad = $events()->where('type', 'pageload')->where('page', '/dashboard')->avg('duration_ms');

        // ── Trend ─────────────────────────────────────────────────────────
        $b = self::BUCKETS[$range];
        $trend = $logs()
            ->selectRaw("floor(unix_timestamp(created_at) / {$b}) * {$b} as t, round(avg(duration_ms)) as avg_ms, max(duration_ms) as max_ms, count(*) as n")
            ->groupBy('t')->orderBy('t')->get()
            ->map(fn ($r) => ['t' => (int) $r->t * 1000, 'avg' => (int) $r->avg_ms, 'max' => (int) $r->max_ms, 'n' => (int) $r->n]);

        // ── Break log ─────────────────────────────────────────────────────
        $breaks = $events()->where('type', '!=', 'pageload')->orderByDesc('id')->limit(100)
            ->get(['created_at', 'type', 'page', 'action', 'api', 'status', 'message'])
            ->map(fn ($e) => (array) $e + ['at' => \Carbon\Carbon::parse($e->created_at)->toIso8601String()]);

        return response()->json([
            'range'  => $range,
            'slowMs' => $slow,
            'cards'  => [
                'total'      => (int) ($totals->n ?? 0),
                'avg_ms'     => (int) ($totals->avg_ms ?? 0),
                'errors'     => (int) ($totals->errors ?? 0),
                'breaks'     => $events()->where('type', '!=', 'pageload')->count(),
                'dash_load'  => $dashLoad === null ? null : (int) round($dashLoad),
                'slowest'    => $slowest ? ['api' => $slowest['method'] . ' ' . $slowest['api'], 'avg_ms' => $slowest['avg_ms']] : null,
            ],
            'trend'  => $trend,
            'rows'   => $rows,
            'breaks' => $breaks,
            'now'    => now()->toIso8601String(),
        ]);
    }

    /**
     * Browser events from public/js/api-monitor.js: JS errors, failed calls, external
     * calls and page load time. Any logged-in user; capped per request.
     */
    public function client(Request $request): JsonResponse
    {
        try {
            $events = array_slice((array) $request->input('events', []), 0, 25);
            foreach ($events as $e) {
                if (!is_array($e)) {
                    continue;
                }
                $type = in_array($e['type'] ?? null, ['js', 'promise', 'network', 'pageload', 'external'], true) ? $e['type'] : null;
                if (!$type) {
                    continue;
                }
                $page = Recorder::cut(strtok((string) ($e['page'] ?? ''), '?#') ?: '/', 255);
                if (Recorder::ignored($page)) {
                    continue;
                }
                $api = isset($e['api']) ? Recorder::cut(preg_replace('#^https?://#', '', strtok((string) $e['api'], '?#')), 255) : null;
                $status = isset($e['status']) && is_numeric($e['status']) ? max(0, min(999, (int) $e['status'])) : null;
                $ms = isset($e['ms']) && is_numeric($e['ms']) ? max(0, min(3_600_000, (int) $e['ms'])) : null;

                if ($type === 'external') {
                    // A call from the browser to a third party: counted with the other third-party calls.
                    $url = 'https://' . $api;
                    if (Recorder::expected404($url, $status)) {
                        continue;
                    }
                    // Same grouping as server calls: /warehouses/97 and /warehouses/184 share one row (host:port kept).
                    $api = $api ? preg_replace('#/(\d+|[0-9a-f]{16,}|[0-9a-f-]{36})(?=/|$)#i', '/{id}', $api) : $api;
                    $failed = !$status || $status >= 400;
                    Recorder::record([
                        'kind' => 'outbound', 'source' => 'browser', 'service' => Recorder::serviceFor($url),
                        'method' => strtoupper(Recorder::cut((string) ($e['method'] ?? 'GET'), 10)),
                        'endpoint' => $api ?: '-', 'status' => $status ?: null, 'duration_ms' => (int) $ms,
                        'outcome' => $failed ? (!empty($e['timeout']) ? 'timeout' : 'failed') : Recorder::outcome($status, (int) $ms),
                        'error' => $failed ? Recorder::mask((string) ($e['message'] ?? 'Request failed'), 500) : null,
                        'excerpt' => null, 'user_id' => auth()->id(), 'page' => $page,
                    ]);
                    continue;
                }

                Recorder::recordClient([
                    'type'        => $type,
                    'message'     => Recorder::mask((string) ($e['message'] ?? ''), 500),
                    'page'        => $page,
                    'action'      => isset($e['action']) ? Recorder::mask((string) $e['action'], 255) : null,
                    'api'         => $api,
                    'status'      => $status,
                    'duration_ms' => $ms,
                    'user_id'     => auth()->id(),
                ]);
            }
        } catch (\Throwable) {
            // never fail the page
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Manual call from the monitor page (superadmin). Only GET APIs from the known
     * catalog that read data; anything that sends, syncs, exports or deletes is refused.
     * The call is logged like real traffic (source "monitor").
     */
    public function call(Request $request): JsonResponse
    {
        $data = $request->validate(['method' => 'required|string|max:10', 'api' => 'required|string|max:255']);
        $key = strtoupper($data['method']) . ' ' . $data['api'];
        $third = $this->callableList()[$key] ?? null;
        if ($third === null) {
            return response()->json(['ok' => false, 'message' => 'This API cannot be called from here.'], 422);
        }
        @set_time_limit(120);
        $start = microtime(true);

        try {
            if ($third) {
                \App\Providers\ApiMonitorServiceProvider::$manual = true;
                try {
                    $res = \Illuminate\Support\Facades\Http::timeout(30)->acceptJson()->get('https://' . $data['api']);
                    $status = $res->status();
                } finally {
                    \App\Providers\ApiMonitorServiceProvider::$manual = false;
                }
            } else {
                $status = $this->callInternal($request, $data['api']);
            }
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'status' => null, 'ms' => (int) round((microtime(true) - $start) * 1000),
                'message' => Recorder::mask(class_basename($e) . ': ' . $e->getMessage(), 300)]);
        }

        return response()->json(['ok' => $status < 400, 'status' => $status, 'ms' => (int) round((microtime(true) - $start) * 1000)]);
    }

    /** Runs an internal GET route as the logged-in superadmin and logs it through the ApiMonitor middleware. */
    private function callInternal(Request $original, string $uri): int
    {
        $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
        $sub = Request::create('/' . ltrim($uri, '/'), 'GET', [], $original->cookies->all(), [], $original->server->all());
        $sub->headers->set('Accept', 'application/json');
        $sub->headers->set('X-Requested-With', 'XMLHttpRequest');
        if ($original->hasSession()) {
            $sub->setLaravelSession($original->session());
        }
        try {
            $response = $kernel->handle($sub);
            app(\App\Http\Middleware\ApiMonitor::class)->terminate($sub, $response);

            return $response->getStatusCode();
        } finally {
            app()->instance('request', $original);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        }
    }

    /**
     * "METHOD api" => third party?  GET only, no route parameters, nothing that changes data.
     * @return array<string, bool>
     */
    private function callableList(): array
    {
        $deny = '#logout|login|export|download|snapshot|sync|test|send|clear|delete|destroy|store|update|report-now|token|leewayapi|monitor#i';
        $out = [];
        foreach ($this->catalog() as [$method, $api, $third]) {
            if ($method === 'GET' && !str_contains($api, '{') && !preg_match($deny, $api)
                && !in_array($api, config('api-monitor.not_callable', []), true)) {
                $out[$method . ' ' . $api] = $third;
            }
        }

        return $out;
    }

    private static function state(?string $outcome, int $avg, int $slow): string
    {
        return match ($outcome) {
            'failed'  => 'failed',
            'timeout' => 'timeout',
            'bad'     => 'bad',
            default   => $avg > $slow || $outcome === 'slow' ? 'slow' : 'ok',
        };
    }

    /**
     * Every API we know of, so the ones not called yet still show:
     * dashboard calls, JSON / AJAX routes (api/*), and third-party endpoints from config.
     * @return array<int, array{0: string, 1: string, 2: bool}> [method, api, third party]
     */
    private function catalog(): array
    {
        $list = [];
        foreach (config('api-monitor.dashboard_apis', []) as [$m, $api]) {
            $list[] = [strtoupper($m), $api, str_contains(explode('/', $api)[0], '.')];
        }
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (str_starts_with($uri, 'api/') && !Recorder::ignored($uri)) {
                $list[] = [in_array('GET', $route->methods(), true) ? 'GET' : $route->methods()[0], $uri, false];
            }
        }
        foreach (config('external-apis', []) as $name => $value) {
            // *_base / *_url entries are base addresses, not endpoints (calling them gives 404 / 401).
            if (is_string($value) && preg_match('#^https?://[^/]+/.+#', $value) && !preg_match('#_(base|url)$#', (string) $name)) {
                $list[] = ['GET', Recorder::endpointOf($value), true];
            }
        }

        return $list;
    }
}
