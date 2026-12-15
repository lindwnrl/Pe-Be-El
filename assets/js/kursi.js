/**
 * kursi.js — floor plan and table booking.
 *
 * The table a customer holds is a `reservasi` row, not browser state. On load
 * the page adopts whatever /api/reservasi.php reports as ours, and after a
 * booking it adopts the row the server just confirmed. A reload, a second tab,
 * or another device therefore keep the same seat.
 */

/* global document, fetch, window, Number */

// ── DOM references ─────────────────────────────────────────────────────────

var tables = document.querySelectorAll(".table");

var guestInput = document.getElementById("jumlah-orang");
var dateInput  = document.getElementById("tanggal");
var timeInput  = document.getElementById("waktu");

var selectedTableText = document.getElementById("selected-table");
var summaryGuests     = document.getElementById("summary-guests");
var summaryDate       = document.getElementById("summary-date");
var summaryTime       = document.getElementById("summary-time");

var confirmButton = document.getElementById("confirm-reservation");
var message       = document.getElementById("reservation-message");

// ── State ──────────────────────────────────────────────────────────────────

/** The table the visitor is about to book: {id, capacity}. */
var selectedTable = null;

/** The table this account already holds, per the server. */
function ownSeatId() {
    var seat = getSelectedSeat();
    return seat ? String(seat.table_id) : null;
}

// ── Paint one table ───────────────────────────────────────────────────────

function setNote(table, text) {
    var note = table.querySelector("small");

    if (!text) {
        if (note) note.remove();
        return;
    }

    if (!note) {
        note = document.createElement("small");
        table.appendChild(note);
    }

    note.textContent = text;
}

/**
 * @param {HTMLElement} table
 * @param {'available'|'taken'|'own'} state
 */
function paintTable(table, state, label) {
    var isOwn = state === "own";

    table.classList.toggle("available", state === "available");
    table.classList.toggle("unavailable", state === "taken");
    table.classList.toggle("is-own", isOwn);
    table.classList.toggle("selected", isOwn || (selectedTable !== null && selectedTable.id === table.dataset.table));
    table.setAttribute("aria-pressed", isOwn ? "true" : "false");
    table.disabled = state !== "available";

    setNote(table, label !== undefined
        ? label
        : (state === "taken" ? "Terisi" : (isOwn ? "Meja Anda" : null)));
}

/** Repaint every table from the current occupancy + ownership. */
function paintFloorPlan(taken, seat, dateValue) {
    var ownId = seat && String(seat.date) === dateValue ? String(seat.table_id) : null;

    tables.forEach(function (table) {
        var id = table.dataset.table;
        var info = taken[id];

        if (ownId !== null && id === ownId) {
            paintTable(table, "own", seat.status === "menunggu_pembayaran" ? "Menunggu bayar" : "Meja Anda");
        } else if (info) {
            paintTable(table, "taken", info.status === "menunggu_pembayaran" ? "Ditahan" : "Terisi");
        } else {
            paintTable(table, "available");
        }
    });
}

// ── Summary ───────────────────────────────────────────────────────────────

function updateSummary() {
    summaryGuests.textContent = guestInput.value + " orang";

    selectedTableText.textContent = selectedTable
        ? selectedTable.id + " (" + selectedTable.capacity + " kursi)"
        : "Belum dipilih";

    summaryDate.textContent = dateInput.value || "Belum dipilih";
    summaryTime.textContent = timeInput.value || "Belum dipilih";

    updateConfirmationButton();
}

function capacityEnough() {
    return selectedTable !== null && selectedTable.capacity >= Number(guestInput.value);
}

// Enable confirmation only when the form is complete and the table fits.
function updateConfirmationButton() {
    var detailsComplete =
        selectedTable !== null &&
        dateInput.value !== "" &&
        timeInput.value !== "";

    confirmButton.disabled = !(detailsComplete && capacityEnough());

    if (selectedTable && !capacityEnough()) {
        message.textContent = "Kapasitas meja tidak mencukupi jumlah orang.";
    } else if (message.textContent === "Kapasitas meja tidak mencukupi jumlah orang.") {
        message.textContent = "";
    }
}

// ── Occupancy + ownership ─────────────────────────────────────────────────

var occupancyToken = 0;

