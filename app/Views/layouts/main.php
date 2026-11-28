<?php
$role = session('role');
$loggedIn = (bool) session('user_id');
$path = trim(uri_string(), '/');
$isStaff = in_array($role, ['superadmin', 'manager', 'receptionist'], true);
$isWorker = $isStaff || $role === 'stylist';
$roleLabel = [
    'superadmin' => 'Owner',
    'manager' => 'Salon Manager',
    'stylist' => 'Stylist',
    'receptionist' => 'Receptionist',
    'customer' => 'Customer',
][$role] ?? 'Guest';
$name = session('user_name') ?? 'Guest';
$initials = '';
foreach (preg_split('/\s+/', trim($name)) as $part) {
    if ($part !== '') {
        $initials .= strtoupper($part[0]);
    }
}
$initials = substr($initials, 0, 2) ?: '?';
$flash = session('error') ?: session('success');
$flashType = session('error') ? 'error' : 'success';
if (session('errors')) {
    $flash = implode(' ', session('errors'));
    $flashType = 'error';
}
$nav = [];

if ($loggedIn) {
    $nav[] = ['dashboard', 'dashboard', 'Dashboard'];

    if ($isWorker || $role === 'customer') {
        $nav[] = ['appointments', 'calendar', $role === 'customer' ? 'My Bookings' : 'Appointments'];
    }

    if ($role === 'customer') {
        $nav[] = ['book', 'plus', 'Book Appointment'];
        $nav[] = ['profile', 'users', 'My Details'];
    }

    if ($isWorker) {
        $nav[] = ['services', 'scissors', 'Services'];
    }

    if ($isStaff) {
        $nav[] = ['clients', 'users', 'Clients'];
        $nav[] = ['staff', 'team', 'Staff'];
        $nav[] = ['staff/unavailability', 'clock', 'Unavailability'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#241c14">
    <title><?= esc($title ?? 'LUMÉ Beauty Studio') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/app.css') ?>">
    <?php if (! empty($bookingFlow)): ?>
        <link rel="stylesheet" href="<?= base_url('assets/css/booking-flow.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/booking-flow.css') ?>">
        <script>
            window.__bookingViewTransition = false;
            window.addEventListener('pagereveal', function (event) {
                if (event.viewTransition && ('onpagereveal' in window)) {
                    window.__bookingViewTransition = true;
                    document.documentElement.classList.add('booking-vt');
                }
            });
        </script>
    <?php endif ?>
</head>
<body class="app-body">
<div class="app <?= $loggedIn ? '' : 'guest' ?>">

    <?php if ($loggedIn): ?>
        <div class="sidebar-scrim" id="sidebarScrim"></div>

        <aside class="sidebar" id="sidebar">
            <button class="sidebar-close" type="button" id="sidebarClose" aria-label="Close menu">
                <span aria-hidden="true">×</span>
            </button>
            <a class="brand" href="<?= site_url('dashboard') ?>" aria-label="LUMÉ dashboard">
                <span class="brand-mark" aria-hidden="true">L</span>
                <span class="brand-words">
                    <strong>LUMÉ</strong>
                    <span>BEAUTY STUDIO</span>
                </span>
            </a>

            <nav class="side-nav" aria-label="Main navigation">
                <span class="nav-label">Workspace</span>
                <?php foreach ($nav as [$route, $icon, $label]): ?>
                    <?php
                    $active = $route === 'dashboard'
                        ? $path === 'dashboard'
                        : str_starts_with($path, $route);
                    ?>
                    <a class="nav-item <?= $active ? 'active' : '' ?>" href="<?= site_url($route) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                        <?= icon($icon) ?>
                        <span><?= esc($label) ?></span>
                        <?= icon('chevron-right', 'nav-chevron') ?>
                    </a>
                <?php endforeach ?>
            </nav>

            <div class="sidebar-foot">
                <div class="policy-card">
                    <span class="policy-badge">20%</span>
                    <div>
                        <strong>Deposit policy</strong>
                        <p>A 20% deposit confirms every reservation.</p>
                    </div>
                </div>
                <p class="sidebar-note">Cebu · By appointment only</p>
            </div>
        </aside>
    <?php endif ?>

    <div class="shell">
        <header class="topbar">
            <div class="topbar-left">
                <?php if ($loggedIn): ?>
                    <button class="icon-btn menu-toggle" id="menuToggle" type="button" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false">
                        <?= icon('menu', 'icon-menu') ?>
                        <?= icon('close', 'icon-close') ?>
                    </button>
                <?php endif ?>

                <?php if ($loggedIn && $isWorker): ?>
                    <form class="top-search" method="get" action="<?= site_url('appointments') ?>" role="search">
                        <?= icon('search') ?>
                        <input type="search" name="q" placeholder="Search appointments or clients" aria-label="Search appointments or clients" value="<?= esc(service('request')->getGet('q') ?? '') ?>">
                    </form>
                <?php elseif ($loggedIn): ?>
                    <span class="topbar-clock"><span>Salon time</span><span id="topbarClock"><?= esc(date('l, F j, g:i A')) ?></span></span>
                <?php else: ?>
                    <span class="topbar-wordmark">LUMÉ Beauty Studio</span>
                <?php endif ?>
            </div>

            <div class="topbar-actions">
                <?php if ($loggedIn): ?>
                    <div class="account">
                        <span class="avatar" aria-hidden="true"><?= esc($initials) ?></span>
                        <span class="account-meta">
                            <strong><?= esc($name) ?></strong>
                            <small><?= esc($roleLabel) ?></small>
                        </span>
                        <a class="logout-btn" href="<?= site_url('logout') ?>" aria-label="Log out">
                            <?= icon('logout') ?>
                            <span>Log out</span>
                        </a>
                    </div>
                <?php else: ?>
                    <a class="text-btn" href="<?= site_url('login') ?>">Log in</a>
                    <a class="primary-btn" href="<?= site_url('register') ?>">Create account</a>
                <?php endif ?>
            </div>
        </header>

        <main class="page">
            <?php if ($loggedIn && $role === 'customer' && session('email_verified') === false): ?>
                <div class="verify-banner" role="status">
                    <?= icon('alert') ?>
                    <span>Verify your email to book an appointment. <a href="<?= site_url('verify-email') ?>">Enter your code</a></span>
                </div>
            <?php endif ?>
            <?= $this->renderSection('content') ?>
        </main>
    </div>
</div>

<?php if ($flash): ?>
    <div id="toast" class="toast show <?= $flashType === 'error' ? 'is-error' : '' ?>" role="status">
        <?= icon($flashType === 'error' ? 'alert' : 'check') ?>
        <span><?= esc($flash) ?></span>
    </div>
<?php endif ?>
<?php if (! empty($bookingFlow)): ?>
    <script src="<?= base_url('assets/js/booking-flow.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/booking-flow.js') ?>"></script>
<?php endif ?>
<script src="<?= base_url('assets/js/app.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/app.js') ?>"></script>
</body>
</html>
