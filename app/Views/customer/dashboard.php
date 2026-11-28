<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$greeting = (int) date('G') < 12 ? 'Good morning' : ((int) date('G') < 18 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string) session('user_name')))[0] ?: 'there';
$statusClass = [
    'pending_payment' => 'pending',
    'confirmed' => 'confirmed',
    'in_progress' => 'checked',
    'completed' => 'completed',
    'cancelled' => 'cancelled',
    'expired' => 'expired',
    'no_show' => 'cancelled',
];
$statusLabel = [
    'pending_payment' => 'Awaiting deposit',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In service',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'expired' => 'Hold expired',
    'no_show' => 'No-show',
];
$paymentLabel = [
    'unpaid' => 'Deposit due',
    'checkout_pending' => 'Checkout open',
    'deposit_paid' => 'Deposit paid',
    'fully_paid' => 'Fully paid',
    'payment_failed' => 'Payment failed',
    'expired' => 'Expired',
    'refund_pending' => 'Refund pending',
    'partially_refunded' => 'Partially refunded',
    'refunded' => 'Refunded',
];
$paymentDue = $upcoming && in_array($upcoming['payment_status'], ['unpaid', 'checkout_pending', 'payment_failed'], true);
$otherDue = array_values(array_filter(
    $due,
    static fn (array $row): bool => (int) $row['id'] === (int) ($row['transaction_appointment_id'] ?? 0)
        && (! $upcoming || (int) $row['transaction_appointment_id'] !== (int) ($upcoming['transaction_appointment_id'] ?? 0))
));
$isToday = $upcoming && $upcoming['appointment_date'] === date('Y-m-d');
$canChangeUpcoming = $upcoming
    && in_array($upcoming['status'], ['pending_payment', 'confirmed'], true)
    && strtotime($upcoming['appointment_date'] . ' ' . $upcoming['start_time']) > time();
