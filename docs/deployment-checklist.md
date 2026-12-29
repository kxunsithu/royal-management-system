# Phase 14 — Deployment & Operations Checklist

## Environment

- PHP 8.3+ with `ctype`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `curl`, `zip`, `bcmath`.
- MySQL 8+ with InnoDB and `utf8mb4`.
- `composer install --no-dev --optimize-autoloader`
- Copy `.env.example` to `.env` and configure:
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (via `php artisan key:generate`), `APP_URL`
  - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
  - `CACHE_STORE=database` (or Redis), `QUEUE_CONNECTION=database` (or Redis), `SESSION_DRIVER=database`
  - `CORS_ALLOWED_ORIGINS` comma-separated frontend origins
  - `BROADCAST_CONNECTION=log` until `laravel/reverb` is installed; then set `reverb` and `REVERB_*` variables
  - `BACKUP_DISK`, `BACKUP_DIRECTORY`, `BACKUP_RETENTION_DAYS`, `MYSQLDUMP_BINARY`, `MYSQL_BINARY`

## Bootstrap & migrations

```sh
php artisan migrate --force
php artisan db:seed --class=RbacSeeder --force   # idempotent; permissions and default roles are data
php artisan rms:preflight
php artisan api:openapi
```

Initial business bootstrap is done once through `GET /api/v1/setup/status` and `POST /api/v1/setup/initial` (locked after first run).

## Production caches & scheduler

```sh
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
```

Run the Laravel scheduler on the host (or Supervisor):

```sh
php artisan schedule:work
```

Scheduled `rms:prune-expired-data` (daily 02:00) removes expired Sanctum tokens and location history past dynamic `history_retention_days` settings.

Queue worker (when async jobs/broadcasting are enabled):

```sh
php artisan queue:work --tries=3 --timeout=60
```

## Backups

Passwords are passed via `MYSQL_PWD` (never CLI arguments). Dumps are stored outside `public/` and pruned after `BACKUP_RETENTION_DAYS`.

```sh
php artisan rms:backup                       # writes <database>-YYYYMMDD-HHMMSS.sql
php artisan rms:backup --filename=daily.sql
php artisan rms:restore daily.sql --force    # destructive; requires --force
```

Store a copy of the SQL dump off-host and encrypt at rest. Test restores regularly against a non-production database.

## API hardening guarantees

- All `/api/v1` routes have `throttle:api` (120 req/min per authenticated user or IP), `AddApiHeaders` (`X-Request-Id`, `X-API-Version: v1`, `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff`), `EnsureIdempotency` (optional `Idempotency-Key` header on authenticated mutations replays cached 2xx responses for 24h; `X-Idempotent-Replay: true` on replays), CORS, and centralized JSON exception responses.
- Protected endpoints return `401` unauthenticated and `403` unauthorized; authorization is dynamic `module.action` permission middleware plus branch scoping via `<module>.view_all`.
- Every mutation writes a branch-stamped row to `activity_logs`, readable via `GET /api/v1/activity-logs` with `activity_logs.view`.
- Notifications & alerts: `activity_logs` for seeded `notification_events` (duty, delivery, attendance, finance status changes) trigger `AlertDispatcher` against global/branch `notification_settings`. Enabled events create database `notifications` for dynamic-permission recipients and dispatch `OperationalAlert` on Reverb-ready `user.{id}` / `branch.{id}` private channels (authorized by `routes/channels.php`). Manage via `/api/v1/notifications` and `/api/v1/notification-settings` with `notifications.*` / `notification_settings.*` permissions. `RbacSeeder` seeds permission catalog, default roles, and the alert event catalog idempotently.
- OpenAPI 3.1 spec: `public/openapi.json`; static Swagger UI viewer: `/api-docs/index.html`. Regenerate with `php artisan api:openapi` after route or validation changes.

## Verification commands

```sh
php artisan rms:preflight --json
php artisan test
php artisan route:list --path=api
php artisan schedule:list
```
