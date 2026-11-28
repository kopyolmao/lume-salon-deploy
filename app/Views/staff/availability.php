<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$statusClass = [
    'pending_payment' => 'pending',
    'confirmed' => 'confirmed',
    'in_progress' => 'checked',
    'completed' => 'completed',
    'no_show' => 'cancelled',
];
$statusLabel = [
    'pending_payment' => 'Pending payment',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In progress',
    'completed' => 'Completed',
    'no_show' => 'No-show',
];
$calendarWeekdays = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
$timeLabel = static fn (?string $time): string => $time === null ? '' : substr($time, 0, 5);
$link = static fn (string $target): string => site_url('staff/availability?date=' . $target);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">TEAM · SCHEDULE</span>
        <h1>Staff availability</h1>
        <p>Pick a date to see who is working, their hours and every client booked that day.</p>
    </div>
    <span class="heading-actions">
        <a class="secondary-btn" href="<?= site_url('staff') ?>"><?= icon('users') ?> Manage staff</a>
        <?php if ($canManage): ?>
            <a class="primary-btn" href="<?= site_url('staff/new') ?>"><?= icon('plus') ?> Add staff</a>
        <?php endif ?>
    </span>
</div>

<div class="avail-toolbar">
    <form class="avail-date-form" method="get" action="<?= site_url('staff/availability') ?>">
        <a class="icon-btn" href="<?= $link(date('Y-m-d', strtotime($date . ' -1 day'))) ?>" aria-label="Previous day"><?= icon('chevron-left') ?></a>
        <input type="date" name="date" value="<?= esc($date) ?>" data-auto-submit aria-label="Choose a date">
        <a class="icon-btn" href="<?= $link(date('Y-m-d', strtotime($date . ' +1 day'))) ?>" aria-label="Next day"><?= icon('chevron-right') ?></a>
        <a class="text-btn" href="<?= $link(date('Y-m-d')) ?>">Today</a>
    </form>
    <div class="avail-summary">
        <span><strong><?= esc($dayAppointments) ?></strong> appointment<?= $dayAppointments === 1 ? '' : 's' ?></span>
        <span><strong><?= esc($dayWorkingCount) ?></strong> working</span>
        <span><strong><?= esc($dayOffCount) ?></strong> off</span>
    </div>
</div>

