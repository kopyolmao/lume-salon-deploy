# LUMÉ Beauty Studio — SRS (Lite)

Version 1.3 · 2026-11-28 · Short companion to `SRS.md`

## What it is

A web application for advance salon reservations at one studio. Customers register, verify their email, add one or more services to a visit, schedule each service session, pay one 20% visit deposit through PayMongo, and manage their bookings. Salon staff manage the schedule, appointments, clients, services, and team. Walk-ins are not supported.

## Users

| Role | Does |
|---|---|
| Guest | Views the landing page and login service menu, adds one or more active services to a visit, registers, logs in |
| Customer | Verifies email, books, pays the deposit, views own bookings, reschedules or cancels eligible bookings, downloads a receipt and calendar file, edits own profile |
| Stylist | Sees own appointments, searches and filters them, checks in and completes own services within the timing rules |
| Receptionist | Sees all appointments, changes statuses including check-in and completion on a stylist's behalf, views clients, staff, services, and the availability calendar |
| Manager | Receptionist capabilities plus add/edit/deactivate services and add/edit/deactivate/reactivate staff |
| Owner (`superadmin`) | Same as manager; displayed as "Owner" |

Customers can only ever reach their own appointments, payments, receipts, reschedules, and profile.

## General Scope

The purpose of the system is to let customers reserve one or more salon services in advance, pay a combined 20% deposit through PayMongo, and manage their own bookings, while salon staff run the schedule, appointments, clients, services, availability, and team from a single back office.

### In scope

- **Accounts and access** — self-registration, login/logout, email verification, self-service password reset, login throttling, role-based routes, server-side ownership checks, profile and password changes. Staff self-register only through a private tokenized link, verify their email, and remain inactive until the owner approves the requested role.
- **Service catalog** — active services with duration and price. Optional per-service add-ons are shown during authenticated booking, not on the guest landing page.
- **Advance booking** — one or more service sessions per visit; each session has its own date and time, while one combined visit total and deposit apply. Optional add-ons extend a session's duration and price. Sessions must not overlap when assigned to the same stylist. Fifteen-minute start grid and six-month booking window.
- **Stylist assignment** — automatic assignment of the first free qualified stylist by default; the customer may pick any listed free qualified stylist. The whole service must fit inside the stylist's shift and not overlap an active booking, approved leave, or a time-specific block. Staff can reassign an active future appointment without changing its time.
- **Deposit and balance** — server-calculated 20% deposit, hosted PayMongo checkout, verified webhook, amount and currency validation, duplicate-event protection, 15-minute unpaid hold. Staff record the in-studio balance by payment method; the transaction then shows `fully_paid`.
- **Reservation lifecycle** — hold, confirm, check-in, complete, cancel, expire, no-show, and stylist reassignment, with all transitions controlled by `ReservationService`.
- **Customer self-service** — dashboard, own booking list, appointment detail, receipt, reschedule before the start time with an optional free stylist, cancellation, calendar export (`.ics`), account recovery, and profile management.
- **Staff operations** — dashboard, appointment search and status filters, check-in and completion, cancellation, deposit refunds through PayMongo, balance collection, stylist reassignment, client list with expandable contact and booking history, staff management with weekly shifts and service skills, service management, time-specific unavailability blocks, and a staff availability calendar.
- **Notifications** — verification codes, password reset links, and appointment reminders at 24 hours, 1 hour, and the scheduled start.
- **Audit trail** — consequential actions recorded with actor, action, entity, metadata, IP address, and timestamp; audit failure never rolls back the action.
- **Responsive UI** — desktop, tablet, and phone layouts with a collapsible navigation drawer.
- **Single-salon operation** — one location, `Asia/Manila` time, PHP currency.

### Delimitation (not in this release)

- No walk-ins, queue tickets, waitlists, or recurring appointments.
- No packages, bundles, or nested service/sub-service catalog. Add-ons are flat extras attached to one service and are not bookable on their own.
- No guest checkout; a verified account is required.
- No public staff signup. Staff use a private invite link, verify email, and wait for owner approval.
- No automatic refunds. Staff review a `refund_pending` payment and submit the PayMongo refund from the appointment list.
- No processing or storage of card data; PayMongo hosts checkout.
- No time-off request management UI. Approved leave can block availability in the data, and staff can add time-specific unavailability blocks, but staff cannot request or approve multi-day leave in the app.
- No reports, exports, or analytics beyond dashboard summaries. The only customer export is the calendar file.
- No differentiated manager/owner permission matrix; both share management access.
- No client CRUD. The client list is read-only apart from what customers maintain in their own profile.
- No hard delete for services. Services are deactivated and reactivated to preserve appointment history. Staff are hard-deleted only when they have no appointment history; otherwise they are deactivated.
- No multi-branch, multi-currency, or multi-language support.
- No native mobile app or offline mode; the system is browser-based.
- No card data storage or processing on the salon server; PayMongo hosts checkout.
- No payroll, inventory, commissions, or accounting features.

## Status model

| Status | Meaning | Set by |
|---|---|---|
| `pending_payment` | Booking created, deposit unpaid, slot held for 15 minutes | Customer booking |
| `confirmed` | Verified deposit received | Payment reconciliation |
| `in_progress` | Customer checked in; slot is in service | Stylist or staff, from scheduled start until before scheduled end |
| `completed` | Service finished; actual start and elapsed duration shown | Stylist or staff at/after scheduled end, or automatic close after check-in |
| `cancelled` | Booking cancelled; a paid deposit becomes `refund_pending` | Customer or staff before the start |
| `expired` | Unpaid hold deadline passed; slot released | System |
| `no_show` | Slot ended without check-in; no `completed_at` is recorded | Automatic close of a confirmed booking |

