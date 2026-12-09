<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-state.php';

require_login_page();

$profile = [
    'username'      => (string) ($_SESSION['username'] ?? ''),
    'nama'          => (string) ($_SESSION['nama'] ?? ''),
    'email'         => (string) ($_SESSION['email'] ?? ''),
    'no_hp'         => (string) ($_SESSION['no_hp'] ?? ''),
    'jenis_kelamin' => (string) ($_SESSION['jenis_kelamin'] ?? ''),
    'tanggal_lahir' => (string) ($_SESSION['tanggal_lahir'] ?? ''),
];

$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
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
    <title>Profil — Nina Rasa</title>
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
    <div class="container profile-page">
        <div class="card3">
            <form class="form-profile" novalidate>
                <h1>Profil saya</h1>

                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" name="username" id="username" value="<?= $h($profile['username']) ?>" readonly>
                </div>

                <div class="field">
                    <label for="nama">Nama</label>
                    <input type="text" name="nama" id="nama" value="<?= $h($profile['nama']) ?>" required>
                </div>

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" value="<?= $h($profile['email']) ?>" required>
                </div>

                <div class="field">
                    <label for="no_hp">No. Telepon</label>
                    <input type="text" name="no_hp" id="no_hp" inputmode="tel" value="<?= $h($profile['no_hp']) ?>">
                </div>

                <div class="field">
                    <span class="field-label" id="jenis_kelamin_label">Jenis Kelamin</span>
                    <span class="radio-group" role="radiogroup" aria-labelledby="jenis_kelamin_label">
                        <label for="laki-laki">
                            <input type="radio" name="jenis_kelamin" id="laki-laki" value="laki-laki"<?= $profile['jenis_kelamin'] === 'laki-laki' ? ' checked' : '' ?>>
                            Laki-laki
                        </label>
                        <label for="perempuan">
                            <input type="radio" name="jenis_kelamin" id="perempuan" value="perempuan"<?= $profile['jenis_kelamin'] === 'perempuan' ? ' checked' : '' ?>>
                            Perempuan
                        </label>
                    </span>
                </div>

                <div class="field">
                    <label for="tanggal-lahir">Tanggal lahir <span class="req">*</span></label>
                    <span class="tanggal-field">
                        <input type="date" name="tanggal-lahir" id="tanggal-lahir"
                               value="<?= $h($profile['tanggal_lahir']) ?>"
                               max="<?= date('Y-m-d') ?>" required>
                    </span>
                    <button type="submit" id="simpan-profil" class="button">Simpan Profil</button>
                </div>
            </form>

            <div class="photo-profile">
                <img id="profile-picture" src="/assets/download (3).jpg" alt="Foto profil">
                <input type="file" id="picture-input" accept="image/*" hidden>
                <label for="picture-input" class="button button--ghost">Ubah Gambar</label>
            </div>
        </div>
        </main>
    </div>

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
    <!-- session.js MUST be loaded before profile.js -->
    <script src="/assets/js/session.js"></script>
    <script src="/assets/js/nav.js"></script>
    <script>
        // Show the message the server queued (e.g. from a redirect).
        showFlashMessage();

        // Ordering without a table only bounces back from /Menu.php, so send the
        // customer to the floor plan instead.
        var menuLink = document.getElementById('nav-menu');
        if (menuLink) {
            menuLink.addEventListener('click', function (e) {
                if (hasSeat()) return;
                e.preventDefault();
                window.location.href = '/Kursi.php?need_seat=1';
            });
        }
    </script>
    <script src="/assets/js/profile.js"></script>
</body>
</html>