?>
<div class="dash">
    <div class="page-heading dash-heading">
        <div>
            <h1><?= esc($greeting) ?>, <?= esc($firstName) ?>.</h1>
            <p>Your next visit, payments and recent bookings.</p>
        </div>
    </div>

    <?php if ($upcoming): ?>
        <section class="dash-feature" aria-labelledby="next-appointment">
            <div class="dash-feature-copy">
                <div class="dash-feature-top">
                    <span class="eyebrow">NEXT APPOINTMENT</span>
                    <span class="status <?= esc($statusClass[$upcoming['status']] ?? 'cancelled') ?>">
                        <?= esc($statusLabel[$upcoming['status']] ?? $upcoming['status']) ?>
                    </span>
                </div>

                <h2 id="next-appointment"><?= esc($upcoming['service_name']) ?></h2>
                <p><?= $isToday ? 'Today' : esc(date('l', strtotime($upcoming['appointment_date']))) ?> with <?= esc($upcoming['stylist_first'] . ' ' . $upcoming['stylist_last']) ?></p>

                <dl class="dash-figures">
                    <div>
                        <dt>Date</dt>
                        <dd><?= esc(date('M j', strtotime($upcoming['appointment_date']))) ?></dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd><?= esc(date('g:i A', strtotime($upcoming['start_time']))) ?> <span>– <?= esc(date('g:i A', strtotime($upcoming['end_time']))) ?></span></dd>
                    </div>
                    <div>
                        <dt>Payment</dt>
                        <dd class="dash-figure-text">
                            <?= esc($paymentLabel[$upcoming['payment_status']] ?? 'Unpaid') ?><?= $paymentDue ? ' · ₱' . esc(number_format((float) $upcoming['deposit_amount'], 2)) : '' ?>
                        </dd>
                    </div>
                </dl>

                <div class="dash-feature-actions">
                    <?php if ($upcoming['status'] === 'pending_payment'): ?>
                        <a class="primary-btn" href="<?= site_url('payments/' . $upcoming['id']) ?>">Pay deposit</a>
                    <?php else: ?>
                        <a class="primary-btn" href="<?= site_url('appointments/' . $upcoming['id']) ?>">View details</a>
                    <?php endif ?>
                    <a class="secondary-btn" href="<?= site_url('appointments/' . $upcoming['id'] . '/calendar') ?>">Add to calendar</a>
                    <?php if ($canChangeUpcoming): ?>
                        <a class="text-btn" href="<?= site_url('appointments/' . $upcoming['id'] . '/reschedule') ?>">Reschedule</a>
                    <?php endif ?>
                </div>
            </div>

            <figure class="dash-feature-visual">
                <img src="<?= base_url('assets/img/lume-still-life.jpg') ?>" alt="" width="1400" height="2100" decoding="async">
            </figure>
        </section>
    <?php else: ?>
        <section class="dash-feature dash-feature-empty" aria-labelledby="studio-statement">
            <div class="dash-feature-copy">
                <span class="eyebrow">YOUR NEXT VISIT STARTS HERE</span>
                <h2 id="studio-statement">Make a little time <em>for you.</em></h2>
                <p>Browse our services, choose a time that works for you, and we’ll take care of the rest.</p>
                <div class="dash-feature-actions">
                    <a class="primary-btn" href="<?= site_url('book') ?>">Browse services &amp; book</a>
                </div>
            </div>
            <figure class="dash-feature-visual">
                <img src="<?= base_url('assets/img/lume-still-life.jpg') ?>" alt="" width="1400" height="2100" decoding="async">
            </figure>
        </section>
    <?php endif ?>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-header">
                <div>
                    <span class="eyebrow">HISTORY</span>
                    <h3>Recent bookings</h3>
                </div>
                <a class="text-btn" href="<?= site_url('appointments') ?>">View all <?= icon('arrow-right') ?></a>
            </div>

            <?php if ($recent === []): ?>
                <div class="empty-state">
                    <span class="empty-icon"><?= icon('receipt') ?></span>
                    <strong>No history yet</strong>
                    <p>Your reservation history will appear here.</p>
                </div>
            <?php else: ?>
                <ul class="history-list">
                    <?php foreach ($recent as $item): ?>
                        <li class="history-row">
                            <span class="history-date">
                                <strong><?= esc(date('M j', strtotime($item['appointment_date']))) ?></strong>
                                <span><?= esc(substr($item['start_time'], 0, 5)) ?></span>
                            </span>
                            <span class="history-info">
                                <strong><?= esc($item['service_name']) ?></strong>
                                <span>with <?= esc($item['stylist_first'] . ' ' . $item['stylist_last']) ?></span>
                            </span>
                            <span class="status <?= esc($statusClass[$item['status']] ?? 'cancelled') ?>">
                                <?= esc($statusLabel[$item['status']] ?? $item['status']) ?>
                            </span>
                            <a class="icon-link" href="<?= site_url('appointments/' . $item['id']) ?>" aria-label="View details for <?= esc($item['service_name']) ?>">
                                <?= icon('chevron-right') ?>
                            </a>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </section>

        <aside class="stack">
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <span class="eyebrow">PAYMENTS</span>
                        <h3>Deposits due</h3>
                    </div>
                    <strong class="amount-figure">₱<?= esc(number_format((float) $dueTotal, 2)) ?></strong>
                </div>

                <?php if ($otherDue === []): ?>
                    <p class="muted-note"><?= $dueTotal > 0 ? 'Your deposit is included with the next appointment above.' : 'Nothing outstanding. Every reservation is settled.' ?></p>
                <?php else: ?>
                    <ul class="due-list">
                        <?php foreach ($otherDue as $item): ?>
                            <li class="due-row">
                                <span class="due-info">
                                    <strong><?= esc($item['service_name']) ?></strong>
                                    <span>
                                        <?= esc(date('M j, Y', strtotime($item['appointment_date']))) ?>
                                        <?php if ((int) $item['id'] === (int) ($item['transaction_appointment_id'] ?? 0)): ?>
                                            · ₱<?= esc(number_format((float) $item['deposit_amount'], 2)) ?>
                                        <?php else: ?>
                                            · Part of visit
                                        <?php endif ?>
                                    </span>
                                </span>
                                <a class="action-btn check" href="<?= site_url('payments/' . $item['id']) ?>">Pay</a>
                            </li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </section>

            <section class="panel studio-note">
                <span class="eyebrow">THE STUDIO</span>
                <h3>Before your visit</h3>
                <ul class="note-list">
                    <li><?= icon('clock') ?><span><?= esc($studioDays) ?><?= $studioHours !== '' ? ', ' . esc($studioHours) : '' ?>. Studio time (Asia/Manila).</span></li>
                    <li><?= icon('wallet') ?><span>A 20% deposit confirms your slot; the balance is settled in studio.</span></li>
                    <li><?= icon('calendar') ?><span>Unpaid holds are released 15 minutes after booking.</span></li>
                </ul>
            </section>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>
