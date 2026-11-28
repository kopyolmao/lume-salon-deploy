<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$role = session('role');
$isCustomer = $role === 'customer';
$isStaff = in_array($role, ['superadmin', 'manager', 'receptionist'], true);
$isStylist = $role === 'stylist';
$nowTs = time();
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
$paymentClass = [
    'unpaid' => 'is-unpaid',
    'checkout_pending' => 'is-pending',
    'deposit_paid' => 'is-paid',
    'fully_paid' => 'is-paid',
    'payment_failed' => 'is-failed',
    'expired' => 'is-muted',
    'refund_pending' => 'is-refund',
    'partially_refunded' => 'is-refund',
    'refunded' => 'is-refund',
];
$paymentLabel = [
    'unpaid' => 'Unpaid',
    'checkout_pending' => 'Checkout open',
    'deposit_paid' => 'Deposit paid',
    'fully_paid' => 'Paid',
    'payment_failed' => 'Failed',
    'expired' => 'Expired',
    'refund_pending' => 'Refund pending',
    'partially_refunded' => 'Partially refunded',
    'refunded' => 'Refunded',
];
?>
<div class="page-heading">
    <div>
        <span class="eyebrow"><?= $isCustomer ? 'MY BOOKINGS' : 'MANAGEMENT' ?></span>
        <h1><?= $isCustomer ? 'My bookings' : 'Appointments' ?></h1>
        <p><?= $isCustomer ? 'Your reservations, payments and status.' : 'Manage reservations, payments and attendance.' ?></p>
    </div>
    <?php if ($isCustomer): ?>
        <a class="primary-btn" href="<?= site_url('book') ?>"><?= icon('plus') ?> Book appointment</a>
    <?php endif ?>
</div>

<?php if (! $isCustomer): ?>
    <div class="info-banner">
        <?= icon('info') ?>
        <div>
            <strong>Deposit and status rules</strong>
            <p>A 20% deposit confirms a booking. Check-in opens at the scheduled start and completion at the scheduled end; front desk staff may do either on the stylist's behalf.</p>
        </div>
    </div>
<?php endif ?>

