# Phase 1 - Architecture & Setup Plan (Royal Management System Backend)

## 1. Existing Project Inspection

**Path inspected:** `C:\Users\Khun Si Thu\Desktop\royal-management-system`

Findings:
- Repository is not a Laravel project (no `composer.json`, `artisan`, `app/`, `config/`, routes, or migrations).
- Existing files/folders: `.git/`, `README.md` only.
- `README.md` describes the intended high-level structure (`frontend/`, `backend/`, `docs/`) but the backend/frontend/docs folders were not present.
- README tech stack says "JWT" for authentication; this conflicts with the master spec. **The spec takes precedence:** authentication will use **Laravel Sanctum**.
- Local environment check (Windows):
  - `git`: available (2.56.1).
  - `php`: not found on PATH / common locations.
  - `composer`: not found on PATH / common locations.
  - `mysql.exe`: found at `C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe` (MySQL 8.0 installed), but MySQL service/credentials were not configured in this workspace.
  - `winget`: available (can be used to install PHP/Composer if approved).

**Implication:** Phase 1 code scaffolding (Laravel project creation, dependency install, migration execution) cannot be fully executed/verified in this environment until PHP 8.3+ and Composer are installed and a MySQL database/credentials are available. This document and the ERD are prepared so implementation can proceed immediately once prerequisites are in place.

## 2. Proposed Architecture (Phase 1 foundation, future-proof)

### Style
- **Backend-only modular monolith** (Laravel API). No frontend/UI.
- **API-first REST** under `/api/v1`.
- **Domain-oriented modular structure** inside a single Laravel app to keep boundaries clear without premature microservices.

### Layers / responsibilities
- **Routes (`routes/api.php`, versioned files):** endpoint mapping only.
- **Controllers (thin):** HTTP input/output orchestration, delegate to services.
- **Form Requests:** validation + authorization entry points.
- **API Resources:** consistent JSON output shaping (no sensitive fields).
- **Services (domain/business logic):** transactional operations, workflows (setup, duty sessions, delivery tracking, payments, shipment transfers).
- **Policies/Gates/Middleware:** dynamic permission enforcement (no hardcoded role-name checks).
- **Models (Eloquent):** relationships, scopes, casts.
- **Enums:** statuses/types (parcel/shipment/delivery/duty/tracking/payment) with explicit transition rules.
- **Events/Listeners/Jobs:** side effects (activity logs, broadcasting GPS updates, async notifications).
- **Broadcasting Channels:** private channel authorization.
- **Exceptions/Handler:** centralized API error format.

### Cross-cutting concerns
- **Auth:** Laravel Sanctum (personal access tokens for API/mobile clients).
- **RBAC:** fully dynamic permissions (`module.action`), role-permission pivot, optional user-permission overrides. Authorization resolved via policies/gates/middleware that check permissions, never role names.
- **Branch scope:** reusable query scope/service guard to restrict managers/staff to authorized branches.
- **Audit logging:** activity log service + observers/listeners; never log secrets.
- **Transactions:** DB transactions for setup, shipment transfer/receive, duty/delivery session state changes, payments/cash closing.
- **Idempotency:** `client_event_id` unique constraints for offline GPS batch uploads.
- **Configuration:** business settings, branch settings, tracking settings stored in DB (configurable, not hardcoded).
- **Realtime:** Laravel Reverb broadcasting on private channels after valid GPS persistence.
- **Testing:** PHPUnit/Pest feature + unit tests; SQLite-in-memory may be used for fast tests but MySQL remains the canonical production DB (migrations written MySQL-compatible).

### Proposed folder layout (backend)
```
backend/
  app/
    Actions/                 # small reusable use-cases (optional, only when clear)
    Broadcasting/
    Enums/
    Events/
    Exceptions/
    Http/
      Controllers/Api/V1/
      Middleware/
      Requests/
      Resources/
    Jobs/
    Listeners/
    Models/
    Policies/
    Services/
      Auth/
      Setup/
      RBAC/
      Business/
      Branch/
      Customer/
      Parcel/
      Shipment/
      Delivery/
      Tracking/
      Finance/
      Report/
      Audit/
    Support/                 # helpers/traits (ApiResponse, scope guards)
  config/
  database/
    factories/
    migrations/
    seeders/
  docs/ (or ../docs)
  routes/
    api.php
    api_v1.php
    channels.php
  tests/
    Feature/
    Unit/
```

## 3. MySQL Database Structure (initial / planned)

