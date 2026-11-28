# Build Phase Log

Running implementation notes for the Salon Reservation & Management System.
Read this first when resuming work. The blueprint is `README.md`.

## Repo

- Remote: https://github.com/kopyolmao/Salon-Reservation-System (private, branch `main`)
- Framework: CodeIgniter 4.7.4, PHP 8.2.12
- Local DB: MariaDB 10.4.32 (XAMPP), database `salon_db`, charset `utf8mb4`, collation `utf8mb4_unicode_ci`
- Local MySQL: `C:\xampp\mysql\bin\mysqld.exe --standalone` (not a Windows service)
- App URL under `php spark serve`: `http://localhost:8080/`

## Current status

Phases 1-3, the UI redesign, reservation lifecycle hardening, and the Foundation phase are done. Gmail API notifications are not started.

### Phase 1 - database (done)

Migrations in `app/Database/Migrations/`:

| File | Table |
| --- | --- |
| `2026-11-09-000001_CreateUsers.php` | `users` |
| `2026-11-09-000002_CreateServices.php` | `services` |
| `2026-11-09-000003_CreateStylistSkills.php` | `stylist_skills` (composite PK) |
| `2026-11-09-000004_CreateStylistSchedules.php` | `stylist_schedules` |
| `2026-11-09-000005_CreateTimeOffRequests.php` | `time_off_requests` |
| `2026-11-09-000006_CreateAppointments.php` | `appointments` |
| `2026-11-09-000007_CreateTransactions.php` | `transactions` |

Seeder: `app/Database/Seeds/InitialSystemSeeder.php`.

- Admin: `admin@salon.test` / `ChangeMe123!` (override with `seed.adminEmail` / `seed.adminPassword` in `.env`).
- `app/Config/Database.php` collation changed to `utf8mb4_unicode_ci`.

### Phase 2 - auth and RBAC (done)

- `app/Models/UserModel.php`
- `app/Controllers/Auth/LoginController.php` - login, logout, session regenerate
- `app/Controllers/Auth/RegisterController.php` - customer self-registration only
- `app/Filters/AuthFilter.php` - requires `session('user_id')`
- `app/Filters/RoleFilter.php` - usage: `['filter' => 'role:superadmin,manager']`
- `app/Controllers/Dashboard.php`
- `app/Controllers/Home.php` - renders `README.md` in `<pre>` at `/`
- Views: `app/Views/layouts/main.php`, `home.php`, `auth/login.php`, `auth/register.php`, `dashboard.php`
- `app/Config/Routes.php` - login, register, logout, dashboard
- `app/Config/Filters.php` - `auth` / `role` aliases, CSRF enabled globally
- `app/Controllers/BaseController.php` - loads `form` and `url` helpers
- UI: Bootstrap 5.3 via CDN. No build step. (Replaced by the custom stylesheet in the UI redesign below.)

Session keys: `user_id`, `user_name`, `role`.

### Phase 3 - availability and booking (done)

- Models: `ServiceModel`, `StylistSkillModel`, `StylistScheduleModel`, `AppointmentModel`, `TransactionModel`
- `app/Services/BookingService.php`:
  - `availableStylists()` filters active service, stylist skill, weekday schedule, approved leave, active appointments, and returns every stylist free for the full duration at an exact minute
  - `bookAt()` assigns the first free stylist, retrying the next one if the slot is taken between check and lock
  - overlap rule `start < existing.end AND end > existing.start`
  - `book()` locks the stylist schedule row and appointment rows with `FOR UPDATE`, rechecks, then inserts `pending_payment` appointment + `unpaid` transaction hold (20% deposit)
- `app/Controllers/Customer/BookingController.php` - service list, slot view, create, confirmation
- Views: `app/Views/booking/index.php`, `show.php`, `confirmation.php`
- Routes: `GET /book`, `GET /book/{id}`, `POST /book`, `GET /book/confirmation/{id}` with `auth` + `role:customer`
- Tests: `tests/database/BookingServiceTest.php` (written, not run)
- Past dates and past times on today are rejected.

## UI redesign (LUMÉ reference, done)

Reference: `C:\Users\Xeno\Downloads\Sky\Salon` (fake demo). Only the visual language was reused; every number, list and status now comes from the database. Fluid-cursor JS/CSS and the fake "No Show"/grace-period states were dropped.

