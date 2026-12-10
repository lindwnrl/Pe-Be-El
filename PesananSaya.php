<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';
require_once __DIR__ . '/includes/midtrans.php';

require_login_page();

$midtrans = nina_midtrans_public_config();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title>Pesanan Saya — Nina Rasa</title>
</head>
<body>
    <div class="shell">
        <aside class="sidebar">
            <a href="/Dashboard.php" class="logo">
                <span class="logo__mark" aria-hidden="true">N</span>
                <span class="logo__text">
                    <strong>NINA RASA</strong>
                    <small>NIMIE &middot; POS &amp; INVENTORY</small>
                </span>
            </a>

            <p class="sidebar__label">Menu utama</p>
            <nav class="sidebar__nav" id="sidebar-nav" aria-label="Navigasi utama">
                <!-- filled by nav.js -->
            </nav>

            <p class="sidebar__foot">NIMIE v1.0 &middot; 2026</p>
        </aside>

        <main class="shell__main">
            <div class="container order-page">
                <header class="order-page__head">
                    <h1>Pesanan Saya</h1>
                    <p>Status pembayaran dan riwayat pesanan Anda.</p>
                </header>

                <p id="order-alert" class="form-alert" role="status" aria-live="polite"></p>

                <div id="order-list" class="order-list">
                    <p class="order-empty">Memuat pesanan…</p>
                </div>
            </div>
        </main>
    </div>

    <?php nina_session_state_script(); ?>
    <script src="/assets/js/session.js"></script>
    <script src="/assets/js/nav.js"></script>
    <?php if ($midtrans !== null): ?>
        <script
            src="<?= htmlspecialchars($midtrans['snap_js'], ENT_QUOTES) ?>"
            data-client-key="<?= htmlspecialchars($midtrans['client_key'], ENT_QUOTES) ?>"></script>
    <?php endif; ?>
    <script src="/assets/js/pesanan-saya.js"></script>
</body>
</html>