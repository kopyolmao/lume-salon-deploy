<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-form-head">
    <h1 class="auth-title">Application received</h1>
    <p class="auth-subtitle">Your email is verified. The owner must approve your staff account before you can sign in.</p>
</div>

<?= $this->include('auth/flash') ?>

<div class="notice info">
    <?= icon('clock') ?>
    <div>
        <strong>Waiting for owner approval</strong>
        <p>
            Requested role:
            <strong><?= esc(ucfirst((string) ($application['requested_role'] ?? 'staff'))) ?></strong>.
            You will be able to sign in after the owner approves the account.
        </p>
    </div>
</div>

<a class="secondary-btn" href="<?= site_url('login') ?>">Back to sign in</a>
<?= $this->endSection() ?>
