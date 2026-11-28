<?php if ($cartServices !== []): ?>
    <?php $cartTotal = array_sum(array_map(static fn (array $service): float => (float) $service['price'], $cartServices)); ?>
    <div class="auth-selection-next">
        <div>
            <p class="auth-login-kicker">Your visit · <?= count($cartServices) ?> <?= count($cartServices) === 1 ? 'service' : 'services' ?></p>
            <p class="auth-selection-name"><?= esc(implode(' · ', array_column($cartServices, 'name'))) ?></p>
            <p class="auth-selection-note">Estimated total ₱<?= esc(number_format($cartTotal, 2)) ?> · 20% deposit ₱<?= esc(number_format(round($cartTotal * 0.2, 2), 2)) ?>. Choose a separate time for each service.</p>
        </div>
        <a class="auth-selection-continue" href="<?= site_url('register') ?>">
            Create an account to book
            <span aria-hidden="true">→</span>
        </a>
    </div>
<?php endif ?>