<section class="table-panel">
    <div class="table-toolbar">
        <form method="get" action="<?= site_url('appointments') ?>">
            <div class="table-search">
                <?= icon('search') ?>
                <input type="search" name="q" placeholder="Search client or service" aria-label="Search client or service" value="<?= esc($q) ?>">
            </div>
            <select id="statusFilter" name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                <option value="pending_payment" <?= $status === 'pending_payment' ? 'selected' : '' ?>>Pending payment</option>
                <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                <option value="in_progress" <?= $status === 'in_progress' ? 'selected' : '' ?>>In progress</option>
                <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
                <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>Expired</option>
                <option value="no_show" <?= $status === 'no_show' ? 'selected' : '' ?>>No-show</option>
            </select>
            <button class="secondary-btn" type="submit">Filter</button>
        </form>
        <span class="table-count"><?= esc($pager->getTotal()) ?> record<?= $pager->getTotal() === 1 ? '' : 's' ?></span>
    </div>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <?php if (! $isCustomer): ?><th scope="col">Client</th><?php endif ?>
                    <th scope="col">Service</th>
                    <th scope="col">Staff</th>
                    <th scope="col">Schedule</th>
                    <th scope="col">Payment</th>
                    <th scope="col">Status</th>
                    <th scope="col" aria-label="Actions"></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($appointments === []): ?>
                    <tr>
                        <td colspan="<?= $isCustomer ? 6 : 7 ?>">
                            <div class="empty-state">
                                <span class="empty-icon"><?= icon('calendar') ?></span>
                                <strong><?= $isCustomer ? 'No reservations yet' : 'No appointments found' ?></strong>
                                <p><?= $isCustomer ? 'Book your first appointment to see it here.' : 'Try a different search or status filter.' ?></p>
                            </div>
                        </td>
                    </tr>
                <?php endif ?>
                <?php foreach ($appointments as $appointment): ?>
                    <?php
                    $payment = $appointment['payment_status'] ?? 'unpaid';
                    $scheduledStart = strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']);
                    $scheduledEnd = strtotime($appointment['appointment_date'] . ' ' . $appointment['end_time']);
                    $actualStart = ! empty($appointment['started_at']) ? strtotime($appointment['started_at']) : null;
                    $actualEnd = ! empty($appointment['completed_at']) ? strtotime($appointment['completed_at']) : null;
                    $actualMinutes = $actualStart && $actualEnd && $actualEnd >= $actualStart
                        ? intdiv($actualEnd - $actualStart, 60)
                        : null;
                    $canCheckIn = $appointment['status'] === 'confirmed'
                        && $nowTs >= $scheduledStart
                        && $nowTs < $scheduledEnd;
                    $canComplete = $appointment['status'] === 'in_progress' && $nowTs >= $scheduledEnd;
                    $isTransactionAnchor = (int) ($appointment['transaction_appointment_id'] ?? 0) === (int) $appointment['id'];
                    ?>
                    <tr>
                        <?php if (! $isCustomer): ?>
                            <td data-label="Client">
                                <div class="client-cell">
                                    <span class="client-avatar"><?= esc(strtoupper(substr($appointment['customer_first'], 0, 1) . substr($appointment['customer_last'], 0, 1))) ?></span>
                                    <span>
                                        <strong><?= esc($appointment['customer_first'] . ' ' . $appointment['customer_last']) ?></strong>
                                        <small><?= esc($appointment['customer_email']) ?></small>
                                    </span>
                                </div>
                            </td>
                        <?php endif ?>
                        <td data-label="Service"><strong class="cell-strong"><?= esc($appointment['service_name']) ?></strong></td>
                        <td data-label="Staff"><?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?></td>
                        <td data-label="Schedule">
                            <strong class="cell-strong"><?= esc(date('M j, Y', strtotime($appointment['appointment_date']))) ?></strong>
                            <small class="cell-muted"><?= esc(substr($appointment['start_time'], 0, 5)) ?> – <?= esc(substr($appointment['end_time'], 0, 5)) ?></small>
                            <?php if ($actualStart !== null): ?>
                                <small class="cell-muted">
                                    Started <?= esc(date('g:i A', $actualStart)) ?>
                                    <?php if ($actualMinutes !== null): ?> · took <?= esc($actualMinutes) ?> min<?php endif ?>
                                </small>
                            <?php endif ?>
                        </td>
                        <td data-label="Payment">
                            <span class="payment-status <?= esc($paymentClass[$payment] ?? '') ?>">
                                <?= esc($paymentLabel[$payment] ?? 'Unpaid') ?>
                            </span>
                        </td>
                        <td data-label="Status">
                            <span class="status <?= esc($statusClass[$appointment['status']] ?? 'cancelled') ?>">
                                <?= esc($statusLabel[$appointment['status']] ?? $appointment['status']) ?>
                            </span>
                        </td>
                        <td class="cell-actions" data-label="Actions">
                            <div class="action-buttons">
                                <?php if ($isCustomer): ?>
                                    <?php if ($appointment['status'] === 'pending_payment' && in_array($payment, ['unpaid', 'checkout_pending', 'payment_failed'], true)): ?>
                                        <a class="action-btn check" href="<?= site_url('payments/' . $appointment['id']) ?>">Pay deposit</a>
                                    <?php else: ?>
                                        <a class="action-btn" href="<?= site_url('appointments/' . $appointment['id']) ?>">Details</a>
                                    <?php endif ?>
                                    <?php if (in_array($appointment['status'], ['pending_payment', 'confirmed'], true) && $scheduledStart > $nowTs): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/cancel') ?>" onsubmit="return confirm('<?= (int) ($appointment['visit_session_count'] ?? 0) > 1 ? 'Cancel this entire visit and all its services?' : 'Cancel this reservation?' ?>')">
                                            <?= csrf_field() ?>
                                            <button class="action-btn cancel" type="submit"><?= (int) ($appointment['visit_session_count'] ?? 0) > 1 ? 'Cancel visit' : 'Cancel' ?></button>
                                        </form>
                                    <?php endif ?>
                                <?php else: ?>
                                    <?php if (($isStaff || $isStylist) && $canCheckIn): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="in_progress">
                                            <button class="action-btn check" type="submit">Check in</button>
                                        </form>
                                    <?php elseif (($isStaff || $isStylist) && $appointment['status'] === 'confirmed' && $nowTs < $scheduledStart): ?>
                                        <span class="cell-muted">Starts <?= esc(date('g:i A', $scheduledStart)) ?></span>
                                    <?php endif ?>
                                    <?php if (($isStaff || $isStylist) && $canComplete): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="completed">
                                            <button class="action-btn complete" type="submit">Complete</button>
                                        </form>
                                    <?php elseif (($isStaff || $isStylist) && $appointment['status'] === 'in_progress' && $nowTs < $scheduledEnd): ?>
                                        <span class="cell-muted">Ends <?= esc(date('g:i A', $scheduledEnd)) ?></span>
                                    <?php endif ?>
                                    <?php if ($isStaff && in_array($appointment['status'], ['pending_payment', 'confirmed'], true) && $scheduledStart > $nowTs): ?>
                                        <a class="action-btn" href="<?= site_url('appointments/' . $appointment['id'] . '/reassign') ?>">Reassign</a>
                                    <?php endif ?>
                                    <?php if ($isStaff && $isTransactionAnchor && $payment === 'refund_pending'): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/refund') ?>" onsubmit="return confirm('Refund this deposit through PayMongo?')">
                                            <?= csrf_field() ?>
                                            <button class="action-btn cancel" type="submit">Refund deposit</button>
                                        </form>
                                    <?php endif ?>
                                    <?php if ($isStaff && $isTransactionAnchor && $payment === 'deposit_paid' && (float) $appointment['remaining_balance'] > 0 && in_array($appointment['status'], ['in_progress', 'completed'], true)): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/balance') ?>">
                                            <?= csrf_field() ?>
                                            <select name="method" aria-label="Balance payment method" required>
                                                <option value="cash">Cash</option>
                                                <option value="card">Card</option>
                                                <option value="gcash">GCash</option>
                                                <option value="bank_transfer">Bank transfer</option>
                                            </select>
                                            <button class="action-btn complete" type="submit">Settle balance</button>
                                        </form>
                                    <?php endif ?>
                                    <?php if ($isStaff && in_array($appointment['status'], ['pending_payment', 'confirmed'], true)): ?>
                                        <form class="action-form" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="cancelled">
                                            <button class="action-btn cancel" type="submit">Cancel</button>
                                        </form>
                                    <?php endif ?>
                                    <?php if (! $isCustomer && in_array($appointment['status'], ['completed', 'cancelled', 'expired', 'no_show'], true)): ?>
                                        <span class="cell-muted">—</span>
                                    <?php endif ?>
                                <?php endif ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <nav class="pager" aria-label="Appointment pages">
            <?= $pager->links() ?>
        </nav>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
