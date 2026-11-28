<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$payment = $appointment['payment_status'] ?? 'unpaid';
$paid = in_array($payment, ['deposit_paid', 'fully_paid'], true);
$fullyPaid = $payment === 'fully_paid';
$balanceAmount = max(0.0, (float) $appointment['total_amount'] - (float) $appointment['deposit_amount']);
$refunded = in_array($payment, ['refunded', 'partially_refunded'], true);
$paymentLabels = [
    'unpaid' => 'Unpaid',
    'checkout_pending' => 'Checkout open',
    'deposit_paid' => 'Deposit paid',
    'fully_paid' => 'Paid in full',
    'payment_failed' => 'Payment failed',
    'expired' => 'Expired',
    'refund_pending' => 'Refund pending',
    'partially_refunded' => 'Partially refunded',
    'refunded' => 'Refunded',
];
?>
<div class="page-heading receipt-toolbar">
    <div>
        <span class="eyebrow">RECEIPT</span>
        <h1><?= esc($appointment['reference_number']) ?></h1>
        <p>Booking receipt for <?= count($appointment['visit_sessions']) > 1 ? 'visit ' . esc($appointment['visit_reference']) : esc($appointment['service_name']) ?>.</p>
    </div>
    <div class="receipt-toolbar-actions">
        <button class="primary-btn" type="button" onclick="window.print()"><?= icon('receipt') ?> Print / save PDF</button>
        <a class="secondary-btn" href="<?= site_url('appointments/' . $appointment['id']) ?>"><?= icon('arrow-left') ?> Back to booking</a>
    </div>
</div>

<article class="receipt-sheet">
    <header class="receipt-sheet-head">
        <div>
            <span class="brand-mark small" aria-hidden="true">L</span>
            <div>
                <strong>LUMÉ Beauty Studio</strong>
                <span>Cebu · By appointment only</span>
            </div>
        </div>
        <div class="receipt-sheet-meta">
            <span class="eyebrow">RECEIPT</span>
            <strong><?= esc($appointment['reference_number']) ?></strong>
            <small>Issued <?= esc(date('M j, Y')) ?></small>
        </div>
    </header>

    <div class="receipt-sheet-rows">
        <div class="receipt-row"><span>Client</span><strong><?= esc(session('user_name')) ?></strong></div>
        <?php if ($appointment['visit_sessions'] !== []): ?>
            <?php foreach ($appointment['visit_sessions'] as $session): ?>
                <div class="receipt-row">
                    <span>
                        <?= esc($session['service_name']) ?>
                        <?php if (! empty($session['addon_names'])): ?>
                            <small>+ <?= esc($session['addon_names']) ?></small>
                        <?php endif ?>
                        · <?= esc(date('l, M j, Y', strtotime($session['appointment_date']))) ?>
                    </span>
                    <strong><?= esc(substr($session['start_time'], 0, 5)) ?>–<?= esc(substr($session['end_time'], 0, 5)) ?> · <?= esc(trim($session['stylist_first'] . ' ' . $session['stylist_last'])) ?></strong>
                </div>
            <?php endforeach ?>
        <?php else: ?>
            <div class="receipt-row"><span>Service</span><strong><?= esc($appointment['service_name']) ?></strong></div>
            <div class="receipt-row"><span>Stylist</span><strong><?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?></strong></div>
            <div class="receipt-row"><span>Schedule</span><strong><?= esc(date('l, M j, Y', strtotime($appointment['appointment_date']))) ?>, <?= esc(substr($appointment['start_time'], 0, 5)) ?> – <?= esc(substr($appointment['end_time'], 0, 5)) ?></strong></div>
            <div class="receipt-row"><span>Duration</span><strong><?= esc($appointment['duration_minutes']) ?> minutes</strong></div>
        <?php endif ?>
        <div class="receipt-row"><span>Payment status</span><strong><?= esc($paymentLabels[$payment] ?? $payment) ?></strong></div>
        <?php if ($appointment['paid_at']): ?>
            <div class="receipt-row"><span>Deposit received</span><strong><?= esc(date('M j, Y g:i A', strtotime($appointment['paid_at']))) ?></strong></div>
        <?php endif ?>
    </div>

    <div class="receipt-sheet-totals">
        <div><span>Service total</span><strong>₱<?= esc(number_format((float) $appointment['total_amount'], 2)) ?></strong></div>
        <div><span>Deposit (<?= esc((float) $appointment['deposit_percentage']) ?>%)</span><strong>₱<?= esc(number_format((float) $appointment['deposit_amount'], 2)) ?></strong></div>
        <div class="receipt-sheet-total"><span><?= $paid ? 'Deposit paid' : ($refunded ? 'Refunded' : 'Deposit due') ?></span><strong>₱<?= esc(number_format((float) $appointment['deposit_amount'], 2)) ?></strong></div>
        <div>
            <span><?= $fullyPaid ? 'Balance paid in studio' : 'Balance due at studio' ?></span>
            <strong>₱<?= esc(number_format($fullyPaid ? $balanceAmount : (float) $appointment['remaining_balance'], 2)) ?></strong>
        </div>
    </div>

    <footer class="receipt-sheet-foot">
        <p><?= $fullyPaid ? 'This receipt covers the full service total.' : 'This receipt covers the reservation deposit only. The remaining balance is settled at the studio after your service.' ?></p>
        <p>Questions? Reply to your booking confirmation or contact the salon with <?= esc($appointment['reference_number']) ?>.</p>
    </footer>
</article>
<?= $this->endSection() ?>
