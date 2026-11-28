# LUMÉ Beauty Studio — Software Requirements Specification

| | |
|---|---|
| Document version | 1.1 |
| Date | 2026-11-28 |
| System | Salon reservation system for LUMÉ Beauty Studio |
| Codebase | `Salon-Reservation-System` |
| Audience | Product owner, developers, testers, operators |

This SRS describes the system as built and the rules it must keep. Requirements marked **(deferred)** are intentionally out of the current scope; see §9.

---

## 1. Introduction

### 1.1 Purpose

Define the functional and non-functional requirements of the LUMÉ Beauty Studio reservation platform: a web application where customers reserve appointment slots in advance, pay a deposit online, and manage their bookings, while salon staff view schedules and advance reservation states.

### 1.2 General Scope

The purpose of the system is to let LUMÉ customers reserve one or more salon services in advance, pay the required 20% deposit online, and manage their reservations, while salon staff operate the schedule, appointments, clients, services, and team from one back office. The scope below defines what that purpose covers and excludes.

In scope:

- Customer self-registration, email verification, login, password reset, and profile management.
- Staff self-registration through a private tokenized link, email verification, owner approval of the requested role, and login only after approval.
- Public service catalog with duration and price; per-service add-ons appear only during authenticated booking.
- Multi-service visits: one or more sessions per reservation, each with its own date, time, and stylist, and one combined visit deposit.
- Customer-selected stylist or automatic assignment of the first free qualified stylist.
- Availability on a 15-minute start grid inside staff shifts, respecting existing bookings, approved leave, and time-specific blocks.
- 20% deposit payment through PayMongo with verified webhook, plus in-studio balance collection.
- Reservation lifecycle: hold, confirm, check-in, complete, cancel, expire, no-show, reschedule, and stylist reassignment.
- Staff and stylist views of appointments, clients, staff, services, availability, and dashboard summaries, with service and staff management for owners and managers.
- Appointment reminders at 24 hours, 1 hour, and the scheduled start when the scheduler runs.
- Audit logging of consequential actions.
- Responsive desktop, tablet, and phone layouts.

Out of scope: walk-ins, queue tickets, waitlists, recurring appointments, packages or nested services, guest checkout, automatic refunds, card-data storage, time-off request/approval screens, reports or analytics beyond dashboard summaries, client CRUD, multi-branch operation, multi-currency, multi-language, a native mobile app, and offline mode.

### 1.3 Definitions

| Term | Meaning |
|---|---|
| Slot | A start minute plus the service duration, assigned to one stylist |
| Hold | A `pending_payment` reservation whose slot is locked until `payment_expires_at` |
| Visit | A customer's set of one or more service sessions reserved together |
| Deposit | 20% of the combined service prices, required to confirm a visit |
| Balance | Visit total minus deposit, settled in studio |
| Stylist | User qualified for a service through `stylist_skills` and rostered through `stylist_schedules` |
| Studio time | `Asia/Manila`; all stored dates and times are studio-local |
| Active reservation | Status `pending_payment`, `confirmed`, or `in_progress`; blocks its slot |

### 1.4 References

- `BuildPhase.md` — implementation log, setup, and open items.
- `app/Config/Routes.php` — route table.
- `app/Services/ReservationService.php` — reservation state authority.
- `app/Services/BookingService.php` — availability and booking.
- `app/Services/VerificationService.php` — email verification codes.

---

## 2. Overall Description

### 2.1 Product perspective

A server-rendered PHP 8.2 application on CodeIgniter 4.7.4 with MySQL. It is a single-salon system: one studio, one service catalog, five roles, one timezone, one currency (PHP). Payments are delegated to PayMongo's hosted checkout; the system never stores card data.

### 2.2 User classes and roles

| Role | Description | Implemented capabilities |
|---|---|---|
| Guest | Not signed in | Landing page, login, registration |
| Customer | Self-registered account | Verify email, book, pay deposit, view own bookings, cancel own eligible bookings |
| Stylist | Service provider | View own appointments, search/filter them, move own `confirmed` → `in_progress` → `completed` |
| Receptionist | Front desk | View all appointments, update any appointment status, view clients, staff, services |
| Manager | Salon manager | Receptionist capabilities plus add/edit/deactivate services and add/deactivate/reactivate staff |
| Superadmin | Owner | Same as manager; displayed as "Owner" |