/**
 * Fetch which tables are held on the selected date. The same response carries
 * the reservation that belongs to this account, if any, so ownership never
 * has to be guessed. A late response for an older date is discarded.
 */
function loadOccupancy() {
    var dateValue = dateInput.value || todayString();
    var token = ++occupancyToken;

    return fetch("/api/reservasi.php?tanggal=" + encodeURIComponent(dateValue), {
        credentials: "same-origin"
    })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (!data || !data.ok || token !== occupancyToken) return;

            var taken = data.tables || {};
            var seat  = data.seat || null;

            setSeat(seat);

            if (seat && String(seat.date) === dateValue) {
                selectedTable = {
                    id:       String(seat.table_id),
                    capacity: Number(seat.capacity)
                };

                if (seat.guests) guestInput.value = String(seat.guests);
                if (seat.time)   timeInput.value  = seat.time;
            } else if (!seat && selectedTable !== null) {
                // The booking is gone (released by staff, or never existed).
                selectedTable = null;
            }

            paintFloorPlan(taken, seat, dateValue);
            refreshTimeSlots();
            updateSummary();
        })
        .catch(function () {
            // Leave the floor plan as rendered; booking surfaces any conflict.
        });
}

// ── Selection ─────────────────────────────────────────────────────────────

tables.forEach(function (table) {
    table.addEventListener("click", function () {
        if (table.disabled) return;

        selectedTable = {
            id:       table.dataset.table,
            capacity: Number(table.dataset.capacity)
        };

        tables.forEach(function (item) {
            if (item.dataset.table === table.dataset.table) return;
            item.classList.remove("selected");
            item.setAttribute("aria-pressed", "false");
        });

        table.classList.add("selected");
        table.setAttribute("aria-pressed", "true");

        updateSummary();
    });
});

// ── Confirm → persist, then adopt the server's row ────────────────────────

function say(text) {
    message.textContent = text;
}

confirmButton.addEventListener("click", function () {
    if (!selectedTable) return;

    // Guests cannot book; the server would refuse anyway.
    if (!requireLoginModal()) return;

    var seatData = {
        tableId:  selectedTable.id,
        capacity: selectedTable.capacity,
        guests:   Number(guestInput.value),
        date:     dateInput.value,
        time:     timeInput.value
    };

    confirmButton.disabled = true;
    say("Menyimpan reservasi...");

    fetch("/api/reservasi.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
            meja:         seatData.tableId,
            nama:         getUser().nama || "",
            jumlah_orang: seatData.guests,
            tanggal:      seatData.date,
            waktu:        seatData.time
        })
    })
        .then(function (res) {
            if (res.status === 401) {
                window.location.href = "/Login.php";
                return null;
            }

            return res.json().then(function (data) {
                return { status: res.status, data: data };
            });
        })
        .then(function (result) {
            if (!result) return;

            if (!result.data || !result.data.ok) {
                say((result.data && result.data.error) || "Reservasi gagal disimpan.");
                loadOccupancy();
                return;
            }

            // The server returns the row it wrote; that is now the seat.
            setSeat(result.data.seat);

            var held = result.data.seat && result.data.seat.status === "menunggu_pembayaran";

            say(
                "✔ Meja " + seatData.tableId + (held ? " ditahan. " : " berhasil dipesan. ") +
                (held ? "Selesaikan pembayaran agar meja terkonfirmasi. " : "") +
                "Mengarahkan ke menu..."
            );

            // Booking is done, so the next step is always the menu. A short pause
            // lets the confirmation register before the page changes; the menu
            // then shows the seat banner, which is the durable confirmation.
            confirmButton.disabled = true;
            confirmButton.classList.add("is-confirmed");
            confirmButton.textContent = "Reservasi Tersimpan ✔";

            window.setTimeout(function () {
                window.location.href = "/Menu.php";
            }, 800);

            return null;
        })
        .catch(function () {
            say("Reservasi gagal disimpan. Silakan coba lagi.");
            updateConfirmationButton();
        });
});

// ── Time slots ────────────────────────────────────────────────────────────

var PAST_NOTICE = "Waktu yang dipilih sudah lewat. Pilih waktu setelah sekarang.";
var TODAY_DONE  = "Semua waktu untuk hari ini sudah lewat. Pilih tanggal lain.";

