<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';

// Deliberately not guest-only: the token in the URL is the credential, and
// people often open a reset link while another session is still signed in on
// the same browser. Requiring a logout first would only lose them.
//
// The token travels in the URL; /api/password-reset.php is what validates it.
// Here it only decides whether the form is worth showing.
$token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
$hasToken = (bool) preg_match('/^[a-f0-9]{64}$/', $token);

$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Baru — Nina Rasa</title>
    <meta name="robots" content="noindex">
    <!-- The token is in the URL: never hand it to another origin via Referer. -->
    <meta name="referrer" content="no-referrer">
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

            <h1>Password baru,<span>akun Anda kembali.</span></h1>
            <p>Buat password baru yang Anda ingat. Setelah tersimpan, masuk kembali
               dengan password tersebut.</p>

            <div class="auth-brand__card">
                <small>NIMIE &middot; Nina Rasa</small>
                <strong>Sekali pakai.<br><em>Berlaku satu jam.</em></strong>
                <p>Tautan ini tidak dapat digunakan dua kali.</p>
            </div>
        </aside>

        <div class="auth-panel">
            <section class="auth-card">
                <h1 class="auth-title">Atur password baru</h1>
                <p class="auth-sub">Minimal 6 karakter</p>

<?php if (!$hasToken): ?>
                <p class="form-alert form-alert--error" role="alert">
                    Tautan reset tidak lengkap atau sudah tidak berlaku.
                    Silakan minta tautan baru.
                </p>

                <p class="auth-alt">
                    <a href="/ForgotPassword.php">Minta tautan reset baru</a>
                </p>
<?php else: ?>
                <form id="reset-form" novalidate>
                    <input type="hidden" id="reset-token" value="<?= $h($token) ?>">

                    <div class="field">
                        <label for="password">Password baru</label>
                        <input type="password" id="password" name="password"
                               placeholder="Minimal 6 karakter" required
                               autocomplete="new-password" autofocus>
                    </div>

                    <div class="field">
                        <label for="confirm-password">Konfirmasi password baru</label>
                        <input type="password" id="confirm-password" name="confirm_password"
                               placeholder="Ulangi password baru" required
                               autocomplete="new-password">
                    </div>

                    <p id="reset-error" class="form-alert form-alert--error" role="alert" aria-live="polite"></p>
                    <p id="reset-note" class="form-alert form-alert--ok" role="status" aria-live="polite"></p>

                    <button type="submit" id="reset-submit" class="button button--block">Simpan password baru</button>

                    <p class="auth-alt">
                        <a href="/Login.php">Batal dan kembali ke halaman masuk</a>
                    </p>
                </form>
<?php endif; ?>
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
<?php if ($hasToken): ?>
    <script src="/assets/js/password-toggle.js"></script>
    <script>
        showFlashMessage();

        (function () {
            'use strict';

            var form    = document.getElementById('reset-form');
            var submit  = document.getElementById('reset-submit');
            var errorEl = document.getElementById('reset-error');
            var noteEl  = document.getElementById('reset-note');
            var token   = document.getElementById('reset-token').value;

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                errorEl.textContent = '';
                noteEl.textContent = '';

                var password = document.getElementById('password').value;
                var confirm  = document.getElementById('confirm-password').value;

                if (password !== confirm) {
                    errorEl.textContent = 'Password dan konfirmasi tidak cocok.';
                    return;
                }

                if (password.length < 6) {
                    errorEl.textContent = 'Password minimal 6 karakter.';
                    return;
                }

                submit.disabled = true;
                submit.textContent = 'Menyimpan...';

                fetch('/api/password-reset.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        action: 'reset',
                        token: token,
                        password: password,
                        confirm_password: confirm
                    })
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (!data || !data.ok) {
                            errorEl.textContent = (data && data.error) || 'Password gagal diperbarui.';
                            submit.disabled = false;
                            submit.textContent = 'Simpan password baru';
                            return;
                        }

                        noteEl.textContent = 'Password tersimpan. Mengarahkan ke halaman masuk...';
                        window.setTimeout(function () {
                            window.location.href = data.redirect || '/Login.php?reset=1';
                        }, 1200);
                    })
                    .catch(function () {
                        errorEl.textContent = 'Password gagal diperbarui. Silakan coba lagi.';
                        submit.disabled = false;
                        submit.textContent = 'Simpan password baru';
                    });
            });
        })();
    </script>
<?php endif; ?>
</body>
</html>
