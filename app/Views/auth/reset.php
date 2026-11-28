<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $errors = session('errors') ?? []; ?>

<div class="auth-form-head">
    <h1 class="auth-title">Choose a new password</h1>
    <p class="auth-subtitle">This link works once and expires 60 minutes after it was sent.</p>
</div>

<?= $this->include('auth/flash') ?>

<form class="auth-form" method="post" action="<?= site_url('reset-password') ?>" data-auth-form>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= esc($token) ?>">

    <div class="auth-field">
        <label for="password">New password</label>
        <input
            class="auth-input"
            type="password"
            id="password"
            name="password"
            placeholder="At least 8 characters"
            autocomplete="new-password"
            minlength="8"
            required
            autofocus
            <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>
        >
        <?php if (isset($errors['password'])): ?>
            <p class="auth-error" id="password-error"><?= esc($errors['password']) ?></p>
        <?php endif ?>
    </div>

    <div class="auth-field">
        <label for="password_confirm">Confirm new password</label>
        <input
            class="auth-input"
            type="password"
            id="password_confirm"
            name="password_confirm"
            placeholder="Repeat your new password"
            autocomplete="new-password"
            minlength="8"
            required
            <?= isset($errors['password_confirm']) ? 'aria-invalid="true" aria-describedby="password-confirm-error"' : '' ?>
        >
        <?php if (isset($errors['password_confirm'])): ?>
            <p class="auth-error" id="password-confirm-error"><?= esc($errors['password_confirm']) ?></p>
        <?php endif ?>
    </div>

    <button class="auth-submit" type="submit" data-loading-label="Saving…">
        <span class="auth-submit-spinner" aria-hidden="true"></span>
        <span class="auth-submit-label">Set new password</span>
    </button>
</form>

<p class="auth-alt">Need a new link? <a href="<?= site_url('forgot-password') ?>">Request another</a></p>
<?= $this->endSection() ?>