Customers can only reach their own appointments and payments. Every ownership check is enforced server-side, not by hiding UI.

### 2.3 Operating environment

- Web server: Apache/XAMPP in development; PHP 8.2.12.
- Database: MySQL, database `salon_db` (tests use `salon_db_test`).
- Browser: current evergreen desktop and mobile browsers; responsive layout down to 375px.
- External services: PayMongo (checkout + webhooks), Gmail SMTP for verification email (App Password in local `.env`, not committed).
- Timezone `Asia/Manila`; currency `PHP`.

### 2.4 Design constraints

- Reservations are advance-only. No walk-in, queue, or check-in flows.
- One or more services per visit; every service is scheduled as its own appointment session.
- Deposit is fixed at 20% of the combined visit total; amounts are calculated server-side only.
- Reservation state changes must go through `ReservationService`; controllers may not invent transitions.
- Paid transactions must never be expired or silently refunded.
- Every consequential action writes an audit record; audit failure must not roll back the action.
- Stylist availability derives from skills, weekly schedule, approved time off, and existing active reservations.

### 2.5 Assumptions

- The salon operates one location.
- Customers book for themselves only.
- Customer names are not unique identifiers; the email address identifies the account. Two clients may share a name.
- Stylists are provisioned by an owner or manager through Staff → Add staff, which creates the account, service skills, and weekly shifts.
- PayMongo credentials and webhook secret are supplied through environment configuration in production.

---

## 3. Functional Requirements

### 3.1 Accounts and sessions

| ID | Requirement |
|---|---|
| FR-A1 | The system shall let a guest register with first name, last name, email, mobile number, password, and password confirmation. |
| FR-A2 | The system shall require a unique, valid email and a password of at least 8 characters. |
| FR-A3 | The system shall assign the `customer` role to every self-registered account and hash passwords with `PASSWORD_DEFAULT`. |
| FR-A4 | The system shall authenticate by email and password and regenerate the session ID on login and registration. |
| FR-A5 | The system shall log out on request and destroy the session. |
| FR-A6 | The system shall keep unverified customers signed in but restrict them to the verification page until the email is verified. |
| FR-A7 | The system shall audit `account.registered`, `auth.login`, `auth.logout`, `account.email_verified`, and `account.email_changed`. |

### 3.2 Email verification

| ID | Requirement |
|---|---|
| FR-V1 | The system shall email a 6-digit verification code after registration. |
| FR-V2 | The code shall expire 5 minutes after issue. |
| FR-V3 | The code shall be stored only as a password hash and shall be single-use. |
| FR-V4 | The system shall allow at most 5 verification attempts per code. |
| FR-V5 | The system shall enforce a 60-second cooldown between resend requests. |
| FR-V6 | The system shall allow at most 5 code requests per account and 20 per IP address in any 25-minute window. |
| FR-V7 | Issuing a new code shall invalidate every previous unconsumed code for that account. |
| FR-V8 | While unverified, a customer may correct the email address; corrections count toward the same request limits. |
| FR-V9 | Booking and payment routes shall be blocked until `email_verified_at` is set. |
| FR-V10 | Accounts created before verification existed shall be treated as verified. |
| FR-V11 | In development only, the code may be written to the application log when mail transport is unavailable. |

### 3.3 Service catalog

| ID | Requirement |
|---|---|
| FR-S1 | The system shall list active services with name, duration, price, and required deposit. |
| FR-S2 | The system shall reject booking requests for inactive services. |
| FR-S3 | Manager and superadmin shall add, edit, deactivate, and reactivate services; other staff roles shall view the catalog only. |
| FR-S4 | Service deactivation shall hide the service from booking while preserving historical appointments; services shall not be hard-deleted. |
| FR-S5 | Manager and superadmin shall add a stylist with name, unique email, mobile number, temporary password, at least one active service, at least one working day, and a shift whose end is after its start. |
| FR-S6 | Staff deactivation shall preserve the account and appointment history, block sign-in and new bookings, and be reversible; staff shall not be hard-deleted. |
| FR-S7 | The system shall offer optional add-ons attached to one service; each selected add-on adds its duration and price to that session and is recorded on the appointment. |

