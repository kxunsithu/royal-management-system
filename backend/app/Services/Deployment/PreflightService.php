<?php

namespace App\Services\Deployment;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PreflightService
{
    private const PUBLIC_ROUTES = [
        'api/v1/health',
        'api/v1/setup/status',
        'api/v1/setup/initial',
        'api/v1/auth/login',
    ];

    private const AUTH_ONLY_ROUTES = [
        'api/v1/auth/me',
        'api/v1/auth/logout',
        'api/v1/auth/change-password',
    ];

    private const REQUIRED_EXTENSIONS = [
        'ctype', 'fileinfo', 'json', 'mbstring', 'openssl', 'pdo',
        'pdo_mysql', 'tokenizer', 'xml', 'curl', 'zip', 'bcmath',
    ];

    public function __construct(
        private readonly BackupService $backup,
        private readonly Migrator $migrator,
        private readonly Schedule $schedule,
    ) {}

    public function run(): array
    {
        $checks = [];
        $add = function (string $name, string $status, string $detail) use (&$checks): void {
            $checks[] = [
                'name' => $name, 'status' => $status, 'detail' => $detail,
            ];
        };

        $add('php_version', version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'fail', 'PHP ' . PHP_VERSION);
        $missing = array_values(array_filter(self::REQUIRED_EXTENSIONS, fn ($ext) => ! extension_loaded($ext)));
        $add('php_extensions', $missing ? 'fail' : 'ok', $missing ? 'Missing: ' . implode(', ', $missing) : 'All required extensions loaded');
        $add('app_key', filled(config('app.key')) ? 'ok' : 'fail', filled(config('app.key')) ? 'Configured' : 'Run php artisan key:generate');
        $isProd = config('app.env') === 'production';
        $add('app_debug', ($isProd && config('app.debug')) ? 'fail' : 'ok', $isProd ? 'APP_DEBUG=' . (config('app.debug') ? 'true' : 'false') : 'Non-production environment');

        try {
            DB::select('select 1');
            $add('database', 'ok', 'Connection ' . config('database.default') . ' reachable');
        } catch (Throwable $e) {
            $add('database', 'fail', $e->getMessage());
        }

        try {
            $files = $this->migrator->getMigrationFiles([database_path('migrations')]);
            $ran = $this->migrator->repositoryExists()
                ? DB::table('migrations')->pluck('migration')->all()
                : [];
            $pending = array_diff(array_keys($files), $ran);
            $add('migrations', $pending ? 'warn' : 'ok', $pending ? count($pending) . ' pending migration(s)' : 'All migrations applied');
        } catch (Throwable $e) {
            $add('migrations', 'fail', $e->getMessage());
        }

        try {
            Cache::put('preflight:check', 'ok', 10);
            $add('cache', Cache::get('preflight:check') === 'ok' ? 'ok' : 'fail', 'Cache ' . config('cache.default') . ' store responsive');
        } catch (Throwable $e) {
            $add('cache', 'fail', $e->getMessage());
        }

        $writable = is_writable(storage_path('framework')) && is_writable(base_path('bootstrap/cache'));
        $add('storage_writable', $writable ? 'ok' : 'fail', $writable ? 'Storage and bootstrap/cache writable' : 'Check directory permissions');

        try {
            $seeded = Schema::hasTable('roles') && Schema::hasTable('permissions')
                && Role::exists() && Permission::exists()
                && Schema::hasTable('notification_events') && \App\Models\NotificationEvent::exists();
            $add('seed_data', $seeded ? 'ok' : 'warn', $seeded
                ? 'Roles, permissions and notification events seeded'
                : 'Run php artisan migrate:fresh --seed');
        } catch (Throwable $e) {
            $add('seed_data', 'fail', $e->getMessage());
        }

        $apiRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->values();
        $unauthenticated = [];
        $unpermissioned = [];
        $unthrottled = [];
        foreach ($apiRoutes as $route) {
            $uri = $route->uri();
            $middleware = collect(app('router')->gatherRouteMiddleware($route))->map(fn ($m) => (string) $m);
            $authenticated = $middleware->contains(fn ($m) => str_contains($m, 'auth:sanctum') || str_contains($m, 'Authenticate:sanctum'));
            $hasPermission = $middleware->contains(fn ($m) => str_contains($m, 'permission:') || str_contains($m, 'EnsurePermission:'));
            if (! in_array($uri, self::PUBLIC_ROUTES, true) && ! $authenticated) {
                $unauthenticated[] = $uri;
            }
            if ($authenticated && ! in_array($uri, self::AUTH_ONLY_ROUTES, true) && ! $hasPermission) {
                $unpermissioned[] = $uri;
            }
            if (! $middleware->contains(fn ($m) => str_contains($m, 'ThrottleRequests:api'))) {
                $unthrottled[] = $uri;
            }
        }
        $globalApiMiddleware = collect(app('router')->getMiddlewareGroups()['api'] ?? [])->map(fn ($m) => (string) $m);
        $hardening = $globalApiMiddleware->contains(fn ($m) => str_contains($m, 'AddApiHeaders'))
            && $globalApiMiddleware->contains(fn ($m) => str_contains($m, 'EnsureIdempotency'));
        $add('api_hardening', $hardening ? 'ok' : 'fail', $hardening ? 'Response headers and optional Idempotency-Key middleware active' : 'Missing AddApiHeaders or EnsureIdempotency in api middleware group');
        $add('api_authentication', $unauthenticated ? 'fail' : 'ok', $unauthenticated ? 'Missing auth:sanctum: ' . implode(', ', $unauthenticated) : $apiRoutes->count() . ' API routes checked');
        $add('api_permissions', $unpermissioned ? 'fail' : 'ok', $unpermissioned ? 'Missing permission middleware: ' . implode(', ', $unpermissioned) : 'All business endpoints permission-protected');
        $add('api_throttle', $unthrottled ? 'fail' : 'ok', $unthrottled ? 'Missing throttle:api: ' . implode(', ', $unthrottled) : 'Rate limiting active on all API routes');

        $specFile = public_path('openapi.json');
        $spec = is_file($specFile) ? json_decode(file_get_contents($specFile), true) : null;
        $specOk = is_array($spec) && ($spec['openapi'] ?? null) === '3.1.0' && ! empty($spec['paths']);
        $add('openapi_spec', $specOk ? 'ok' : 'warn', $specOk ? count($spec['paths']) . ' documented paths' : 'Run php artisan api:openapi');

        $hasDump = $this->backup->hasBinary('mysql_dump_binary');
        $hasMysql = $this->backup->hasBinary('mysql_binary');
        $add('backup_clients', ($hasDump && $hasMysql) ? 'ok' : 'warn', ($hasDump && $hasMysql) ? 'mysqldump and mysql available' : 'Configure MYSQLDUMP_BINARY/MYSQL_BINARY to enable backups');

        $scheduled = collect($this->schedule->events())
            ->contains(fn ($event) => str_contains((string) $event->command, 'rms:prune-expired-data'));
        $add('scheduler', $scheduled ? 'ok' : 'warn', $scheduled ? 'Daily maintenance scheduled' : 'Register scheduler in server crontab');
        $add('broadcasting', 'ok', 'Default connection: ' . config('broadcasting.default'));

        $status = collect($checks)->contains(fn ($c) => $c['status'] === 'fail')
            ? 'failed'
            : (collect($checks)->contains(fn ($c) => $c['status'] === 'warn') ? 'degraded' : 'ok');

        return ['status' => $status, 'checks' => $checks];
    }
}
