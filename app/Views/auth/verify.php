<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $errors = session('errors') ?? []; ?>

<div class="auth-form-head">
    <h1 class="auth-title">Verify your email</h1>
    <p class="auth-subtitle">Enter the six-digit code sent to <strong><?= esc($email) ?></strong>. It expires in 5 minutes.</p>
</div>

<?= $this->include('auth/flash') ?>

<form class="auth-form" method="post" action="<?= site_url('verify-email') ?>" data-auth-form>
    <?= csrf_field() ?>

    <div class="auth-field">
        <label for="code">Verification code</label>
        <input
            class="auth-input auth-otp"
            type="text"
            id="code"
            name="code"
            placeholder="000000"
            autocomplete="one-time-code"
            inputmode="numeric"
            pattern="[0-9]{6}"
            maxlength="6"
            spellcheck="false"
            required
            autofocus
            <?= isset($errors['code']) ? 'aria-invalid="true" aria-describedby="code-error"' : '' ?>
        >
        <?php if (isset($errors['code'])): ?>
            <p class="auth-error" id="code-error"><?= esc($errors['code']) ?></p>
        <?php endif ?>
    </div>

    <button class="auth-submit" type="submit" data-loading-label="Verifying…">
        <span class="auth-submit-spinner" aria-hidden="true"></span>
        <span class="auth-submit-label">Verify email</span>
    </button>
</form>

<form class="auth-resend" method="post" action="<?= site_url('verify-email/resend') ?>" data-auth-form>
    <?= csrf_field() ?>
    <p class="auth-hint">Didn't get the email? Codes can be resent once a minute.</p>
    <button class="auth-link-btn" type="submit" data-loading-label="Sending…">Resend code</button>
</form>

<details class="auth-disclosure">
    <summary>Wrong email address?</summary>
    <form class="auth-form" method="post" action="<?= site_url('verify-email/change') ?>" data-auth-form>
        <?= csrf_field() ?>

        <div class="auth-field">
            <label for="verify-email">Correct email address</label>
            <input
                class="auth-input"
                type="email"
                id="verify-email"
                name="email"
                value="<?= esc($email) ?>"
                autocomplete="email"
                inputmode="email"
                spellcheck="false"
                required
            >
            <p class="auth-hint">Correcting it counts toward the same request limit.</p>
        </div>

        <button class="auth-submit" type="submit" data-loading-label="Updating…">
            <span class="auth-submit-spinner" aria-hidden="true"></span>
            <span class="auth-submit-label">Update and resend</span>
        </button>
    </form>
</details>

<p class="auth-alt">Wrong account? <a href="<?= site_url('logout') ?>">Sign out</a></p>
<?= $this->endSection() ?>
