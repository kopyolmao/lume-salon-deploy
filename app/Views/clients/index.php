<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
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
    'pending_payment' => 'Pending Payment',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'expired' => 'Expired',
    'no_show' => 'No-show',
];
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">CUSTOMERS</span>
        <h1>Clients</h1>
        <p>Scan every registered client, then open a row for contact details and booking history.</p>
    </div>
    <span class="heading-count"><?= esc($pager->getTotal()) ?> client<?= $pager->getTotal() === 1 ? '' : 's' ?></span>
</div>

<?php if ($customers === []): ?>
    <div class="panel">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('users') ?></span>
            <strong>No registered clients</strong>
            <p>Clients appear here after they create an account.</p>
        </div>
    </div>
<?php else: ?>
    <div class="staff-list">
        <?php foreach ($customers as $customer): ?>
            <?php
            $customerId = (int) $customer['id'];
            $summary = $summaries[$customerId] ?? ['count' => 0, 'next' => null, 'last' => null];
            $history = array_slice(array_reverse($bookings[$customerId] ?? []), 0, 5);
            $name = $customer['first_name'] . ' ' . $customer['last_name'];
            $when = $summary['next'] ?? $summary['last'];
            $whenLabel = $summary['next'] ? 'Next' : 'Last visit';
            ?>
            <details class="staff-row client-row">
                <summary class="staff-row-summary client-row-summary">
                    <span class="staff-avatar staff-avatar-sm" aria-hidden="true"><?= esc(strtoupper(substr($customer['first_name'], 0, 1) . substr($customer['last_name'], 0, 1))) ?></span>
                    <span class="staff-row-name">
                        <strong><?= esc($name) ?></strong>
                        <small><?= esc($customer['email']) ?></small>
                    </span>
                    <span class="staff-row-shift">
                        <span class="staff-row-label">Bookings</span>
                        <strong><?= esc($summary['count']) ?></strong>
                    </span>
                    <span class="staff-row-shift client-row-when">
                        <span class="staff-row-label"><?= esc($whenLabel) ?></span>
                        <?php if ($when): ?>
                            <strong><?= esc(date('M j, Y', strtotime($when['appointment_date']))) ?></strong>
                        <?php else: ?>
                            <strong class="is-muted">No visits</strong>
                        <?php endif ?>
                    </span>
                    <span class="staff-row-chevron" aria-hidden="true"><?= icon('chevron-right') ?></span>
                </summary>

                <div class="staff-row-body">
                    <div class="staff-detail-grid">
                        <div class="staff-detail">
                            <h4>Contact</h4>
                            <ul class="contact-list">
                                <li><?= icon('info') ?><span><?= esc($customer['email']) ?></span></li>
                                <li><?= icon('pin') ?><span><?= esc($customer['phone'] ?: 'No phone on file') ?></span></li>
                            </ul>
                        </div>

                        <div class="staff-detail">
                            <h4>Account</h4>
                            <ul class="contact-list">
                                <li><?= icon('calendar') ?><span>Joined <?= esc(date('M j, Y', strtotime($customer['created_at']))) ?></span></li>
                                <li><?= icon('receipt') ?><span><?= esc($summary['count']) ?> booking<?= $summary['count'] === 1 ? '' : 's' ?> on record</span></li>
                            </ul>
                        </div>

                        <div class="staff-detail staff-detail-full">
                            <div class="client-bookings-head">
                                <h4>Recent bookings</h4>
                                <a class="text-btn" href="<?= site_url('appointments?q=' . urlencode($customer['email'])) ?>">All appointments <?= icon('arrow-right') ?></a>
                            </div>

                            <?php if ($history === []): ?>
                                <p class="muted-note">No bookings yet.</p>
                            <?php else: ?>
                                <ul class="history-list">
                                    <?php foreach ($history as $booking): ?>
                                        <li class="history-row">
                                            <span class="history-date">
                                                <strong><?= esc(date('M j', strtotime($booking['appointment_date']))) ?></strong>
                                                <span><?= esc(substr($booking['start_time'], 0, 5)) ?></span>
                                            </span>
                                            <span class="history-info">
                                                <strong><?= esc($booking['service_name'] ?? 'Service') ?></strong>
                                                <span>with <?= esc(trim(($booking['stylist_first'] ?? '') . ' ' . ($booking['stylist_last'] ?? ''))) ?></span>
                                            </span>
                                            <span class="status <?= esc($statusClass[$booking['status']] ?? 'cancelled') ?>">
                                                <?= esc($statusLabel[$booking['status']] ?? $booking['status']) ?>
                                            </span>
                                        </li>
                                    <?php endforeach ?>
                                </ul>
                            <?php endif ?>
                        </div>
                    </div>
                </div>
            </details>
        <?php endforeach ?>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <nav class="pager" aria-label="Client pages">
            <?= $pager->links() ?>
        </nav>
    <?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