- `public/assets/css/app.css` - reference stylesheet plus app additions (auth cards, slot grid, detail grid, pagination, alerts)
- `public/assets/js/app.js` - toast auto-hide, mobile sidebar toggle, status-filter auto-submit
- `app/Views/layouts/main.php` - sidebar/topbar, role-aware nav, guest layout
- `app/Views/dashboard.php` - real today counts, deposits, today's schedule, top services
- `app/Views/appointments/index.php` - filterable table, status transition actions
- `app/Controllers/Appointments.php` - list + `updateStatus` (validated transitions, role-scoped)
- `app/Controllers/ServiceCatalog.php`, `Clients.php`, `Staff.php` + views - real catalog/client/team lists
- `app/Views/booking/*`, `auth/*`, `home.php` - restyled on real data
- `app/Config/App.php` - timezone `Asia/Manila`
- Seeder adds demo data: 2 stylists (`maria@`, `ana@salon.test`), 1 customer (`customer@salon.test`), 5 services, schedules, skills, 2 appointments (`BKDEMO0001` confirmed, `BKDEMO0002` pending)
- New routes: `/appointments`, `/appointments/{id}/status` (POST), `/services`, `/clients`, `/staff`, `/readme`

Allowed status transitions: `pending_payment -> cancelled`, `confirmed -> in_progress | cancelled`, `in_progress -> completed`. Stylists may only move their own appointments and cannot cancel. PayMongo payments were added in the customer-portal phase below.

Appointment list is capped at 50 rows with no pager (query-builder `paginate()` does not exist in CI4 4.7; use the model pager if a pager is needed later).

## Setup / verify

```bash
composer install                 # still pending, see Known issues
php spark migrate
php spark db:seed InitialSystemSeeder
php spark serve
```

Verify login: `admin@salon.test` / `ChangeMe123!` -> `/dashboard`.

## Phase 4 - Customer portal and deposit payments

Implemented:

- Customer ownership is enforced server-side. `BookingService::findOwned()` / `cancelOwned()` scope every customer query by `customer_id` from the session; a foreign appointment or payment id returns 404. Customer dashboards, `/appointments`, `/payments/{id}`, checkout and cancel all use it.
- Customers get their own dashboard (`app/Views/customer/dashboard.php`): greeting, next appointment, outstanding deposits, recent bookings, one Book Appointment action. Staff dashboard is unchanged.
- Customer navigation is Dashboard, My Bookings, Book Appointment. The topbar shows avatar, name, role and a visible **Log out** button. `BaseController` sends `no-store` headers so Back cannot reopen a logged-out page.
- `/appointments` serves both roles: customers see no CLIENT column and only state-eligible actions (Pay Deposit when unpaid, Details, Cancel when pending/confirmed and not past).
- Dedicated payment page `/payments/{id}` shows reference, service, stylist, date/time, total, 20% deposit, deposit due, remaining balance and payment status.
- PayMongo Checkout Sessions (`App\Services\PayMongoService`) with the secret key from `.env` (`paymongo.secretKey`, `sk_test_...`). Amount is computed server-side from `transactions.deposit_amount`; no amount comes from the browser. An existing session is reused and verified before a new one is created, so duplicate requests cannot double-charge.
- Payment is confirmed by reading the checkout session back from PayMongo (`verifySession`), never by trusting the success URL. On confirmation the transaction becomes `deposit_paid` and the appointment becomes `confirmed`.
- 15-minute hold: superseded by Phase 5 below (`ReservationService::expireDueHolds()`); the old `created_at`-based cancellation is gone.
- Migration `2026-11-11-000001_AddCheckoutSessionToTransactions` adds `transactions.paymongo_checkout_session_id`.

Do not build Gmail yet. Phase 6 is notifications.

## Phase 5 - Reservation lifecycle hardening (done)

One authority for state: `app/Services/ReservationService.php`. Controllers and views never invent transitions.

### Schema (`2026-11-11-000002_HardenReservationLifecycle`)

