<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $errors = session('errors') ?? []; ?>

<div class="auth-form-head">
    <h1 class="auth-title">Reset your password</h1>
    <p class="auth-subtitle">Enter the email on your account and we will send a single-use reset link.</p>
</div>

<?= $this->include('auth/flash') ?>

<form class="auth-form" method="post" action="<?= site_url('forgot-password') ?>" data-auth-form>
    <?= csrf_field() ?>

    <div class="auth-field">
        <label for="email">Email address</label>
        <input
            class="auth-input"
            type="email"
            id="email"
            name="email"
            value="<?= esc(old('email')) ?>"
            placeholder="Enter your email"
            autocomplete="email"
            inputmode="email"
            spellcheck="false"
            required
            autofocus
            <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
        >
        <?php if (isset($errors['email'])): ?>
            <p class="auth-error" id="email-error"><?= esc($errors['email']) ?></p>
        <?php endif ?>
    </div>

    <button class="auth-submit" type="submit" data-loading-label="Sending…">
        <span class="auth-submit-spinner" aria-hidden="true"></span>
        <span class="auth-submit-label">Send reset link</span>
    </button>
</form>

<p class="auth-alt">Remembered it? <a href="<?= site_url('login') ?>">Back to sign in</a></p>
<?= $this->endSection() ?>
