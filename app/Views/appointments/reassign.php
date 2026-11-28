<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">APPOINTMENT · REASSIGN</span>
        <h1>Change stylist</h1>
        <p>Only qualified stylists who are free at the booked time are listed.</p>
    </div>
    <a class="secondary-btn" href="<?= site_url('appointments') ?>"><?= icon('arrow-left') ?> Back to appointments</a>
</div>

<section class="panel">
    <div class="panel-header">
        <div>
            <span class="eyebrow">RESERVATION <?= esc($appointment['reference_number']) ?></span>
            <h3><?= esc($appointment['service_name']) ?></h3>
        </div>
    </div>

    <div class="receipt-rows">
        <div class="receipt-row"><span>Customer</span><strong><?= esc($appointment['customer_first'] . ' ' . $appointment['customer_last']) ?></strong></div>
        <div class="receipt-row"><span>Current stylist</span><strong><?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?></strong></div>
        <div class="receipt-row"><span>Date</span><strong><?= esc(date('l, M j, Y', strtotime($appointment['appointment_date']))) ?></strong></div>
        <div class="receipt-row"><span>Time</span><strong><?= esc(substr($appointment['start_time'], 0, 5) . ' – ' . substr($appointment['end_time'], 0, 5)) ?></strong></div>
    </div>
</section>

<?php if ($alternatives === []): ?>
    <div class="notice">
        <?= icon('alert') ?>
        <div>
            <strong>No replacement stylist is free at this time.</strong>
            <p>Ask the customer to reschedule, or free a slot and try again.</p>
        </div>
    </div>
<?php else: ?>
    <form class="panel form-panel" method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/reassign') ?>">
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="stylist_id">Replacement stylist</label>
            <select id="stylist_id" name="stylist_id" required>
                <?php foreach ($alternatives as $stylist): ?>
                    <option value="<?= (int) $stylist['stylist_id'] ?>"><?= esc($stylist['stylist_name']) ?></option>
                <?php endforeach ?>
            </select>
            <p class="form-note">The customer is not notified automatically yet. Tell them about the change.</p>
        </div>

        <div class="form-actions">
            <button class="primary-btn" type="submit" onclick="return confirm('Reassign this appointment to the selected stylist?')">Reassign appointment</button>
        </div>
    </form>
<?php endif ?>
<?= $this->endSection() ?>
