# Royal Management System - Initial ERD (MySQL, Phase 1 Design)

Notation:
- PK = primary key (UUID/char(36) unless noted)
- FK = foreign key
- UQ = unique
- IDX = index
- NULLABLE = optional

## Auth / RBAC

users
- PK id
- name
- UQ email
- UQ username NULLABLE
- phone NULLABLE
- password_hash
- profile_image_path NULLABLE
- FK branch_id NULLABLE -> branches.id
- status (active/inactive/suspended)
- last_login_at NULLABLE
- created_at, updated_at, deleted_at

roles
- PK id
- UQ name (slug/key, e.g. admin)
- display_name
- description NULLABLE
- is_system_default bool
- created_at, updated_at

permissions
- PK id
- module
- action
- UQ name (module.action)
- display_name
- description NULLABLE
- created_at, updated_at

role_permissions
- PK id
- FK role_id -> roles.id
- FK permission_id -> permissions.id
- created_at, updated_at
- UQ (role_id, permission_id)

user_roles
- PK id
- FK user_id -> users.id
- FK role_id -> roles.id
- FK branch_id NULLABLE -> branches.id (optional scope)
- created_at, updated_at
- UQ (user_id, role_id, branch_id)

user_permissions
- PK id
- FK user_id -> users.id
- FK permission_id -> permissions.id
- effect (allow/deny)
- created_at, updated_at
- UQ (user_id, permission_id)

personal_access_tokens (Sanctum)
- id, tokenable_type/id, name, token, abilities, last_used_at, expires_at, timestamps

## Business / Branch

business_settings
- PK id
- business_name
- logo_path NULLABLE
- phones JSON
- emails JSON
- address NULLABLE
- registration_no NULLABLE
- social_links JSON NULLABLE
- description NULLABLE
- website NULLABLE
- currency_code (default MMK or configurable)
- currency_symbol NULLABLE
- timezone
- settings JSON NULLABLE
- setup_completed_at NULLABLE
- setup_completed_by FK users.id NULLABLE
- created_at, updated_at

branches
- PK id
- UQ code
- name
- address NULLABLE
- phone NULLABLE
- email NULLABLE
- latitude DECIMAL(10,7) NULLABLE
- longitude DECIMAL(10,7) NULLABLE
- status (active/inactive)
- settings JSON NULLABLE
- created_at, updated_at, deleted_at

## Customers / Parcels

customers
- PK id
- name
- phone NULLABLE IDX
- email NULLABLE
- status
- notes NULLABLE
- created_at, updated_at, deleted_at

customer_addresses
- PK id
- FK customer_id -> customers.id
- label NULLABLE
- contact_name NULLABLE
- contact_phone NULLABLE
- address_line
- city/township/region NULLABLE
- latitude/longitude NULLABLE
- is_default bool
- created_at, updated_at

parcels
- PK id
- UQ tracking_number
- FK branch_id -> branches.id (origin/owning branch)
- FK sender_customer_id -> customers.id
- FK sender_address_id -> customer_addresses.id
- FK receiver_customer_id -> customers.id
- FK receiver_address_id -> customer_addresses.id
- description NULLABLE
- weight_kg DECIMAL(8,3) NULLABLE
- length_cm/width_cm/height_cm DECIMAL(8,2) NULLABLE
- declared_value DECIMAL(15,2) NULLABLE
- delivery_fee DECIMAL(15,2) default 0
- cod_amount DECIMAL(15,2) default 0
- currency_code
- status
- remarks NULLABLE
- FK created_by -> users.id
- created_at, updated_at, deleted_at

parcel_status_histories
- PK id
- FK parcel_id -> parcels.id
- from_status NULLABLE
- to_status
- note NULLABLE
- FK changed_by -> users.id NULLABLE
- changed_at
- metadata JSON NULLABLE
- created_at

## Shipments / Deliveries

shipments
- PK id
- UQ shipment_number
- FK origin_branch_id -> branches.id
- FK destination_branch_id -> branches.id
- FK created_by -> users.id
- FK responsible_user_id NULLABLE -> users.id
- status
- departed_at NULLABLE
- arrived_at NULLABLE
- received_at NULLABLE
- notes NULLABLE
- created_at, updated_at, deleted_at

shipment_parcels
- PK id
- FK shipment_id -> shipments.id
- FK parcel_id -> parcels.id
- loaded_at NULLABLE
- unloaded_at NULLABLE
- status
- created_at, updated_at
- UQ (shipment_id, parcel_id)

