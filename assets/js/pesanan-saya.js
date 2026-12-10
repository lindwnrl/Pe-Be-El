/**
 * "Pesanan Saya" — the customer's order list and the resume-payment path.
 *
 * A customer who closes the Snap popup is not stuck: the order stays
 * `menunggu_pembayaran` with its stock reserved, and this page can reopen the
 * payment. The button only appears when `api/my-orders.php` says so — the
 * server decides, because it knows whether the order is still payable and
 * whether Midtrans is configured at all.
 */

(function () {
    "use strict";

    var listEl  = document.getElementById("order-list");
    var alertEl = document.getElementById("order-alert");

    if (!listEl) return;

    var rupiah = new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0
    });

    var STATUS_LABEL = {
        menunggu_pembayaran: "Menunggu pembayaran",
        dibayar: "Dibayar",
        selesai: "Selesai",
        gagal: "Pembayaran gagal",
        dibatalkan: "Dibatalkan"
    };

    var STATUS_TONE = {
        menunggu_pembayaran: "order-badge--pending",
        dibayar: "order-badge--paid",
        selesai: "order-badge--paid",
        gagal: "order-badge--dead",
        dibatalkan: "order-badge--dead"
    };

    // QRIS — and every other out-of-band method — settles long after the Snap
    // sheet closes: the customer has to switch to their banking app, scan, and
    // confirm. A settled payment therefore arrives while this page is already
    // open, so a pending order is polled until it resolves.
    var POLL_INTERVAL = 5000;
    var POLL_LIMIT    = 72;      // ~6 minutes
    var pollTimer     = null;
    var pollCount     = 0;

    function hasPending(data) {
        return (data.items || []).some(function (item) {
            return item.status === "menunggu_pembayaran";
        });
    }

    function schedulePoll() {
        if (pollTimer) clearTimeout(pollTimer);

        pollTimer = setTimeout(function () {
            pollCount += 1;
            loadOrders();
        }, POLL_INTERVAL);
    }

    function showAlert(message, isError) {
        if (!alertEl) return;
        alertEl.textContent = message;
        alertEl.style.display = message ? "block" : "none";
        alertEl.classList.toggle("form-alert--error", Boolean(isError));
        alertEl.classList.toggle("form-alert--ok", !isError);
    }

    function formatDate(value) {
        var date = new Date(value);

        if (isNaN(date.getTime())) return "";

        return date.toLocaleString("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit"
        });
    }

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function renderItem(item) {
        var card = element("article", "order-card");

        var head = element("div", "order-card__head");
        head.appendChild(element("strong", "order-card__id", "Pesanan #" + item.pesanan_id));

        var badge = element(
            "span",
            "order-badge " + (STATUS_TONE[item.status] || ""),
            STATUS_LABEL[item.status] || item.status
        );
        head.appendChild(badge);
        card.appendChild(head);

        var meta = element("p", "order-card__meta", formatDate(item.tanggal));
        if (item.jenis) {
            meta.textContent += " · " + item.jenis;
            if (item.meja) meta.textContent += " (meja " + item.meja + ")";
        }
        card.appendChild(meta);

        card.appendChild(element("p", "order-card__total", rupiah.format(item.total)));

        if (item.metode) {
            card.appendChild(element("p", "order-card__meta", "Metode: " + item.metode));
        }

        if (item.payment_status && item.status === "gagal") {
            card.appendChild(element(
                "p",
                "order-card__meta",
                "Pembayaran tidak selesai. Stok sudah dikembalikan — silakan pesan ulang."
            ));
        }

        var actions = element("div", "order-card__actions");

        if (item.bayar) {
            var payButton = element("button", "button button--sm", "Bayar sekarang");
            payButton.type = "button";
            payButton.addEventListener("click", function () {
                startPayment(item.pesanan_id, payButton);
            });
            actions.appendChild(payButton);
        }

        var receipt = element("a", "button button--ghost button--sm", "Struk");
        receipt.href = "/api/receipt.php?id=" + encodeURIComponent(item.pesanan_id);
        actions.appendChild(receipt);

        card.appendChild(actions);

        return card;
    }

    function render(data) {
        listEl.innerHTML = "";

        if (!data.items || data.items.length === 0) {
            listEl.appendChild(element("p", "order-empty", "Belum ada pesanan."));
            return;
        }

        data.items.forEach(function (item) {
            listEl.appendChild(renderItem(item));
        });

        if (hasPending(data) && pollCount < POLL_LIMIT) {
            schedulePoll();
        }
    }

    function loadOrders() {
        return fetch("/api/my-orders.php", {
            headers: { Accept: "application/json" },
            credentials: "same-origin"
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || "Riwayat pesanan tidak dapat dimuat.");
                }
                render(data);
            })
            .catch(function (error) {
                listEl.innerHTML = "";
                listEl.appendChild(element("p", "order-empty", "Riwayat pesanan tidak dapat dimuat."));
                showAlert(error.message || "Terjadi kesalahan.", true);
            });
    }

    function startPayment(pesananId, button) {
        if (button) {
            button.disabled = true;
            button.textContent = "Menyiapkan…";
        }

        showAlert("", false);

        fetch("/api/payment.php", {
            method: "POST",
            headers: { "Content-Type": "application/json", Accept: "application/json" },
            credentials: "same-origin",
            body: JSON.stringify({ pesanan_id: pesananId })
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || "Pembayaran tidak dapat dimulai.");
                }

                if (typeof window.snap === "undefined") {
                    // snap.js blocked or still loading: fall back to the hosted page.
                    if (data.redirect_url) {
                        window.location.href = data.redirect_url;
                        return;
                    }
                    throw new Error("Halaman pembayaran tidak tersedia. Muat ulang halaman ini.");
                }

                window.snap.pay(data.token, {
                    onSuccess: function () {
                        showAlert("Pembayaran diterima. Status pesanan diperbarui sebentar lagi.", false);
                        setTimeout(loadOrders, 2500);
                    },
                    onPending: function () {
                        showAlert("Pembayaran menunggu penyelesaian. Selesaikan sesuai instruksi.", false);
                        setTimeout(loadOrders, 2500);
                    },
                    onError: function () {
                        showAlert("Pembayaran gagal. Silakan coba lagi.", true);
                        loadOrders();
                    },
                    onClose: function () {
                        // The customer closed the popup without paying. The order
                        // is untouched; reopening this page offers it again.
                        showAlert("Jendela pembayaran ditutup. Pesanan masih menunggu pembayaran.", false);
                        loadOrders();
                    }
                });
            })
            .catch(function (error) {
                showAlert(error.message || "Pembayaran tidak dapat dimulai.", true);
                if (button) {
                    button.disabled = false;
                    button.textContent = "Bayar sekarang";
                }
            });
    }

    /**
     * Landing message after checkout. Menu.php redirects here with the outcome
     * so a closed popup never leaves the customer without a way back.
     */
    function announceOutcome() {
        var params = new URLSearchParams(window.location.search);
        var messages = {
            paid:    ["Pembayaran diterima. Status pesanan diperbarui sebentar lagi.", false],
            pending: ["Pembayaran menunggu penyelesaian. Untuk QRIS, kode tetap berlaku — halaman ini akan diperbarui sendiri setelah pembayaran masuk.", false],
            failed:  ["Pembayaran gagal. Pesanan masih tersimpan dan bisa dibayar ulang.", true],
            unpaid:  ["Pesanan tersimpan tetapi belum dibayar. Selesaikan pembayaran di bawah.", true]
        };

        for (var key in messages) {
            if (params.has(key)) {
                showAlert(messages[key][0], messages[key][1]);
                return key === "paid" || key === "pending";
            }
        }

        return false;
    }

    announceOutcome();

    loadOrders();
})();