<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
$signedIn = (bool) session('user_id');

$durationLabel = static function (int $minutes): string {
    if ($minutes < 60) {
        return $minutes . ' min';
    }

    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;

    return $hours . ' hr' . ($hours > 1 ? 's' : '') . ($rest > 0 ? ' ' . $rest . ' min' : '');
};
?>

<section class="lp-hero">
    <div class="lp-container">
        <div class="lp-hero-panel">
            <img
                class="lp-hero-image"
                src="<?= base_url('assets/img/lume-still-life.jpg') ?>"
                alt=""
                width="1400"
                height="2100"
                fetchpriority="high"
                decoding="async"
            >
            <div class="lp-hero-shade" aria-hidden="true"></div>
            <div class="lp-hero-copy">
                <p class="lp-eyebrow">Hair · Skin · Nails · Cebu</p>
                <h1>A little time,<br><em>entirely yours.</em></h1>
                <p class="lp-lede">
                    Beauty sessions in an appointment-only Cebu studio.
                    Choose one service or shape a whole visit around you.
                </p>

                <div class="lp-hero-cta">
                    <a class="lp-btn lp-btn-primary" href="<?= esc($signedIn ? site_url('book') : site_url('login#service-menu'), 'attr') ?>">
                        <?= $signedIn ? 'Build your visit' : 'Explore services' ?>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="lp-btn lp-btn-ghost" href="#studio">Discover the studio</a>
                </div>

                <div class="lp-hero-promise" aria-label="Booking highlights">
                    <span>By appointment</span>
                    <span>One guest at a time</span>
                    <span>20% deposit</span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="lp-band" id="studio" aria-labelledby="principles-title">
    <div class="lp-container">
        <div class="lp-section-head lp-section-head-centered lp-band-intro">
            <p class="lp-eyebrow">The LUMÉ difference</p>
            <h2 id="principles-title">Care that makes room for you</h2>
            <p>A considered studio experience, from the first appointment to the final touch.</p>
        </div>
        <div class="lp-grid-3 lp-band-grid">
            <article class="lp-card">
                <span class="lp-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </span>
                <h3>By appointment only</h3>
                <p>No walk-ins and no overlapping bookings. Your stylist stays with you from consult to finish.</p>
            </article>

            <article class="lp-card">
                <span class="lp-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <rect x="3" y="6" width="18" height="12" rx="2"/>
                        <path d="M3 10h18"/>
                    </svg>
                </span>
                <h3>A 20% deposit</h3>
                <p>Reserve with a deposit paid securely online. It is credited in full toward your final bill.</p>
            </article>

            <article class="lp-card">
                <span class="lp-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M12 3l2.2 4.9 5.3.6-4 3.6 1.1 5.2L12 14.8 7.4 17.3l1.1-5.2-4-3.6 5.3-.6L12 3Z"/>
                    </svg>
                </span>
                <h3>Considered care</h3>
                <p>Each service is matched to a stylist trained for it, so the time you book is the time you get.</p>
            </article>
        </div>
    </div>
</section>

<section class="lp-section" id="services" aria-labelledby="services-title">
    <div class="lp-container">
        <div class="lp-section-head">
            <p class="lp-eyebrow">Care menu &amp; pricing</p>
            <h2 id="services-title">Select your service</h2>
            <p>Add one or more services, then create an account to choose a separate date and time for each. Your visit is held once the combined 20% deposit is verified.</p>
        </div>

        <div class="lp-services-layout">
            <div class="lp-services-main">
                <?php if ($services === []): ?>
                    <p class="lp-services-note">The service menu is being updated. Please check back shortly.</p>
                <?php else: ?>
                    <div class="lp-services">
                        <?php foreach ($services as $service): ?>
                            <?php
                            $deposit = round((float) $service['price'] * 0.2);
                            $inCart = in_array((int) $service['id'], $cartServiceIds, true);
                            ?>
                            <article class="lp-service">
                                <div class="lp-service-top">
                                    <h3><?= esc($service['name']) ?></h3>
                                    <span class="lp-service-price">₱<?= esc(number_format((float) $service['price'], 0)) ?></span>
                                </div>

                                <?php if (! empty($service['description'])): ?>
                                    <p class="lp-service-description"><?= esc($service['description']) ?></p>
                                <?php endif ?>

                                <div class="lp-chips">
                                    <span class="lp-chip"><?= esc($durationLabel((int) $service['duration_minutes'])) ?></span>
                                </div>

                                <p class="lp-service-foot">20% deposit · ₱<?= esc(number_format($deposit, 0)) ?> to reserve</p>

                                <form method="post" action="<?= site_url('book/cart/add') ?>"
                                    data-cart-form data-cart-context="landing" data-in-cart="<?= $inCart ? '1' : '0' ?>" <?= $inCart ? 'hidden' : '' ?>>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
                                    <input type="hidden" name="cart_context" value="landing">
                                    <button class="lp-service-action" type="submit">
                                        <span data-cart-label>Add to visit</span>
                                        <span aria-hidden="true">+</span>
                                    </button>
                                </form>
                                <span class="lp-service-in-cart" data-cart-in-cart <?= $inCart ? '' : 'hidden' ?>>In your visit</span>
                                <form method="post" action="<?= site_url('book/cart/remove') ?>"
                                    data-cart-form data-cart-context="landing" data-cart-action="remove" <?= $inCart ? '' : 'hidden' ?>>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="service_id" value="<?= esc($service['id']) ?>">
                                    <input type="hidden" name="cart_context" value="landing">
                                    <button class="lp-service-remove" type="submit"><span aria-hidden="true">×</span> Remove from visit</button>
                                </form>
                            </article>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>
            </div>

            <aside class="lp-order-aside">
                <p class="lp-cart-status" data-cart-status hidden role="status" aria-live="polite"></p>
                <div data-cart-summary="landing">
                    <?= $this->include('public/_cart_summary') ?>
                </div>
            </aside>
        </div>
    </div>
