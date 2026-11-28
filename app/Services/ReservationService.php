<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Single authority for reservation state. Controllers and views must not
 * invent transitions or expiry rules; they call this service.
 */
class ReservationService
{
    public const HOLD_MINUTES = 15;

    public const STATUSES = ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled', 'expired', 'no_show'];

    public const ACTIVE_STATUSES = ['pending_payment', 'confirmed', 'in_progress'];

    public const PAID_STATUSES = ['deposit_paid', 'fully_paid'];

    public const TRANSITIONS = [
        // Deposit verification (markDepositPaid) is the only path to confirmed.
        'pending_payment' => ['cancelled', 'expired'],
        'confirmed' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        // Expired is revived only by late-payment reconciliation.
        'expired' => [],
        // No-show is set by the automatic close of an unattended booking.
        'no_show' => [],
    ];

    private const STATUS_TIMESTAMP = [
        'confirmed' => 'confirmed_at',
        'in_progress' => 'started_at',
        'cancelled' => 'cancelled_at',
        'expired' => 'expired_at',
        'completed' => 'completed_at',
    ];

    protected $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Expire unpaid holds whose explicit deadline has passed.
     *
     * When $reconcile is true, a checkout session is verified with PayMongo
     * before the hold is released. If the provider cannot be reached the slot
     * is preserved and the row is retried on the next run. When false (page
     * requests), rows that already have a checkout session are skipped and
     * left to the scheduled command.
     *
     * @return array{expired: int, reconciled: int, skipped: int}
     */
    public function expireDueHolds(bool $reconcile = false, int $limit = 200): array
    {
        $stats = ['expired' => 0, 'reconciled' => 0, 'skipped' => 0];

        $candidates = $this->db->table('appointments')
            ->select('appointments.id, t.id AS transaction_id, t.payment_status, t.paymongo_checkout_session_id')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->where('appointments.status', 'pending_payment')
            ->where('appointments.payment_expires_at <', date('Y-m-d H:i:s'))
            ->orderBy('appointments.payment_expires_at', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        if ($candidates === []) {
            return $stats;
        }

        $paymongo = $reconcile ? new PayMongoService() : null;

        foreach ($candidates as $candidate) {
            $sessionId = (string) ($candidate['paymongo_checkout_session_id'] ?? '');

            if ($sessionId !== '') {
                if (! $reconcile) {
                    $stats['skipped']++;

                    continue;
                }

                try {
                    $result = $paymongo->verifySession($sessionId);
                } catch (Throwable $e) {
                    // Provider unreachable: keep the slot and retry next run.
                    log_message('warning', 'PayMongo reconciliation failed for appointment {id}: {msg}', [
                        'id' => $candidate['id'],
                        'msg' => $e->getMessage(),
                    ]);
                    $stats['skipped']++;

                    continue;
                }

                if ($result['paid']) {
                    $outcome = $this->markDepositPaid((int) $candidate['transaction_id'], $result);

                    log_message('info', 'Late payment reconciled for appointment {id}: {outcome}', [
                        'id' => $candidate['id'],
                        'outcome' => $outcome,
                    ]);
                    $stats['reconciled']++;

                    continue;
                }
            }

            if ($this->expireOne((int) $candidate['id'])) {
                $stats['expired']++;
            }
        }

        return $stats;
    }

    /**
     * Close bookings whose slot has already ended.
     *
     * Checked-in rows complete. Confirmed rows that never checked in become
     * no-shows, so an unattended booking is never reported as a service.
     */
    public function completePastAppointments(int $limit = 200): int
    {
        $now = date('Y-m-d H:i:s');

        $rows = $this->db->query(
            'SELECT id, status FROM appointments
             WHERE status IN (?, ?) AND TIMESTAMP(appointment_date, end_time) < ?
             ORDER BY appointment_date ASC, start_time ASC
             LIMIT ' . (int) $limit,
            ['confirmed', 'in_progress', $now]
        )->getResultArray();

        if ($rows === []) {
            return 0;
        }

        $closed = 0;
        $audit = new AuditService();

        foreach ($rows as $row) {
            $id = (int) $row['id'];

            if ($row['status'] === 'in_progress') {
                $this->db->query(
                    'UPDATE appointments SET status = ?, completed_at = TIMESTAMP(appointment_date, end_time), updated_at = ?
                     WHERE id = ? AND status = ?',
                    ['completed', $now, $id, 'in_progress']
                );
                $affected = $this->db->affectedRows();
                $to = 'completed';
            } else {
                $this->db->query(
                    'UPDATE appointments SET status = ?, updated_at = ? WHERE id = ? AND status = ?',
                    ['no_show', $now, $id, 'confirmed']
                );
                $affected = $this->db->affectedRows();
                $to = 'no_show';
            }

            if ($affected === 0) {
                continue;
            }

            $closed++;
            $audit->record('appointment.status_changed', null, 'appointment', $id, [
                'from' => $row['status'],
                'to' => $to,
                'automatic' => true,
            ]);
        }

        return $closed;
    }

    /**
     * Record a verified deposit payment and reconcile the appointment.
     * Returns: confirmed, reconfirmed, refund_pending, recorded, already_paid.
     *
     * @param array{paid: bool, payment_id: ?string, method: ?string, amount: ?int, currency: ?string} $payment
     */
    public function markDepositPaid(int $transactionId, array $payment): string
    {
        $this->db->transBegin();

        try {
            $transaction = $this->db->query(
                'SELECT * FROM transactions WHERE id = ? FOR UPDATE',
                [$transactionId]
            )->getRowArray();

            if (! $transaction) {
                throw new RuntimeException('Transaction not found.');
            }

            if (in_array($transaction['payment_status'], self::PAID_STATUSES, true)) {
                $this->db->transCommit();

                return 'already_paid';
            }

            $expected = (int) round((float) $transaction['deposit_amount'] * 100);

            if ($payment['amount'] !== null && $payment['amount'] !== $expected) {
                throw new RuntimeException('Payment amount does not match the required deposit.');
            }

            if ($payment['currency'] !== null && $payment['currency'] !== 'PHP') {
                throw new RuntimeException('Payment currency does not match.');
            }

            $appointment = $this->db->query(
                'SELECT * FROM appointments WHERE id = ? FOR UPDATE',
                [(int) $transaction['appointment_id']]
            )->getRowArray();

            if (! $appointment) {
                throw new RuntimeException('Appointment not found.');
            }

            $now = date('Y-m-d H:i:s');
            $status = 'deposit_paid';
            $outcome = 'recorded';
            $appointments = ! empty($transaction['visit_id'])
                ? $this->db->query('SELECT * FROM appointments WHERE visit_id = ? ORDER BY appointment_date, start_time FOR UPDATE', [(int) $transaction['visit_id']])->getResultArray()
                : [$appointment];
            $allPending = $appointments !== [] && count(array_filter(
                $appointments,
                static fn (array $row): bool => $row['status'] === 'pending_payment'
            )) === count($appointments);
            $allExpired = $appointments !== [] && count(array_filter(
                $appointments,
                static fn (array $row): bool => $row['status'] === 'expired'
            )) === count($appointments);
            $allFuture = count(array_filter(
                $appointments,
                static fn (array $row): bool => strtotime($row['appointment_date'] . ' ' . $row['start_time']) > time()
            )) === count($appointments);
            $allSlotsFree = count(array_filter($appointments, fn (array $row): bool => $this->slotIsFree($row))) === count($appointments);
            $appointmentUpdate = [];

            if ($allPending && $allFuture) {
                $outcome = 'confirmed';
                $appointmentUpdate = ['status' => 'confirmed', 'confirmed_at' => $now, 'payment_expires_at' => null];
            } elseif ($allExpired && $allFuture && $allSlotsFree) {
                $outcome = 'reconfirmed';
                $appointmentUpdate = ['status' => 'confirmed', 'confirmed_at' => $now, 'payment_expires_at' => null];
            } elseif (array_filter($appointments, static fn (array $row): bool => in_array($row['status'], ['pending_payment', 'expired', 'cancelled'], true)) !== []) {
                // A visit is one deposit hold: never confirm just the sessions
                // whose times happen to remain available after a late payment.
                $outcome = 'refund_pending';
                $status = 'refund_pending';
            }

            $this->db->table('transactions')
                ->where('id', $transactionId)
                ->update([
                    'payment_status' => $status,
                    'paymongo_payment_id' => $payment['payment_id'],
                    'payment_method' => $payment['method'],
                    'paid_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($appointmentUpdate !== []) {
                $this->db->table('appointments')
                    ->where(! empty($transaction['visit_id']) ? 'visit_id' : 'id', ! empty($transaction['visit_id']) ? (int) $transaction['visit_id'] : (int) $appointment['id'])
                    ->update($appointmentUpdate + ['updated_at' => $now]);
            }

            $this->db->table('payment_attempts')
                ->where('transaction_id', $transactionId)
                ->where('status', 'created')
                ->update(['status' => 'paid', 'updated_at' => $now]);

            $this->db->transCommit();

            (new AuditService())->record('payment.deposit_recorded', null, 'transaction', $transactionId, [
                'appointment_id' => (int) $appointment['id'],
                'outcome' => $outcome,
                'amount' => $transaction['deposit_amount'],
                'payment_id' => $payment['payment_id'],
            ]);

            return $outcome;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Customer cancellation. Paid deposits are flagged for refund; the money
     * is never silently discarded or marked refunded here.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $appointmentId, int $customerId): array
    {
        $this->db->transBegin();

        try {
            $appointment = $this->db->query(
                'SELECT * FROM appointments WHERE id = ? AND customer_id = ? FOR UPDATE',
                [$appointmentId, $customerId]
            )->getRowArray();

            if (! $appointment) {
                throw new RuntimeException('Reservation not found.');
            }

            if (! in_array($appointment['status'], ['pending_payment', 'confirmed'], true)) {
                throw new RuntimeException('This reservation can no longer be cancelled.');
            }

            if (strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']) <= time()) {
                throw new RuntimeException('A reservation can only be cancelled before its start time.');
            }

            $now = date('Y-m-d H:i:s');

            $groupAppointments = ! empty($appointment['visit_id'])
                ? $this->db->query('SELECT * FROM appointments WHERE visit_id = ? FOR UPDATE', [(int) $appointment['visit_id']])->getResultArray()
                : [$appointment];

            foreach ($groupAppointments as $session) {
                if (! in_array($session['status'], ['pending_payment', 'confirmed'], true)
                    || strtotime($session['appointment_date'] . ' ' . $session['start_time']) <= time()) {
                    throw new RuntimeException('This visit can no longer be cancelled.');
                }
            }

            $target = $this->db->table('appointments')
                ->where(! empty($appointment['visit_id']) ? 'visit_id' : 'id', ! empty($appointment['visit_id']) ? (int) $appointment['visit_id'] : $appointmentId);
            $target
                ->update(['status' => 'cancelled', 'cancelled_at' => $now, 'updated_at' => $now]);

            $transactionQuery = $this->db->table('transactions');

            if (! empty($appointment['visit_id'])) {
                $transactionQuery->where('visit_id', (int) $appointment['visit_id']);
            } else {
                $transactionQuery->where('appointment_id', $appointmentId);
            }

            $transactionQuery
                ->whereIn('payment_status', self::PAID_STATUSES)
                ->update(['payment_status' => 'refund_pending', 'updated_at' => $now]);

            $transaction = $this->transactionForAppointment($appointment);

            if ($transaction) {
                $this->db->table('payment_attempts')
                    ->where('transaction_id', (int) $transaction['id'])
                    ->where('status', 'created')
                    ->update(['status' => 'expired', 'updated_at' => $now]);
            }

            $this->db->transCommit();

            (new AuditService())->record('appointment.cancelled', $customerId, 'appointment', $appointmentId, [
                'previous_status' => $appointment['status'],
            ]);

            return $appointment;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Staff/stylist status change with centralized transition validation.
     *
     * @return array<string, mixed> the updated appointment
     */
    public function transition(int $appointmentId, string $to, ?int $actorId = null): array
    {
        $this->db->transBegin();

        try {
            $appointment = $this->db->query(
                'SELECT * FROM appointments WHERE id = ? FOR UPDATE',
                [$appointmentId]
            )->getRowArray();

            if (! $appointment) {
                throw new RuntimeException('Appointment not found.');
            }

            if (! in_array($to, self::TRANSITIONS[$appointment['status']] ?? [], true)) {
                throw new RuntimeException('That status change is not allowed.');
            }

            $this->assertTransitionTiming($appointment, $to);

            $now = date('Y-m-d H:i:s');
            $update = ['status' => $to, 'updated_at' => $now];

            if (isset(self::STATUS_TIMESTAMP[$to])) {
                $update[self::STATUS_TIMESTAMP[$to]] = $now;
            }

            $this->db->table('appointments')->where('id', $appointmentId)->update($update);

            if ($to === 'cancelled') {
                $groupAppointments = ! empty($appointment['visit_id'])
                    ? $this->db->query('SELECT * FROM appointments WHERE visit_id = ? FOR UPDATE', [(int) $appointment['visit_id']])->getResultArray()
                    : [$appointment];

                foreach ($groupAppointments as $session) {
                    if (! in_array($session['status'], ['pending_payment', 'confirmed'], true)) {
                        throw new RuntimeException('This visit can no longer be cancelled.');
                    }
                }

                $this->db->table('appointments')
                    ->where(! empty($appointment['visit_id']) ? 'visit_id' : 'id', ! empty($appointment['visit_id']) ? (int) $appointment['visit_id'] : $appointmentId)
                    ->update(['status' => 'cancelled', 'cancelled_at' => $now, 'updated_at' => $now]);

                $transactionQuery = $this->db->table('transactions');

                if (! empty($appointment['visit_id'])) {
                    $transactionQuery->where('visit_id', (int) $appointment['visit_id']);
                } else {
                    $transactionQuery->where('appointment_id', $appointmentId);
                }

                $transactionQuery
                    ->whereIn('payment_status', self::PAID_STATUSES)
                    ->update(['payment_status' => 'refund_pending', 'updated_at' => $now]);

                $transaction = $this->transactionForAppointment($appointment);

                if ($transaction) {
                    $this->db->table('payment_attempts')
                        ->where('transaction_id', (int) $transaction['id'])
                        ->where('status', 'created')
                        ->update(['status' => 'expired', 'updated_at' => $now]);
                }
            }

            $this->db->transCommit();

            (new AuditService())->record('appointment.status_changed', $actorId, 'appointment', $appointmentId, [
                'from' => $appointment['status'],
                'to' => $to,
            ]);

            return $appointment;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Submit a captured deposit to PayMongo for refund and close the payment.
     */
    public function refund(int $transactionId, ?int $actorId = null): void
    {
        $this->db->transBegin();

        try {
            $transaction = $this->db->query(
                'SELECT * FROM transactions WHERE id = ? FOR UPDATE',
                [$transactionId]
            )->getRowArray();

            if (! $transaction) {
                throw new RuntimeException('Transaction not found.');
            }

            if ($transaction['payment_status'] !== 'refund_pending') {
                throw new RuntimeException('This payment is not awaiting a refund.');
            }

            if (empty($transaction['paymongo_payment_id']) || ! empty($transaction['paymongo_refund_id'])) {
                throw new RuntimeException('This payment cannot be refunded automatically.');
            }

            // shortcut: the row lock spans the PayMongo call; queue this if volume grows.
            $result = (new PayMongoService())->refundPayment(
                (string) $transaction['paymongo_payment_id'],
                (int) round((float) $transaction['deposit_amount'] * 100),
                'LUMÉ reservation ' . (string) $transaction['appointment_id']
            );

            $this->db->table('transactions')
                ->where('id', $transactionId)
                ->update([
                    'payment_status' => 'refunded',
                    'paymongo_refund_id' => $result['id'],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('payment.refunded', $actorId, 'transaction', $transactionId, [
            'refund_id' => $result['id'],
            'status' => $result['status'],
        ]);
    }

    /**
     * Record the in-studio balance payment. Only staff call this, after the
     * customer has been checked in.
     */
    public function collectBalance(int $transactionId, string $method, ?int $actorId = null): void
    {
        if (! in_array($method, ['cash', 'card', 'gcash', 'bank_transfer'], true)) {
            throw new RuntimeException('Choose how the balance was paid.');
        }

        $this->db->transBegin();

        try {
            $transaction = $this->db->query(
                'SELECT t.* FROM transactions t WHERE t.id = ? FOR UPDATE',
                [$transactionId]
            )->getRowArray();

            if (! $transaction) {
                throw new RuntimeException('Transaction not found.');
            }

            if ($transaction['payment_status'] === 'fully_paid') {
                throw new RuntimeException('This balance is already settled.');
            }

            if ($transaction['payment_status'] !== 'deposit_paid') {
                throw new RuntimeException('A deposit must be paid before collecting the balance.');
            }

            $sessions = ! empty($transaction['visit_id'])
                ? $this->db->query('SELECT status FROM appointments WHERE visit_id = ? FOR UPDATE', [(int) $transaction['visit_id']])->getResultArray()
                : $this->db->query('SELECT status FROM appointments WHERE id = ? FOR UPDATE', [(int) $transaction['appointment_id']])->getResultArray();

            if ($sessions === [] || count(array_filter(
                $sessions,
                static fn (array $session): bool => in_array($session['status'], ['in_progress', 'completed'], true)
            )) !== count($sessions)) {
                throw new RuntimeException('Collect the visit balance after every service session has started.');
            }

            if ((float) $transaction['remaining_balance'] <= 0) {
                throw new RuntimeException('There is no balance left to collect.');
            }

            $now = date('Y-m-d H:i:s');

            $this->db->table('transactions')
                ->where('id', $transactionId)
                ->update([
                    'payment_status' => 'fully_paid',
                    'remaining_balance' => 0,
                    'balance_paid_at' => $now,
                    'balance_method' => $method,
                    'balance_collected_by' => $actorId,
                    'updated_at' => $now,
                ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('payment.balance_collected', $actorId, 'transaction', $transactionId, [
            'amount' => (float) $transaction['remaining_balance'],
            'method' => $method,
        ]);
    }

    /**
     * Release one hold, rechecking the row under lock first.
     */
    private function expireOne(int $appointmentId): bool
    {
        $this->db->transBegin();

        try {
            $appointment = $this->db->query(
                'SELECT * FROM appointments WHERE id = ? FOR UPDATE',
                [$appointmentId]
            )->getRowArray();

            $stillDue = $appointment
                && $appointment['status'] === 'pending_payment'
                && $appointment['payment_expires_at'] !== null
                && $appointment['payment_expires_at'] < date('Y-m-d H:i:s');

            if (! $stillDue) {
                $this->db->transRollback();

                return false;
            }

            $transaction = $this->transactionForAppointment($appointment, true);

            if ($transaction && in_array($transaction['payment_status'], self::PAID_STATUSES, true)) {
                // A paid row must never be expired, even if the deadline passed.
                $this->db->transRollback();

                return false;
            }

            $now = date('Y-m-d H:i:s');

            $appointmentQuery = $this->db->table('appointments')
                ->where(! empty($appointment['visit_id']) ? 'visit_id' : 'id', ! empty($appointment['visit_id']) ? (int) $appointment['visit_id'] : $appointmentId);
            $appointmentQuery
                ->update(['status' => 'expired', 'expired_at' => $now, 'updated_at' => $now]);

            if ($transaction) {
                $this->db->table('transactions')
                    ->where('id', (int) $transaction['id'])
                    ->update(['payment_status' => 'expired', 'updated_at' => $now]);

                $this->db->table('payment_attempts')
                    ->where('transaction_id', (int) $transaction['id'])
                    ->where('status', 'created')
                    ->update(['status' => 'expired', 'updated_at' => $now]);
            }

            $this->db->transCommit();

            (new AuditService())->record('appointment.expired', null, 'appointment', $appointmentId, [
                'transaction_id' => $transaction ? (int) $transaction['id'] : null,
            ]);

            return true;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Check-in is a real-world attendance action: it opens at the scheduled
     * start and closes when the slot ends. Completion cannot precede the
     * scheduled end. Applies to stylists and staff acting on their behalf.
     *
     * @param array<string, mixed> $appointment
     */
    private function assertTransitionTiming(array $appointment, string $to): void
    {
        if (! in_array($to, ['in_progress', 'completed'], true)) {
            return;
        }

        $start = strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']);
        $end = strtotime($appointment['appointment_date'] . ' ' . $appointment['end_time']);
        $now = time();

        if ($to === 'in_progress') {
            if ($now < $start) {
                throw new RuntimeException('Check-in opens at ' . date('g:i A', $start) . '.');
            }

            if ($now >= $end) {
                throw new RuntimeException('This appointment has already ended.');
            }

            return;
        }

        if ($now < $end) {
            throw new RuntimeException('Completion opens at ' . date('g:i A', $end) . '.');
        }
    }

    /**
     * @param array<string, mixed> $appointment
     */
    private function slotIsFree(array $appointment): bool
    {
        $conflict = $this->db->query(
            'SELECT id FROM appointments
             WHERE appointment_date = ? AND stylist_id = ? AND id <> ?
               AND status IN (?, ?, ?) AND start_time < ? AND end_time > ?
             FOR UPDATE',
            [
                $appointment['appointment_date'],
                $appointment['stylist_id'],
                $appointment['id'],
                self::ACTIVE_STATUSES[0],
                self::ACTIVE_STATUSES[1],
                self::ACTIVE_STATUSES[2],
                $appointment['end_time'],
                $appointment['start_time'],
            ]
        )->getRowArray();

        return $conflict === null;
    }

    /**
     * @param array<string, mixed> $appointment
     * @return array<string, mixed>|null
     */
    private function transactionForAppointment(array $appointment, bool $forUpdate = false): ?array
    {
        $sql = ! empty($appointment['visit_id'])
            ? 'SELECT * FROM transactions WHERE visit_id = ? ORDER BY id DESC LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
            : 'SELECT * FROM transactions WHERE appointment_id = ? ORDER BY id DESC LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $id = ! empty($appointment['visit_id']) ? (int) $appointment['visit_id'] : (int) $appointment['id'];
        $row = $this->db->query($sql, [$id])->getRowArray();

        return $row ?: null;
    }
}