### 3.4 Booking and availability

| ID | Requirement |
|---|---|
| FR-B1 | A verified customer shall choose one or more services and choose a date and start time for each service session. |
| FR-B2 | The system shall compute each session's end time as its start time plus the selected service duration. |
| FR-B3 | A stylist shall be available only if: the stylist is active, qualified for the service, rostered on that weekday, not on approved leave, and the whole service fits inside the shift. |
| FR-B4 | A stylist shall be unavailable if any active reservation overlaps `[start, end)`. Adjacent times (`end == next start`) are allowed. |
| FR-B5 | The system shall assign the first available stylist in name order. |
| FR-B6 | If the chosen stylist is taken between availability check and booking lock, the system shall try the next available stylist. |
| FR-B7 | Booking shall atomically create one visit, a `pending_payment` appointment for every selected service, and one shared `unpaid` transaction with the combined total, 20% deposit, and remaining balance. |
| FR-B8 | Booking shall set the same `payment_expires_at = now + 15 minutes` on every session in the visit. |
| FR-B9 | Booking shall generate unique references for the visit and each appointment session. |
| FR-B10 | Start times for today that have already passed shall not be offered. |
| FR-B11 | The system shall audit each `appointment.created` and the containing `visit.created`. |
| FR-B12 | Dates with no free start time and times that are past, taken, or too short for the whole service shall be disabled and visibly grayed out; the page shall select the first available date by default. |
| FR-B13 | With JavaScript enabled, choosing a date shall fetch and replace only the time panel, the selected date state, and the summary date without reloading the page; the same links shall fall back to a full page load without JavaScript. |

### 3.5 Payments

| ID | Requirement |
|---|---|
| FR-P1 | The payment page shall show every service session, the combined total, required deposit, remaining balance, status, and shared deadline. |
| FR-P2 | Checkout shall be created server-side with the deposit amount; the client shall not submit amounts. |
| FR-P3 | Payment shall use PayMongo hosted checkout for card and e-wallet methods. |
| FR-P4 | The system shall accept a payment only after verifying the webhook signature. |
| FR-P5 | The system shall verify that paid amount equals the deposit and the currency is `PHP` before confirming. |
| FR-P6 | Payment processing shall be idempotent: duplicate events and repeated reconciliation shall not double-confirm or double-record. |
| FR-P7 | A verified deposit shall confirm every session in the visit, set `confirmed_at`, clear `payment_expires_at`, and mark the shared transaction `deposit_paid`. |
| FR-P8 | A paid transaction shall never be expired, even if the deadline passed. |
| FR-P9 | Payment received after the visit hold expired shall be recorded; the visit shall only be reconfirmed if every session is still in the future and available, otherwise the shared transaction shall become `refund_pending` and no session shall be confirmed. |
| FR-P10 | The system shall audit `payment.deposit_recorded`, `payment.failed`, and `payment.refund_pending`. |
| FR-P11 | Refunds shall be executed manually by the salon; the system only flags `refund_pending`. |

### 3.6 Reservation lifecycle

