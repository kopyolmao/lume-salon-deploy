<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$error = static fn (string $field): string => isset($errors[$field])
    ? '<p class="form-error">' . esc($errors[$field]) . '</p>'
    : '';
$action = $service === null ? site_url('services') : site_url('services/' . $service['id']);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">CATALOG · <?= $service === null ? 'NEW' : 'EDIT' ?></span>
        <h1><?= $service === null ? 'Add a service' : 'Edit service' ?></h1>
        <p><?= $service === null ? 'Add a treatment to the booking catalog.' : 'Changes apply to future bookings only.' ?></p>
    </div>
    <a class="secondary-btn" href="<?= site_url('services') ?>"><?= icon('arrow-left') ?> Back to services</a>
</div>

<form class="panel form-panel" method="post" action="<?= $action ?>">
    <?= csrf_field() ?>

    <div class="form-grid">
        <div class="form-group">
            <label for="name">Service name</label>
            <input type="text" id="name" name="name" maxlength="150" required
                value="<?= esc(old('name', $service['name'] ?? '')) ?>"
                <?= isset($errors['name']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('name') ?>
        </div>

        <div class="form-group">
            <label for="duration_minutes">Duration (minutes)</label>
            <input type="number" id="duration_minutes" name="duration_minutes" min="15" max="480" step="15" required
                value="<?= esc(old('duration_minutes', $service['duration_minutes'] ?? 60)) ?>"
                <?= isset($errors['duration_minutes']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('duration_minutes') ?>
        </div>

        <div class="form-group">
            <label for="price">Price (₱)</label>
            <input type="number" id="price" name="price" min="0.01" step="0.01" required
                value="<?= esc(old('price', $service['price'] ?? '')) ?>"
                <?= isset($errors['price']) ? 'aria-invalid="true"' : '' ?>>
            <?= $error('price') ?>
            <p class="form-note">The 20% deposit is calculated from this price.</p>
        </div>

        <div class="form-group full">
            <label for="description">Description</label>
            <textarea id="description" name="description" maxlength="2000" rows="4"
                <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>><?= esc(old('description', $service['description'] ?? '')) ?></textarea>
            <?= $error('description') ?>
        </div>
    </div>

    <div class="form-actions">
        <button class="primary-btn" type="submit"><?= icon('check') ?> <?= $service === null ? 'Add service' : 'Save changes' ?></button>
        <a class="secondary-btn" href="<?= site_url('services') ?>">Cancel</a>
    </div>
</form>
<?= $this->endSection() ?>