- `appointments`: `payment_expires_at`, `confirmed_at`, `cancelled_at`, `expired_at`, `completed_at`; status enum gains `expired`; index `(status, payment_expires_at)`.
- `transactions.payment_status`: `unpaid`, `checkout_pending`, `deposit_paid`, `fully_paid`, `payment_failed`, `expired`, `refund_pending`, `partially_refunded`, `refunded`.
- `payment_events`: provider webhook log, `event_id` unique (dedupe).
- `payment_attempts`: one row per checkout session, `checkout_session_id` unique, kept for audit.
- Rollback (`php spark migrate:rollback`) converts `expired` rows to `cancelled` and drops the audit tables.

### Appointment states and transitions

```
pending_payment --(verified deposit)--> confirmed
pending_payment --(deadline + unpaid)--> expired
pending_payment --(customer cancel)----> cancelled
confirmed       --(stylist starts)-----> in_progress
confirmed       --(cancel)-------------> cancelled
in_progress     --(stylist finishes)---> completed
expired         --(late paid, slot free)-> confirmed   (markDepositPaid only)
```

`ReservationService::TRANSITIONS` rejects everything else, including staff confirming an unpaid booking. `markDepositPaid()` is the only path to `confirmed`.

### Expiration

- Deadline is the explicit `appointments.payment_expires_at`, set at booking time to `now + 15 min`.
- `expireDueHolds(bool $reconcile)` only touches `pending_payment` rows whose deadline passed, rechecks the row under `FOR UPDATE`, and never expires a row whose transaction is `deposit_paid`/`fully_paid`.
- With `$reconcile = false` (page requests) rows that already have a checkout session are skipped and left to the command.
- With `$reconcile = true` the session is read back from PayMongo first. Paid → `markDepositPaid()`; provider unreachable → slot kept, logged, retried next run.
- Late payment: slot free → `reconfirmed`; slot reassigned → transaction `refund_pending`, appointment stays `expired`, customer told the salon will contact them.

### Background command

```bash
php spark bookings:expire-pending                # reconcile + expire
php spark bookings:expire-pending --no-reconcile # offline, skip PayMongo lookups
```

Output: `Expired: N  Reconciled payments: N  Kept for retry: N`. Safe to repeat; already-expired rows are not candidates.

Scheduler setup (production):

- Linux cron: `* * * * * cd /path/to/app && php spark bookings:expire-pending >> writable/logs/expire.log 2>&1`
- Windows Task Scheduler: action `C:\xampp\php\php.exe`, argument `spark bookings:expire-pending`, start in the project root, repeat every 5 minutes.
- Local development: run it manually, or leave the lazy pass (dashboard, appointments, payment page) to release holds that have no checkout session.

### PayMongo webhook

- `POST api/webhooks/paymongo`, CSRF-exempt (`app/Config/Filters.php`), no session required.
- Signature: HMAC-SHA256 over `timestamp.body` from the `Paymongo-Signature` header (`t=..,te=..,li=..`). Missing `paymongo.webhookSecret` → `503`; bad signature → `400`.
- Dedupe on `payment_events.event_id`; the row is deleted if processing throws so a provider retry can succeed.
- Never trusts the event body: the checkout session is re-read via `verifySession()`, amount and currency are compared with `transactions.deposit_amount`, then `markDepositPaid()` runs in one transaction.
- Unsupported event types are acknowledged and ignored; unmatched events are logged and acknowledged.

### Config

```dotenv
paymongo.secretKey    = sk_test_...
paymongo.webhookSecret = whsec_...
```

The return URL (`/payments/{id}/return`) only triggers reconciliation; arriving there never confirms a payment by itself.

### Tests

`phpunit.dist.xml` points the test group at a separate MySQL database, `salon_db_test`:

```bash
"C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS salon_db_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php vendor\bin\phpunit --no-coverage
```

`tests/database/ReservationLifecycleTest.php` (14 tests) covers expiry, paid rows surviving expiry, delayed notification, late reconfirm, reassigned-slot refund, cancellation refund, invalid transitions, double booking, `in_progress` blocking, lazy skip, idempotent payment, duplicate event key and webhook signatures. Test classes set `protected $namespace = 'App'` so the app migrations run in the test DB. Full suite: 39 tests, 81 assertions, ~14 minutes (migrations refresh per class).

### Still open

1. A real test-card checkout has not been completed; `markDepositPaid()` is covered by tests and DB simulation only.
2. Live webhook delivery needs a public URL (signature and handling tested locally).
3. Refunds are recorded as `refund_pending`; the PayMongo refund API call is manual.
4. `no_show` is not implemented; attendance policy is undecided.

