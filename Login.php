<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';

// Queue the confirmation first. A visitor who is still signed in gets redirected
// away by the guard below, and the message has to travel with them — it used to
// be dropped because the redirect ran before this line.
if (isset($_GET['registered'])) {
    nina_flash_set('Registrasi berhasil! Silakan masuk dengan akun Anda.');
}

if (isset($_GET['reset'])) {
    nina_flash_set('Password berhasil diperbarui. Silakan masuk dengan password baru Anda.');
}

// Signed-in visitors never see the form: the server picks their home page.
require_guest_page();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Nina Rasa</title>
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

            <h1>Operasional kedai,<span>lebih rapi setiap hari.</span></h1>
            <p>Kelola pesanan, pembayaran, dan ketersediaan menu dalam satu sistem
               yang terintegrasi.</p>

            <div class="auth-brand__card">
                <small>NIMIE &middot; Nina Rasa</small>
                <strong>Pesanan tercatat.<br><em>Stok terpantau.</em></strong>
                <p>Satu alur untuk pelayanan yang lebih mudah.</p>
            </div>
        </aside>

        <div class="auth-panel">
            <section class="auth-card">
                <h1 class="auth-title">Selamat datang</h1>
                <p class="auth-sub">Masuk ke akun Nina Rasa Anda</p>

                <form id="login-form" novalidate>
                    <div class="field">
                        <label for="username">Email atau username</label>
                        <input type="text" id="username" name="username" placeholder="nama@email.com atau username" required autocomplete="username">
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Masukkan password" required autocomplete="current-password">
                    </div>

                    <p class="auth-alt auth-alt--tight">
                        <a href="/ForgotPassword.php">Lupa password?</a>
                    </p>

                    <p id="login-error" class="form-alert form-alert--error" role="alert" aria-live="polite"></p>

                    <button type="submit" class="button">Masuk</button>

                    <p class="auth-alt">
                        Belum ada akun? <a href="/Register.php">Daftar sekarang</a>
                    </p>
                </form>
            </section>
        </div>
    </main>

    <!-- <footer class="site-footer">
        <div class="container site-footer__inner">
            <p class="site-footer__brand">Nina Rasa</p>
            <p>Bakso &amp; Mie Ayam · Buka 10.00–20.00</p>
            <nav aria-label="Navigasi footer">
                <a href="/Dashboard.php">Home</a>
                <a href="/Menu.php">Menu</a>
                <a href="/Kursi.php">Kursi</a>
            </nav>
        </div>
    </footer> -->

    <?php nina_session_state_script(); ?>
    <script src="/assets/js/session.js"></script>
    <script src="/assets/js/password-toggle.js"></script>
    <script>
        // Show any flash from a previous redirect.
        showFlashMessage();

        document.getElementById("login-form").addEventListener("submit", function (e) {
            e.preventDefault();

            const username = document.getElementById("username").value.trim();
            const password = document.getElementById("password").value;
            const errorEl  = document.getElementById("login-error");

            if (!username || !password) {
                errorEl.textContent = "Username dan password wajib diisi.";
                errorEl.style.display = "block";
                return;
            }

            // ── Real auth: verify credentials against the `akun` table ───
            errorEl.style.display = "none";

            fetch("/api/login.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ username: username, password: password })
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (!data || !data.ok) {
                        errorEl.textContent = (data && data.error) || "Username atau password salah.";
                        errorEl.style.display = "block";
                        return;
                    }

                    // The server owns the session and chooses the landing page.
                    window.location.href = data.redirect || "/Menu.php";
                })
                .catch(function () {
                    errorEl.textContent = "Login gagal. Silakan coba lagi.";
                    errorEl.style.display = "block";
                });
        });
    </script>
</body>
</html>
