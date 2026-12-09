/**
 * profile.js — profile form and local picture preview.
 *
 * Field values are rendered by Profile.php straight from the PHP session, so
 * there is nothing to fetch or restore here. Saving posts to /api/profile.php,
 * which updates the `pelanggan` row, refreshes the session, and returns the
 * page this account belongs on.
 */

/* global document, fetch, FileReader */

// ── Profile picture (local preview only) ──────────────────────────────────

var pictureInput   = document.getElementById("picture-input");
var profilePicture = document.getElementById("profile-picture");

if (pictureInput) {
    pictureInput.addEventListener("change", function () {
        var file = pictureInput.files[0];
        if (!file) return;

        if (!file.type.startsWith("image/")) {
            alert("Silakan pilih file gambar.");
            pictureInput.value = "";
            return;
        }

        var reader = new FileReader();
        reader.onload = function (e) {
            profilePicture.src = e.target.result;
            setProfilePicture(e.target.result);
        };
        reader.readAsDataURL(file);
    });
}

if (profilePicture) {
    var savedPicture = getProfilePicture();
    if (savedPicture) profilePicture.src = savedPicture;
}

// ── Save ──────────────────────────────────────────────────────────────────

var profileForm = document.querySelector(".form-profile");

profileForm.addEventListener("submit", function (event) {
    event.preventDefault();

    var nama          = document.getElementById("nama").value.trim();
    var email         = document.getElementById("email").value.trim();
    var no_hp         = document.getElementById("no_hp").value.trim();
    var tanggal_lahir = document.getElementById("tanggal-lahir").value;

    var genderRadio = document.querySelector("input[name='jenis_kelamin']:checked");
    var jenis_kelamin = genderRadio ? genderRadio.value : "";

    if (!tanggal_lahir) {
        showErrorMessage("Tanggal lahir wajib diisi.");
        document.getElementById("tanggal-lahir").focus();
        return;
    }

    // Same rule the server enforces; checked here so the field is highlighted
    // instead of the form round-tripping an error.
    var today = new Date();
    var todayIso = today.getFullYear() + "-" +
        String(today.getMonth() + 1).padStart(2, "0") + "-" +
        String(today.getDate()).padStart(2, "0");

    if (tanggal_lahir > todayIso) {
        showErrorMessage("Tanggal lahir tidak boleh melewati hari ini.");
        document.getElementById("tanggal-lahir").focus();
        return;
    }

    if (!nama || !email || !no_hp || !jenis_kelamin) {
        showErrorMessage("Semua data wajib diisi, termasuk tanggal lahir.");
        return;
    }

    var submitButton = document.getElementById("simpan-profil");
    if (submitButton) submitButton.disabled = true;

    fetch("/api/profile.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
            nama:          nama,
            email:         email,
            no_hp:         no_hp,
            jenis_kelamin: jenis_kelamin,
            tanggal_lahir: tanggal_lahir
        })
    })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (!data || !data.ok) {
                showErrorMessage((data && data.error) || "Gagal menyimpan profil.");
                if (submitButton) submitButton.disabled = false;
                return;
            }

            showSuccessMessage("Profil berhasil disimpan! Mengarahkan...");

            window.setTimeout(function () {
                window.location.href = data.redirect || "/Menu.php";
            }, 1200);
        })
        .catch(function () {
            showErrorMessage("Gagal menyimpan profil. Silakan coba lagi.");
            if (submitButton) submitButton.disabled = false;
        });
});

// ── Notifications ─────────────────────────────────────────────────────────

function showMessageAlert(id, role, className, text, autoClear) {
    var existing = document.getElementById(id);

    if (!existing) {
        existing = document.createElement("p");
        existing.id = id;
        existing.setAttribute("role", role);
        existing.setAttribute("aria-live", "polite");
        profileForm.appendChild(existing);
    }

    existing.className = className;
    existing.textContent = text;

    if (autoClear) {
        window.setTimeout(function () {
            if (existing.parentNode) existing.textContent = "";
        }, 6000);
    }
}

function showSuccessMessage(text) {
    showMessageAlert("profile-save-msg", "status", "form-alert form-alert--ok", text, true);
}

function showErrorMessage(text) {
    showMessageAlert("profile-error-msg", "alert", "form-alert form-alert--error", text, false);
}

// Show any flash the server queued (e.g. redirected here from /Admin.php).
showFlashMessage();
