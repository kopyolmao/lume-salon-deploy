<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$selectedLabel = $time === '' ? '' : date('g:i A', strtotime($date . ' ' . $time));
$endLabel = $time === '' ? '' : date('g:i A', strtotime($date . ' ' . $time) + (int) $service['duration_minutes'] * 60);
$activeMonth = date('Y-m', strtotime($date));
$daysByDate = array_column($dates, null, 'date');
$firstOpen = [];
$selectedStaff = 'Any available stylist';

if ($time !== '' && $stylistId > 0) {
    foreach ($times as $option) {
        if ($option['time'] !== $time) {
            continue;
        }

        foreach ($option['stylists'] as $stylist) {
            if ((int) $stylist['stylist_id'] === $stylistId) {
                $selectedStaff = $stylist['stylist_name'];
                break 2;
            }
        }
    }
}

foreach ($dates as $day) {
    $monthKey = substr($day['date'], 0, 7);

    if ($day['available'] && ! isset($firstOpen[$monthKey])) {
        $firstOpen[$monthKey] = $day['date'];
    }
}
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">BOOKING · STEP 2 OF 3</span>
        <h1><?= esc($service['name']) ?></h1>
        <p><?= esc($service['duration_minutes']) ?> minutes · ₱<?= esc(number_format((float) $service['price'], 2)) ?> · 20% deposit</p>
    </div>
    <a class="secondary-btn" href="<?= site_url('book') ?>"><?= icon('arrow-left') ?> All services</a>
</div>

<ol class="flow-steps" aria-label="Booking progress">
    <li class="flow-step is-complete"><span><?= icon('check') ?></span> Services</li>
    <li class="flow-step is-active" aria-current="step"><span>2</span> Date &amp; time</li>
    <li class="flow-step"><span>3</span> Confirm</li>
</ol>

<div class="booking-step-content">
<form id="bookingForm" method="post" action="<?= site_url('book') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
    <input type="hidden" name="appointment_date" value="<?= esc($date) ?>">

    <div class="booking-layout">
        <div class="booking-picks">
            <section class="panel">
                <div class="picker-head">
                    <div>
                        <span class="eyebrow">DATE</span>
                        <h3>Choose a date</h3>
                    </div>
                </div>

                <div class="month-tabs" aria-label="Jump to month">
                    <?php foreach ($months as $key => $label): ?>
                        <a class="month-tab<?= $key === $activeMonth ? ' is-active' : '' ?>" href="<?= esc(site_url('book/' . $service['id'] . '?date=' . ($firstOpen[$key] ?? $key . '-01')), 'attr') ?>" data-month="<?= esc($key, 'attr') ?>" aria-controls="month-<?= esc($key, 'attr') ?>"<?= $key === $activeMonth ? ' aria-current="true"' : '' ?>><?= esc($label) ?></a>
                    <?php endforeach ?>
                </div>

                <div class="month-panels">
                    <?php foreach ($months as $key => $label): ?>
                        <?php
                        $firstOfMonth = $key . '-01';
                        $leadBlanks = (int) date('N', strtotime($firstOfMonth)) - 1;
                        $daysInMonth = (int) date('t', strtotime($firstOfMonth));
                        ?>
                        <div class="month-panel" id="month-<?= esc($key, 'attr') ?>" data-month-panel="<?= esc($key, 'attr') ?>"<?= $key === $activeMonth ? '' : ' hidden' ?>>
                            <p class="month-title"><?= esc(date('F Y', strtotime($firstOfMonth))) ?></p>
                            <div class="calendar">
                                <div class="calendar-weekdays" aria-hidden="true">
                                    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
                                        <span><?= $weekday ?></span>
                                    <?php endforeach ?>
                                </div>
                                <div class="calendar-days">
                                    <?php for ($blank = 0; $blank < $leadBlanks; $blank++): ?>
                                        <span class="calendar-day is-empty" aria-hidden="true"></span>
                                    <?php endfor ?>
                                    <?php for ($dayNumber = 1; $dayNumber <= $daysInMonth; $dayNumber++): ?>
                                        <?php
                                        $dayDate = $key . '-' . str_pad((string) $dayNumber, 2, '0', STR_PAD_LEFT);
                                        $day = $daysByDate[$dayDate] ?? null;
                                        ?>
                                        <?php if ($day !== null && $day['available']): ?>
                                            <a class="calendar-day<?= $dayDate === $date ? ' is-selected' : '' ?>" href="<?= site_url('book/' . $service['id'] . '?date=' . $dayDate) ?>" data-month="<?= esc($key, 'attr') ?>" data-times-url="<?= esc(site_url('book/' . $service['id'] . '/times?date=' . $dayDate), 'attr') ?>" data-summary="<?= esc(date('l, F j, Y', strtotime($dayDate)), 'attr') ?>" aria-label="<?= esc(date('l, F j, Y', strtotime($dayDate)), 'attr') ?>"<?= $dayDate === $date ? ' aria-current="date"' : '' ?>><?= $dayNumber ?></a>
                                        <?php else: ?>
                                            <span class="calendar-day is-disabled" aria-disabled="true" title="<?= $day === null ? 'Outside booking window' : 'No open times' ?>"><?= $dayNumber ?></span>
                                        <?php endif ?>
                                    <?php endfor ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>
            </section>

            <section class="panel" id="timePanel" aria-live="polite">
                <?= $this->include('booking/_time_panel', [
                    'service' => $service,
                    'date' => $date,
                    'time' => $time,
                    'stylistId' => $stylistId,
                    'times' => $times,
                    'hasOpenTimes' => $hasOpenTimes,
                ]) ?>
            </section>
        </div>

        <aside class="panel booking-summary">
            <span class="eyebrow">SUMMARY</span>
            <h3><?= esc($service['name']) ?></h3>
            <p class="row-muted" data-summary-date><?= esc(date('l, F j, Y', strtotime($date))) ?></p>
            <p class="row-muted" data-selected-time><?= $time === '' ? 'No time selected' : esc($selectedLabel) ?></p>
            <p class="summary-end" data-ends-at<?= $time === '' ? ' hidden' : '' ?>><?= $time === '' ? '' : 'Ends at ' . esc($endLabel) ?></p>
            <p class="row-muted" data-selected-staff><?= esc($selectedStaff) ?></p>

            <div class="summary-rows">
                <div><span>Service price</span><strong>₱<?= esc(number_format((float) $service['price'], 2)) ?></strong></div>
                <div><span>Required deposit (20%)</span><strong>₱<?= esc(number_format((float) $service['price'] * 0.2, 2)) ?></strong></div>
                <div><span>Remaining balance</span><strong>₱<?= esc(number_format((float) $service['price'] * 0.8, 2)) ?></strong></div>
            </div>

            <button id="reserveButton" class="primary-btn full-btn" type="submit"<?= $hasOpenTimes ? '' : ' disabled' ?>>
                <span data-reserve-label><?= $time === '' ? 'Reserve appointment' : 'Reserve ' . esc($selectedLabel) ?></span>
                <?= icon('arrow-right') ?>
            </button>
            <p class="summary-note"><?= icon('lock') ?> Your slot is held for 15 minutes while the deposit is completed.</p>
        </aside>
    </div>
</form>
</div>
<?= $this->endSection() ?>
