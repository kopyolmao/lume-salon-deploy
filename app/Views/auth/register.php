<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $errors = session('errors') ?? []; ?>

<div class="auth-form-head">
    <h1 class="auth-title">Create your account</h1>
    <p class="auth-subtitle">
        Join LUMÉ to book, reschedule, and keep every visit in one place.
        <?php if (! empty($cartServices)): ?>
            Your visit includes <?= esc(count($cartServices)) ?> <?= count($cartServices) === 1 ? 'service' : 'services' ?>. Verify your email to choose a time for each.
        <?php elseif (! empty($selectedService)): ?>
            We'll take you to booking for <?= esc($selectedService['name']) ?> after email verification.
        <?php endif ?>
    </p>
</div>

<?= $this->include('auth/flash') ?>

<form class="auth-form auth-form-register" method="post" action="<?= site_url('register') ?>" data-auth-form>
    <?= csrf_field() ?>
    <input type="hidden" name="service_id" value="<?= esc($selectedService['id'] ?? '') ?>">

    <div class="auth-field-row">
        <div class="auth-field auth-field-float">
            <input
                class="auth-input"
                type="text"
                id="first_name"
                name="first_name"
                value="<?= esc(old('first_name')) ?>"
                placeholder=" "
                autocomplete="given-name"
                required
                <?= isset($errors['first_name']) ? 'aria-invalid="true" aria-describedby="first-name-error"' : '' ?>
            >
            <label for="first_name">First Name</label>
            <?php if (isset($errors['first_name'])): ?>
                <p class="auth-error" id="first-name-error"><?= esc($errors['first_name']) ?></p>
            <?php endif ?>
        </div>

        <div class="auth-field auth-field-float">
            <input
                class="auth-input"
                type="text"
                id="last_name"
                name="last_name"
                value="<?= esc(old('last_name')) ?>"
                placeholder=" "
                autocomplete="family-name"
                required
                <?= isset($errors['last_name']) ? 'aria-invalid="true" aria-describedby="last-name-error"' : '' ?>
            >
            <label for="last_name">Last Name</label>
            <?php if (isset($errors['last_name'])): ?>
                <p class="auth-error" id="last-name-error"><?= esc($errors['last_name']) ?></p>
            <?php endif ?>
        </div>
    </div>

    <div class="auth-field auth-field-float">
        <input
            class="auth-input"
            type="email"
            id="email"
            name="email"
            value="<?= esc(old('email')) ?>"
            placeholder=" "
            autocomplete="email"
            inputmode="email"
            spellcheck="false"
            required
            <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
        >
        <label for="email">Email address</label>
        <?php if (isset($errors['email'])): ?>
            <p class="auth-error" id="email-error"><?= esc($errors['email']) ?></p>
        <?php endif ?>
    </div>

    <div class="auth-field auth-field-float">
        <input
            class="auth-input"
            type="tel"
            id="phone"
            name="phone"
            value="<?= esc(old('phone')) ?>"
            placeholder=" "
            autocomplete="tel"
            inputmode="tel"
            required
            <?= isset($errors['phone']) ? 'aria-invalid="true" aria-describedby="phone-error"' : '' ?>
        >
        <label for="phone">Mobile number</label>
        <?php if (isset($errors['phone'])): ?>
            <p class="auth-error" id="phone-error"><?= esc($errors['phone']) ?></p>
        <?php endif ?>
    </div>

    <div class="auth-field auth-field-float">
        <div class="auth-password">
            <input
                class="auth-input"
                type="password"
                id="password"
                name="password"
                placeholder=" "
                autocomplete="new-password"
                minlength="8"
                aria-describedby="password-help<?= isset($errors['password']) ? ' password-error' : '' ?>"
                required
                <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>
            >
            <label for="password">Password</label>
            <button class="auth-password-toggle" type="button" aria-controls="password" aria-label="Show password" aria-pressed="false">
                <svg class="auth-icon-show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path d="M2.5 12S6 5.75 12 5.75 21.5 12 21.5 12 18 18.25 12 18.25 2.5 12 2.5 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="auth-icon-hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path d="M2.5 12S6 5.75 12 5.75 21.5 12 21.5 12 18 18.25 12 18.25 2.5 12 2.5 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                    <path d="M4 4l16 16"/>
                </svg>
            </button>
        </div>
        <p class="auth-hint" id="password-help">Use 8 or more characters.</p>
        <?php if (isset($errors['password'])): ?>
            <p class="auth-error" id="password-error"><?= esc($errors['password']) ?></p>
        <?php endif ?>
    </div>

    <div class="auth-field auth-field-float">
        <div class="auth-password">
            <input
                class="auth-input"
                type="password"
                id="password_confirm"
                name="password_confirm"
                placeholder=" "
                autocomplete="new-password"
                minlength="8"
                required
                <?= isset($errors['password_confirm']) ? 'aria-invalid="true" aria-describedby="password-confirm-error"' : '' ?>
            >
            <label for="password_confirm">Confirm password</label>
            <button class="auth-password-toggle" type="button" aria-controls="password_confirm" aria-label="Show password confirmation" aria-pressed="false">
                <svg class="auth-icon-show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path d="M2.5 12S6 5.75 12 5.75 21.5 12 21.5 12 18 18.25 12 18.25 2.5 12 2.5 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="auth-icon-hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path d="M2.5 12S6 5.75 12 5.75 21.5 12 21.5 12 18 18.25 12 18.25 2.5 12 2.5 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                    <path d="M4 4l16 16"/>
                </svg>
            </button>
        </div>
        <?php if (isset($errors['password_confirm'])): ?>
            <p class="auth-error" id="password-confirm-error"><?= esc($errors['password_confirm']) ?></p>
        <?php endif ?>
    </div>

    <button class="auth-submit" type="submit" data-loading-label="Creating account…">
        <span class="auth-submit-spinner" aria-hidden="true"></span>
        <span class="auth-submit-label">Create account</span>
    </button>
</form>

<p class="auth-alt">Already a client? <a href="<?= site_url('login' . (! empty($selectedService['id']) ? '?service_id=' . (int) $selectedService['id'] : '')) ?>">Sign in</a></p>
<?= $this->endSection() ?>
