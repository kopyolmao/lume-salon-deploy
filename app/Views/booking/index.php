<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">BOOKING · STEP 1 OF 3</span>
        <h1>Book an appointment</h1>
        <p>Add services to your visit and pick any optional add-ons, then choose a separate date and time for each service.</p>
    </div>
</div>

<ol class="flow-steps" aria-label="Booking progress">
    <li class="flow-step is-active" aria-current="step"><span>1</span> Services</li>
    <li class="flow-step"><span>2</span> Date &amp; time</li>
    <li class="flow-step"><span>3</span> Confirm</li>
</ol>

<div class="booking-step-content">

<?php if ($services === []): ?>
    <div class="panel">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('scissors') ?></span>
            <strong>No services available</strong>
            <p>Booking is closed until the catalog has an active service.</p>
        </div>
    </div>
<?php else: ?>
    <div class="booking-cart-layout">
        <div class="services-grid">
            <?php foreach ($services as $service): ?>
                <?php
                $serviceId = (int) $service['id'];
                $inCart = in_array($serviceId, array_map('intval', array_column($cartServices, 'id')), true);
                $addons = $addonsByService[$serviceId] ?? [];
                $selectedAddons = array_map('intval', (array) ($cartAddons[$serviceId] ?? []));
                ?>
                <article class="service-card service-card-select">
                    <div class="service-card-image">
                        <span class="service-monogram" aria-hidden="true"><?= esc(strtoupper(substr($service['name'], 0, 1))) ?></span>
                        <span class="service-duration"><?= icon('clock') ?> <?= esc($service['duration_minutes']) ?> min</span>
                    </div>
                    <form class="service-select-form" method="post" action="<?= site_url('book/cart/add') ?>"
                        data-cart-form data-cart-context="booking" data-in-cart="<?= $inCart ? '1' : '0' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
                        <input type="hidden" name="cart_context" value="booking">
                        <div class="service-card-info">
                            <h3><?= esc($service['name']) ?></h3>
                            <p><?= esc($service['description'] ?: 'A considered salon treatment.') ?></p>
                        </div>
                        <?php if ($addons !== []): ?>
                            <div class="service-addons">
                                <button
                                    type="button"
                                    class="service-addons-trigger"
                                    popovertarget="service-addons-<?= esc($service['id']) ?>"
                                    aria-controls="service-addons-<?= esc($service['id']) ?>"
                                    aria-expanded="false"
                                >Choose add-ons <small>(optional)</small></button>
                            </div>
                            <div
                                id="service-addons-<?= esc($service['id']) ?>"
                                class="service-addons-popover"
                                popover="manual"
                                role="group"
                                aria-label="Add-ons for <?= esc($service['name']) ?>"
                                <?= $selectedAddons !== [] ? 'data-open-on-load' : '' ?>
                            >
                                <p class="service-addons-hint" data-addons-hint <?= $inCart ? 'hidden' : '' ?>>Add this service first.</p>
                                <div class="check-grid">
                                    <?php foreach ($addons as $addon): ?>
                                        <label class="check-option">
                                            <input type="checkbox" name="addon_ids[]" value="<?= esc($addon['id']) ?>"
                                                <?= $inCart ? '' : 'disabled' ?>
                                                <?= in_array((int) $addon['id'], $selectedAddons, true) ? 'checked' : '' ?>>
                                            <span><?= esc($addon['name']) ?> <small>+₱<?= esc(number_format((float) $addon['price'], 2)) ?> · +<?= esc($addon['duration_minutes']) ?> min</small></span>
                                        </label>
                                    <?php endforeach ?>
                                </div>
                            </div>
                        <?php endif ?>
                        <div class="service-card-bottom">
                            <span class="service-price">₱<?= esc(number_format((float) $service['price'], 2)) ?></span>
                            <span class="service-in-cart" data-cart-in-cart <?= $inCart ? '' : 'hidden' ?>>In your visit</span>
                            <button class="primary-btn" type="submit" aria-pressed="<?= $inCart ? 'true' : 'false' ?>" <?= $inCart ? 'hidden' : '' ?>>
                                <span data-cart-label>Add to visit</span>
                            </button>
                            <?php if ($inCart): ?>
                                <noscript>
                                    <button class="primary-btn" type="submit">Save add-ons</button>
                                </noscript>
                            <?php endif ?>
                        </div>
                    </form>
                    <form class="service-remove-row" method="post" action="<?= site_url('book/cart/remove') ?>"
                        data-cart-form data-cart-context="booking" data-cart-action="remove" <?= $inCart ? '' : 'hidden' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
                        <input type="hidden" name="cart_context" value="booking">
                        <button class="text-btn" type="submit">Remove from visit</button>
                    </form>
                </article>
            <?php endforeach ?>
        </div>

        <aside class="booking-cart-aside">
            <p class="cart-status" data-cart-status hidden role="status" aria-live="polite" aria-atomic="true"></p>
            <div data-cart-summary="booking">
                <?= $this->include('booking/_cart_summary', ['cartServices' => $cartServices, 'cartAddonTotal' => $cartAddonTotal]) ?>
            </div>
        </aside>
    </div>
<?php endif ?>

<section class="panel booking-note">
    <div>
        <span class="eyebrow">GOOD TO KNOW</span>
        <h3>A 20% deposit confirms your visit</h3>
        <p>Your chosen sessions are held together for 15 minutes while one deposit is completed. Once PayMongo verifies the payment, every appointment in the visit is confirmed.</p>
    </div>
    <a class="text-btn" href="<?= site_url('appointments') ?>">My bookings <?= icon('arrow-right') ?></a>
</section>
</div>
<?= $this->endSection() ?>
