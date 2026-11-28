<?php
$path = trim(uri_string(), '/');
$isLogin = $path === 'login';
$isRegister = $path === 'register';
$pageTitle = match (true) {
    $isLogin => 'Log in',
    $isRegister => 'Create account',
    str_starts_with($path, 'staff/join') => 'Staff registration',
    $path === 'verify-email' => 'Verify email',
    default => 'LUMÉ Beauty Studio',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#302318">
    <meta name="robots" content="noindex">
    <title><?= esc($pageTitle) ?> · LUMÉ Beauty Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/app.css') ?>">
</head>
<body class="auth-body <?= $isLogin ? 'auth-login' : ($isRegister ? 'auth-register' : 'auth-verify') ?>">
<div class="auth-site">

    <header class="auth-header">
        <a class="auth-logo" href="<?= site_url('/') ?>" aria-label="LUMÉ Beauty Studio home">
            <span class="auth-logo-mark" aria-hidden="true">L</span>
            <span class="auth-logo-words">
                <strong>LUMÉ</strong>
                <span>Beauty Studio</span>
            </span>
        </a>
    </header>

    <main class="auth-main">
        <section class="auth-editorial" aria-labelledby="studio-statement">
            <div class="auth-editorial-inner">
                <p class="auth-eyebrow">Cebu · By appointment</p>

                <figure class="auth-portrait">
                    <img src="<?= base_url('assets/img/lume-still-life.jpg') ?>" alt="" width="1400" height="2100" decoding="async">
                </figure>

                <div class="auth-statement">
                    <h2 id="studio-statement">Beauty,<br>considered.</h2>
                    <p>A quiet studio for hair, skin, and nails. Unhurried appointments, thoughtful detail, and care that is entirely your own.</p>
                    <p class="auth-services"><span>Hair</span><span>Skin</span><span>Nails</span></p>
                </div>
            </div>
        </section>

        <section class="auth-panel">
            <div class="auth-panel-inner">
                <?= $this->renderSection('content') ?>
            </div>
        </section>
    </main>

    <footer class="auth-footer">
        <span>© <?= date('Y') ?> LUMÉ Beauty Studio</span>
        <span>Tue–Sat, 10:00–19:00</span>
    </footer>

</div>
<script src="<?= base_url('assets/js/app.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/app.js') ?>"></script>
</body>
</html>
