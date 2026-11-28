<?php
$signedIn = (bool) session('user_id');
?>
<section class="lp-order-summary" aria-label="Order summary">
    <div class="lp-order-head">
        <span class="lp-eyebrow">Order summary</span>
        <?php if ($cartServices !== []): ?>
            <span class="lp-order-count"><?= count($cartServices) ?> <?= count($cartServices) === 1 ? 'service' : 'services' ?></span>
        <?php endif ?>
    </div>

    <?php if ($cartServices !== []): ?>
        <?php $cartTotal = array_sum(array_map(static fn (array $service): float => (float) $service['price'], $cartServices)); ?>
        <ul class="lp-order-list">
            <?php foreach ($cartServices as $service): ?>
                <li>
                    <span><?= esc($service['name']) ?></span>
                    <strong>₱<?= esc(number_format((float) $service['price'], 2)) ?></strong>
                </li>
            <?php endforeach ?>
        </ul>
        <div class="lp-order-total">
            <span>Estimated total</span>
            <strong>₱<?= esc(number_format($cartTotal, 2)) ?></strong>
        </div>
        <p class="lp-order-deposit">20% deposit · ₱<?= esc(number_format(round($cartTotal * 0.2, 2), 2)) ?></p>
        <a class="lp-btn lp-btn-primary" href="<?= site_url($signedIn ? 'book/visit' : 'login#service-menu') ?>">
            Continue to checkout
            <span aria-hidden="true">→</span>
        </a>
    <?php else: ?>
        <p class="lp-order-empty">No services selected yet.</p>
    <?php endif ?>
</section>