deliveries
- PK id
- FK parcel_id -> parcels.id
- FK branch_id -> branches.id
- FK assigned_by NULLABLE -> users.id
- FK assigned_to NULLABLE -> users.id
- FK delivery_address_id NULLABLE -> customer_addresses.id
- recipient_name NULLABLE
- recipient_phone NULLABLE
- status
- delivery_fee DECIMAL(15,2) default 0
- cod_amount DECIMAL(15,2) default 0
- scheduled_at NULLABLE
- started_at NULLABLE
- completed_at NULLABLE
- failed_at NULLABLE
- failure_reason NULLABLE
- proof_photo_path NULLABLE
- notes NULLABLE
- created_at, updated_at, deleted_at

delivery_assignments
- PK id
- FK delivery_id -> deliveries.id
- FK assigned_to -> users.id
- FK assigned_by -> users.id
- assigned_at
- unassigned_at NULLABLE
- reason NULLABLE
- created_at, updated_at

## Duty / Delivery Tracking

duty_sessions
- PK id
- FK user_id -> users.id
- FK branch_id -> branches.id
- started_at
- ended_at NULLABLE
- status (active/ended/cancelled)
- start_lat/start_lng NULLABLE
- end_lat/end_lng NULLABLE
- notes NULLABLE
- created_at, updated_at
- IDX (user_id, status)
- IDX (branch_id, status)

delivery_tracking_sessions
- PK id
- FK duty_session_id -> duty_sessions.id
- FK delivery_id -> deliveries.id
- FK user_id -> users.id
- started_at
- ended_at NULLABLE
- status (active/completed/failed/cancelled)
- created_at, updated_at
- IDX (user_id, status)
- IDX (delivery_id, status)
- IDX (duty_session_id, status)

staff_locations
- PK id
- FK user_id -> users.id
- FK duty_session_id -> duty_sessions.id
- FK delivery_tracking_session_id NULLABLE -> delivery_tracking_sessions.id
- latitude DECIMAL(10,7)
- longitude DECIMAL(10,7)
- accuracy_m DECIMAL(8,2) NULLABLE
- speed_mps DECIMAL(8,2) NULLABLE
- heading DECIMAL(6,2) NULLABLE
- altitude_m DECIMAL(10,2) NULLABLE
- client_event_id VARCHAR(100) NULLABLE
- recorded_at DATETIME(3)
- received_at DATETIME(3)
- created_at
- UQ (user_id, client_event_id)  -- idempotency for offline sync
- IDX (duty_session_id, recorded_at)
- IDX (delivery_tracking_session_id, recorded_at)
- IDX (user_id, recorded_at)

tracking_settings
- PK id
- FK branch_id NULLABLE UQ -> branches.id (null = global default)
- duty_tracking_enabled bool
- delivery_tracking_enabled bool
- update_interval_seconds int
- minimum_accuracy_meters DECIMAL(8,2)
- offline_max_delay_minutes int
- history_retention_days int
- created_at, updated_at

## Finance

payments
- PK id
- FK branch_id -> branches.id
- FK parcel_id NULLABLE -> parcels.id
- FK delivery_id NULLABLE -> deliveries.id
- FK customer_id NULLABLE -> customers.id
- type (delivery_fee/cod/other)
- method (cash/bank_transfer/mobile_wallet/other)
- amount DECIMAL(15,2)
- currency_code
- status (pending/confirmed/voided/refunded)
- UQ reference NULLABLE
- paid_at
- FK received_by -> users.id
- FK approved_by NULLABLE -> users.id
- notes NULLABLE
- created_at, updated_at, deleted_at

expenses
- PK id
- FK branch_id -> branches.id
- category
- amount DECIMAL(15,2)
- currency_code
- incurred_at
- FK created_by -> users.id
- FK approved_by NULLABLE -> users.id
- receipt_path NULLABLE
- notes NULLABLE
- created_at, updated_at, deleted_at

cash_closings
- PK id
- FK branch_id -> branches.id
- FK closed_by -> users.id
- FK approved_by NULLABLE -> users.id
- business_date DATE
- opening_balance DECIMAL(15,2)
- total_income DECIMAL(15,2)
- total_expense DECIMAL(15,2)
- expected_cash DECIMAL(15,2)
- counted_cash DECIMAL(15,2)
- difference DECIMAL(15,2)
- status
- notes NULLABLE
- closed_at
- created_at, updated_at
- UQ (branch_id, business_date)

