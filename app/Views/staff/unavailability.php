<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">TEAM · AVAILABILITY</span>
        <h1>Stylist unavailability</h1>
        <p>Block a stylist for a date and time. Blocked slots disappear from booking immediately.</p>
    </div>
    <a class="secondary-btn" href="<?= site_url('staff/availability') ?>"><?= icon('calendar') ?> Team calendar</a>
</div>

<?php if ($canManage): ?>
    <form class="panel form-panel" method="post" action="<?= site_url('staff/unavailability') ?>">
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-group">
                <label for="stylist_id">Stylist</label>
                <select id="stylist_id" name="stylist_id" required>
                    <?php foreach ($stylists as $stylist): ?>
                        <option value="<?= (int) $stylist['id'] ?>" <?= (int) $stylist['is_active'] === 0 ? 'disabled' : '' ?>>
                            <?= esc($stylist['first_name'] . ' ' . $stylist['last_name']) ?><?= (int) $stylist['is_active'] === 0 ? ' (inactive)' : '' ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </div>

            <div class="form-group">
                <label for="block_date">Date</label>
                <input type="date" id="block_date" name="block_date" min="<?= esc(date('Y-m-d')) ?>" value="<?= esc(old('block_date', date('Y-m-d'))) ?>" required>
            </div>

            <div class="form-group">
                <label for="start_time">From</label>
                <input type="time" id="start_time" name="start_time" value="<?= esc(old('start_time', '09:00')) ?>" required>
            </div>

            <div class="form-group">
                <label for="end_time">To</label>
                <input type="time" id="end_time" name="end_time" value="<?= esc(old('end_time', '10:00')) ?>" required>
            </div>

            <div class="form-group full">
                <label for="reason">Reason (optional)</label>
                <input type="text" id="reason" name="reason" maxlength="255" value="<?= esc(old('reason')) ?>" placeholder="Training, personal leave, break">
            </div>
        </div>

        <div class="form-actions">
            <button class="primary-btn" type="submit">Block this time</button>
        </div>
    </form>
<?php endif ?>

<section class="panel">
    <div class="panel-header">
        <div>
            <span class="eyebrow">UPCOMING</span>
            <h3>Blocked times</h3>
        </div>
    </div>

    <?php if ($blocks === []): ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('calendar') ?></span>
            <strong>No blocked times</strong>
            <p>Blocked dates and times will appear here.</p>
        </div>
    <?php else: ?>
        <div class="conflict-list">
            <?php foreach ($blocks as $block): ?>
                <div class="conflict-row">
                    <div>
                        <strong><?= esc($block['first_name'] . ' ' . $block['last_name']) ?></strong>
                        <span>
                            <?= esc(date('M j, Y', strtotime($block['block_date']))) ?> ·
                            <?= esc(substr($block['start_time'], 0, 5) . ' – ' . substr($block['end_time'], 0, 5)) ?>
                        </span>
                        <small><?= esc($block['reason'] ?: 'No reason recorded') ?></small>
                    </div>
                    <?php if ($canManage): ?>
                        <form class="action-form" method="post" action="<?= site_url('staff/unavailability/' . $block['id'] . '/delete') ?>" onsubmit="return confirm('Remove this blocked time?')">
                            <?= csrf_field() ?>
                            <button class="action-btn cancel" type="submit">Remove</button>
                        </form>
                    <?php endif ?>
                </div>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
<?php if ($conflicts !== []): ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">ACTION NEEDED</span>
                <h3>Affected bookings</h3>
            </div>
            <span class="status pending"><?= count($conflicts) ?> to review</span>
        </div>
        <p class="auth-hint">These active bookings overlap a blocked period. Reassign each one to a qualified stylist who is free at the booked time, then tell the customer about the change.</p>

        <div class="conflict-list">
            <?php foreach ($conflicts as $conflict): ?>
                <div class="conflict-row">
                    <div>
                        <strong><?= esc($conflict['customer_first'] . ' ' . $conflict['customer_last']) ?></strong>
                        <span>
                            <?= esc($conflict['service_name']) ?> ·
                            <?= esc(date('M j, Y', strtotime($conflict['appointment_date']))) ?>
                            <?= esc(substr($conflict['start_time'], 0, 5) . ' – ' . substr($conflict['end_time'], 0, 5)) ?>
                        </span>
                        <small>
                            Blocked <?= esc(substr($conflict['block_start'], 0, 5) . ' – ' . substr($conflict['block_end'], 0, 5)) ?>
                            · <?= esc($conflict['status'] === 'confirmed' ? 'Confirmed' : 'Awaiting deposit') ?>
                        </small>
                    </div>
                    <?php if ($canManage): ?>
                        <a class="action-btn" href="<?= site_url('appointments/' . $conflict['id'] . '/reassign') ?>">Find replacement</a>
                    <?php endif ?>
                </div>
            <?php endforeach ?>
        </div>
    </section>
<?php endif ?>
<?= $this->endSection() ?>