| ID | Requirement |
|---|---|
| FR-L1 | Appointment states shall be exactly: `pending_payment`, `confirmed`, `in_progress`, `completed`, `cancelled`, `expired`, `no_show`. |
| FR-L2 | Allowed transitions shall be: `pending_payment → cancelled │ expired`; `confirmed → in_progress │ cancelled`; `in_progress → completed`; automatic close `confirmed → no_show`; all other transitions rejected. |
| FR-L3 | `markDepositPaid` shall be the only path to `confirmed`. |
| FR-L4 | Unpaid holds shall expire when `payment_expires_at` passes; expiry shall release the slot and mark the transaction `expired`. |
| FR-L5 | Expiry processing on page requests shall skip rows with an open PayMongo checkout session; the scheduled command shall reconcile those rows before releasing them. |
| FR-L6 | A customer may cancel only their own `pending_payment` or `confirmed` reservation, and only before the appointment date. |
| FR-L7 | Cancelling a paid reservation shall set the transaction to `refund_pending`. |
| FR-L8 | Active reservations (`pending_payment`, `confirmed`, `in_progress`) shall block their slot; `completed`, `cancelled`, `expired`, and `no_show` shall not. |
| FR-L9 | A checked-in (`in_progress`) reservation whose end time has passed shall be completed automatically. A `confirmed` reservation whose end time passed without check-in shall become `no_show` automatically. Neither automatic close may set `completed_at` on a no-show. |
| FR-L10 | Every state change shall be audited with `appointment.status_changed`, `appointment.cancelled`, or `appointment.expired`. |
| FR-L11 | Check-in shall be allowed only from the scheduled start time until before the scheduled end time; completion shall be allowed only from the scheduled end time onward. |
| FR-L12 | Check-in shall record `started_at`, completion shall record `completed_at`, and the appointment list shall show the actual start time and elapsed duration once available. |

### 3.7 Staff operations

| ID | Requirement |
|---|---|
| FR-O1 | Staff dashboard shall show today's appointment count, confirmed count, pending count, deposits collected today, today's schedule (up to 6), and top services by booking count. |
| FR-O2 | The appointment list shall support text search over customer name, email, and service name, plus status filter, capped at 50 rows. |
| FR-O3 | Stylists shall see only their own appointments. |
| FR-O4 | Staff shall update appointment status through `ReservationService`; clients shall not receive a status-change form. |
| FR-O5 | A stylist may only update their own appointments and only to `in_progress` or `completed`. |
| FR-O6 | Receptionist, manager, and superadmin may update any appointment within allowed transitions, including check-in and completion on behalf of the assigned stylist, subject to the scheduled timing rules. |
| FR-O7 | The clients list shall be read-only and restricted to receptionist, manager, and superadmin; the services list shall include stylists, and the staff list shall exclude stylists; management controls on services and staff shall be limited to manager and superadmin, including staff deactivate/reactivate. |

### 3.8 Customer self-service

| ID | Requirement |
|---|---|
| FR-C1 | A customer dashboard shall show the next upcoming appointment, deposits due, and the 5 most recent bookings. |
| FR-C2 | "My Bookings" shall list only the signed-in customer's reservations. |
| FR-C3 | Payment and confirmation pages shall be reachable only by the owning customer; another customer's payment ID returns 404 and another customer's confirmation redirects away without exposing data. |
| FR-C4 | The customer shall see a verification banner until the email is verified. |

### 3.9 Audit

| ID | Requirement |
|---|---|
| FR-U1 | The system shall store actor, action, entity type, entity ID, metadata, IP address, and timestamp for audited actions. |
| FR-U2 | Audit writes shall never roll back or block the business action; failures shall be logged. |

### 3.10 Notifications

| ID | Requirement |
|---|---|
| FR-N1 | The only outbound email currently required is the verification code. Booking, payment, reminder, and cancellation emails are **(deferred)**. |

---

## 4. Business Rules

| ID | Rule |
|---|---|
| BR-1 | Advance reservations only; no walk-ins or same-visit queueing. |
| BR-2 | A visit contains one or more service sessions; each session has its own date, time, stylist, and appointment status. |
| BR-3 | One 20% deposit is calculated on the combined visit total; the remaining balance is paid in studio. |
| BR-4 | A slot is held for 15 minutes from booking creation. Architecture target is 15 + 2 grace minutes; grace is not implemented. |
| BR-5 | Paid reservations are never expired automatically. |
| BR-6 | Cancelled or late paid deposits become `refund_pending`; no automatic refunds. |
| BR-7 | The system assigns stylists; customers choose time, not stylist. |
| BR-8 | Start times are offered on a 15-minute grid, but the whole service must fit the stylist's shift. |
| BR-9 | Studio time is `Asia/Manila` for all dates, times, and deadlines. |
| BR-10 | Staff self-register only through a private invite link, verify their email, and stay inactive until the owner approves the requested role. Public registration always creates customers. |
| BR-11 | Service and staff data changes are not exposed in the UI; list pages are read-only. |

