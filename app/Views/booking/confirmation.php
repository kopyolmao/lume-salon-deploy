<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$paymentStatus = $transaction['payment_status'] ?? 'unpaid';
$expired = $appointment['status'] === 'expired';
$cancelled = $appointment['status'] === 'cancelled';
$paid = in_array($paymentStatus, ['deposit_paid', 'fully_paid'], true) && ! $expired && ! $cancelled;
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
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">CONFIRMATION</span>
        <h1><?= $paid ? 'Appointment confirmed' : 'Reservation received' ?></h1>
        <p>Booking <?= esc($appointment['reference_number']) ?></p>
    </div>
    <a class="secondary-btn" href="<?= site_url('appointments') ?>"><?= icon('calendar') ?> My bookings</a>
</div>

<ol class="flow-steps" aria-label="Booking progress">
    <li class="flow-step is-complete"><span><?= icon('check') ?></span> Services</li>
    <li class="flow-step is-complete"><span><?= icon('check') ?></span> Date &amp; time</li>
    <li class="flow-step is-active" aria-current="step"><span>3</span> Confirm</li>
</ol>

<div class="confirm-layout booking-step-content">
    <article class="ticket-card">
        <header class="ticket-card-head">
            <span class="brand-mark small" aria-hidden="true">L</span>
            <div>
                <strong>LUMÉ Beauty Studio</strong>
                <span>Reservation summary</span>
            </div>
            <span class="status <?= esc($statusClass) ?>"><?= esc($statusLabel) ?></span>
        </header>

        <div class="ticket-card-body">
            <div class="receipt-row"><span>Visit ID</span><strong><?= esc($appointment['visit_reference'] ?? $appointment['reference_number']) ?></strong></div>
            <?php if ($visitSessions !== []): ?>
                <?php foreach ($visitSessions as $session): ?>
                    <div class="receipt-row">
                        <span>
                            <?= esc($session['service_name']) ?>
                            <?php if (! empty($session['addon_names'])): ?>
                                + <?= esc($session['addon_names']) ?>
                            <?php endif ?>
                            · <?= esc(date('M j', strtotime($session['appointment_date']))) ?>
                        </span>
                        <strong><?= esc(substr($session['start_time'], 0, 5)) ?>–<?= esc(substr($session['end_time'], 0, 5)) ?> · <?= esc(trim($session['stylist_first'] . ' ' . $session['stylist_last'])) ?></strong>
                    </div>
                <?php endforeach ?>
            <?php else: ?>
                <div class="receipt-row"><span>Service</span><strong><?= esc($service['name'] ?? '') ?></strong></div>
                <div class="receipt-row"><span>Stylist</span><strong><?= esc(trim(($stylist['first_name'] ?? '') . ' ' . ($stylist['last_name'] ?? ''))) ?></strong></div>
                <div class="receipt-row"><span>Date</span><strong><?= esc(date('l, M j, Y', strtotime($appointment['appointment_date']))) ?></strong></div>
                <div class="receipt-row"><span>Time</span><strong><?= esc(substr($appointment['start_time'], 0, 5)) ?> – <?= esc(substr($appointment['end_time'], 0, 5)) ?></strong></div>
            <?php endif ?>

            <?php if ($transaction): ?>
                <div class="ticket-divider" aria-hidden="true"></div>
                <div class="receipt-row"><span>Total</span><strong>₱<?= esc(number_format((float) $transaction['total_amount'], 2)) ?></strong></div>
                <div class="receipt-row"><span>Required deposit (<?= esc((float) $transaction['deposit_percentage']) ?>%)</span><strong>₱<?= esc(number_format((float) $transaction['deposit_amount'], 2)) ?></strong></div>
                <div class="receipt-row total"><span>Remaining balance</span><strong>₱<?= esc(number_format((float) $transaction['remaining_balance'], 2)) ?></strong></div>
            <?php endif ?>
        </div>

        <footer class="ticket-card-foot">
            <span><?= icon('pin') ?> Cebu · By appointment</span>
            <span>20% deposit policy</span>
        </footer>
    </article>

    <aside class="stack">
        <?php if ($paid): ?>
            <div class="notice success">
                <?= icon('check') ?>
                <div>
                    <strong>Your deposit has been received.</strong>
                    <p>Your visit is confirmed. The payment deadline no longer applies.</p>
                </div>
            </div>
        <?php elseif ($expired): ?>
            <div class="notice">
                <?= icon('alert') ?>
                <div>
                    <strong>This reservation expired.</strong>
                    <p>The payment deadline passed, so the slot was released. Book a new appointment to reserve another time.</p>
                </div>
            </div>
        <?php elseif ($cancelled): ?>
            <div class="notice">
                <?= icon('alert') ?>
                <div>
                    <strong>This reservation was cancelled.</strong>
                    <p>Book a new appointment whenever you are ready.</p>
                </div>
            </div>
        <?php elseif ($appointment['status'] === 'pending_payment'): ?>
            <div class="notice info">
                <?= icon('clock') ?>
                <div>
                    <strong>Your slot is not confirmed yet.</strong>
                    <p>
                        Pay the deposit before
                        <strong><?= esc($appointment['payment_expires_at'] ? date('g:i A', strtotime($appointment['payment_expires_at'])) : 'the payment deadline') ?></strong>
                        to keep this time. If the deposit is not received by then, the reservation expires.
                    </p>
                </div>
            </div>
        <?php endif ?>

        <div class="panel">
            <span class="eyebrow">NEXT</span>
            <h3><?= $paid ? 'See you at the studio' : 'Complete your deposit' ?></h3>
            <p class="row-muted"><?= $paid ? 'Arrive a few minutes early. The balance is settled in studio after your service.' : 'Payment is handled by PayMongo. Once verified, your appointment moves to confirmed automatically.' ?></p>

            <?php if ($appointment['status'] === 'pending_payment'): ?>
                <div class="pay-actions">
                    <a class="primary-btn" href="<?= site_url('payments/' . $appointment['id']) ?>">Pay deposit</a>
                </div>
            <?php endif ?>
        </div>
    </aside>
</div>
<?= $this->endSection() ?>
