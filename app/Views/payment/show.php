<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$paymentStatus = $appointment['payment_status'] ?? 'unpaid';
$paid = in_array($paymentStatus, ['deposit_paid', 'fully_paid'], true);
$refundPending = $paymentStatus === 'refund_pending';
$expired = $appointment['status'] === 'expired';
$cancelled = $appointment['status'] === 'cancelled';
$pending = $appointment['status'] === 'pending_payment' && ! $paid;
$deadline = $appointment['payment_expires_at'] ?? null;
$statusLabel = [
    'pending_payment' => 'Pending Payment',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'expired' => 'Expired',
    'no_show' => 'No-show',
][$appointment['status']] ?? $appointment['status'];
$statusClass = [
    'pending_payment' => 'pending',
    'confirmed' => 'confirmed',
    'in_progress' => 'checked',
    'completed' => 'completed',
    'cancelled' => 'cancelled',
    'expired' => 'expired',
    'no_show' => 'cancelled',
][$appointment['status']] ?? 'cancelled';
$actualStart = ! empty($appointment['started_at']) ? strtotime($appointment['started_at']) : null;
$actualEnd = ! empty($appointment['completed_at']) ? strtotime($appointment['completed_at']) : null;
$actualMinutes = $actualStart && $actualEnd && $actualEnd >= $actualStart
    ? intdiv($actualEnd - $actualStart, 60)
    : null;
$paymentLabel = [
    'unpaid' => 'Unpaid',
    'checkout_pending' => 'Checkout open',
    'deposit_paid' => 'Deposit paid',
    'fully_paid' => 'Fully paid',
    'payment_failed' => 'Payment failed',
    'expired' => 'Expired',
    'refund_pending' => 'Refund pending',
    'partially_refunded' => 'Partially refunded',
    'refunded' => 'Refunded',
][$paymentStatus] ?? $paymentStatus;
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">DEPOSIT PAYMENT</span>
        <h1><?= $cancelled ? 'Reservation cancelled' : ($expired ? 'Reservation expired' : ($paid ? 'Deposit paid' : 'Pay your deposit')) ?></h1>
        <p>Visit <?= esc($appointment['visit_reference'] ?? $appointment['reference_number']) ?></p>
    </div>
    <a class="secondary-btn" href="<?= site_url('appointments') ?>"><?= icon('arrow-left') ?> My bookings</a>
</div>

<?php if ($refundPending): ?>
    <div class="notice">
        <?= icon('alert') ?>
        <div>
            <strong>This payment needs review.</strong>
            <p>It arrived after the reservation was released. The slot is not confirmed; the salon will contact you about a refund or a new time.</p>
        </div>
    </div>
<?php elseif ($expired): ?>
    <div class="notice">
        <?= icon('alert') ?>
        <div>
            <strong>This reservation expired.</strong>
            <p>The deposit was not received before the deadline, so the slot was released. Book a new appointment to reserve another time.</p>
        </div>
    </div>
<?php elseif ($cancelled): ?>
    <div class="notice">
        <?= icon('alert') ?>
        <div>
            <strong>This reservation is no longer active.</strong>
            <p>It cannot be paid. Book a new appointment to reserve another slot.</p>
        </div>
    </div>
<?php elseif ($paid): ?>
    <div class="notice success">
        <?= icon('check') ?>
        <div>
            <strong>Your deposit has been received.</strong>
            <p>Your appointment is confirmed. The payment deadline no longer applies.</p>
        </div>
    </div>
<?php elseif (! $paymongoReady): ?>
    <div class="notice info">
        <?= icon('info') ?>
        <div>
            <strong>Online payment is not available yet.</strong>
            <p>
                <?php if ($deadline): ?>Your slot is held until <strong><?= esc(date('g:i A', strtotime($deadline))) ?></strong>, after which the reservation expires.<?php endif ?>
                Contact the salon to pay the deposit and confirm your booking.
            </p>
        </div>
    </div>
<?php elseif ($pending): ?>
    <div class="notice info">
        <?= icon('clock') ?>
        <div>
            <strong>Your slot is held, not confirmed.</strong>
            <p>
                <?php if ($deadline): ?>
                    Pay before <strong><?= esc(date('M j, g:i A', strtotime($deadline))) ?></strong> to keep this time.
                <?php else: ?>
                    Pay the deposit to confirm this reservation.
                <?php endif ?>
                <?php if ($paymentStatus === 'payment_failed'): ?> Your last attempt did not complete; you can try again.<?php endif ?>
            </p>
        </div>
    </div>
<?php endif ?>

