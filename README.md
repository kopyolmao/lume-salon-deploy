# Salon Reservation & Management System (CodeIgniter 4)

Enterprise-oriented salon scheduling and booking platform built with CodeIgniter 4. It supports role-based workforce management, skill-aware appointment scheduling, conditional time-off workflows, PayMongo deposits and refunds, and transactional email through the Gmail API.

This README is the implementation blueprint. It documents the intended architecture and business rules; verify integrations and operational behavior against the running application as implementation progresses.

## System overview

The platform helps salon teams manage services, staff schedules, appointments, payments, time-off requests, and customer communications. Booking availability is based on stylist skills and working hours, approved time off, and existing appointments. Payment holds expire if a customer does not complete the deposit within 15 minutes.

### Technology stack

- PHP 8.2+ with strict typing
- CodeIgniter 4.4+
- MySQL 8.0+ or MariaDB 10.5+, InnoDB, foreign keys, `utf8mb4_unicode_ci`
- PayMongo API for payment intents, deposits, webhooks, and refunds
- Google API Client (`google/apiclient:^2.15`) and Gmail API for transactional email
- CodeIgniter view layouts, vanilla JavaScript / Fetch API, Tailwind CSS or Bootstrap 5, and FullCalendar.js

## Roles and access

Authorization must be enforced at both controller and filter boundaries, including through `App\Filters\RoleFilter`.

| Role | Access | Responsibilities |
| --- | --- | --- |
| Owner / Super Admin | Absolute | Financial analytics, system settings, global staff management, permission overrides |
| Salon Manager | Elevated | Service catalog, schedule overrides, walk-in dispatch, time-off approvals |
| Stylist / Staff | Dedicated portal | Own schedule, assigned customer history, time-off declarations |
| Receptionist | Operational | Walk-ins, front-desk bookings, check-in/out, balance settlement |
| Customer | Public portal | Profile, service and stylist selection, deposits, cancellations, service history |

## Database schema blueprint

Versioned migrations run with `php spark migrate` and must create the following entities and constraints. Use InnoDB, foreign keys, and `utf8mb4_unicode_ci` throughout.

### `users` — RBAC and profiles

| Column | Type / rule |
| --- | --- |
| `id` | `BIGINT UNSIGNED`, auto-increment primary key |
| `first_name`, `last_name` | `VARCHAR(100) NOT NULL` |
| `email` | `VARCHAR(191) NOT NULL UNIQUE` |
| `phone` | `VARCHAR(30) NOT NULL` |
| `password_hash` | `VARCHAR(255) NOT NULL`; store a password hash, never a plaintext password |
| `role` | `ENUM('superadmin','manager','stylist','receptionist','customer')`, default `customer` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |
| `created_at`, `updated_at` | Nullable `DATETIME` |
| Index | `(role, is_active)` |

### `services` — service catalog

`id INT UNSIGNED` primary key; `name VARCHAR(150) NOT NULL`; `slug VARCHAR(150) NOT NULL UNIQUE`; nullable `description TEXT`; `duration_minutes INT UNSIGNED NOT NULL`; `price DECIMAL(10,2) NOT NULL`; `is_active TINYINT(1) NOT NULL DEFAULT 1`; nullable `created_at` and `updated_at`.

### `stylist_skills` — service qualifications

Composite primary key `(stylist_id, service_id)`. `stylist_id BIGINT UNSIGNED` references `users(id)` with `ON DELETE CASCADE`; `service_id INT UNSIGNED` references `services(id)` with `ON DELETE CASCADE`.

### `stylist_schedules` — weekly working roster

`id BIGINT UNSIGNED` primary key; `stylist_id BIGINT UNSIGNED` references `users(id)` with `ON DELETE CASCADE`; `day_of_week TINYINT UNSIGNED` where Sunday is 0 and Saturday is 6; `start_time TIME NOT NULL`; `end_time TIME NOT NULL`; `is_working_day TINYINT(1) NOT NULL DEFAULT 1`; unique key `(stylist_id, day_of_week)`.

### `time_off_requests` — leave declarations and approvals

`id BIGINT UNSIGNED` primary key; `stylist_id BIGINT UNSIGNED` references `users(id)` with `ON DELETE CASCADE`; `start_date DATE NOT NULL`; `end_date DATE NOT NULL`; nullable `reason VARCHAR(255)`; `status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'`; nullable `approved_by BIGINT UNSIGNED` references `users(id)` with `ON DELETE SET NULL`; nullable timestamps.

### `stylist_blocks` — time-specific unavailability

`id BIGINT UNSIGNED` primary key; `stylist_id BIGINT UNSIGNED` references `users(id)` with `ON DELETE CASCADE`; `block_date DATE NOT NULL`; `start_time TIME NOT NULL`; `end_time TIME NOT NULL`; nullable `reason VARCHAR(255)` and `created_by BIGINT UNSIGNED`; nullable timestamps; index `(stylist_id, block_date)`. A block removes those minutes from availability and rejects overlapping bookings, reschedules, and reassignments.

