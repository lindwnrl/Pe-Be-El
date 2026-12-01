<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';
require_once __DIR__ . '/includes/password-reset.php';

// Signed-in visitors have no use for this form.
require_guest_page();

$ttlMinutes = NINA_OTP_TTL_MINUTES;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password — Nina Rasa</title>
    <meta name="robots" content="noindex">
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
               kode sekali pakai untuk membuat password baru.</p>

            <div class="auth-brand__card">
                <small>NIMIE &middot; Nina Rasa</small>
                <strong>Akun aman.<br><em>Akses tetap lancar.</em></strong>
                <p>Kode berlaku <?= (int) $ttlMinutes ?> menit dan hanya sekali pakai.</p>
            </div>
        </aside>

        <div class="auth-panel">
            <section class="auth-card">

                <!-- ── Step 1: who are you ─────────────────────────────── -->
                <div id="step-ask">
                    <h1 class="auth-title">Atur ulang password</h1>
                    <p class="auth-sub">Kami akan mengirim kode ke email akun Anda</p>

                    <form id="ask-form" novalidate>
                        <div class="field">
                            <label for="identifier">Email atau username</label>
                            <input type="text" id="identifier" name="identifier"
                                   placeholder="nama@email.com atau username"
                                   required autocomplete="username" autofocus>
                        </div>

                        <p id="ask-error" class="form-alert form-alert--error" role="alert" aria-live="polite"></p>

                        <button type="submit" id="ask-submit" class="button button--block">Kirim kode</button>

                        <p class="auth-alt">
                            Ingat password Anda? <a href="/Login.php">Kembali ke halaman masuk</a>
                        </p>
                    </form>
                </div>

                <!-- ── Step 2: the code and the new password ───────────── -->
                <div id="step-code" hidden>
                    <h1 class="auth-title">Masukkan kode</h1>
                    <p class="auth-sub">
                        Kode <?= (int) $ttlMinutes ?> menit sudah dikirim ke email akun Anda.
                        Periksa juga folder spam.
                    </p>

                    <form id="code-form" novalidate>
                        <div class="field">
                            <label for="code">Kode 6 digit</label>
                            <input type="text" id="code" name="code"
                                   inputmode="numeric" pattern="[0-9 ]*" maxlength="7"
                                   placeholder="000000" required autocomplete="one-time-code"
                                   class="field--code" autofocus>
                        </div>

                        <div class="field">
                            <label for="new-password">Password baru</label>
                            <input type="password" id="new-password" name="password"
                                   placeholder="Minimal 6 karakter" required
                                   autocomplete="new-password">
                        </div>

                        <div class="field">
                            <label for="confirm-password">Konfirmasi password baru</label>
                            <input type="password" id="confirm-password" name="confirm_password"
                                   placeholder="Ulangi password baru" required
                                   autocomplete="new-password">
                        </div>

                        <p id="code-error" class="form-alert form-alert--error" role="alert" aria-live="polite"></p>
                        <p id="code-note" class="form-alert form-alert--ok" role="status" aria-live="polite"></p>

                        <button type="submit" id="code-submit" class="button button--block">Simpan password baru</button>

                        <p class="auth-alt auth-alt--tight">
                            <button type="button" id="resend" class="button--link">Kirim ulang kode</button>
                        </p>

                        <p class="auth-alt">
                            <button type="button" id="restart" class="button--link">Ganti email atau username</button>
                        </p>
                    </form>
                </div>

            </section>
        </div>
    </main>

    <!-- <footer class="site-footer">
        <div class="container site-footer__inner">
            <p class="site-footer__brand">Nina Rasa</p>
            <p>Bakso &amp; Mie Ayam · Buka 10.00–20.00</p>
            <nav aria-label="Navigasi footer">
                <a href="/Dashboard.php">Home</a>
                <a href="/Login.php">Masuk</a>
                <a href="/Register.php">Daftar</a>
            </nav>
        </div>
    </footer> -->

    <?php nina_session_state_script(); ?>
    <script src="/assets/js/session.js"></script>
    <script src="/assets/js/password-toggle.js"></script>
    <script>
        showFlashMessage();

        (function () {
            'use strict';

            var CHALLENGE_KEY = 'ninaRasaResetChallenge';
            var IDENTIFIER_KEY = 'ninaRasaResetIdentifier';

            var stepAsk    = document.getElementById('step-ask');
            var stepCode   = document.getElementById('step-code');
            var askForm    = document.getElementById('ask-form');
            var codeForm   = document.getElementById('code-form');
            var askError   = document.getElementById('ask-error');
            var codeError  = document.getElementById('code-error');
            var codeNote   = document.getElementById('code-note');
            var askSubmit  = document.getElementById('ask-submit');
            var codeSubmit = document.getElementById('code-submit');
            var identifier = document.getElementById('identifier');
            var codeInput  = document.getElementById('code');
            var resend     = document.getElementById('resend');
            var restart    = document.getElementById('restart');

            function clear(el) { el.textContent = ''; }

            function showStep(name) {
                stepAsk.hidden  = name !== 'ask';
                stepCode.hidden = name !== 'code';
                clear(askError);
                clear(codeError);
                clear(codeNote);

                if (name === 'code') {
                    codeInput.focus();
                } else {
                    identifier.focus();
                }
            }

            function post(payload) {
                return fetch('/api/password-reset.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload)
                }).then(function (res) {
                    // 429 and 400 still carry a useful body, so read it either way.
                    return res.json().then(function (data) {
                        return { status: res.status, data: data };
                    });
                });
            }

            /* ── Step 1 ──────────────────────────────────────────────── */

            askForm.addEventListener('submit', function (event) {
                event.preventDefault();
                clear(askError);
                clear(codeNote);

                var value = identifier.value.trim();

                if (!value) {
                    askError.textContent = 'Masukkan email atau username Anda.';
                    return;
                }

                askSubmit.disabled = true;
                askSubmit.textContent = 'Mengirim...';

                post({ action: 'request', identifier: value })
                    .then(function (result) {
                        var data = result.data || {};

                        if (!data.ok) {
                            // A throttle is reported honestly; it says nothing
                            // about whether the account exists.
                            askError.textContent = data.error || 'Permintaan gagal dikirim. Silakan coba lagi.';
                            return;
                        }

                        // Always present, even for an unknown address, so the
                        // browser cannot use its presence to test an account.
                        sessionStorage.setItem(CHALLENGE_KEY, data.challenge || '');
                        sessionStorage.setItem(IDENTIFIER_KEY, value);

                        showStep('code');
                        codeNote.textContent = data.message || 'Kode sudah dikirim.';
                    })
                    .catch(function () {
                        askError.textContent = 'Permintaan gagal dikirim. Silakan coba lagi.';
                    })
                    .then(function () {
                        askSubmit.disabled = false;
                        askSubmit.textContent = 'Kirim kode';
                    });
            });

            /* ── Step 2 ──────────────────────────────────────────────── */

            codeForm.addEventListener('submit', function (event) {
                event.preventDefault();
                clear(codeError);

                var challenge = sessionStorage.getItem(CHALLENGE_KEY) || '';
                var code      = codeInput.value.replace(/\D+/g, '');
                var password  = document.getElementById('new-password').value;
                var confirm   = document.getElementById('confirm-password').value;

                if (code.length !== 6) {
                    codeError.textContent = 'Kode terdiri dari 6 angka.';
                    return;
                }

                if (password !== confirm) {
                    codeError.textContent = 'Password dan konfirmasi tidak cocok.';
                    return;
                }

                if (password.length < 6) {
                    codeError.textContent = 'Password minimal 6 karakter.';
                    return;
                }

                codeSubmit.disabled = true;
                codeSubmit.textContent = 'Menyimpan...';

                post({
                    action: 'reset',
                    challenge: challenge,
                    code: code,
                    password: password,
                    confirm_password: confirm
                })
                    .then(function (result) {
                        var data = result.data || {};

                        if (!data.ok) {
                            codeError.textContent = data.error || 'Kode salah atau sudah kedaluwarsa.';
                            return;
                        }

                        sessionStorage.removeItem(CHALLENGE_KEY);
                        sessionStorage.removeItem(IDENTIFIER_KEY);

                        codeNote.textContent = 'Password tersimpan. Mengarahkan ke halaman masuk...';
                        window.setTimeout(function () {
                            window.location.href = data.redirect || '/Login.php?reset=1';
                        }, 1200);
                    })
                    .catch(function () {
                        codeError.textContent = 'Password gagal diperbarui. Silakan coba lagi.';
                    })
                    .then(function () {
                        codeSubmit.disabled = false;
                        codeSubmit.textContent = 'Simpan password baru';
                    });
            });

            /* ── Resend / restart ────────────────────────────────────── */

            resend.addEventListener('click', function () {
                var value = sessionStorage.getItem(IDENTIFIER_KEY) || identifier.value.trim();

                clear(codeError);
                codeNote.textContent = '';
                resend.disabled = true;

                post({ action: 'request', identifier: value })
                    .then(function (result) {
                        var data = result.data || {};

                        if (!data.ok) {
                            codeError.textContent = data.error || 'Kode gagal dikirim ulang.';
                            return;
                        }

                        sessionStorage.setItem(CHALLENGE_KEY, data.challenge || '');
                        codeNote.textContent = data.message || 'Kode baru sudah dikirim.';
                        codeInput.value = '';
                        codeInput.focus();
                    })
                    .catch(function () {
                        codeError.textContent = 'Kode gagal dikirim ulang. Silakan coba lagi.';
                    })
                    .then(function () {
                        resend.disabled = false;
                    });
            });

            restart.addEventListener('click', function () {
                sessionStorage.removeItem(CHALLENGE_KEY);
                sessionStorage.removeItem(IDENTIFIER_KEY);
                codeForm.reset();
                showStep('ask');
            });

            /* ── Entry point ─────────────────────────────────────────── */

            // A reload inside step 2 keeps the challenge (sessionStorage is
            // per tab), so the visitor does not lose the code they were typing.
            if (sessionStorage.getItem(CHALLENGE_KEY)) {
                showStep('code');
            }
        })();
    </script>
</body>
</html>
