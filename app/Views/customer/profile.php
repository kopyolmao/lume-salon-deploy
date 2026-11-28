<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">MY ACCOUNT</span>
        <h1>My details</h1>
        <p>Keep your contact information current so the salon can reach you about your visit.</p>
    </div>
</div>

<?php if (session('email_verified') === false): ?>
    <div class="notice info">
        <?= icon('alert') ?>
        <div>
            <strong>Your email is not verified.</strong>
            <p>Verify your email to book appointments. <a href="<?= site_url('verify-email') ?>">Enter your code</a></p>
        </div>
    </div>
<?php endif ?>

<div class="profile-layout">
    <section class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">CONTACT</span>
                <h3>Personal details</h3>
            </div>
        </div>

        <form method="post" action="<?= site_url('profile') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="details">

            <div class="form-grid">
                <div class="form-group">
                    <label for="firstName">First name</label>
                    <input id="firstName" type="text" name="first_name" value="<?= esc(old('first_name', $user['first_name']), 'attr') ?>" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label for="lastName">Last name</label>
                    <input id="lastName" type="text" name="last_name" value="<?= esc(old('last_name', $user['last_name']), 'attr') ?>" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input id="email" type="email" name="email" value="<?= esc(old('email', $user['email']), 'attr') ?>" required>
                    <p class="form-note">Changing your email requires a new verification code.</p>
                </div>
                <div class="form-group">
                    <label for="phone">Mobile number</label>
                    <input id="phone" type="tel" name="phone" value="<?= esc(old('phone', $user['phone']), 'attr') ?>" maxlength="30" required>
                </div>
            </div>

            <button class="primary-btn" type="submit">Save details</button>
        </form>
    </section>

    <section class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">SECURITY</span>
                <h3>Change password</h3>
            </div>
        </div>

        <form method="post" action="<?= site_url('profile') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="password">

            <div class="form-grid">
                <div class="form-group full">
                    <label for="currentPassword">Current password</label>
                    <input id="currentPassword" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label for="newPassword">New password</label>
                    <input id="newPassword" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="form-group">
                    <label for="confirmPassword">Confirm new password</label>
                    <input id="confirmPassword" type="password" name="password_confirm" autocomplete="new-password" minlength="8" required>
                </div>
            </div>

            <button class="secondary-btn" type="submit">Update password</button>
        </form>
    </section>
</div>
<?= $this->endSection() ?>