### `appointments` — bookings

`id BIGINT UNSIGNED` primary key; unique `reference_number VARCHAR(32) NOT NULL`; `customer_id` and `stylist_id` are `BIGINT UNSIGNED` user references; `service_id INT UNSIGNED` references `services(id)`; `appointment_date DATE NOT NULL`; `start_time TIME NOT NULL`; `end_time TIME NOT NULL`; `status ENUM('pending_payment','confirmed','in_progress','completed','cancelled','expired','no_show') NOT NULL DEFAULT 'pending_payment'`; `is_overtime TINYINT(1) NOT NULL DEFAULT 0`; nullable `payment_expires_at`, `started_at`, `completed_at`, `cancelled_at`, `expired_at`, and timestamps; index `(appointment_date, stylist_id)`. The customer foreign key uses `ON DELETE CASCADE`; stylist and service foreign keys use `ON DELETE RESTRICT`.

### `transactions` — payment and PayMongo audit data

`id BIGINT UNSIGNED` primary key; `appointment_id BIGINT UNSIGNED NOT NULL` references `appointments(id)` with `ON DELETE CASCADE`; `total_amount DECIMAL(10,2) NOT NULL`; `deposit_percentage DECIMAL(5,2) NOT NULL DEFAULT 20.00`; `deposit_amount DECIMAL(10,2) NOT NULL`; `remaining_balance DECIMAL(10,2) NOT NULL`; nullable `paymongo_payment_intent_id VARCHAR(100)`, `paymongo_payment_id VARCHAR(100)`, `paymongo_refund_id VARCHAR(100)`, `payment_method VARCHAR(50)`, `paid_at DATETIME`, `balance_paid_at DATETIME`, `balance_method VARCHAR(30)`, and `balance_collected_by BIGINT UNSIGNED`; `payment_status ENUM('unpaid','deposit_paid','fully_paid','refunded') NOT NULL DEFAULT 'unpaid'`; nullable timestamps. Staff record the in-studio balance; the row then becomes `fully_paid` and `remaining_balance` becomes 0.

### `reminders` — idempotent reminder claims

`id BIGINT UNSIGNED` primary key; `appointment_id BIGINT UNSIGNED` references `appointments(id)` with `ON DELETE CASCADE`; `kind ENUM('24h','1h','start')`; nullable `sent_at` and timestamps; unique key `(appointment_id, kind)`. A failed send releases its claim so the next run retries.

### `password_resets` — account recovery

`id BIGINT UNSIGNED` primary key; `user_id BIGINT UNSIGNED` references `users(id)` with `ON DELETE CASCADE`; `email VARCHAR(190)`; unique `token_hash VARCHAR(64)` storing a SHA-256 digest; `expires_at DATETIME`; nullable `used_at`, `ip_address`, and timestamps.

## Booking and availability rules

### Dynamic slot generation (zero buffer)

1. Validate the selected active service and target date.
2. Find stylists mapped to the service in `stylist_skills`.
3. Keep only stylists scheduled to work on that weekday and without approved time off on the target date.
4. Generate consecutive candidate slots within each stylist's working hours. Slot length equals `services.duration_minutes`; no buffer is added.
5. Exclude slots that overlap active appointments. Two intervals overlap when `candidate.start < existing.end AND candidate.end > existing.start`.
6. Recheck availability inside a database transaction when booking. Lock the relevant rows with `SELECT ... FOR UPDATE` and create the appointment/payment hold atomically to prevent concurrent double-booking.

### Conditional time-off validation

Before a stylist can submit time off for a date, find their `pending_payment` and `confirmed` appointments for that date. If there are none, the request may be submitted with `pending` status. If there are bookings, each must have at least one alternative stylist who:

- is qualified for the booking's service;
- is different from the requesting stylist;
- is scheduled to work and not on approved leave that date; and
- has no overlapping active booking.

If any booking has no qualifying replacement, abort the operation with a rule violation: `Cannot request time off: Unassigned appointments exist without replacement coverage.` Finding a possible replacement does not automatically reassign a booking. A manager must manually approve reassignment before approving the time-off request.

## Appointment cancellation and refunds

Cancellation eligibility is evaluated by calendar date in the salon's configured timezone. Retrieve the appointment and its transaction before applying the rules.

- **At or after the start time:** reject the cancellation request. The slot has already been consumed.
- **Before the start time:** cancel the appointment and mark any captured deposit `refund_pending`. The 20% deposit is refunded to the original payment method when staff submit the PayMongo refund (`POST /refunds`, amount in centavos, `reason=requested_by_customer`). Only mark the transaction refunded after a successful response, and persist the refund ID.

Handle provider failures and retries idempotently; do not mark a refund complete merely because a request was sent.

## PayMongo integration lifecycle