<div class="payment-layout">
    <article class="receipt-card">
        <header class="receipt-card-head">
            <span class="eyebrow">RESERVATION</span>
            <span class="status <?= esc($statusClass) ?>"><?= esc($statusLabel) ?></span>
        </header>

        <?php if ($appointment['visit_sessions'] !== []): ?>
            <h3><?= count($appointment['visit_sessions']) ?> service<?= count($appointment['visit_sessions']) === 1 ? '' : 's' ?> in this visit</h3>
            <?php if (count($appointment['visit_sessions']) === 1 && ! empty($appointment['visit_sessions'][0]['addon_names'])): ?>
                <p class="row-muted">Add-ons: <?= esc($appointment['visit_sessions'][0]['addon_names']) ?></p>
            <?php endif ?>
        <?php else: ?>
            <h3><?= esc($appointment['service_name']) ?></h3>
            <p class="row-muted">with <?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?></p>
        <?php endif ?>

        <div class="receipt-rows">
            <?php if (count($appointment['visit_sessions']) > 1): ?>
                <?php foreach ($appointment['visit_sessions'] as $session): ?>
                    <div class="receipt-row">
                        <span>
                            <?= esc($session['service_name']) ?>
                            <?php if (! empty($session['addon_names'])): ?>
                                <small>+ <?= esc($session['addon_names']) ?></small>
                            <?php endif ?>
                            · <?= esc(date('M j, Y', strtotime($session['appointment_date']))) ?>
                        </span>
                        <strong>₱<?= esc(number_format((float) $session['price'], 2)) ?></strong>
                    </div>
                <?php endforeach ?>
            <?php endif ?>
            <div class="receipt-row"><span>Date</span><strong><?= esc(date('l, M j, Y', strtotime($appointment['appointment_date']))) ?></strong></div>
            <div class="receipt-row"><span>Time</span><strong><?= esc(substr($appointment['start_time'], 0, 5)) ?> – <?= esc(substr($appointment['end_time'], 0, 5)) ?></strong></div>
            <div class="receipt-row"><span>Duration</span><strong><?= esc($appointment['duration_minutes']) ?> min</strong></div>
            <?php if ($actualMinutes !== null): ?>
                <div class="receipt-row"><span>Actual session</span><strong><?= esc(date('g:i A', $actualStart)) ?> – <?= esc(date('g:i A', $actualEnd)) ?> (<?= esc($actualMinutes) ?> min)</strong></div>
            <?php endif ?>
            <div class="receipt-row"><span>Payment status</span><strong><?= esc($paymentLabel) ?></strong></div>
            <?php if ($pending && $deadline): ?>
                <div class="receipt-row"><span>Pay before</span><strong><?= esc(date('M j, g:i A', strtotime($deadline))) ?></strong></div>
            <?php endif ?>
        </div>
    </article>

    <aside class="summary-card">
        <span class="eyebrow">AMOUNT DUE</span>

        <div class="summary-rows">
            <div><span>Service total</span><strong>₱<?= esc(number_format((float) $appointment['total_amount'], 2)) ?></strong></div>
            <div><span>Required deposit (<?= esc((float) $appointment['deposit_percentage']) ?>%)</span><strong>₱<?= esc(number_format((float) $appointment['deposit_amount'], 2)) ?></strong></div>
            <div><span>Remaining balance</span><strong>₱<?= esc(number_format((float) $appointment['remaining_balance'], 2)) ?></strong></div>
        </div>

        <div class="summary-total">
            <span><?= $paid || $refundPending ? 'Deposit received' : (($expired || $cancelled) ? 'No payment due' : 'Deposit due now') ?></span>
            <strong>₱<?= esc(number_format((float) $appointment['deposit_amount'], 2)) ?></strong>
        </div>

        <?php if (($pending && $paymongoReady) || $expired || $cancelled): ?>
            <div class="pay-actions">
                <?php if ($pending && $paymongoReady): ?>
                    <form method="post" action="<?= site_url('payments/' . $appointment['id'] . '/checkout') ?>">
                        <?= csrf_field() ?>
                        <button class="primary-btn full-btn" type="submit">
                            <?= icon('lock') ?>
                            Pay deposit with PayMongo
                        </button>
                    </form>
                <?php else: ?>
                    <a class="primary-btn full-btn" href="<?= site_url('book') ?>">Book a new appointment</a>
                <?php endif ?>
            </div>
        <?php endif ?>

        <?php if ($paid && $appointment['paid_at']): ?>
            <p class="summary-note"><?= icon('check') ?> Paid on <?= esc(date('M j, Y g:i A', strtotime($appointment['paid_at']))) ?>.</p>
        <?php elseif ($pending): ?>
            <p class="summary-note"><?= icon('lock') ?> Card and e-wallet payments are processed by PayMongo. The salon never sees your payment details.</p>
        <?php endif ?>
    </aside>
</div>
<?= $this->endSection() ?>
