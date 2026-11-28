<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$currentStart = date('g:i A', strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']));
$currentEnd = date('g:i A', strtotime($appointment['appointment_date'] . ' ' . $appointment['end_time']));
$groups = ['Morning' => [], 'Afternoon' => [], 'Evening' => []];

foreach ($times as $option) {
    $hour = (int) substr($option['time'], 0, 2);
    $period = $hour < 12 ? 'Morning' : ($hour < 17 ? 'Afternoon' : 'Evening');
    $groups[$period][] = $option;
}
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">RESCHEDULE · <?= esc($appointment['reference_number']) ?></span>
        <h1>Move your appointment</h1>
        <p>Currently <?= esc(date('l, M j', strtotime($appointment['appointment_date']))) ?> at <?= esc($currentStart) ?>. Keep <?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?> or choose another free stylist.</p>
    </div>
    <a class="secondary-btn" href="<?= site_url('appointments/' . $appointment['id']) ?>"><?= icon('arrow-left') ?> Back to booking</a>
</div>

<div class="reschedule-layout">
    <div class="stack">
        <section class="panel">
            <div class="picker-head">
                <div>
                    <span class="eyebrow">DATE</span>
                    <h3>Choose a new date</h3>
                </div>
            </div>

            <form class="reschedule-date-form" method="get" action="<?= site_url('appointments/' . $appointment['id'] . '/reschedule') ?>">
                <label for="rescheduleDate">Date</label>
                <input id="rescheduleDate" type="date" name="date" value="<?= esc($date, 'attr') ?>" min="<?= esc(date('Y-m-d'), 'attr') ?>" max="<?= esc(date('Y-m-d', strtotime('+183 days')), 'attr') ?>" required>
                <button class="secondary-btn" type="submit">Show times</button>
            </form>

            <?php if ($openDates !== []): ?>
                <div class="reschedule-days">
                    <span class="eyebrow">NEXT AVAILABLE</span>
                    <div class="reschedule-day-list">
                        <?php foreach ($openDates as $day): ?>
                            <a class="reschedule-day<?= $day['date'] === $date ? ' is-active' : '' ?>" href="<?= site_url('appointments/' . $appointment['id'] . '/reschedule?date=' . $day['date']) ?>">
                                <span><?= esc($day['weekday']) ?></span>
                                <strong><?= esc($day['day']) ?></strong>
                                <small><?= esc($day['month']) ?></small>
                            </a>
                        <?php endforeach ?>
                    </div>
                </div>
            <?php endif ?>
        </section>

        <section class="panel">
            <div class="picker-head">
                <div>
                    <span class="eyebrow">START TIME</span>
                    <h3><?= esc(date('l, F j', strtotime($date))) ?></h3>
                </div>
            </div>

            <?php if ($times === []): ?>
                <p class="muted-note">No stylist is rostered for this service on this date. Choose another day.</p>
            <?php elseif (! $hasOpenTimes): ?>
                <p class="muted-note">No open times left on this date. Choose another day.</p>
            <?php else: ?>
                <form method="post" action="<?= site_url('appointments/' . $appointment['id'] . '/reschedule') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="appointment_date" value="<?= esc($date, 'attr') ?>">

                    <div class="time-groups">
                        <?php foreach ($groups as $groupLabel => $groupTimes): ?>
                            <?php if ($groupTimes === []) {
                                continue;
                            } ?>
                            <fieldset class="time-group">
                                <legend><?= esc($groupLabel) ?></legend>
                                <div class="time-grid">
                                    <?php foreach ($groupTimes as $option): ?>
                                        <label class="time-chip<?= $option['available'] ? '' : ' is-disabled' ?>">
                                            <input type="radio" name="time" value="<?= esc($option['time'], 'attr') ?>" data-stylists="<?= esc(json_encode($option['stylists']), 'attr') ?>"<?= $option['available'] ? ' required' : ' disabled' ?><?= $option['time'] === $time ? ' checked' : '' ?>>
                                            <span><?= esc($option['label']) ?></span>
                                        </label>
                                    <?php endforeach ?>
                                </div>
                            </fieldset>
                        <?php endforeach ?>
                    </div>

                    <div class="form-group" id="stylistPicker" <?= $time === '' ? 'hidden' : '' ?>>
                        <label for="rescheduleStylist">Stylist</label>
                        <select id="rescheduleStylist" name="stylist_id" data-current="<?= (int) $appointment['stylist_id'] ?>">
                            <option value="<?= (int) $appointment['stylist_id'] ?>"><?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?> (current stylist)</option>
                        </select>
                        <p class="form-note">Only stylists free for the whole appointment at the selected time are listed.</p>
                    </div>

                    <p class="muted-note">Greyed times are taken, past, or too short for the <?= esc($service['duration_minutes']) ?>-minute service. Times are studio time (Asia/Manila).</p>

                    <button class="primary-btn full-btn" type="submit">
                        <?= icon('calendar') ?> Confirm new time
                    </button>
                </form>
            <?php endif ?>
        </section>
    </div>

    <aside class="stack">
        <section class="summary-card">
            <span class="eyebrow">CURRENT BOOKING</span>
            <h3><?= esc($appointment['service_name']) ?></h3>
            <p class="row-muted"><?= esc(date('l, M j, Y', strtotime($appointment['appointment_date']))) ?></p>
            <p class="row-muted"><?= esc($currentStart) ?> – <?= esc($currentEnd) ?></p>

            <div class="summary-rows">
                <div><span>Stylist</span><strong><?= esc($appointment['stylist_first'] . ' ' . $appointment['stylist_last']) ?></strong></div>
                <div><span>Duration</span><strong><?= esc($appointment['duration_minutes']) ?> min</strong></div>
                <div><span>Deposit</span><strong>₱<?= esc(number_format((float) $appointment['deposit_amount'], 2)) ?></strong></div>
            </div>

            <p class="summary-note"><?= icon('info') ?> Rescheduling keeps your payment. An unpaid hold gets a fresh 15-minute window.</p>
        </section>
    </aside>
</div>

<script>
(() => {
    const picker = document.getElementById('stylistPicker');
    const select = document.getElementById('rescheduleStylist');

    if (!picker || !select) {
        return;
    }

    const current = Number(select.dataset.current || 0);

    const sync = () => {
        const checked = document.querySelector('input[name="time"]:checked');

        if (!checked) {
            picker.hidden = true;
            return;
        }

        const stylists = JSON.parse(checked.dataset.stylists || '[]')
            .sort((a, b) => Number(b.stylist_id === current) - Number(a.stylist_id === current));

        select.replaceChildren(...stylists.map((stylist) => {
            const option = document.createElement('option');
            option.value = stylist.stylist_id;
            option.textContent = stylist.stylist_name + (Number(stylist.stylist_id) === current ? ' (current stylist)' : '');
            return option;
        }));

        picker.hidden = stylists.length === 0;
    };

    document.querySelectorAll('input[name="time"]').forEach((radio) => radio.addEventListener('change', sync));
    sync();
})();
</script>
<?= $this->endSection() ?>
