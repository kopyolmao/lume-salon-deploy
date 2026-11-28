<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$selectedServiceId = (int) ($selectedService['id'] ?? 0);
$cartServiceIds = array_map('intval', array_column($cartServices, 'id'));
?>

<div class="auth-login-layout">
    <section class="auth-login-form" id="login-form" aria-labelledby="login-title">
        <div class="auth-form-head">
            <p class="auth-login-kicker">Welcome to LUMÉ</p>
            <h1 class="auth-title" id="login-title">Welcome back</h1>
            <p class="auth-subtitle">
                Sign in to manage your bookings and appointments at LUMÉ.
                <?php if ($selectedService): ?>
                    Your selected service will be ready to book after sign in.
                <?php endif ?>
            </p>
        </div>

        <?= $this->include('auth/flash') ?>

        <form class="auth-form" method="post" action="<?= site_url('login') ?>" data-auth-form>
            <?= csrf_field() ?>
            <?php if ($selectedServiceId > 0): ?>
                <input type="hidden" name="service_id" value="<?= esc($selectedServiceId) ?>">
            <?php endif ?>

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
                    <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
                >
                <?php if (isset($errors['email'])): ?>
                    <p class="auth-error" id="email-error"><?= esc($errors['email']) ?></p>
                <?php endif ?>
            </div>

            <div class="auth-field">
                <label for="password">Password</label>
                <div class="auth-password">
                    <input
                        class="auth-input"
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                        <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>
                    >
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
                <?php if (isset($errors['password'])): ?>
                    <p class="auth-error" id="password-error"><?= esc($errors['password']) ?></p>
                <?php endif ?>
            </div>

            <button class="auth-submit" type="submit" data-loading-label="Signing in…">
                <span class="auth-submit-spinner" aria-hidden="true"></span>
                <span class="auth-submit-label">Sign in</span>
            </button>
        </form>

        <p class="auth-alt">Forgot your password? <a href="<?= site_url('forgot-password') ?>">Reset it</a></p>
        <p class="auth-alt">New to LUMÉ? <a href="<?= site_url('register' . ($selectedServiceId ? '?service_id=' . $selectedServiceId : '')) ?>">Create an account</a></p>
    </section>

    <section class="auth-login-menu" id="service-menu" aria-labelledby="login-menu-title">
        <div class="auth-login-menu-heading">
            <div>
                <p class="auth-login-kicker">The LUMÉ menu</p>
                <h2 class="auth-login-menu-title" id="login-menu-title">Choose your service</h2>
                <p class="auth-login-menu-note">Explore our services, add several to your visit, and schedule each one after sign in.</p>
            </div>
            <span class="auth-menu-count"><?= count($services) ?> <?= count($services) === 1 ? 'service' : 'services' ?></span>
        </div>

        <?php if ($services === []): ?>
            <p class="auth-menu-empty">Our service menu is being refreshed. Please check back soon.</p>
        <?php else: ?>
            <div class="auth-service-grid">
                <?php foreach ($services as $index => $service): ?>
                    <?php
                    $isSelected = $selectedServiceId === (int) $service['id'];
                    $inCart = in_array((int) $service['id'], $cartServiceIds, true);
                    $deposit = round((float) $service['price'] * 0.2, 2);
                    ?>
                    <article class="auth-service-card<?= $isSelected ? ' is-selected' : '' ?>">
                        <div class="auth-service-card-top">
                            <span class="auth-service-index"><?= esc(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                            <?php if ($isSelected): ?>
                                <span class="auth-service-selected">Selected service</span>
                            <?php endif ?>
                        </div>
                        <h3><?= esc($service['name']) ?></h3>
                        <?php if (! empty($service['description'])): ?>
                            <p class="auth-service-description"><?= esc($service['description']) ?></p>
                        <?php else: ?>
                            <p class="auth-service-description">A considered treatment, tailored to your visit.</p>
                        <?php endif ?>
                        <div class="auth-service-details">
                            <span><?= esc($service['duration_minutes']) ?> min</span>
                            <strong>₱<?= esc(number_format((float) $service['price'], 2)) ?></strong>
                        </div>
                        <p class="auth-service-deposit">20% deposit · ₱<?= esc(number_format($deposit, 2)) ?> to reserve</p>
                        <form method="post" action="<?= site_url($inCart ? 'book/cart/remove' : 'book/cart/add') ?>"
                            data-cart-form data-cart-context="login"
                            data-add-url="<?= site_url('book/cart/add') ?>"
                            data-remove-url="<?= site_url('book/cart/remove') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
                            <input type="hidden" name="cart_context" value="login">
                            <button class="auth-service-select<?= $inCart ? ' is-in-cart' : '' ?>" type="submit" aria-pressed="<?= $inCart ? 'true' : 'false' ?>">
                                <span data-cart-label><?= $inCart ? 'Remove from visit' : 'Add to visit' ?></span>
                                <span data-cart-indicator aria-hidden="true"><?= $inCart ? '−' : '+' ?></span>
                            </button>
                        </form>
                    </article>
                <?php endforeach ?>
            </div>
        <?php endif ?>

        <p data-cart-status hidden role="status" aria-live="polite"></p>
        <div data-cart-summary="login">
            <?= $this->include('auth/_cart_summary') ?>
        </div>

        <?php if ($selectedService): ?>
            <div class="auth-selection-next">
                <div>
                    <p class="auth-login-kicker">Your selection</p>
                    <p class="auth-selection-name"><?= esc($selectedService['name']) ?></p>
                    <p class="auth-selection-note">Sign in above or create an account to choose an appointment time.</p>
                </div>
                <a class="auth-selection-continue" href="<?= esc(site_url('register?service_id=' . $selectedServiceId), 'attr') ?>">
                    Create an account to book
                    <span aria-hidden="true">→</span>
                </a>
            </div>
        <?php endif ?>
    </section>
</div>
<?= $this->endSection() ?>