financial_transactions
- PK id
- FK branch_id -> branches.id
- reference_type/reference_id (polymorphic) NULLABLE
- type
- direction (in/out)
- amount DECIMAL(15,2)
- currency_code
- status
- UQ reference NULLABLE
- FK created_by -> users.id
- FK approved_by NULLABLE -> users.id
- occurred_at
- metadata JSON NULLABLE
- created_at, updated_at

## Attendance

attendances
- PK id
- FK user_id -> users.id
- FK branch_id -> branches.id
- FK duty_session_id NULLABLE -> duty_sessions.id
- work_date DATE
- status (present/late/half_day/leave/absent)
- checked_in_at NULLABLE
- checked_out_at NULLABLE
- check_in_lat/check_in_lng NULLABLE
- check_out_lat/check_out_lng NULLABLE
- worked_minutes NULLABLE
- FK created_by NULLABLE -> users.id
- FK updated_by NULLABLE -> users.id
- notes NULLABLE
- created_at, updated_at
- UQ (user_id, work_date)
- IDX (branch_id, work_date)
- IDX (status, work_date)

## Notifications & alerts

notification_events (seeded catalog of alertable status changes)
- PK id
- UQ key (e.g. duty.start, deliveries.assign, attendance.check_in, payments.status)
- module
- action
- label
- recipient_permission (dynamic module.action permission)
- notify_actor bool
- notify_target bool
- created_at, updated_at

notification_settings
- PK id
- FK branch_id NULLABLE UQ -> branches.id (null = global default)
- enabled_events JSON NULLABLE (event_key => bool; branch overrides global)
- channels JSON NULLABLE (database/broadcast => bool)
- FK created_by NULLABLE -> users.id
- FK updated_by NULLABLE -> users.id
- created_at, updated_at

notifications (Laravel database notifications)
- PK id
- type
- notifiable_type / notifiable_id (polymorphic -> users.id)
- FK branch_id NULLABLE -> branches.id
- event_key NULLABLE IDX
- data JSON (event_key, title, module, action, branch_id, actor_id, record_type, record_id, occurred_at, attributes)
- read_at NULLABLE
- created_at, updated_at
- IDX (notifiable_type, notifiable_id, read_at)
- IDX (branch_id, created_at)

## Audit

activity_logs
- PK id
- FK user_id NULLABLE -> users.id
- FK branch_id NULLABLE -> branches.id
- action
- module
- record_type NULLABLE
- record_id NULLABLE
- old_values JSON NULLABLE
- new_values JSON NULLABLE
- ip_address NULLABLE
- user_agent NULLABLE
- occurred_at
- created_at
- IDX (module, action)
- IDX (record_type, record_id)
- IDX (user_id, occurred_at)
- IDX (branch_id, occurred_at)

## Relationships (summary)

- business_settings 1..1 (single active config) managed by authorized users.
- branches 1..* users
- branches 1..* parcels/shipments/deliveries/payments/expenses/cash_closings
- roles *..* permissions via role_permissions
- users *..* roles via user_roles
- users *..* permissions via user_permissions (overrides: allow/deny)
- customers 1..* customer_addresses
- customers 1..* parcels (as sender/receiver)
- parcels 1..* parcel_status_histories
- parcels 1..* deliveries (usually 1 active; history possible)
- parcels *..* shipments via shipment_parcels
- deliveries 1..* delivery_assignments
- users 1..* duty_sessions
- duty_sessions 1..* delivery_tracking_sessions
- duty_sessions 1..* staff_locations
- delivery_tracking_sessions 1..* staff_locations
- deliveries 1..* delivery_tracking_sessions (only one active at a time, enforced)
- payments/expenses/cash_closings -> financial_transactions (traceable records)
- notification_settings 0..1 per branch (or global when branch_id is null)
- users 1..* notifications (polymorphic notifiable); notifications 0..* branch-scoped alerts
- activity_logs -> AlertDispatcher -> notification_events + notification_settings -> notifications / OperationalAlert broadcasts

## MySQL-specific enforcement notes

- "One active duty session per staff member" and "one active delivery tracking session per staff member/delivery" are enforced by:
  1. application transaction + SELECT ... FOR UPDATE on user/delivery row, plus
  2. status checks, plus
  3. optional generated column / unique index strategy if MySQL version/project convention allows (e.g. unique (user_id, active_flag) where active_flag is generated from status) - to be finalized in Phase 8 migration.
- Do not rely on partial unique indexes (not supported in MySQL the same way as Postgres).
