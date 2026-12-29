# Royal Management System — Backend API

Backend-only Laravel 13 / PHP 8.3+ / MySQL 8+ REST API (`/api/v1`) with Sanctum authentication, dynamic `module.action` RBAC, branch-level data scoping, audit logging, Reverb-ready private broadcast channels, and OpenAPI 3.1 documentation.

## Setup

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

One-time bootstrap: `GET /api/v1/setup/status`, then `POST /api/v1/setup/initial` (creates business, first branch, and admin). Log in via `POST /api/v1/auth/login` and pass the Sanctum token as `Authorization: Bearer <token>`.

## Authorization model

- No hardcoded roles or role-name checks. Endpoints are protected by `permission:<module.action>` middleware resolved through `PermissionService` (active user → user allow/deny override → role permissions).
- Branch scope is resolved by `BranchScopeService::accessibleModuleBranchId($user, $module)`: holding `<module>.view_all` grants all branches; otherwise the actor is restricted to their own branch (cross-branch reads/writes return `403`).
- Permissions are data seeded by `Database\Seeders\RbacSeeder` and manageable through `/api/v1/permissions`, `/api/v1/roles`, and `/api/v1/users/{user}/permissions`.
- Unauthenticated requests to protected endpoints return `401`; unauthorized requests return `403`.

## Response envelope

```json
{ "success": true, "message": "...", "data": {}, "meta": {}, "links": {} }
```
Errors: `{ "success": false, "message": "...", "errors": {} }` (422 includes field errors).

## Modules

`health`, `setup`, `auth` (+ personal access token listing/revocation), `dashboard`, `attendances` (check-in/check-out, leave/absent records, dynamic branch/own scope), `business-settings`, `branches`, `users`, `roles`, `permissions`, `customers` (+ addresses), `parcels` (+ status histories), `shipments` (+ parcel assignment/lifecycle), `deliveries` (+ assignments/duty sessions), `delivery-tracking-sessions`, `staff-locations`, `tracking-settings`, `payments`, `expenses`, `cash-closings`, `reports` (overview, branches, finance, employees, attendance, location-activity + CSV export), `activity-logs` (branch-scoped audit trail), `notifications` (database alerts, read/manage APIs, event catalog), `notification-settings` (dynamic global/branch event toggles and channels).

## OpenAPI / Swagger

- Generated OpenAPI 3.1 specification: `public/openapi.json` (96 paths, 151 operations, bearerAuth security scheme, dynamic permissions in `x-required-permission`, FormRequest-derived request schemas).
- Regenerate after route/validation changes: `php artisan api:openapi` (optional `--output=`).
- Static Swagger UI viewer: `/api-docs/index.html` (loads Swagger UI assets from CDN; set `localStorage.setItem('rms_api_token', '<token>')` to authorize requests).

## Hardening

- All `/api/v1` routes have `throttle:api` (120 requests/minute per authenticated user or IP; `429` JSON response).
- CORS configured in `config/cors.php` from `CORS_ALLOWED_ORIGINS`.
- All mutation endpoints log to `activity_logs` (with `branch_id` for branch-scoped audit queries) via `ActivityLogService`.
- Broadcasting uses Reverb-ready private channels with `BROADCAST_CONNECTION=log` until `laravel/reverb` is installed.
- Notifications & alerts: `notification_events` (seeded catalog of duty/delivery/attendance/finance status changes), `notification_settings` (global + per-branch overrides for enabled events and `database`/`broadcast` channels), database `notifications` for dynamic-permission recipients (branch-scoped + `view_all`, actor and assigned/target users), and `OperationalAlert` broadcast events on `user.{id}` / `branch.{id}` private channels. APIs: `GET /notifications`, `/notifications/unread-count`, `/notifications/events`, `/notifications/{id}`, `POST /notifications/{id}/read`, `/notifications/read-all`, `DELETE /notifications/{id}`, `GET /notification-settings`, `/notification-settings/effective`, `PUT /notification-settings`.
- `GET /api/v1/health` (and `/`) verifies database and cache connectivity and returns `503` when degraded.
- Scheduled maintenance: `php artisan rms:prune-expired-data` (daily at 02:00) removes expired Sanctum tokens and staff location history older than the dynamic `history_retention_days` settings (per-branch overrides supported; `--days=` overrides retention). Every run is recorded in `activity_logs`.
- API responses include `X-Request-Id`, `X-API-Version: v1`, `Cache-Control: no-store, private`, and `X-Content-Type-Options: nosniff`. Authenticated `POST`/`PUT`/`PATCH`/`DELETE` requests may pass an optional `Idempotency-Key` (1–128 chars) to safely retry mutations: successful responses are cached for 24 hours and replayed with `X-Idempotent-Replay: true`; invalid keys return `400`, concurrent identical requests return `409`.
- Deployment checks & backups: `php artisan rms:preflight [--json]`, `php artisan rms:backup [--filename=]`, `php artisan rms:restore <filename> --force` (MySQL via `mysqldump`/`mysql`, configurable in `config/backup.php`). See `docs/deployment-checklist.md`.

## Tests

```sh
php artisan test
```