## Customer flow

1. Register with name, email, mobile number, and password.
2. Enter the 6-digit code sent by email. The code is valid for 5 minutes.
3. Guests may add several active services from the landing page or login menu. After sign-in or email verification, all selected services continue into the visit planner.
4. Choose a separate date and start time for each service. The system assigns a free qualified stylist to each session and holds all sessions together for 15 minutes.
5. Pay one 20% deposit on the combined visit total through PayMongo. Verified payment confirms every session together.
6. From the dashboard or "My Bookings", open appointment details, print or save the receipt, add the visit to a calendar, reschedule before the start (optionally with another free stylist), or cancel an eligible booking.
7. At the salon, staff check in the appointment at the scheduled start and complete it after the scheduled end.
8. A confirmed booking that ends without check-in becomes a no-show. The deposit stays recorded as paid; whether to refund or retain it is a staff decision.
9. A paid cancellation is flagged `refund_pending`; staff submit the PayMongo refund from the appointment list after review. The system never refunds automatically.
10. Staff record the remaining balance in the studio; the receipt then shows the service as paid in full.

## Staff flow

1. Sign in to the role-specific dashboard.
2. Review today's schedule or open the appointment list and search by client, email, or service.
3. Check in an appointment during its scheduled window, complete it after its end, or cancel it when appropriate.
4. Manage services: add, edit, deactivate, or reactivate.
5. Manage staff: add or edit accounts, service skills, and weekly shifts; deactivate or reactivate; delete only when no appointment history exists.
6. Open the availability calendar to see monthly bookings, daily staffing, shifts, leave, and each client booked that day.
7. Open the client list for compact rows with contact details and recent booking history.

## Rules

- Advance reservations only. A visit can contain multiple service sessions; each session is independently scheduled.
- One deposit is 20% of the combined visit total; the remaining balance is paid in the studio and recorded by staff when collected.
- Start times use a 15-minute grid and a six-month booking window.
- The whole service must fit inside the stylist's shift.
- Active statuses (`pending_payment`, `confirmed`, `in_progress`) block their slot. `completed`, `cancelled`, `expired`, and `no_show` do not.
- Approved leave and time-specific unavailability blocks remove those minutes from availability and reject overlapping bookings.
- Unpaid holds expire after 15 minutes and release the slot.
- Paid bookings never expire automatically.
- Late payment on a released slot is recorded and flagged for manual refund; it is never silently confirmed or refunded.
- Check-in opens at the scheduled start and closes when the scheduled end is reached.
- Completion opens at the scheduled end. Only checked-in appointments can complete.
- A confirmed appointment whose end passes without check-in becomes a no-show automatically.
- Rescheduling keeps the payment state; an unpaid hold receives a fresh payment window.
- A future active appointment can move to another qualified, free stylist without changing its time.
- Reminders are claimed once per appointment and kind; a failed send is released for retry.
- Studio time is `Asia/Manila`; currency is PHP.
- Customers choose the time and may choose any listed free stylist.

## Security

- Passwords and verification codes are stored hashed.
- Verification limits: 5 attempts, 60-second resend cooldown, 5 requests per account and 20 per IP per 25 minutes.
- Password reset links are single-use, stored as SHA-256 hashes, expire after 60 minutes, and are rate-limited per account and IP.
- Sign-in blocks an email/IP pair after 5 failed attempts for 15 minutes.
- Booking and payment are blocked until the email is verified.
- CSRF protection on web forms; the PayMongo webhook is authenticated by signature.
- Payment amount and currency are checked against server-calculated values.
- Duplicate webhook events are ignored.
- Roles and record ownership are enforced on the server.

## Current status

All in-scope features above are implemented in the codebase. Automated tests cover registration, verification and password reset, single- and multi-session booking and slot conflicts, stylist blocks and reassignment, deposit reconciliation, expiry, paid-row protection, cancellation and refund flags, balance collection, check-in/completion timing, automatic completion and no-shows, reminder windows, customer isolation, role restrictions, staff/service management, and the customer portal.

Not yet verified before production:

- A live PayMongo checkout with a real webhook delivery and a live refund.
- A manual pass of the main flows on a small phone, despite the responsive layout being implemented.
- Delivery of verification, reset, and reminder email through the production mail transport.
- Backup and restore of `salon_db`.

## Open decisions

- Keep the 15-minute hold or add the planned 2-minute grace period.
- No-show deposit: refund it or retain it.
- Permission matrix: whether manager, receptionist, and owner need different access.
- Whether customers should be able to change the stylist on an existing confirmed booking outside reschedule.

## Before production

- Run all database migrations.
- Configure SMTP through server environment variables so verification, reset, and reminder email can be delivered.
- Schedule both `bookings:expire-pending` and `bookings:send-reminders` every minute.
- Complete a live PayMongo payment, webhook, and refund test.
- Test backup and restore of `salon_db`.
- Check the main customer and staff flows on a small phone.
- Confirm production credentials and webhook secrets are not stored in the repository.

## Stack

PHP 8.2, CodeIgniter 4.7.4, MySQL/MariaDB, PayMongo hosted checkout, SMTP email. Server-rendered HTML and CSS with a small JavaScript file; no front-end framework or build step. Tests: `php vendor\bin\phpunit --no-coverage`.
