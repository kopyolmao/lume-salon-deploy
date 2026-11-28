<?php
$cartAddonTotal = (float) ($cartAddonTotal ?? 0.0);
$cartTotal = array_sum(array_map(static fn (array $service): float => (float) $service['price'], $cartServices)) + $cartAddonTotal;
?>
<section class="panel booking-order-summary" aria-label="Order summary">
    <span class="eyebrow">ORDER SUMMARY</span>
    <?php if ($cartServices !== []): ?>
        <ul class="booking-summary-services">
            <?php foreach ($cartServices as $service): ?>
                <li>
                    <span><?= esc($service['name']) ?></span>
                    <strong>₱<?= esc(number_format((float) $service['price'], 2)) ?></strong>
                </li>
            <?php endforeach ?>
            <?php if ($cartAddonTotal > 0): ?>
                <li>
                    <span>Add-ons</span>
                    <strong>₱<?= esc(number_format($cartAddonTotal, 2)) ?></strong>
                </li>
            <?php endif ?>
        </ul>
        <div class="booking-summary-total">
            <span>Estimated total</span>
            <strong>₱<?= esc(number_format($cartTotal, 2)) ?></strong>
        </div>
        <p class="booking-summary-deposit">20% deposit · ₱<?= esc(number_format(round($cartTotal * 0.2, 2), 2)) ?></p>
        <a class="primary-btn booking-summary-action" href="<?= site_url('book/visit') ?>">Choose dates &amp; times <?= icon('arrow-right') ?></a>
        <p class="booking-summary-note">Final total and deposit are calculated on the server.</p>
    <?php else: ?>
        <p class="booking-summary-empty">Choose a service to start your visit.</p>
    <?php endif ?>
</section>