---

## 5. Non-Functional Requirements

### 5.1 Security

| ID | Requirement |
|---|---|
| NFR-SEC1 | All state-changing web forms shall be CSRF-protected. |
| NFR-SEC2 | The PayMongo webhook shall be exempt from session and CSRF checks and authenticated by HMAC signature. |
| NFR-SEC3 | Passwords and verification codes shall be stored as hashes, never plaintext. |
| NFR-SEC4 | Authorization shall be enforced by route filters (`auth`, `role:*`, `verified`) plus ownership checks in queries. |
| NFR-SEC5 | Verification rate limits shall be enforced server-side per account and per IP. |
| NFR-SEC6 | Payment amounts and currency shall be validated against server-calculated values. |
| NFR-SEC7 | The application shall never handle or store card details. |

### 5.2 Reliability and data integrity

| ID | Requirement |
|---|---|
| NFR-R1 | Booking, payment reconciliation, and expiry shall be transactional; partial writes are not acceptable. |
| NFR-R2 | Slot conflicts shall be resolved with row locks (`FOR UPDATE`) and rechecked before insert. |
| NFR-R3 | Webhook handling shall be idempotent via payment state and a unique `payment_events.event_id`. |
| NFR-R4 | Audit failure shall be logged without undoing the audited action. |

### 5.3 Usability and accessibility

| ID | Requirement |
|---|---|
| NFR-U1 | Primary flows shall be usable on a 375px viewport and with keyboard only. |
| NFR-U2 | Status shall never be conveyed by color alone; each pill carries a text label. |
| NFR-U3 | Times shall be labeled as studio time where confusion is possible. |
| NFR-U4 | Destructive actions (cancel) shall state their consequence before submission. |

### 5.4 Performance (targets, not measured)

| ID | Requirement |
|---|---|
| NFR-P1 | Page responses should stay under 2 seconds on the salon's local network. |
| NFR-P2 | Availability queries should stay indexed by date and stylist; appointments list is capped at 50 rows. |

### 5.5 Maintainability

| ID | Requirement |
|---|---|
| NFR-M1 | Reservation rules shall live in `ReservationService`; booking rules in `BookingService`. |
| NFR-M2 | Controllers shall orchestrate, not encode domain rules. |
| NFR-M3 | Schema changes shall ship as migrations. |
| NFR-M4 | The project shall avoid dependencies that the framework or PHP standard library already provide. |

---

## 6. External Interfaces

### 6.1 PayMongo

- Outbound: create checkout sessions with server-calculated deposit amount (PHP).
- Inbound: `POST /api/webhooks/paymongo`, authenticated by `Paymongo-Signature` HMAC over timestamp and raw body.
- Return: customer returns to `GET /payments/{id}/return`, which reconciles the session before showing status.
- Idempotency: unique event IDs, paid-state short circuit, amount/currency checks.

### 6.2 Email

- Verification codes are sent through CodeIgniter's email service.
- Development uses Gmail SMTP with an App Password in the local `.env`; the App Password must never be committed or pushed.
- Production shall use authenticated SMTP supplied through server environment variables.
- Delivery failure surfaces as an error to the user and does not create an unverified account twice.

### 6.3 Browser

- Server-rendered HTML, one shared stylesheet, one small script for menu, filters, form-submit locking, and the topbar clock.
- No client-side framework or build step.

---

## 7. Data Requirements