1. Calculate the deposit from the configured percentage: `deposit = price * deposit_percentage / 100`; remaining balance is total price minus deposit.
2. Create a `pending_payment` appointment and payment intent within a transaction, reserving the slot for up to 15 minutes.
3. Verify PayMongo webhook signatures using the configured webhook secret and HMAC-SHA256 before processing events. Make webhook handling idempotent.
4. On `payment.paid`, record the provider payment ID, mark the transaction `deposit_paid`, confirm the appointment, and dispatch booking confirmation.
5. On `payment.failed`, release/cancel the reservation and record the failure outcome.
6. Run the expiry command every minute to release holds older than 15 minutes.

Webhook endpoint: `/api/webhooks/paymongo`. Never trust a client redirect as proof of payment.

## Gmail API notification pipeline

Use Google OAuth 2.0 credentials with offline refresh tokens stored in environment configuration. Build an RFC 2822 MIME message, then URL-safe base64 encode it for Gmail API transport:

```php
$rawMessage = rtrim(strtr(base64_encode($mimeEmailContent), '+/', '-_'), '=');
$service->users_messages->send(
    'me',
    new \Google_Service_Gmail_Message(['raw' => $rawMessage])
);
```

Notification events include:

- `BOOKING_CONFIRMED`: booking reference and invoice (PDF if implemented)
- `BOOKING_CANCELLED`: cancellation outcome and refund audit details
- `TIMEOFF_STATUS_CHANGED`: manager decision to the stylist

Email delivery failures must not undo a successful booking or payment; record failures and retry safely.

## Project structure

```text
project-root/
├── app/
│   ├── Commands/
│   │   └── ExpirePendingBookings.php
│   ├── Config/
│   │   ├── PayMongo.php
│   │   └── GoogleApi.php
│   ├── Controllers/
│   │   ├── Admin/
│   │   ├── Api/
│   │   │   └── PayMongoWebhook.php
│   │   ├── Auth/
│   │   ├── Customer/
│   │   └── Stylist/
│   ├── Database/
│   │   ├── Migrations/
│   │   └── Seeds/
│   ├── Filters/
│   │   ├── AuthFilter.php
│   │   └── RoleFilter.php
│   ├── Models/
│   │   ├── AppointmentModel.php
│   │   ├── ServiceModel.php
│   │   ├── StylistScheduleModel.php
│   │   ├── StylistSkillModel.php
│   │   ├── TimeOffRequestModel.php
│   │   └── TransactionModel.php
│   └── Services/
│       ├── BookingService.php
│       ├── GmailNotificationService.php
│       └── PayMongoService.php
├── public/
├── writable/
├── .env.example
├── composer.json
└── README.md
```

## Installation and setup

### 1. Install dependencies

```bash
git clone https://github.com/salon/reservation-system.git
cd reservation-system
composer install
```

### 2. Configure environment

```bash
cp env .env
```

Configure database credentials and provider secrets in `.env`:

> `.env` is committed intentionally for this school project, so it must contain test credentials only. Never add live PayMongo keys or real user data. Once a secret is pushed, removing it later does not erase git history.

```dotenv
database.default.hostname = localhost
database.default.database = salon_db
database.default.username = db_user
database.default.password = db_pass

paymongo.publicKey = pk_test_...
paymongo.secretKey = sk_test_...
paymongo.webhookSecret = whsec_...

gmail.clientId = ...
gmail.clientSecret = ...
gmail.refreshToken = ...
```

Use PayMongo test credentials during development. Keep production secrets out of source control and configure least-privilege access.

### 3. Migrate and seed

```bash
php spark migrate
php spark db:seed InitialSystemSeeder
```

### 4. Run locally

```bash
php spark serve
```

## Scheduled task

Run both booking jobs every minute:

```cron
* * * * * cd /path-to-project && php spark bookings:expire-pending >> /dev/null 2>&1
* * * * * cd /path-to-project && php spark bookings:send-reminders >> /dev/null 2>&1
```

## Security and operational requirements

- Enforce authentication, authorization, CSRF protection, validation, and safe output encoding on protected workflows.
- Store passwords using a secure password hashing API; never store plaintext passwords.
- Keep PayMongo and Google credentials in environment/secret storage, not in source control.
- Verify webhook signatures against the raw request body and reject invalid signatures.
- Use database transactions and constraints for booking, reassignment, payment, and refund state changes.
- Make webhook and provider operations idempotent; log auditable state transitions without exposing secrets or sensitive payment data.
- Restrict financial, staff-management, schedule-override, and approval operations by role.
- Use HTTPS in deployed environments and configure a salon timezone explicitly for date-bound rules.

## Recommended delivery phases

1. Create migrations, indexes, seed data, and database constraints.
2. Implement authentication, session handling, route protection, and RBAC filters.
3. Build service, skill, schedule, availability, and booking logic with concurrency tests.
4. Implement PayMongo intents, verified webhooks, 15-minute expiry, and refund lifecycle.
5. Add Gmail notifications and reliable event dispatch.
6. Build customer, stylist, receptionist, and manager workflows, dashboards, and reports.
7. Add integration tests for booking races, time-off replacement coverage, webhook replay, and cancellation/refund boundaries.

## License

Add an appropriate license file before distributing or publishing this project.