### Conventions
- Engine: InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`.
- Primary keys: UUID (`char(36)`) for business entities (or ULID where justified); consistent across tables.
- Foreign keys with appropriate `restrict`/`cascade` (prefer restrict for financial/audit references; cascade only for safe dependent records).
- Timestamps: `created_at`, `updated_at`; soft deletes (`deleted_at`) where appropriate.
- Money: `decimal(15,2)`.
- Coordinates: `decimal(10,7)` for latitude, `decimal(10,7)` for longitude (or decimal(10,8)/ (11,8) as needed); validate in app.
- Status fields: string/enum columns backed by PHP enums.
- JSON columns only for flexible metadata/settings where relational columns are not practical (e.g. `business_settings.settings`, `tracking_settings` extras) - used sparingly.

### Core tables (by domain)

#### Auth/RBAC
- `users`: id, name, email (unique), username (unique nullable), phone, password, profile_image_path, branch_id (nullable FK), status, email_verified_at, last_login_at, timestamps, soft deletes.
- `personal_access_tokens` (Sanctum default).
- `roles`: id, name (unique slug/key), display_name, description, is_system_default, timestamps.
- `permissions`: id, module, action, name (unique, `module.action`), display_name, description, timestamps.
- `role_permissions`: role_id FK, permission_id FK, timestamps; unique (role_id, permission_id).
- `user_roles`: user_id FK, role_id FK, branch_id nullable (optional scope) / assigned_at; unique (user_id, role_id, branch_id).
- `user_permissions`: user_id FK, permission_id FK, effect (`allow`/`deny`), timestamps; unique (user_id, permission_id).

#### Business / Branch
- `business_settings`: id (single row or keyed), business_name, logo_path, phones (json), emails (json), address, registration_no, social_links (json), description, website, currency_code, currency_symbol, timezone, settings (json), setup_completed_at, timestamps.
- `branches`: id, code (unique), name, address, phone, email, latitude, longitude, status, settings (json), timestamps, soft deletes.
- `branch_settings`: id, branch_id FK unique, settings (json), timestamps (optional; can be merged into branches.settings if simple).

#### Customers / Parcels
- `customers`: id, name, phone, email, status, notes, timestamps, soft deletes.
- `customer_addresses`: id, customer_id FK, label, address_line, city, township, region, latitude, longitude, is_default, timestamps.
- `parcels`: id, tracking_number (unique), branch_id FK, sender_customer_id FK, sender_address_id FK, receiver_customer_id FK, receiver_address_id FK, description, weight_kg, length_cm, width_cm, height_cm, declared_value, delivery_fee (decimal), cod_amount (decimal), currency_code, status, remarks, created_by, timestamps, soft deletes.
- `parcel_status_histories`: id, parcel_id FK, from_status, to_status, note, changed_by, changed_at, metadata (json).

#### Shipments / Deliveries
- `shipments`: id, shipment_number (unique), origin_branch_id FK, destination_branch_id FK, created_by, responsible_user_id nullable, status, departed_at, arrived_at, received_at, notes, timestamps, soft deletes.
- `shipment_parcels`: id, shipment_id FK, parcel_id FK, loaded_at, unloaded_at, status; unique (shipment_id, parcel_id).
- `deliveries`: id, parcel_id FK, branch_id FK, assigned_by nullable, assigned_to nullable (user_id), delivery_address_id FK nullable, recipient_name, recipient_phone, status, delivery_fee (decimal), cod_amount (decimal), scheduled_at, started_at, completed_at, failed_at, failure_reason, proof_photo_path, notes, timestamps, soft deletes.
- `delivery_assignments`: id, delivery_id FK, assigned_to FK, assigned_by FK, assigned_at, unassigned_at, reason, timestamps.

#### Tracking
- `duty_sessions`: id, user_id FK, branch_id FK, started_at, ended_at, status, start_lat/start_lng nullable, end_lat/end_lng nullable, notes, timestamps.
- `delivery_tracking_sessions`: id, duty_session_id FK, delivery_id FK, user_id FK, started_at, ended_at, status, timestamps.
- `staff_locations`: id, user_id FK, duty_session_id FK, delivery_tracking_session_id FK nullable, latitude, longitude, accuracy_m, speed_mps, heading, altitude_m, client_event_id, recorded_at, received_at, created_at (append-only; no updated_at needed).
- `tracking_settings`: id, branch_id FK nullable unique, duty_tracking_enabled, delivery_tracking_enabled, update_interval_seconds, minimum_accuracy_meters, offline_max_delay_minutes, history_retention_days, timestamps.

#### Finance / Audit
- `payments`: id, branch_id FK, parcel_id/delivery_id nullable FKs, customer_id nullable, type, method, amount (decimal), currency_code, status, reference, paid_at, received_by, approved_by nullable, notes, timestamps, soft deletes.
- `expenses`: id, branch_id FK, category, amount (decimal), currency_code, incurred_at, created_by, approved_by nullable, receipt_path, notes, timestamps, soft deletes.
- `cash_closings`: id, branch_id FK, closed_by, approved_by nullable, business_date, opening_balance, total_income, total_expense, expected_cash, counted_cash, difference, status, notes, closed_at, timestamps.
- `financial_transactions`: id, branch_id FK, transactionable_type/id (polymorphic) or explicit refs, type, direction, amount (decimal), currency_code, status, reference (unique nullable), created_by, approved_by nullable, occurred_at, metadata (json), timestamps.
- `activity_logs`: id, user_id nullable FK, action, module, record_type, record_id, old_values (json), new_values (json), ip_address, user_agent, occurred_at, timestamps.

### Key integrity constraints / indexes
- Unique: users.email, users.username, roles.name, permissions.name, parcels.tracking_number, shipments.shipment_number, (role_permissions.role_id, permission_id), (user_roles.user_id, role_id, branch_id), (user_permissions.user_id, permission_id), (shipment_parcels.shipment_id, parcel_id).
- Tracking integrity:
  - `duty_sessions`: index (user_id, status); enforce one active duty per user in app + transaction/lock (MySQL-safe; optional generated-column unique strategy documented if used).
  - `delivery_tracking_sessions`: index (user_id, status), index (delivery_id, status); enforce one active per user and one active per delivery in app + transaction/lock.
  - `staff_locations`: unique (user_id, client_event_id) for idempotent offline sync; indexes (duty_session_id, recorded_at), (delivery_tracking_session_id, recorded_at), (user_id, recorded_at), (received_at).
- Common indexes: foreign keys, status columns, tracking_number, branch_id+status filters, created/recorded timestamps for reports.

## 4. Required packages and dependencies

### Runtime prerequisites
- PHP 8.3+ (extensions: bcmath, ctype, fileinfo, json, mbstring, openssl, pdo, pdo_mysql, tokenizer, xml, curl, zip)
- Composer 2.x
- MySQL 8+
- Node.js/npm only if using Reverb/broadcasting asset tooling as needed (backend API does not require frontend build)

### Laravel / Composer packages (planned)
- `laravel/framework` (latest stable 11.x/12.x at implementation time; prefer latest stable compatible)
- `laravel/sanctum` (API authentication)
- `laravel/reverb` (real-time WebSocket broadcasting)
- `laravel/tinker` (dev)
- `dedoc/scramble` or `darkaonline/l5-swagger` (OpenAPI/Swagger; choose one based on Laravel version compatibility; Scramble is lightweight for API-first projects)
- `spatie/laravel-query-builder` (optional, for consistent filtering/sorting) OR hand-rolled query filters (prefer minimal deps; decide during implementation)

### Dev/test
- `phpunit/phpunit` or `pestphp/pest` (+ pest-plugin-laravel)
- `laravel/pint` (code style)
- `nunomaduro/collision`
- `fakerphp/faker`
- `mockery/mockery`

*Package selection rule:* use latest stable compatible versions; avoid unnecessary packages.

## 5. Phase 1 Implementation Plan (this phase only)

1. **Preflight** - confirm PHP/Composer/MySQL availability; capture versions.
2. **Create Laravel project** in `backend/` (or move into `backend/` structure) using latest stable Laravel.
3. **Configure environment** - `.env.example` for MySQL, app URL, Sanctum/Reverb/queue/cache settings; set `DB_CONNECTION=mysql`.
4. **Establish architecture** - create folders/namespaces for Services, Enums, Api/V1 controllers, Support; add base API response helper and exception handling shape.
5. **Configure API versioning** - `routes/api.php` -> `routes/api_v1.php` prefix `/api/v1`.
6. **Initial migrations (foundation only, no premature business logic):**
   - users (extended for system needs), cache/jobs tables as needed, personal_access_tokens, roles/permissions/pivots, business_settings, branches, activity_logs (minimal audit foundation). 
   - *Note:* full domain tables are designed now (ERD) but migrations should be created incrementally by phase to reduce risk; Phase 1 will include foundation tables required for setup/auth/RBAC/branch/business and the migration skeleton conventions.
7. **Base models/enums/support** for foundation tables.
8. **Seeders** - default roles (Admin/Manager/Accountant/Delivery Staff) and baseline permissions (skeleton) as data, not hardcoded authorization.
9. **Verification** - `php artisan about`, migration dry-run/run against MySQL (when available), `php artisan test` smoke tests, route list check.
10. **Document** - setup/verification notes in `docs/`.

## 6. Verification / blocker status

Phase 1 **cannot be marked completed/verified** in this environment yet because PHP and Composer are missing. No Laravel code has been generated and no migrations/tests have been run. This is reported honestly (no fake verification).

To proceed after installing prerequisites (Windows/winget examples):
```powershell
# Install prerequisites (review before running)
winget install --id PHP.PHP.8.3 -e --accept-source-agreements --accept-package-agreements
winget install --id Composer.Composer -e --accept-source-agreements --accept-package-agreements
# reopen terminal, then:
php -v
composer -V

# Create Laravel project
cd "C:\Users\Khun Si Thu\Desktop\royal-management-system"
composer create-project laravel/laravel backend
cd backend
composer require laravel/sanctum laravel/reverb
php artisan install:api   # or sanctum/reverb setup per chosen Laravel version
copy .env.example .env
php artisan key:generate
# configure MySQL in .env, create database, then:
php artisan migrate
php artisan test
```
(Exact package/setup commands should be confirmed against the Laravel version installed; use latest stable compatible.)
