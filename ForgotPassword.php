<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';

// Signed-in visitors have no use for this form.
require_guest_page();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password — Nina Rasa</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <main class="auth-page">
        <aside class="auth-brand">
            <a href="/Dashboard.php" class="logo">
                <span class="logo__mark" aria-hidden="true">N</span>
                <span class="logo__text">
                    <strong>NINA RASA</strong>
                    <small>NIMIE &middot; POS &amp; INVENTORY</small>
                </span>
            </a>

            <h1>Lupa password?<span>Tenang, ada jalannya.</span></h1>
            <p>Masukkan email atau username yang Anda pakai saat mendaftar. Kami kirim
               tautan untuk membuat password baru.</p>

            <div class="auth-brand__card">
                <small>NIMIE &middot; Nina Rasa</small>
                <strong>Akun aman.<br><em>Akses tetap lancar.</em></strong>
                <p>Tautan reset hanya berlaku satu jam dan sekali pakai.</p>
            </div>
        </aside>

        <div class="auth-panel">
            <section class="auth-card">
                <h1 class="auth-title">Atur ulang password</h1>
                <p class="auth-sub">Kami akan mengirim tautan ke email akun Anda</p>

                <form id="forgot-form" novalidate>
                    <div class="field">
                        <label for="identifier">Email atau username</label>
                        <input type="text" id="identifier" name="identifier"
                               placeholder="nama@email.com atau username"
                               required autocomplete="username" autofocus>
                    </div>

                    <p id="forgot-error" class="form-alert form-alert--error" role="alert" aria-live="polite"></p>
                    <p id="forgot-note" class="form-alert form-alert--ok" role="status" aria-live="polite"></p>

                    <button type="submit" id="forgot-submit" class="button button--block">Kirim tautan reset</button>

                    <p class="auth-alt">
                        Ingat password Anda? <a href="/Login.php">Kembali ke halaman masuk</a>
                    </p>
                </form>
            </section>
        </div>
    </main>

    <footer class="site-footer">
        <div class="container site-footer__inner">
            <p class="site-footer__brand">Nina Rasa</p>
            <p>Bakso &amp; Mie Ayam · Buka 10.00–20.00</p>
            <nav aria-label="Navigasi footer">
                <a href="/Dashboard.php">Home</a>
                <a href="/Login.php">Masuk</a>
                <a href="/Register.php">Daftar</a>
            </nav>
        </div>
    </footer>

    <?php nina_session_state_script(); ?>
    <script src="/assets/js/session.js"></script>
    <script>
        showFlashMessage();

        (function () {
            'use strict';

            var form   = document.getElementById('forgot-form');
            var submit = document.getElementById('forgot-submit');
            var errorEl = document.getElementById('forgot-error');
            var noteEl  = document.getElementById('forgot-note');

            function clearAlerts() {
                errorEl.textContent = '';
                noteEl.textContent = '';
            }

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                clearAlerts();

                var identifier = document.getElementById('identifier').value.trim();

                if (!identifier) {
                    errorEl.textContent = 'Masukkan email atau username Anda.';
                    return;
                }

                submit.disabled = true;
                submit.textContent = 'Mengirim...';

                fetch('/api/password-reset.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ action: 'request', identifier: identifier })
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (!data || !data.ok) {
                            errorEl.textContent = (data && data.error) || 'Permintaan gagal dikirim. Silakan coba lagi.';
                            return;
                        }

                        // Deliberately the same answer for every address, so this
                        // form cannot be used to find out who has an account.
                        noteEl.textContent = data.message || 'Jika akun itu terdaftar, kami sudah mengirim tautan reset.';
                        form.reset();
                    })
                    .catch(function () {
                        errorEl.textContent = 'Permintaan gagal dikirim. Silakan coba lagi.';
                    })
                    .then(function () {
                        submit.disabled = false;
                        submit.textContent = 'Kirim tautan reset';
                    });
            });
        })();
    </script>
</body>
</html>