<div class="avail-layout">
    <section class="panel month-cal" aria-label="Month overview">
        <div class="month-cal-head">
            <a class="icon-btn" href="<?= $link($prevDate) ?>" aria-label="Previous month"><?= icon('chevron-left') ?></a>
            <strong><?= esc($monthLabel) ?></strong>
            <a class="icon-btn" href="<?= $link($nextDate) ?>" aria-label="Next month"><?= icon('chevron-right') ?></a>
        </div>
        <div class="month-cal-weekdays" aria-hidden="true">
            <?php foreach ($calendarWeekdays as $label): ?>
                <span><?= esc($label) ?></span>
            <?php endforeach ?>
        </div>
        <div class="month-cal-grid">
            <?php foreach ($monthDays as $day): ?>
                <a class="month-cal-day <?= $day['in_month'] ? '' : 'is-outside' ?> <?= $day['is_selected'] ? 'is-selected' : '' ?> <?= $day['is_today'] ? 'is-today' : '' ?> <?= $day['appointments'] === 0 ? 'is-empty' : 'has-bookings' ?>"
                    href="<?= $link($day['date']) ?>"
                    <?= $day['is_selected'] ? 'aria-current="date"' : '' ?>>
                    <span class="month-cal-num"><?= esc($day['day']) ?></span>
                    <span class="month-cal-meta">
                        <?php if ($day['appointments'] > 0): ?>
                            <span class="month-cal-bookings"><?= esc($day['appointments']) ?> appt</span>
                        <?php endif ?>
                        <?php if ($day['staff'] > 0): ?>
                            <span class="month-cal-staff"><?= esc($day['staff']) ?> staff</span>
                        <?php else: ?>
                            <span class="month-cal-staff is-muted">Closed</span>
                        <?php endif ?>
                    </span>
                </a>
            <?php endforeach ?>
        </div>
        <div class="month-cal-legend">
            <span><i class="legend-dot has-bookings"></i> Bookings</span>
            <span><i class="legend-dot"></i> No bookings</span>
        </div>
    </section>

    <section class="day-agenda" aria-label="Day agenda">
        <div class="day-agenda-head">
            <div>
                <span class="eyebrow"><?= esc(date('l', strtotime($date))) ?></span>
                <h2><?= esc(date('F j, Y', strtotime($date))) ?></h2>
            </div>
            <span class="heading-count"><?= esc($dayAppointments) ?> booked</span>
        </div>

        <?php if ($dayStaff === []): ?>
            <div class="panel">
                <div class="empty-state">
                    <span class="empty-icon"><?= icon('calendar') ?></span>
                    <strong>No staff scheduled</strong>
                    <p>Nobody is rostered on this date and there are no bookings.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="avail-staff-list">
                <?php foreach ($dayStaff as $member): ?>
                    <article class="avail-staff" id="stylist-<?= esc($member['id']) ?>">
                        <header class="avail-staff-head">
                            <span class="staff-avatar staff-avatar-sm" aria-hidden="true"><?= esc($member['initials']) ?></span>
                            <div class="avail-staff-name">
                                <strong><?= esc($member['name']) ?></strong>
                                <?php if ($member['on_leave']): ?>
                                    <small>On approved leave</small>
                                <?php elseif ($member['working']): ?>
                                    <small><?= esc($timeLabel($member['start_time'])) ?>–<?= esc($timeLabel($member['end_time'])) ?> shift</small>
                                <?php elseif ($member['start_time'] !== null): ?>
                                    <small>Not scheduled</small>
                                <?php else: ?>
                                    <small>Day off</small>
                                <?php endif ?>
                            </div>
                            <span class="avail-staff-count"><?= esc(count($member['appointments'])) ?> booking<?= count($member['appointments']) === 1 ? '' : 's' ?></span>
                            <?php if ($canManage): ?>
                                <a class="action-btn" href="<?= site_url('staff/' . $member['id'] . '/edit') ?>">Edit</a>
                            <?php endif ?>
                        </header>

                        <?php if ($member['appointments'] === []): ?>
                            <p class="avail-empty">
                                <?= icon('clock') ?>
                                <?php if ($member['working']): ?>
                                    Open <?= esc($timeLabel($member['start_time'])) ?>–<?= esc($timeLabel($member['end_time'])) ?> with no bookings.
                                <?php elseif ($member['on_leave']): ?>
                                    Away for the whole day.
                                <?php else: ?>
                                    Not on the roster for this day.
                                <?php endif ?>
                            </p>
                        <?php else: ?>
                            <ol class="avail-timeline">
                                <?php foreach ($member['appointments'] as $appointment): ?>
                                    <li>
                                        <time><?= esc($timeLabel($appointment['start_time'])) ?></time>
                                        <span class="avail-timeline-line" aria-hidden="true"></span>
                                        <div class="avail-timeline-body">
                                            <strong><?= esc(trim(($appointment['customer_first'] ?? '') . ' ' . ($appointment['customer_last'] ?? '')) ?: 'Client') ?></strong>
                                            <small><?= esc($appointment['service_name'] ?? 'Service') ?> · until <?= esc($timeLabel($appointment['end_time'])) ?></small>
                                        </div>
                                        <span class="status <?= esc($statusClass[$appointment['status']] ?? 'pending') ?>">
                                            <?= esc($statusLabel[$appointment['status']] ?? $appointment['status']) ?>
                                        </span>
                                    </li>
                                <?php endforeach ?>
                            </ol>
                        <?php endif ?>
                    </article>
                <?php endforeach ?>
            </div>

            <?php if ($offStaff !== []): ?>
                <div class="panel avail-off">
                    <strong>Off this day</strong>
                    <div class="avail-off-list">
                        <?php foreach ($offStaff as $member): ?>
                            <span class="chip"><?= esc($member['name']) ?><?= $member['on_leave'] ? ' · leave' : '' ?></span>
                        <?php endforeach ?>
                    </div>
                </div>
            <?php endif ?>
        <?php endif ?>
    </section>
</div>
<?= $this->endSection() ?>
