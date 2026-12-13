/**
 * Admin: order history.
 *
 * Filters, paging, and a detail view that shows every payment attempt. The
 * detail is rendered from the row that is already in memory — no extra request
 * per order.
 */

(function () {
    "use strict";

    var body     = document.getElementById("history-body");
    var summary  = document.getElementById("history-summary");
    var noteEl   = document.getElementById("history-note");
    var pagerEl  = document.getElementById("history-pager");
    var fromEl   = document.getElementById("history-from");
    var toEl     = document.getElementById("history-to");
    var statusEl = document.getElementById("history-status");
    var queryEl  = document.getElementById("history-q");
    var applyEl  = document.getElementById("history-apply");
    var resetEl  = document.getElementById("history-reset");

    if (!body) return;

    var rupiah = new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0
    });

    var STATUS_LABEL = {
        menunggu_pembayaran: "Menunggu bayar",
        dibayar: "Dibayar",
        selesai: "Selesai",
        gagal: "Gagal",
        dibatalkan: "Dibatalkan"
    };

    var STATUS_TONE = {
        menunggu_pembayaran: "order-badge--pending",
        dibayar: "order-badge--paid",
        selesai: "order-badge--paid",
        gagal: "order-badge--dead",
        dibatalkan: "order-badge--dead"
    };

    var PAYMENT_TONE = {
        settlement: "ok",
        capture: "ok",
        pending: "",
        expire: "dead",
        deny: "dead",
        cancel: "dead",
        failure: "dead",
        refund: "dead"
    };

    var page = 1;
    var loadToken = 0;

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

    function dateTime(value) {
        var date = new Date(value);
        if (isNaN(date.getTime())) return "";

        return date.toLocaleString("id-ID", {
            day: "2-digit", month: "short", year: "numeric",
            hour: "2-digit", minute: "2-digit"
        });
    }

    function timeOnly(value) {
        var date = new Date(value);
        if (isNaN(date.getTime())) return "";
        return date.toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit" });
    }

    function describe(items) {
        if (!items || items.length === 0) return "—";
        return items.map(function (item) {
            return item.jumlah + "× " + item.nama;
        }).join(", ");
    }

    function badge(status) {
        var span = document.createElement("span");
        span.className = "order-badge " + (STATUS_TONE[status] || "");
        span.textContent = STATUS_LABEL[status] || status;
        return span;
    }

    /** The expanded row: lines, payment attempts, contact, receipt. */
    function detailRow(order) {
        var tr = document.createElement("tr");
        tr.className = "history-detail-row";

        var td = document.createElement("td");
        td.colSpan = 8;

        var wrap = document.createElement("div");
        wrap.className = "history-detail";

        // Lines
        var lines = document.createElement("table");
        lines.className = "history-detail__lines";

        order.items.forEach(function (item) {
            var row = document.createElement("tr");
            row.appendChild(cell(item.jumlah + "× " + item.nama));
            row.appendChild(cell(rupiah.format(item.subtotal), "num"));
            lines.appendChild(row);
        });

        if (order.items.length === 0) {
            var empty = document.createElement("tr");
            empty.appendChild(cell("Tidak ada rincian."));
            lines.appendChild(empty);
        }

        wrap.appendChild(lines);

        // Payment attempts — the part that explains a failure.
        var payHead = document.createElement("p");
        payHead.className = "history-detail__label";
        payHead.textContent = "Pembayaran";
        wrap.appendChild(payHead);

        if (order.payments.length === 0) {
            var none = document.createElement("p");
            none.className = "history-detail__muted";
            none.textContent = "Belum ada percobaan pembayaran.";
            wrap.appendChild(none);
        } else {
            order.payments.forEach(function (payment) {
                var line = document.createElement("p");
                line.className = "history-detail__payment";

                var tone = PAYMENT_TONE[payment.status];
                if (tone === "ok") line.classList.add("is-ok");
                if (tone === "dead") line.classList.add("is-dead");

                line.textContent =
                    payment.order_id + "  ·  " +
                    (payment.metode || "—") + "  ·  " +
                    payment.status + "  ·  " +
                    timeOnly(payment.created_at);

                if (payment.paid_at) {
                    line.textContent += "  ·  dibayar " + timeOnly(payment.paid_at);
                }

                wrap.appendChild(line);
            });
        }

        // Notes and contact.
        var meta = document.createElement("p");
        meta.className = "history-detail__muted";

        var bits = [];

        if (order.catatan) bits.push("Catatan: " + order.catatan);

        if (order.contact) {
            if (order.contact.no_hp) bits.push("HP: " + order.contact.no_hp);
            if (order.contact.email) bits.push("Email: " + order.contact.email);
        }

        meta.textContent = bits.join("  ·  ");
        if (bits.length) wrap.appendChild(meta);

        // Receipt.
        var link = document.createElement("a");
        link.className = "button button--ghost button--sm";
        link.href = "/api/receipt.php?id=" + encodeURIComponent(order.pesanan_id);
        link.textContent = "Struk";
        wrap.appendChild(link);

        td.appendChild(wrap);
        tr.appendChild(td);

        return tr;
    }

    function renderRow(order) {
        var tr = document.createElement("tr");
        tr.className = "history-row";
        tr.dataset.pesananId = String(order.pesanan_id);

        tr.appendChild(cell("#" + order.pesanan_id, "mono"));
        tr.appendChild(cell(dateTime(order.tanggal)));
        tr.appendChild(cell(order.nama || "—"));

        var where = order.jenis || "—";
        if (order.meja) where += " · " + order.meja;
        tr.appendChild(cell(where));

        tr.appendChild(cell(describe(order.items)));
        tr.appendChild(cell(rupiah.format(order.total)));

        var statusTd = document.createElement("td");
        statusTd.appendChild(badge(order.status));
        tr.appendChild(statusTd);

        // The payment cell summarises the latest attempt.
        var latest = order.payments.length
            ? order.payments[order.payments.length - 1]
            : null;

        tr.appendChild(cell(
            latest ? (latest.metode || "—") + " · " + latest.status : "—",
            latest && PAYMENT_TONE[latest.status] === "dead" ? "dead" : ""
        ));

        tr.style.cursor = "pointer";
        tr.title = "Klik untuk melihat rincian";

        tr.addEventListener("click", function () {
            var next = tr.nextElementSibling;

            if (next && next.classList.contains("history-detail-row")) {
                next.remove();
                return;
            }

            // One detail open at a time keeps the list readable.
            body.querySelectorAll(".history-detail-row").forEach(function (row) {
                row.remove();
            });

            body.insertBefore(detailRow(order), tr.nextSibling);
        });

        return tr;
    }

    function render(data) {
        body.innerHTML = "";

        if (!data.items || data.items.length === 0) {
            var empty = document.createElement("tr");
            var td = document.createElement("td");
            td.colSpan = 8;
            td.className = "admin-loading";
            td.textContent = "Tidak ada pesanan yang cocok dengan filter ini.";
            empty.appendChild(td);
            body.appendChild(empty);
        } else {
            data.items.forEach(function (order) {
                body.appendChild(renderRow(order));
            });
        }

        var s = data.summary;

        if (summary) {
            summary.textContent =
                s.total + " pesanan · " +
                rupiah.format(s.received) + " diterima · " +
                s.failed + " gagal";
        }

        renderPager(data);
    }

    function renderPager(data) {
        if (!pagerEl) return;

        pagerEl.innerHTML = "";

        if (data.pages <= 1) return;

        var prev = document.createElement("button");
        prev.type = "button";
        prev.className = "button button--ghost button--sm";
        prev.textContent = "‹ Sebelumnya";
        prev.disabled = data.page <= 1;
        prev.addEventListener("click", function () { page = data.page - 1; load(); });
        pagerEl.appendChild(prev);

        var label = document.createElement("span");
        label.className = "history-pager__label";
        label.textContent = "Halaman " + data.page + " dari " + data.pages;
        pagerEl.appendChild(label);

        var next = document.createElement("button");
        next.type = "button";
        next.className = "button button--ghost button--sm";
        next.textContent = "Berikutnya ›";
        next.disabled = data.page >= data.pages;
        next.addEventListener("click", function () { page = data.page + 1; load(); });
        pagerEl.appendChild(next);
    }

    function params() {
        var search = new URLSearchParams();

        if (fromEl && fromEl.value) search.set("from", fromEl.value);
        if (toEl && toEl.value) search.set("to", toEl.value);
        if (statusEl && statusEl.value) search.set("status", statusEl.value);
        if (queryEl && queryEl.value.trim()) search.set("q", queryEl.value.trim());

        search.set("page", String(page));

        return search.toString();
    }

    function load() {
        var token = ++loadToken;

        if (applyEl) applyEl.disabled = true;

        return fetch("/api/admin/history.php?" + params(), {
            headers: { Accept: "application/json" },
            credentials: "same-origin"
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                // Only the newest request paints: paging quickly can otherwise
                // let an earlier page land last.
                if (token !== loadToken) return;

                if (!data || !data.ok) {
                    throw new Error((data && data.error) || "Riwayat tidak dapat dimuat.");
                }

                render(data);
            })
            .catch(function (error) {
                if (token === loadToken) {
                    note(error.message || "Riwayat tidak dapat dimuat.", true);
                }
            })
            .then(function () {
                if (applyEl && token === loadToken) applyEl.disabled = false;
            });
    }

    if (applyEl) {
        applyEl.addEventListener("click", function () {
            page = 1;
            note("", false);
            load();
        });
    }

    if (resetEl) {
        resetEl.addEventListener("click", function () {
            if (fromEl) fromEl.value = "";
            if (toEl) toEl.value = "";
            if (statusEl) statusEl.value = "semua";
            if (queryEl) queryEl.value = "";
            page = 1;
            note("", false);
            load();
        });
    }

    if (queryEl) {
        queryEl.addEventListener("keydown", function (event) {
            if (event.key === "Enter") {
                event.preventDefault();
                page = 1;
                load();
            }
        });
    }

    load();
})();