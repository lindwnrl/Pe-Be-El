/**
 * Admin: paid orders waiting to be served.
 *
 * Payment is Midtrans' decision; handing the food over is the staff's. This
 * panel is the second half — it lists `dibayar` orders and moves them to
 * `selesai`.
 */

(function () {
    "use strict";

    var paidBody  = document.getElementById("admin-orders-body");
    var doneBody  = document.getElementById("admin-done-body");
    var noteEl    = document.getElementById("admin-orders-note");
    var countEl   = document.getElementById("admin-orders-count");
    var refreshEl = document.getElementById("admin-orders-refresh");

    if (!paidBody) return;

    var rupiah = new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0
    });

    function note(message, isError) {
        if (!noteEl) return;
        noteEl.textContent = message || "";
        noteEl.style.display = message ? "block" : "none";
        noteEl.classList.toggle("form-alert--error", Boolean(isError));
        noteEl.classList.toggle("form-alert--ok", !isError);
    }

    function cell(text, className) {
        var td = document.createElement("td");
        if (className) td.className = className;
        td.textContent = text;
        return td;
    }

    function time(value) {
        var date = new Date(value);
        if (isNaN(date.getTime())) return "";

        return date.toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit" });
    }

    /** "2× Bakso Solo Campur, 1× Cilok" — what the kitchen actually makes. */
    function describe(items) {
        if (!items || items.length === 0) return "—";

        return items.map(function (item) {
            return item.jumlah + "× " + item.nama;
        }).join(", ");
    }

    function paidRow(order) {
        var tr = document.createElement("tr");
        tr.dataset.pesananId = String(order.pesanan_id);

        tr.appendChild(cell("#" + order.pesanan_id, "mono"));
        tr.appendChild(cell(time(order.tanggal)));
        tr.appendChild(cell(order.nama || "—"));

        var where = order.jenis || "—";
        if (order.meja) where += " · meja " + order.meja;
        tr.appendChild(cell(where));

        tr.appendChild(cell(describe(order.items)));
        tr.appendChild(cell(rupiah.format(order.total)));
        tr.appendChild(cell(order.metode || "—"));

        var actions = document.createElement("td");
        var button = document.createElement("button");
        button.type = "button";
        button.className = "button button--sm";
        button.textContent = "Selesai";
        button.addEventListener("click", function () {
            complete(order.pesanan_id, button);
        });
        actions.appendChild(button);
        tr.appendChild(actions);

        if (order.catatan) {
            tr.title = "Catatan: " + order.catatan;
        }

        return tr;
    }

    function doneRow(order) {
        var tr = document.createElement("tr");
        tr.appendChild(cell("#" + order.pesanan_id, "mono"));
        tr.appendChild(cell(time(order.tanggal)));
        tr.appendChild(cell(order.nama || "—"));
        tr.appendChild(cell(describe(order.items)));
        tr.appendChild(cell(rupiah.format(order.total)));
        tr.appendChild(cell("Selesai", "ok"));
        return tr;
    }

    function render(data) {
        paidBody.innerHTML = "";
        doneBody.innerHTML = "";

        var paid = data.paid || [];
        var done = data.done || [];

        if (paid.length === 0) {
            var empty = document.createElement("tr");
            var td = document.createElement("td");
            td.colSpan = 8;
            td.className = "admin-loading";
            td.textContent = "Tidak ada pesanan yang menunggu disajikan.";
            empty.appendChild(td);
            paidBody.appendChild(empty);
        } else {
            paid.forEach(function (order) {
                paidBody.appendChild(paidRow(order));
            });
        }

        if (done.length === 0) {
            var none = document.createElement("tr");
            var emptyCell = document.createElement("td");
            emptyCell.colSpan = 6;
            emptyCell.className = "admin-loading";
            emptyCell.textContent = "Belum ada pesanan yang diselesaikan.";
            none.appendChild(emptyCell);
            doneBody.appendChild(none);
        } else {
            done.forEach(function (order) {
                doneBody.appendChild(doneRow(order));
            });
        }

        if (countEl) {
            countEl.textContent = paid.length === 0
                ? "Tidak ada pesanan aktif"
                : paid.length + " pesanan menunggu disajikan";
        }
    }

    // Only the newest request may paint. The 30-second refresh and the reload
    // after a completion can overlap, and without this a slow earlier response
    // lands last and shows an order that was just completed.
    var loadToken = 0;

    function load() {
        if (refreshEl) refreshEl.disabled = true;

        var token = ++loadToken;

        return fetch("/api/admin/orders.php", {
            headers: { Accept: "application/json" },
            credentials: "same-origin"
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (token !== loadToken) return;

                if (!data || !data.ok) {
                    throw new Error((data && data.error) || "Pesanan tidak dapat dimuat.");
                }
                render(data);
            })
            .catch(function (error) {
                if (token === loadToken) {
                    note(error.message || "Pesanan tidak dapat dimuat.", true);
                }
            })
            .then(function () {
                if (refreshEl && token === loadToken) refreshEl.disabled = false;
            });
    }

    function complete(pesananId, button) {
        button.disabled = true;
        button.textContent = "Menyimpan…";
        note("", false);

        fetch("/api/admin/orders.php", {
            method: "POST",
            headers: { "Content-Type": "application/json", Accept: "application/json" },
            credentials: "same-origin",
            body: JSON.stringify({ pesanan_id: pesananId, action: "complete" })
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || "Pesanan gagal diselesaikan.");
                }

                note("Pesanan #" + pesananId + " diselesaikan.", false);
                return load();
            })
            .catch(function (error) {
                note(error.message || "Pesanan gagal diselesaikan.", true);
                button.disabled = false;
                button.textContent = "Selesai";
            });
    }

    if (refreshEl) {
        refreshEl.addEventListener("click", function () {
            note("", false);
            load();
        });
    }

    load();

    // The kitchen watches this panel while orders settle in the background, so
    // refresh on its own. Paused when the tab is hidden to spare the server.
    setInterval(function () {
        if (!document.hidden) load();
    }, 30000);
})();