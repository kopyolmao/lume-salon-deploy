<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $errors = session('errors') ?? []; ?>

<div class="auth-form-head">
    <p class="staff-join-kicker">Portal access · Team onboarding</p>
    <h1 class="auth-title">Staff registration</h1>
    <p class="auth-subtitle">Request a staff account with your real details. You will verify your email, then the owner must approve the account before you can sign in.</p>
</div>

<?= $this->include('auth/flash') ?>

<?php if ($errors !== []): ?>
    <div class="auth-alert auth-alert-error" role="alert">
        <?php foreach ($errors as $error): ?>
            <p><?= esc($error) ?></p>
        <?php endforeach ?>
    </div>
<?php endif ?>

<form class="auth-form staff-join-form" method="post" action="<?= site_url('staff/join/' . $token) ?>">
    <?= csrf_field() ?>

    <div class="auth-field-row">
        <div class="auth-field">
            <label for="first_name">First name</label>
            <input class="auth-input" type="text" id="first_name" name="first_name" value="<?= esc(old('first_name')) ?>" placeholder="Rita" autocomplete="given-name" required>
        </div>
        <div class="auth-field">
            <label for="last_name">Last name</label>
            <input class="auth-input" type="text" id="last_name" name="last_name" value="<?= esc(old('last_name')) ?>" placeholder="Reception" autocomplete="family-name" required>
        </div>
    </div>

    <div class="auth-field">
        <label for="email">Email address</label>
        <input class="auth-input" type="email" id="email" name="email" value="<?= esc(old('email')) ?>" placeholder="name@example.com" autocomplete="email" inputmode="email" spellcheck="false" required>
        <p class="auth-hint">Use the email address the studio can reach you at.</p>
    </div>

    <div class="auth-field-row">
        <div class="auth-field">
            <label for="phone">Mobile number</label>
            <input class="auth-input" type="tel" id="phone" name="phone" value="<?= esc(old('phone')) ?>" placeholder="0917 123 4567" autocomplete="tel" required>
        </div>
        <div class="auth-field">
            <label for="role">Requested role</label>
            <select class="auth-input" id="role" name="role" required>
                <option value="stylist" <?= old('role') === 'stylist' ? 'selected' : '' ?>>Stylist</option>
                <option value="receptionist" <?= old('role') === 'receptionist' ? 'selected' : '' ?>>Receptionist</option>
                <option value="manager" <?= old('role') === 'manager' ? 'selected' : '' ?>>Manager</option>
            </select>
        </div>
    </div>

    <div class="auth-field-row">
        <div class="auth-field">
            <label for="password">Password</label>
            <input class="auth-input" type="password" id="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="auth-field">
            <label for="password_confirm">Confirm password</label>
            <input class="auth-input" type="password" id="password_confirm" name="password_confirm" placeholder="Repeat password" autocomplete="new-password" minlength="8" required>
        </div>
    </div>

    <p class="staff-join-note">The owner reviews every application before the account can sign in.</p>

    <button class="primary-btn auth-submit" type="submit" data-loading-label="Creating application.">
        <span class="auth-submit-label">Request staff account</span>
    </button>
</form>

<div class="staff-join-back">
    <a href="<?= site_url('login') ?>"><span aria-hidden="true">←</span> Back to sign in</a>
</div>
<?= $this->endSection() ?>
