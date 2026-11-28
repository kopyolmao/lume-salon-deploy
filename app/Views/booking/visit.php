<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$oldSessions = old('sessions') ?? [];
$sessionInfo = [];
$deposit = round((float) $total * 0.2, 2);
$balance = round((float) $total - $deposit, 2);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">BOOKING · PLAN YOUR VISIT</span>
        <h1>Schedule your services</h1>
        <p>Choose a date and start time for each service. Your sessions may be on different days, but cannot overlap when scheduled together.</p>
    </div>
    <a class="secondary-btn" href="<?= site_url('book') ?>"><?= icon('arrow-left') ?> Edit services</a>
</div>

<ol class="flow-steps" aria-label="Booking progress">
    <li class="flow-step is-complete"><span><?= icon('check') ?></span> Services</li>
    <li class="flow-step is-active" aria-current="step"><span>2</span> Date &amp; time</li>
    <li class="flow-step"><span>3</span> Confirm</li>
</ol>

<div class="booking-step-content">
<p class="visit-autofill-note">Pick the first session's date and time. Later sessions fill in automatically, including add-on time; change any session if you need to.</p>
<form method="post" action="<?= site_url('book/visit') ?>">
    <?= csrf_field() ?>

    <div class="visit-planner">
        <div class="visit-session-list">
            <?php foreach ($services as $index => $service): ?>
                <?php
                $oldSession = $oldSessions[$index] ?? [];
                $date = (string) ($oldSession['appointment_date'] ?? '');
                $time = (string) ($oldSession['time'] ?? '');
                $oldStylistId = (int) ($oldSession['stylist_id'] ?? 0);
                $addons = $addonsByService[(int) $service['id']] ?? [];
                $chosenAddonIds = isset($oldSession['addon_ids'])
                    ? array_map('intval', (array) $oldSession['addon_ids'])
                    : array_map('intval', (array) ($cartAddons[(int) $service['id']] ?? []));
                $duration = (int) $service['duration_minutes'];

                foreach ($addons as $addon) {
                    if (in_array((int) $addon['id'], $chosenAddonIds, true)) {
                        $duration += (int) $addon['duration_minutes'];
                    }
                }

                $window = 'No date selected';

                if ($date !== '') {
                    $window = date('M j', strtotime($date));
                    $window .= $time !== ''
                        ? ' · ' . date('g:i A', strtotime($time)) . ' – ' . date('g:i A', strtotime($time) + $duration * 60)
                        : ' · No time selected';
                }

                $sessionInfo[$index] = [
                    'duration' => $duration,
                    'stylist' => $oldStylistId > 0 ? ($stylistNames[$oldStylistId] ?? 'Preferred stylist') : 'Any available',
                    'window' => $window,
                ];
                ?>
                <article
                    class="panel visit-session-card"
                    data-session-index="<?= $index ?>"
                    data-service-id="<?= esc($service['id']) ?>"
                    data-availability-url="<?= site_url('book/visit/availability') ?>"
                    data-base-price="<?= esc((string) (float) $service['price']) ?>"
                    data-base-duration="<?= esc((string) (int) $service['duration_minutes']) ?>"
                >
                    <div class="visit-session-heading">
                        <span class="eyebrow">SERVICE <?= esc(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                        <h2><?= esc($service['name']) ?></h2>
                        <p><?= esc($service['duration_minutes']) ?> min · ₱<?= esc(number_format((float) $service['price'], 2)) ?></p>
                    </div>
                    <input type="hidden" name="sessions[<?= $index ?>][service_id]" value="<?= esc($service['id']) ?>">
                    <?php if ($addons !== []): ?>
                        <fieldset class="visit-addons">
                            <legend>Add-ons <small>optional</small></legend>
                            <div class="check-grid">
                                <?php foreach ($addons as $addon): ?>
                                    <label class="check-option">
                                        <input
                                            type="checkbox"
                                            name="sessions[<?= $index ?>][addon_ids][]"
                                            value="<?= esc($addon['id']) ?>"
                                            data-price="<?= esc((string) (float) $addon['price']) ?>"
                                            data-duration="<?= esc((string) (int) $addon['duration_minutes']) ?>"
                                            <?= in_array((int) $addon['id'], $chosenAddonIds, true) ? 'checked' : '' ?>
                                        >
                                        <span><?= esc($addon['name']) ?> <small>+₱<?= esc(number_format((float) $addon['price'], 2)) ?> · +<?= esc($addon['duration_minutes']) ?> min</small></span>
                                    </label>
                                <?php endforeach ?>
                            </div>
                        </fieldset>
                    <?php endif ?>
                    <div class="visit-session-fields">
                        <div class="auth-field">
                            <label for="session-date-<?= $index ?>">Appointment date</label>
                            <input
                                class="auth-input"
                                type="date"
                                id="session-date-<?= $index ?>"
                                name="sessions[<?= $index ?>][appointment_date]"
                                min="<?= esc($today) ?>"
                                max="<?= esc($lastDate) ?>"
                                value="<?= esc($date) ?>"
                                data-session-date
                                aria-describedby="session-date-error-<?= $index ?>"
                                required
                            >
                            <p class="form-error session-error" id="session-date-error-<?= $index ?>" data-session-error="date" hidden></p>
                        </div>
                        <div class="auth-field">
                            <label for="session-stylist-<?= $index ?>">Stylist</label>
                            <select class="auth-input" id="session-stylist-<?= $index ?>" name="sessions[<?= $index ?>][stylist_id]" data-session-stylist>
                                <option value="0">Any available</option>
                                <?php if ($oldStylistId > 0): ?>
                                    <option value="<?= esc($oldStylistId) ?>" selected><?= esc($stylistNames[$oldStylistId] ?? 'Preferred stylist') ?></option>
                                <?php endif ?>
                            </select>
                            <p class="auth-hint">Any available lets the studio assign the first free stylist.</p>
                        </div>
                        <div class="auth-field">
                            <label for="session-time-<?= $index ?>">Start time</label>
                            <input
                                class="auth-input"
                                type="time"
                                id="session-time-<?= $index ?>"
                                name="sessions[<?= $index ?>][time]"
                                min="08:00"
                                max="20:00"
                                step="900"
                                value="<?= esc($time) ?>"
                                list="session-times-<?= $index ?>"
                                data-session-time
                                aria-describedby="session-time-error-<?= $index ?> session-time-hint-<?= $index ?>"
                                required
                            >
                            <datalist id="session-times-<?= $index ?>" data-session-times></datalist>
                            <p class="form-error session-error" id="session-time-error-<?= $index ?>" data-session-error="time" hidden></p>
                            <p class="auth-hint" id="session-time-hint-<?= $index ?>" data-session-hint>Choose a date to see available start times.</p>
                        </div>
                    </div>
                </article>
            <?php endforeach ?>

            <a class="secondary-btn visit-add-service" href="<?= site_url('book') ?>"><?= icon('plus') ?> Add another service</a>
        </div>

        <aside class="panel booking-summary visit-summary">
            <span class="eyebrow">VISIT SUMMARY</span>
            <h2><?= count($services) ?> <?= count($services) === 1 ? 'service' : 'services' ?></h2>
            <ul class="visit-summary-list">
                <?php foreach ($services as $index => $service): ?>
                    <li data-summary-index="<?= $index ?>">
                        <span><?= esc($service['name']) ?><small><span data-summary-duration><?= esc($sessionInfo[$index]['duration']) ?></span> min</small></span>
                        <p class="visit-summary-meta">
                            <span data-summary-stylist><?= esc($sessionInfo[$index]['stylist']) ?></span>
                            <span data-summary-window><?= esc($sessionInfo[$index]['window']) ?></span>
                        </p>
                        <strong data-summary-price>₱<?= esc(number_format((float) $service['price'], 2)) ?></strong>
                    </li>
                <?php endforeach ?>
            </ul>
            <div class="summary-rows">
                <div><span>Visit total</span><strong data-visit-total>₱<?= esc(number_format((float) $total, 2)) ?></strong></div>
                <div><span>Deposit due (20%)</span><strong data-visit-deposit>₱<?= esc(number_format($deposit, 2)) ?></strong></div>
                <div><span>Balance at the studio</span><strong data-visit-balance>₱<?= esc(number_format($balance, 2)) ?></strong></div>
            </div>
            <button class="primary-btn full-btn" type="submit">
                Reserve all services
                <?= icon('arrow-right') ?>
            </button>
            <p class="summary-note"><?= icon('lock') ?> All service times are held together for 15 minutes while you pay one deposit.</p>
        </aside>
    </div>
</form>
</div>
<?= $this->endSection() ?>
