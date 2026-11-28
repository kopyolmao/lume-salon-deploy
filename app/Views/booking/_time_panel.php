<?php
$groups = ['Morning' => [], 'Afternoon' => [], 'Evening' => []];

foreach ($times as $option) {
    $hour = (int) substr($option['time'], 0, 2);
    $period = $hour < 12 ? 'Morning' : ($hour < 17 ? 'Afternoon' : 'Evening');
    $groups[$period][] = $option;
}

// Stylists who can take this service on the date, in name order.
$staff = [];

foreach ($times as $option) {
    foreach ($option['stylists'] as $stylist) {
        $staff[(int) $stylist['stylist_id']] = $stylist['stylist_name'];
    }
}

// If a time is already chosen, only its free stylists stay selectable.
$freeForTime = null;

if ($time !== '') {
    foreach ($times as $option) {
        if ($option['time'] === $time) {
            $freeForTime = array_map('intval', array_column($option['stylists'], 'stylist_id'));
            break;
        }
    }
}

$selectedStylist = (int) $stylistId;

if ($freeForTime !== null && $selectedStylist > 0 && ! in_array($selectedStylist, $freeForTime, true)) {
    $selectedStylist = 0;
}
?>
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
                            <input type="radio" name="time" value="<?= esc($option['time'], 'attr') ?>" data-label="<?= esc($option['label'], 'attr') ?>" data-end="<?= esc(date('g:i A', strtotime($date . ' ' . $option['time']) + (int) $service['duration_minutes'] * 60), 'attr') ?>" data-stylists="<?= esc(implode(',', array_column($option['stylists'], 'stylist_id')), 'attr') ?>"<?= $option['available'] ? ' required' : ' disabled' ?><?= $option['time'] === $time ? ' checked' : '' ?>>
                            <span><?= esc($option['label']) ?></span>
                        </label>
                    <?php endforeach ?>
                </div>
            </fieldset>
        <?php endforeach ?>
    </div>
    <p class="muted-note">Greyed times are taken, past, or too short for the <?= esc($service['duration_minutes']) ?>-minute service. Times are studio time (Asia/Manila).</p>

    <?php if ($staff !== []): ?>
        <fieldset class="time-group staff-picker" id="staffPicker">
            <legend>STYLIST</legend>
            <div class="time-grid staff-grid">
                <label class="time-chip staff-chip" data-stylist-id="0">
                    <input type="radio" name="stylist_id" value="" data-name="Any available stylist"<?= $selectedStylist === 0 ? ' checked' : '' ?>>
                    <span>Any available</span>
                </label>
                <?php foreach ($staff as $stylistIdOption => $stylistName): ?>
                    <?php $disabled = $freeForTime !== null && ! in_array($stylistIdOption, $freeForTime, true); ?>
                    <label class="time-chip staff-chip<?= $disabled ? ' is-disabled' : '' ?>" data-stylist-id="<?= esc($stylistIdOption, 'attr') ?>">
                        <input type="radio" name="stylist_id" value="<?= esc($stylistIdOption, 'attr') ?>" data-name="<?= esc($stylistName, 'attr') ?>"<?= $disabled ? ' disabled' : '' ?><?= $selectedStylist === $stylistIdOption ? ' checked' : '' ?>>
                        <span><?= esc($stylistName) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
            <p class="muted-note">Only stylists free for the time you pick stay selectable.</p>
        </fieldset>
    <?php endif ?>
<?php endif ?>