/** All bookable times, read once from the <select> that PHP rendered. */
var SEMUA_WAKTU = [];
for (var wi = 0; wi < timeInput.options.length; wi += 1) {
    var wopt = timeInput.options[wi];
    if (wopt.value) {
        SEMUA_WAKTU.push({ value: wopt.value, text: wopt.textContent });
    }
}

/** Local date as YYYY-MM-DD, the same format the date input uses. */
function todayString() {
    var now = new Date();
    var year  = now.getFullYear();
    var month = String(now.getMonth() + 1).padStart(2, "0");
    var day   = String(now.getDate()).padStart(2, "0");

    return year + "-" + month + "-" + day;
}

/**
 * Rebuild the time dropdown for the chosen date.
 *
 * Past slots are removed from the list, not merely disabled or hidden — an
 * <option hidden> is not honoured by every browser and a greyed option still
 * invites the click. With the date field empty the filter behaves as if today
 * were chosen, so a past time can never appear even before a date is picked.
 *
 * The server enforces the same rule (api/reservasi.php); this only stops the
 * customer from picking a slot that could never be accepted.
 */
function refreshTimeSlots() {
    var dateValue = dateInput.value || todayString();
    var now       = new Date();
    var anyOpen   = false;

    // Remember what was selected before rebuilding.
    var selected = timeInput.value;

    while (timeInput.options.length > 0) {
        timeInput.remove(0);
    }

    var placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Pilih waktu";
    timeInput.appendChild(placeholder);

    for (var i = 0; i < SEMUA_WAKTU.length; i += 1) {
        var entry = SEMUA_WAKTU[i];
        var parts = entry.value.split(":");
        var slot = new Date(
            Number(dateValue.slice(0, 4)),
            Number(dateValue.slice(5, 7)) - 1,
            Number(dateValue.slice(8, 10)),
            Number(parts[0]),
            Number(parts[1]),
            0, 0
        );

        if (slot <= now) {
            continue; // sudah lewat: tidak ditampilkan sama sekali
        }

        var option = document.createElement("option");
        option.value = entry.value;
        option.textContent = entry.text;
        timeInput.appendChild(option);
        anyOpen = true;
    }

    // Re-select the previous value only if it is still offered.
    var stillThere = false;
    for (var j = 0; j < timeInput.options.length; j += 1) {
        if (timeInput.options[j].value === selected) {
            stillThere = true;
            break;
        }
    }
    timeInput.value = stillThere ? selected : "";

    if (selected !== "" && !stillThere) {
        say(PAST_NOTICE);
    } else if (!anyOpen) {
        say(TODAY_DONE);
    } else if (message.textContent === PAST_NOTICE || message.textContent === TODAY_DONE) {
        say("");
    }

    updateSummary();
}

// ── Form listeners ────────────────────────────────────────────────────────

guestInput.addEventListener("change", updateSummary);
dateInput.addEventListener("change", function () {
    // A different day has a different floor plan; clear the old choice so a
    // table held for another date is never submitted as this date's booking.
    selectedTable = null;
    refreshTimeSlots();
    updateSummary();
    loadOccupancy();
});
timeInput.addEventListener("change", updateSummary);

// ── Initial setup ─────────────────────────────────────────────────────────

(function setMinimumDate() {
    var today = todayString();

    dateInput.min = today;

    // Default to today so the time list is immediately filtered against the
    // clock instead of showing a day's worth of slots with no date picked.
    if (!dateInput.value) {
        dateInput.value = today;
    }
})();

// First paint from the state PHP rendered, then reconcile with the database.
(function restoreFromServerState() {
    var seat = getSelectedSeat();

    if (seat) {
        selectedTable = {
            id:       String(seat.table_id),
            capacity: Number(seat.capacity)
        };

        if (seat.guests) guestInput.value = String(seat.guests);
        if (seat.date)   dateInput.value  = seat.date;
        if (seat.time)   timeInput.value  = seat.time;
    }

    tables.forEach(function (table) {
        if (!table.getAttribute("aria-pressed")) {
            table.setAttribute("aria-pressed", "false");
        }
    });

    refreshTimeSlots();
})();

loadOccupancy();
showFlashMessage();