| Table | Purpose | Key constraints |
|---|---|---|
| `users` | Accounts and roles | unique email; roles `superadmin`, `manager`, `receptionist`, `stylist`, `customer`; `email_verified_at` |
| `services` | Catalog | unique slug; duration and price drive booking and deposit |
| `stylist_skills` | Qualification | stylist × service |
| `stylist_schedules` | Weekly roster | stylist, weekday, shift start/end, working flag |
| `time_off_requests` | Leave | approved leave removes stylist for covered dates |
| `visits` | Customer booking groups | unique visit reference; customer |
| `appointments` | Service sessions in visits | unique reference; visit; status; date/time; `payment_expires_at`; lifecycle timestamps |
| `transactions` | Money per visit | visit; combined total, 20% deposit, balance, payment status, PayMongo IDs, paid_at |
| `payment_attempts` | Checkout sessions | unique session ID, amount, status |
| `payment_events` | Webhook log | unique `event_id` for idempotency |
| `email_verifications` | OTP codes | hashed code, attempts, expiry, consumed_at, IP |
| `audit_logs` | Action trail | actor, action, entity, metadata, IP, timestamp |

Retention: appointments, transactions, and audit logs are kept indefinitely for the salon's records. Verification rows are retained for rate-limit accounting.

---

## 8. Out of Scope (Current Release)

- Walk-ins, queue tickets, waitlists, and recurring appointments.
- Service packages and nested service/sub-service catalogs (add-ons are flat extras attached to one service).
- Guest checkout; booking and payment require a verified account.
- Automatic refunds; staff review a `refund_pending` payment and submit the refund.
- Card data storage or processing; PayMongo hosts checkout.
- Time-off request and approval screens.
- Reports, exports, and analytics beyond dashboard summaries and the customer calendar file.
- Client CRUD; the client list is read-only beyond customer profile editing.
- Hard deletion of services; services are deactivated to preserve history.
- Differentiated owner/manager permission matrix; both share management access.
- Multi-branch, multi-currency, and multi-language operation.
- Native mobile apps and offline mode.
- Payroll, inventory, commissions, and accounting.

---

## 9. Known Gaps and Open Decisions

| Item | Current state | Decision needed |
|---|---|---|
| Scheduler deployment | Reminder command exists; expiry and reminder jobs need cron/Task Scheduler in production | Choose the production scheduler and monitoring owner |
| No-show deposit | Deposit remains recorded as `deposit_paid`; no automatic refund | Staff decide whether to refund or retain it |
| Live payment | Sandbox and webhook logic implemented; no completed live PayMongo charge verified | Complete a live PayMongo transaction end to end |
| Email delivery | Gmail SMTP verified locally with a real OTP email | Use server environment variables and rotate the App Password |
| Add-on management | Add-ons are managed in the database; no admin screen | Decide whether add-ons need a staff-facing CRUD screen |
| Time-off requests | Approved leave can block availability, but staff cannot request or approve leave in-app | Decide whether to add a leave request workflow |
| Appointment detail for staff | Staff operate from the appointments table and reassign screen; there is no dedicated staff detail page | Decide whether staff need the full customer-style detail view |

---

## 10. Acceptance and Verification

- Unit/feature tests: `php vendor\bin\phpunit --no-coverage`.
- Covered by automated tests: registration and login, OTP issuance/limits/expiry, verified booking gate, booking creation and slot conflicts, hold expiry, paid-row protection, cancellation and refund flag, late-payment reconciliation, idempotent webhook handling, webhook signature verification, status transitions, auto-completion of past bookings, customer data isolation, role restrictions.
- Manual checks required before production: live PayMongo checkout and webhook, backup/restore of `salon_db`, and browser verification on small screens.

### 10.1 Traceability summary

| Requirement group | Primary implementation | Primary tests |
|---|---|---|
| Accounts, verification | `Auth\*`, `VerificationService`, `VerifiedFilter` | `EmailVerificationTest`, `VerifiedBookingAccessTest` |
| Booking, availability | `BookingService`, `Customer\BookingController` | `BookingServiceTest` |
| Lifecycle, payments | `ReservationService`, `PayMongoService`, `PayMongoWebhook` | `ReservationLifecycleTest` (states, expiry, reconciliation, webhook signature, idempotency) |
| Ownership and roles | `RoleFilter`, `AuthFilter`, controller queries | `BookingServiceTest`, lifecycle and verification suites |
