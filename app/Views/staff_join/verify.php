<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-form-head">
    <h1 class="auth-title">Verify your email</h1>
    <p class="auth-subtitle">Enter the six-digit code sent to <strong><?= esc($email) ?></strong>. After verification, your application waits for owner approval.</p>
</div>

<?= $this->include('auth/flash') ?>

<form class="auth-form" method="post" action="<?= site_url('staff/join/' . $token . '/verify') ?>">
    <?= csrf_field() ?>
    <div class="auth-field">
        <label for="code">Verification code</label>
        <input class="auth-input" type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
    </div>
    <button class="primary-btn auth-submit" type="submit">Verify email</button>
</form>

<form method="post" action="<?= site_url('staff/join/' . $token . '/resend') ?>">
    <?= csrf_field() ?>
    <button class="text-btn" type="submit">Send a new code</button>
</form>
<?= $this->endSection() ?>
