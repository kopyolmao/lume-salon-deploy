<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$todayWeekday = (int) date('w');
$timeLabel = static fn (?string $time): string => $time === null ? '' : substr($time, 0, 5);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">TEAM</span>
        <h1>Staff</h1>
        <p>Scan the team at a glance, then open a stylist for contact details and weekly hours.</p>
    </div>
    <span class="heading-actions">
        <span class="heading-count"><?= esc(count($staff)) ?> professional<?= count($staff) === 1 ? '' : 's' ?></span>
        <a class="secondary-btn" href="<?= site_url('staff/availability') ?>"><?= icon('calendar') ?> Availability calendar</a>
        <?php if ($canManage): ?>
            <a class="primary-btn" href="<?= site_url('staff/new') ?>"><?= icon('plus') ?> Add staff</a>
        <?php endif ?>
    </span>
</div>

<?php if ($staff === []): ?>
    <div class="panel">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('team') ?></span>
            <strong>No stylists yet</strong>
            <p>Run the seeder or add staff to build the team.</p>
        </div>
    </div>
<?php else: ?>
    <div class="staff-list">
        <?php foreach ($staff as $member): ?>
            <?php
            $memberId = (int) $member['id'];
            $skills = $skillMap[$memberId] ?? [];
            $schedule = $scheduleMap[$memberId] ?? [];
            $todayShift = $schedule[$todayWeekday] ?? null;
            $workingDays = array_filter($schedule, static fn (array $row): bool => (int) $row['is_working_day'] === 1);
            $todayBookings = $todayMap[$memberId] ?? 0;
            $name = $member['first_name'] . ' ' . $member['last_name'];

            $scheduleDate = date('Y-m-d');
            for ($offset = 0; $offset < 7; $offset++) {
                $candidate = date('Y-m-d', strtotime('+' . $offset . ' days'));
                $candidateShift = $schedule[(int) date('w', strtotime($candidate))] ?? null;

                if ($candidateShift && (int) $candidateShift['is_working_day'] === 1) {
                    $scheduleDate = $candidate;
                    break;
                }
            }
            ?>
            <details class="staff-row">
                <summary class="staff-row-summary">
                    <span class="staff-avatar staff-avatar-sm" aria-hidden="true"><?= esc(strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1))) ?></span>
                    <span class="staff-row-name">
                        <strong><?= esc($name) ?></strong>
                        <small><?= esc(count($workingDays)) ?> day<?= count($workingDays) === 1 ? '' : 's' ?>/week · <?= esc(count($skills)) ?> service<?= count($skills) === 1 ? '' : 's' ?></small>
                    </span>
                    <span class="staff-row-shift">
                        <span class="staff-row-label">Today</span>
                        <?php if ($todayShift && (int) $todayShift['is_working_day'] === 1): ?>
                            <strong><?= esc($timeLabel($todayShift['start_time'])) ?>–<?= esc($timeLabel($todayShift['end_time'])) ?></strong>
                        <?php else: ?>
                            <strong class="is-muted">Day off</strong>
                        <?php endif ?>
                    </span>
                    <span class="staff-row-shift">
                        <span class="staff-row-label">Bookings</span>
                        <strong><?= esc($todayBookings) ?> today</strong>
                    </span>
                    <span class="status <?= (int) $member['is_active'] === 1 ? 'confirmed' : 'expired' ?>"><?= (int) $member['is_active'] === 1 ? 'Active' : 'Inactive' ?></span>
                    <span class="staff-row-chevron" aria-hidden="true"><?= icon('chevron-right') ?></span>
                </summary>

                <div class="staff-row-body">
                    <div class="staff-detail-grid">
                        <div class="staff-detail">
                            <h4>Contact</h4>
                            <ul class="contact-list">
                                <li><?= icon('info') ?><span><?= esc($member['email']) ?></span></li>
                                <li><?= icon('pin') ?><span><?= esc($member['phone'] ?: 'No phone on file') ?></span></li>
                            </ul>
                        </div>

                        <div class="staff-detail">
                            <h4>Services</h4>
                            <div class="skill-chips">
                                <?php if ($skills === []): ?>
                                    <span class="chip is-muted">No services assigned</span>
                                <?php else: ?>
                                    <?php foreach ($skills as $skill): ?>
                                        <span class="chip"><?= esc($skill) ?></span>
                                    <?php endforeach ?>
                                <?php endif ?>
                            </div>
                        </div>

                        <div class="staff-detail staff-detail-full">
                            <h4>Weekly availability</h4>
                            <div class="staff-week">
                                <?php foreach ($weekdays as $dayNumber => $dayName): ?>
                                    <?php $dayShift = $schedule[$dayNumber] ?? null; ?>
                                    <div class="staff-week-day <?= $dayShift && (int) $dayShift['is_working_day'] === 1 ? 'is-on' : '' ?>">
                                        <span><?= esc($dayName) ?></span>
                                        <strong>
                                            <?php if ($dayShift && (int) $dayShift['is_working_day'] === 1): ?>
                                                <?= esc($timeLabel($dayShift['start_time'])) ?>–<?= esc($timeLabel($dayShift['end_time'])) ?>
                                            <?php else: ?>
                                                Off
                                            <?php endif ?>
                                        </strong>
                                    </div>
                                <?php endforeach ?>
                            </div>
                        </div>
                    </div>

                    <div class="staff-card-actions">
                        <a class="action-btn" href="<?= site_url('staff/availability?date=' . $scheduleDate . '#stylist-' . $memberId) ?>">View schedule</a>
                        <?php if ($canManage): ?>
                            <a class="action-btn" href="<?= site_url('staff/' . $memberId . '/edit') ?>">Edit</a>
                            <form class="action-form" method="post" action="<?= site_url('staff/' . $memberId . '/toggle') ?>">
                                <?= csrf_field() ?>
                                <button class="action-btn <?= (int) $member['is_active'] === 1 ? 'cancel' : 'check' ?>" type="submit">
                                    <?= (int) $member['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?>
                                </button>
                            </form>
                            <form class="action-form" method="post" action="<?= site_url('staff/' . $memberId . '/delete') ?>"
                                onsubmit="return confirm('Delete <?= esc($name, 'js') ?>? This cannot be undone. Staff with appointment history must be deactivated instead.')">
                                <?= csrf_field() ?>
                                <button class="action-btn cancel" type="submit">Delete</button>
                            </form>
                        <?php endif ?>
                    </div>
                </div>
            </details>
        <?php endforeach ?>
    </div>
<?php endif ?>
<?= $this->endSection() ?>
