<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;

/**
 * Health check for the whole project:
 *  1. PHP syntax of every file in app/, routes/, config/, database/
 *  2. Every Blade view compiles
 *  3. Every GET page without parameters (plus known {type} pages) opens as the given user
 *     without a 500 error.
 *
 *   php artisan app:smoke-test                  (once per role, as the first user of each role)
 *   php artisan app:smoke-test --role=region_officer   (only that role)
 *   php artisan app:smoke-test --user=5         (as user id 5, e.g. a WO or RO)
 *   php artisan app:smoke-test --only=alert     (only URLs containing "alert")
 *
 * Read only: it sends GET requests only, never POST / DELETE.
 */
class SmokeTest extends Command
{
    protected $signature = 'app:smoke-test {--user= : user id to log in as} {--role= : only this role} {--only= : only URLs containing this text} {--skip-syntax}';
    protected $description = 'Check PHP syntax, Blade views and that every GET page opens without a 500 error';

    /** Values tried for route parameters, so pages like /alert-management/{type} are covered too. */
    private const PARAMS = [
        'type' => ['fire', 'rodent', 'smoke', 'frs', 'co2', 'ph3', 'devices', 'nvr', 'bts', 'workstation', 'co2_sensor', 'ph3_sensor'],
    ];

    /** URLs never opened: logout etc. change state even on GET, slow external exports. */
    private const SKIP = ['logout', 'export', 'download', 'snapshot', 'sync', 'test'];

    public function handle(): int
    {
        $failed = 0;

        if (!$this->option('skip-syntax')) {
            $failed += $this->syntax();
            $failed += $this->views();
        }
        if ($this->option('user')) {
            $user = User::find($this->option('user'));
            $user ? $failed += $this->pages($user) : $this->error('User not found');
        } else {
            $roles = \Spatie\Permission\Models\Role::orderBy('id')
                ->when($this->option('role'), fn ($q, $r) => $q->where('name', $r))->get();
            foreach ($roles as $role) {
                $user = User::role($role->name)->first();
                if (!$user) {
                    $this->line("<fg=yellow>- {$role->name}: no user with this role, skipped</>");
                    continue;
                }
                $failed += $this->pages($user);
            }
        }

        $this->newLine();
        $failed
            ? $this->error("✗ {$failed} problem(s) found — see above (details in storage/logs/laravel.log)")
            : $this->info('✓ Everything OK');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function syntax(): int
    {
        $this->info('1) PHP syntax');
        $bad = 0;
        foreach (['app', 'routes', 'config', 'database'] as $dir) {
            foreach (File::allFiles(base_path($dir)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
                if ($code !== 0) {
                    $bad++;
                    $this->line('  <fg=red>✗</> ' . $file->getRelativePathname() . ': ' . trim(implode(' ', $out)));
                }
                $out = [];
            }
        }
        $bad || $this->line('  <fg=green>✓</> all PHP files OK');

        return $bad;
    }

    private function views(): int
    {
        $this->info('2) Blade views');
        try {
            Artisan::call('view:cache');
        } catch (\Throwable $e) {
            $this->line('  <fg=red>✗</> ' . $e->getMessage());
            return 1;
        }
        $bad = 0;
        foreach (File::files(storage_path('framework/views')) as $file) {
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
            if ($code !== 0) {
                $bad++;
                $this->line('  <fg=red>✗</> ' . trim(implode(' ', $out)));
            }
            $out = [];
        }
        $bad || $this->line('  <fg=green>✓</> all views compile');

        return $bad;
    }

    private function pages(User $user): int
    {
        $this->newLine();
        $this->info("3) Pages (as #{$user->id} {$user->name}, roles: " . $user->getRoleNames()->implode(', ') . ')');

        $urls = [];
        foreach (Route::getRoutes() as $route) {
            if (!in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = $route->uri();
            if (str_starts_with($uri, 'api/') || str_starts_with($uri, '_') || str_contains($uri, 'sanctum')) {
                continue;
            }
            preg_match_all('/\{(\w+)\??\}/', $uri, $m);
            $sets = [[]];
            foreach ($m[1] as $param) {
                if (!isset(self::PARAMS[$param])) {
                    continue 2; // unknown parameter (an id etc.): skip
                }
                $next = [];
                foreach ($sets as $set) {
                    foreach (self::PARAMS[$param] as $v) {
                        $next[] = $set + [$param => $v];
                    }
                }
                $sets = $next;
            }
            foreach ($sets as $set) {
                $url = '/' . ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($x) => $set[$x[1]], $uri), '/');
                if (collect(self::SKIP)->contains(fn ($s) => str_contains($url, $s))) {
                    continue;
                }
                if ($this->option('only') && !str_contains($url, $this->option('only'))) {
                    continue;
                }
                $urls[$url] = true;
            }
        }

        $kernel = app(HttpKernel::class);
        $bad = 0;
        $counts = [];
        foreach (array_keys($urls) as $url) {
            Auth::login($user);
            $request = Request::create($url, 'GET');
            $request->setLaravelSession(app('session')->driver());
            try {
                $response = $kernel->handle($request);
                $code = $response->getStatusCode();
                $error = $response->exception ?? null;
            } catch (\Throwable $e) {
                $code = 500;
                $error = $e;
            }
            $counts[$code] = ($counts[$code] ?? 0) + 1;

            if ($code >= 500) {
                $bad++;
                $msg = $error ? class_basename($error) . ': ' . $error->getMessage() . ' @ ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $error->getFile()) . ':' . $error->getLine() : '';
                $this->line("  <fg=red>✗ {$code}</> {$url}  {$msg}");
            } elseif ($this->output->isVerbose()) {
                $this->line("  <fg=green>{$code}</> {$url}");
            }
            app('auth')->forgetGuards();
        }

        ksort($counts);
        $this->line('  ' . count($urls) . ' pages checked: ' . collect($counts)->map(fn ($n, $c) => "{$c} × {$n}")->implode(', ')
            . '   (200 = OK, 302 = redirect, 403 = no permission — all fine; only 5xx is a crash)');

        return $bad;
    }
}
