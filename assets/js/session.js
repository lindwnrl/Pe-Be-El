/**
 * session.js — browser-side view of a server-owned session.
 *
 * Identity, role, profile completeness and the booked table all come from
 * `window.__NINA__`, which every page prints from PHP (includes/session-state.php).
 * Nothing here writes them, so a second tab, a reload, or another device sees
 * exactly what the server sees.
 *
 * The only per-tab state left is the shopping cart, plus a locally previewed
 * profile picture (never uploaded anywhere).
 */

/* global window, sessionStorage, document, fetch, confirm, atob, Blob, URL */

/** Server-rendered state, with a guest-shaped fallback if a page forgot it. */
var NINA = window.__NINA__ || {
    loggedIn:        false,
    profileComplete: false,
    user:            null,
    seat:            null,
    flash:           null
};

var CART_KEY    = "ninaRasaCart";
var PICTURE_KEY = "ninaRasaProfilePicture";

// ── Identity ───────────────────────────────────────────────────────────────

/** Current user fields. Empty strings for a guest, so callers need no null checks. */
function getUser() {
    return NINA.user || {
        username:      "",
        role:          "",
        nama:          "",
        email:         "",
        no_hp:         "",
        jenis_kelamin: "",
        tanggal_lahir: ""
    };
}

function isLoggedIn()        { return !!NINA.loggedIn; }
function isAdmin()           { return !!(NINA.user && NINA.user.role === "admin"); }
function isOwner()           { return !!(NINA.user && NINA.user.role === "owner"); }
function isProfileComplete() { return !!NINA.profileComplete; }

// ── Seat (server truth, mirrored here after a booking) ─────────────────────

function getSelectedSeat() { return NINA.seat; }
function hasSeat()         { return !!NINA.seat; }

/** Adopt the seat the server just confirmed, without a page reload. */
function setSeat(seat) { NINA.seat = seat || null; }

// ── Cart (per tab, deliberately) ───────────────────────────────────────────

/** @returns {Array<{menuId:number,name:string,price:number,quantity:number}>} */
function getCart() {
    var raw = sessionStorage.getItem(CART_KEY);
    if (!raw) return [];

    try {
        var parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : [];
    } catch (_) {
        return [];
    }
}

function setCart(items) {
    sessionStorage.setItem(CART_KEY, JSON.stringify(Array.isArray(items) ? items : []));
}

function clearCart() {
    sessionStorage.removeItem(CART_KEY);
}

/** Local-only profile picture preview. */
function getProfilePicture() {
    return sessionStorage.getItem(PICTURE_KEY) || "";
}

function setProfilePicture(dataUrl) {
    if (dataUrl) {
        sessionStorage.setItem(PICTURE_KEY, dataUrl);
    } else {
        sessionStorage.removeItem(PICTURE_KEY);
    }
}

/**
 * Forget browser-side leftovers. The session itself is ended by
 * POST /api/logout.php; this only drops what belongs to the tab.
 */
function clearSession() {
    clearCart();
    sessionStorage.removeItem(PICTURE_KEY);
}

// ── Flash message ──────────────────────────────────────────────────────────

/**
 * Show the message PHP queued for this page (nina_flash_set). The server has
 * already cleared it, so it never appears twice.
 */
function showFlashMessage() {
    var msg = NINA.flash;
    if (!msg) return;

    NINA.flash = null;

    var banner = document.createElement("div");
    banner.setAttribute("role", "alert");
    banner.setAttribute("aria-live", "assertive");
    banner.className = "flash-banner";
    banner.textContent = msg;

    // Inline style so the banner works on pages without banner CSS.
    Object.assign(banner.style, {
        position:   "fixed",
        top:        "0",
        left:       "0",
        right:      "0",
        zIndex:     "9999",
        background: "#b45309",
        color:      "#fff",
        padding:    "0.8rem 1.5rem",
        fontSize:   "0.95rem",
        textAlign:  "center",
        boxShadow:  "0 2px 8px rgba(0,0,0,.25)",
        cursor:     "pointer"
    });

    banner.addEventListener("click", function () { banner.remove(); });
    document.body.prepend(banner);

    window.setTimeout(function () {
        if (banner.parentNode) banner.remove();
    }, 5000);
}

// ── Guest interception modal ───────────────────────────────────────────────

/**
 * Gate for actions a guest may not take (ordering, booking a table).
 * Returns true when signed in; otherwise shows the modal and returns false.
 */
function requireLoginModal() {
    if (isLoggedIn()) return true;
    _showLoginModal();
    return false;
}

/** Internal: inject and show the login interception modal. */
function _showLoginModal() {
    var existing = document.getElementById("nr-login-modal");
    if (existing) existing.remove();

    var overlay = document.createElement("div");
    overlay.id = "nr-login-modal";
    overlay.className = "modal-overlay";

    var box = document.createElement("div");
    box.className = "modal-box";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-modal", "true");
    box.setAttribute("aria-labelledby", "nr-modal-title");

    box.innerHTML =
        '<div class="modal-icon" aria-hidden="true">🔒</div>' +
        '<h2 id="nr-modal-title">Akun Diperlukan</h2>' +
        '<p>Kamu perlu login untuk melakukan pemesanan.</p>' +
        '<div class="modal-actions">' +
        '    <button type="button" id="nr-modal-login" class="button">Login</button>' +
        '    <button type="button" id="nr-modal-cancel" class="button button--ghost">Lanjutkan sebagai Tamu</button>' +
        '</div>';

    overlay.appendChild(box);
    document.body.appendChild(overlay);

    var close = function () { overlay.remove(); };

    document.getElementById("nr-modal-login").addEventListener("click", function () {
        window.location.href = "/Login.php";
    });
    document.getElementById("nr-modal-cancel").addEventListener("click", close);

    overlay.addEventListener("click", function (e) {
        if (e.target === overlay) close();
    });

    document.addEventListener("keydown", function onEsc(e) {
        if (e.key === "Escape") {
            close();
            document.removeEventListener("keydown", onEsc);
        }
    });

    document.getElementById("nr-modal-cancel").focus();
}