## Phase 6 - Foundation: email verification and audit (done)

### Schema (`2026-11-13-000001_AddEmailVerificationAndAudit`)

- `users.email_verified_at` (`DATETIME NULL`). The migration backfills existing accounts as verified; only new registrations start unverified.
- `email_verifications`: one row per code (`user_id`, `email`, `code_hash`, `attempts`, `expires_at`, `consumed_at`, `ip_address`, `created_at`).
- `audit_logs`: `actor_id` (nullable, `SET NULL`), `action`, `entity_type`, `entity_id`, `meta` JSON text, `ip_address`, `created_at`.

Run `php spark migrate` after pulling this change.

### Verification rules (`App\Services\VerificationService`)

| Rule | Enforced |
| --- | --- |
| Code format | 6 digits from `random_int`, stored as `password_hash` |
| Expiry | 5 minutes |
| Incorrect attempts | 5 per code; then the code is consumed |
| Resend cooldown | 60 seconds |
| Account request limit | 5 codes per 25 minutes |
| IP request limit | 20 codes per 25 minutes |
| New code | Invalidates every previous unused code |
| Email correction | Replaces the address only while unverified, invalidates the old code, and counts toward the same limits |
| Delivery failure | The unsent row is deleted, so a transport failure does not consume a request |

`VerificationController` serves `GET/POST /verify-email`, `POST /verify-email/resend`, and `POST /verify-email/change`. Registration signs the customer in, sends the first code, and redirects to `/verify-email`. Login sends unverified customers there too. The `verified` filter reads `users.email_verified_at` from the database (not the session) and protects all booking, cancellation, and payment routes.

Local development logs the code only when `CI_ENVIRONMENT=development`, as a fallback when mail is not configured. Production requires SMTP settings in `.env`; see the EMAIL block in `env`.

### Audit

`App\Services\AuditService::record()` writes actor, action, entity, JSON metadata, IP, and timestamp. An audit failure is logged and never rolls back the action it describes. Wired actions:

- `account.registered`, `account.email_verified`, `account.email_changed`
- `auth.login`, `auth.logout`
- `appointment.created`, `appointment.cancelled`, `appointment.status_changed`, `appointment.expired`
- `payment.deposit_recorded`, `payment.failed`, `payment.refund_pending`

### Tests

`tests/database/EmailVerificationTest.php` covers hashed storage, successful verification, expiry, the 5-attempt limit, resend cooldown, account and IP request limits, email-correction invalidation, and audit writes. `tests/feature/VerifiedBookingAccessTest.php` proves an unverified customer is redirected from `/book` while a verified customer reaches it.

### Still open

1. Real email delivery is untested; configure SMTP or the future Gmail API credentials first.
2. Gmail API sending, notifications, and retries belong to the notifications phase.
3. The role/permission matrix (admin, owner, manager) is still awaiting a decision; existing server-side role filters are unchanged.

## Remaining phases (from README)

6. Gmail API notifications.
7. Staff/manager/receptionist workflows and reports.
8. Further integration tests: booking races, time-off coverage, webhook replay, cancellation/refund boundaries.

## Known issues / risks

- `composer.lock` should be committed.
- Online payment needs `paymongo.secretKey` in `.env` (test key starts with `sk_test_`) and `paymongo.webhookSecret` (starts with `whsec_`) for the webhook. Without the secret key the payment page explains that online payment is unavailable; the hold still expires on schedule.
- Local MariaDB is 10.4.32; README targets 10.5+.
- Default admin password is a placeholder. Change before any deployment.
- `app.baseURL` is auto-detected from the request in `Config\App::__construct()` (works at `php spark serve` root and in a XAMPP subdirectory). Set `app.baseURL` in `.env` behind a proxy.
- CSRF is global; `api/webhooks/paymongo` is the only exception because PayMongo authenticates with its signature. Any future API/webhook route must be added to `$globals['before']['csrf']['except']`.
- `LICENSE` is GPL-3.0 (came from the remote repo); `composer.json` was updated to `GPL-3.0-only`.
- `welcome_message.php` was deleted; `/` now shows the README.
- Demo seed data exists only after `php spark db:seed InitialSystemSeeder`; a fresh database shows empty service/staff lists.
