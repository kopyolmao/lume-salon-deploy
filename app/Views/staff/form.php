<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$error = static fn (string $field): string => isset($errors[$field])
    ? '<p class="form-error">' . esc($errors[$field]) . '</p>'
    : '';
$isEdit = $member !== null;
$memberId = $isEdit ? (int) $member['id'] : 0;
$assignedServices = $selectedServices;
$assignedDays = $selectedDays;
$selectedServices = old('services');
$selectedServices = is_array($selectedServices)
    ? array_map('intval', $selectedServices)
    : array_map('intval', $assignedServices);
$selectedDays = old('days');
$selectedDays = is_array($selectedDays)
    ? array_map('intval', $selectedDays)
    : array_map('intval', $assignedDays);
$weekdays = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];
$value = static function (string $field, string $fallback = '') use ($member, $isEdit): string {
    $posted = old($field);

    if ($posted !== null) {
        return (string) $posted;
    }

    return $isEdit ? (string) ($member[$field] ?? $fallback) : $fallback;
};
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">TEAM · <?= $isEdit ? 'EDIT' : 'NEW' ?></span>
        <h1><?= $isEdit ? 'Edit staff' : 'Add staff' ?></h1>
        <p><?= $isEdit ? 'Update account details, services and the weekly shift.' : 'Create a stylist account, assign services and set the weekly shift.' ?></p>
    </div>
    <a class="secondary-btn" href="<?= site_url('staff') ?>"><?= icon('arrow-left') ?> Back to staff</a>
</div>

<form class="panel form-panel" method="post" action="<?= $isEdit ? site_url('staff/' . $memberId) : site_url('staff') ?>">
    <?= csrf_field() ?>

    <div class="form-grid">
        <div class="form-group">
            <label for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" maxlength="100" required
                value="<?= esc($value('first_name')) ?>" <?= isset($errors['first_name']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('first_name') ?>
        </div>

        <div class="form-group">
            <label for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" maxlength="100" required
                value="<?= esc($value('last_name')) ?>" <?= isset($errors['last_name']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('last_name') ?>
        </div>

        <div class="form-group">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" maxlength="191" required
                value="<?= esc($value('email')) ?>" <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('email') ?>
        </div>

        <div class="form-group">
            <label for="phone">Mobile number</label>
            <input type="text" id="phone" name="phone" maxlength="30" required
                value="<?= esc($value('phone')) ?>" <?= isset($errors['phone']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('phone') ?>
        </div>

        <div class="form-group">
            <label for="password"><?= $isEdit ? 'New password' : 'Temporary password' ?></label>
            <input type="password" id="password" name="password" minlength="8" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password"
                <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('password') ?>
            <?php if ($isEdit): ?><p class="form-note">Leave blank to keep the current password.</p><?php endif ?>
        </div>

        <div class="form-group">
            <label for="password_confirm">Confirm password</label>
            <input type="password" id="password_confirm" name="password_confirm" minlength="8" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password"
                <?= isset($errors['password_confirm']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('password_confirm') ?>
            <p class="form-note"><?= $isEdit ? 'Only needed when setting a new password.' : 'Share these credentials with the staff member.' ?></p>
        </div>

        <?php if ($isEdit): ?>
            <div class="form-group full">
                <label for="is_active">Account status</label>
                <select id="is_active" name="is_active">
                    <option value="1" <?= $value('is_active', '1') === '1' ? 'selected' : '' ?>>Active — can take bookings and sign in</option>
                    <option value="0" <?= $value('is_active', '1') === '0' ? 'selected' : '' ?>>Inactive — hidden from booking</option>
                </select>
            </div>
        <?php endif ?>

        <div class="form-group full">
            <label>Services</label>
            <div class="check-grid">
                <?php foreach ($services as $service): ?>
                    <label class="check-option" for="service-<?= esc($service['id']) ?>">
                        <input type="checkbox" id="service-<?= esc($service['id']) ?>" name="services[]" value="<?= esc($service['id']) ?>"
                            <?= in_array((int) $service['id'], $selectedServices, true) ? 'checked' : '' ?>>
                        <span><?= esc($service['name']) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
            <?= $error('services') ?>
        </div>

        <div class="form-group full">
            <label>Working days</label>
            <div class="check-grid check-days">
                <?php foreach ($weekdays as $dayValue => $label): ?>
                    <label class="check-option" for="day-<?= esc($dayValue) ?>">
                        <input type="checkbox" id="day-<?= esc($dayValue) ?>" name="days[]" value="<?= esc($dayValue) ?>"
                            <?= in_array($dayValue, $selectedDays, true) ? 'checked' : '' ?>>
                        <span><?= esc($label) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
            <?= $error('days') ?>
            <p class="form-note">The shift hours below apply to every selected day.</p>
        </div>

        <div class="form-group">
            <label for="shift_start">Shift start</label>
            <input type="time" id="shift_start" name="shift_start" required value="<?= esc(old('shift_start', $shiftStart)) ?>">
        </div>

        <div class="form-group">
            <label for="shift_end">Shift end</label>
            <input type="time" id="shift_end" name="shift_end" required value="<?= esc(old('shift_end', $shiftEnd)) ?>">
            <?= $error('shift') ?>
        </div>
    </div>

    <div class="form-actions">
        <button class="primary-btn" type="submit"><?= icon('check') ?> <?= $isEdit ? 'Save changes' : 'Add staff' ?></button>
        <a class="secondary-btn" href="<?= site_url('staff') ?>">Cancel</a>
    </div>
</form>
<?= $this->endSection() ?>