</section>

<section class="lp-band" id="policies" aria-labelledby="policies-title">
    <div class="lp-container">
        <div class="lp-section-head lp-section-head-centered">
            <p class="lp-eyebrow">Before you book</p>
            <h2 id="policies-title">How reservations work</h2>
            <p>Plan your visit with clear timing, pricing, and payment details from the start.</p>
        </div>

        <div class="lp-steps">
            <article class="lp-step-card">
                <span class="lp-step-number" aria-hidden="true">1</span>
                <h3>Choose your service</h3>
                <p>Explore the current menu and build your visit from one or more services.</p>
            </article>

            <article class="lp-step-card">
                <span class="lp-step-number" aria-hidden="true">2</span>
                <h3>Reserve your slot</h3>
                <p>Choose a date and time for each session, then pay one 20% deposit on your visit total.</p>
            </article>

            <article class="lp-step-card">
                <span class="lp-step-number" aria-hidden="true">3</span>
                <h3>Arrive settled</h3>
                <p>Arrive a few minutes early. Your deposit is credited toward the total for your services.</p>
            </article>
        </div>

        <p class="lp-footnote">Need to move your appointment? Reschedule or cancel from your account before the start time.</p>
    </div>
</section>

<section class="lp-section" id="faq" aria-labelledby="faq-title">
    <div class="lp-container">
        <div class="lp-faq-wrap">
        <div class="lp-section-head">
            <p class="lp-eyebrow">Care notes</p>
            <h2 id="faq-title">Questions we hear often</h2>
        </div>

        <div class="lp-faq">
            <details>
                <summary>
                    <span>Do you accept walk-ins?</span>
                    <span class="lp-faq-icon" aria-hidden="true"></span>
                </summary>
                <p>No. Every time slot is reserved for one guest, so bookings are made in advance through this page.</p>
            </details>

            <details>
                <summary>
                    <span>How does the deposit work?</span>
                    <span class="lp-faq-icon" aria-hidden="true"></span>
                </summary>
                <p>One 20% deposit confirms all sessions in a visit and is credited toward the total. Payment is handled securely online.</p>
            </details>

            <details>
                <summary>
                    <span>Can I reschedule or cancel?</span>
                    <span class="lp-faq-icon" aria-hidden="true"></span>
                </summary>
                <p>Yes, from your account before a session starts. Cancelling an eligible visit flags its paid deposit for review and refund.</p>
            </details>

            <details>
                <summary>
                    <span>Do I need an account to book?</span>
                    <span class="lp-faq-icon" aria-hidden="true"></span>
                </summary>
                <p>Yes. An account keeps your reservations, deposits, and appointment history in one place.</p>
            </details>
        </div>
        </div>
    </div>
</section>

<section class="lp-reserve" id="reserve" aria-labelledby="reserve-title">
    <div class="lp-container">
        <div class="lp-reserve-card">
            <h2 id="reserve-title">Make a little time for yourself</h2>
            <p>Choose one service or create a multi-service visit. Your schedule and combined 20% deposit are shown before you reserve.</p>
            <div class="lp-reserve-actions">
                <?php if ($signedIn): ?>
                    <a class="lp-btn lp-btn-primary" href="<?= site_url('book') ?>">Build your visit</a>
                <?php else: ?>
                    <a class="lp-btn lp-btn-primary" href="<?= site_url('login#service-menu') ?>">Choose your services</a>
                <?php endif ?>
            </div>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
