<?php
$signedIn = (bool) session('user_id');
$pageTitle = $title ?? 'LUMÉ Beauty Studio';
$bookUrl = $signedIn ? site_url('book') : site_url('login#service-menu');
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#faf8f5">
    <meta name="description" content="A small hair, skin, and nail studio in Cebu working by appointment only. View the service menu and reserve your session.">
    <title><?= esc($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,600&family=Manrope:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/landing.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/landing.css') ?>">
</head>
<body class="lp-body">

<div class="lp-announcement">
    <div class="lp-container">
        <span class="lp-announcement-dot" aria-hidden="true"></span>
        <p>Now booking in Cebu <span aria-hidden="true">·</span> Build a visit with one or more services</p>
        <a href="#services">Explore the menu <span aria-hidden="true">→</span></a>
    </div>
</div>

<header class="lp-header">
    <div class="lp-container lp-header-inner">
        <a class="lp-logo" href="<?= site_url('/') ?>" aria-label="LUMÉ Beauty Studio — home">
            <strong>LUMÉ</strong>
            <span>Beauty Studio</span>
        </a>

        <nav class="lp-nav" aria-label="Primary">
            <a href="#services">Services</a>
            <a href="#studio">The studio</a>
            <a href="#policies">How to book</a>
            <a href="#faq">Care notes</a>
        </nav>

        <div class="lp-header-actions">
            <?php if ($signedIn): ?>
                <a class="lp-signin" href="<?= site_url('dashboard') ?>">Dashboard</a>
            <?php else: ?>
                <a class="lp-signin" href="<?= site_url('login') ?>">Sign in</a>
            <?php endif ?>
            <a class="lp-btn lp-btn-primary" href="<?= esc($bookUrl, 'attr') ?>">
                <?= $signedIn ? 'Build your visit' : 'Choose services' ?>
            </a>
            <button class="lp-menu-toggle" type="button" id="lp-menu-toggle" aria-controls="lp-drawer" aria-expanded="false" aria-label="Toggle navigation">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>
        </div>
    </div>

    <div class="lp-drawer" id="lp-drawer">
        <nav aria-label="Mobile">
            <a href="#services">Services</a>
            <a href="#studio">The studio</a>
            <a href="#policies">How to book</a>
            <a href="#faq">Care notes</a>
            <a href="#reserve">Reserve</a>
            <?php if ($signedIn): ?>
                <a href="<?= site_url('dashboard') ?>">Dashboard</a>
            <?php else: ?>
                <a href="<?= site_url('login') ?>">Sign in</a>
            <?php endif ?>
            <a class="lp-drawer-book" href="<?= esc($bookUrl, 'attr') ?>">
                <?= $signedIn ? 'Build your visit' : 'Choose services' ?>
            </a>
        </nav>
    </div>
</header>

<main class="lp-main">
    <?= $this->renderSection('content') ?>
</main>

<footer class="lp-footer">
    <div class="lp-container">
        <div class="lp-footer-grid">
            <div class="lp-footer-brand">
                <a class="lp-logo" href="<?= site_url('/') ?>">
                    <strong>LUMÉ</strong>
                    <span>Beauty Studio</span>
                </a>
                <p>A hair, skin, and nail studio in Cebu, working by appointment only.</p>
            </div>

            <div>
                <h2>Studio hours</h2>
                <p>Tuesday – Saturday<br>10:00 AM – 7:00 PM</p>
                <p>Appointments only.</p>
            </div>

            <div>
                <h2>Concierge</h2>
                <p>Reservations &amp; rescheduling:<br>
                    <a href="mailto:contact@lume-support.com">contact@lume-support.com</a>
                </p>
                <p>Replies within one working day.</p>
            </div>

            <div>
                <h2>Explore</h2>
                <ul>
                    <li><a href="#services">Service menu</a></li>
                    <li><a href="#policies">How it works</a></li>
                    <li><a href="#faq">Care notes</a></li>
                    <li><a href="#reserve">Reserve</a></li>
                </ul>
            </div>
        </div>

        <div class="lp-footer-bottom">
            <p>© <?= date('Y') ?> LUMÉ Beauty Studio. All rights reserved.</p>
            <p>Cebu · By appointment</p>
        </div>
    </div>
</footer>

<script src="<?= base_url('assets/js/app.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/app.js') ?>"></script>
<script src="<?= base_url('assets/js/landing.js') ?>"></script>
</body>
</html>
