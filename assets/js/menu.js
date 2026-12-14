
// Guests may browse the catalog freely. Ordering needs a login, a complete
// profile, and a table — the server checks all three again in /api/orders.php,
// so the checks here only decide where to send the visitor next.

// ── DOM references ─────────────────────────────────────────────────────────

const searchInput    = document.getElementById("menu-search");
const categorySelect = document.getElementById("menu-category");
const menuItems      = document.querySelectorAll(".data-menu > .menu");
const emptyMessage   = document.getElementById("menu-empty");

const cartItemsList         = document.getElementById("cart-items");
const cartEmpty             = document.getElementById("cart-empty");
const totalQuantityDisplay  = document.getElementById("cart-total-quantity");
const totalPriceDisplay     = document.getElementById("cart-total-price");
const checkoutButton        = document.getElementById("checkout-button");

const rupiah = new Intl.NumberFormat("id-ID", {
    style:               "currency",
    currency:            "IDR",
    maximumFractionDigits: 0
});

// ── Quantity controls & cart persistence ──────────────────────────────────

// Load previously saved cart from session.
const savedCart = getCart(); // [{name, price, quantity}]

function getSavedQuantity(menuName) {
    const found = savedCart.find(function (item) {
        return item.name === menuName;
    });
    return found ? found.quantity : 0;
}

// ── Stock state ────────────────────────────────────────────────────────────

// menu_id -> stok. Empty until /api/menu-stock.php answers.
const stockByMenuId = new Map();

/** Stock for a card, or null when stock is unknown (no cap applied). */
function stockOf(item) {
    const id = Number(item.dataset.menuId);
    if (!id || !stockByMenuId.has(id)) return null;
    return stockByMenuId.get(id);
}

/** Highest quantity this card may hold. */
function maxQuantityFor(item) {
    const stok = stockOf(item);
    return stok === null ? Infinity : stok;
}

/** Switch a card between the normal and the sold-out presentation. */
function markCardSoldOut(item, soldOut) {
    const statusBlock = item.querySelector(".ready-status");
    if (statusBlock) {
        const badge = statusBlock.querySelector("span");
        if (badge) badge.textContent = soldOut ? "Habis" : "Ready";
        statusBlock.classList.toggle("habis", soldOut);
    }
    item.classList.toggle("habis", soldOut);
}

/** Clamp a card's quantity to its stock and repaint its controls. */
function applyStockState(item) {
    const stok = stockOf(item);
    if (stok === null) return; // stock unknown: keep previous behaviour

    if (stok <= 0) {
        item.dataset.quantity = "0";
        markCardSoldOut(item, true);
    } else {
        markCardSoldOut(item, false);
        if (Number(item.dataset.quantity) > stok) {
            item.dataset.quantity = String(stok);
        }
    }

    updateQuantityControls(item);
}

/** Fetch stock once and re-apply it to every card. */
function loadStock() {
    fetch("/api/menu-stock.php", { credentials: "same-origin" })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (!data || !data.ok || !Array.isArray(data.items)) return;

            stockByMenuId.clear();
            data.items.forEach(function (row) {
                stockByMenuId.set(Number(row.menu_id), Number(row.stok));
            });

            menuItems.forEach(applyStockState);
            updateCart();
        })
        .catch(function (err) {
            // Stock unavailable: the menu stays fully browsable without a cap.
            console.warn("Stok menu tidak dapat dimuat:", err);
        });
}

// Initialize each menu card.
menuItems.forEach(function (item) {
    const nameElement = item.querySelector("article p:first-of-type");
    const control     = item.querySelector(".jumlah-barang");

    const menuName = nameElement.textContent.trim();

    // Restore quantity from session.
    const savedQty = getSavedQuantity(menuName);
    item.dataset.quantity = String(savedQty);

    // Build controls.
    const minusButton = document.createElement("button");
    minusButton.type      = "button";
    minusButton.className = "quantity-btn minus";
    minusButton.textContent = "−";
    minusButton.disabled  = savedQty === 0;
    minusButton.setAttribute("aria-label", "Kurangi jumlah " + menuName);

    const quantityDisplay = document.createElement("span");
    quantityDisplay.className   = "quantity-value";
    quantityDisplay.textContent = String(savedQty);
    quantityDisplay.setAttribute("aria-live", "polite");

    const plusButton = document.createElement("button");
    plusButton.type      = "button";
    plusButton.className = "quantity-btn plus";
    plusButton.textContent = "+";
    plusButton.setAttribute("aria-label", "Tambah jumlah " + menuName);

    control.replaceChildren(minusButton, quantityDisplay, plusButton);

    // Apply any already-known stock state to the freshly built controls.
    applyStockState(item);

    plusButton.addEventListener("click", function () {
        // Guests cannot add items to cart.
        if (!requireLoginModal()) return;

        const qty = Number(item.dataset.quantity);
        if (qty >= maxQuantityFor(item)) return; // never exceed stock

        item.dataset.quantity = String(qty + 1);
        updateQuantityControls(item);
        updateCart();
    });

    minusButton.addEventListener("click", function () {
        const qty = Number(item.dataset.quantity);
        if (qty > 0) {
            item.dataset.quantity = String(qty - 1);
            updateQuantityControls(item);
            updateCart();
        }
    });
});

// ── Update one menu card ───────────────────────────────────────────────────

function updateQuantityControls(item) {
    const qty  = Number(item.dataset.quantity);
    const stok = stockOf(item);
    const soldOut = stok !== null && stok <= 0;

    item.querySelector(".quantity-value").textContent = qty;

    const minusButton = item.querySelector(".minus");
    const plusButton  = item.querySelector(".plus");

    if (minusButton) {
        minusButton.disabled = soldOut || qty === 0;
    }

    if (plusButton) {
        const capped = soldOut || (stok !== null && qty >= stok);
        plusButton.disabled = capped;
        plusButton.setAttribute("aria-disabled", capped ? "true" : "false");
    }
}

// ── Filter ─────────────────────────────────────────────────────────────────

function filterMenu() {
    const searchText       = searchInput.value.trim().toLowerCase();
    const selectedCategory = categorySelect.value;

    let visibleCount = 0;

    menuItems.forEach(function (item) {
        const menuName = item
            .querySelector("article p:first-of-type")
            .textContent
            .trim()
            .toLowerCase();

        const itemCategory = item.dataset.category;

        const matchesSearch   = menuName.includes(searchText);
        const matchesCategory =
            selectedCategory === "Semua" || itemCategory === selectedCategory;

        item.hidden = !(matchesSearch && matchesCategory);
        if (!item.hidden) visibleCount++;
    });

    emptyMessage.hidden = visibleCount !== 0;
}

// ── Cart ───────────────────────────────────────────────────────────────────

function buildCartArray() {
    const cart = [];
    menuItems.forEach(function (item) {
        const qty = Math.min(Number(item.dataset.quantity), maxQuantityFor(item));
        if (qty === 0) return;

        cart.push({
            menuId:   Number(item.dataset.menuId),
            name:     item.querySelector("article p:first-of-type").textContent.trim(),
            price:    Number(item.dataset.price),
            quantity: qty
        });
    });
    return cart;
}

function updateCart() {
    cartItemsList.replaceChildren();

    let totalQty   = 0;
    let totalPrice = 0;

    menuItems.forEach(function (item) {
        const qty = Math.min(Number(item.dataset.quantity), maxQuantityFor(item));
        if (qty === 0) return;

        const name     = item.querySelector("article p:first-of-type").textContent.trim();
        const price    = Number(item.dataset.price);
        const subtotal = price * qty;

        totalQty   += qty;
        totalPrice += subtotal;

        const listItem    = document.createElement("li");
        listItem.className = "cart-item";

        const info = document.createElement("div");
        info.className = "cart-item-info";

        const nameText = document.createElement("div");
        nameText.className   = "cart-item-name";
        nameText.textContent = name;

        const detail = document.createElement("div");
        detail.className   = "cart-item-detail";
        detail.textContent = qty + " × " + rupiah.format(price);

        const subtotalText = document.createElement("strong");
        subtotalText.className   = "cart-item-subtotal";
        subtotalText.textContent = rupiah.format(subtotal);

        info.append(nameText, detail);
        listItem.append(info, subtotalText);
        cartItemsList.append(listItem);
    });

    cartEmpty.hidden = totalQty > 0;

    totalQuantityDisplay.textContent =
        totalQty + (totalQty === 1 ? " item" : " item");
    totalPriceDisplay.textContent = rupiah.format(totalPrice);

    checkoutButton.disabled = totalQty === 0;

    // Persist cart to session.
    setCart(buildCartArray());
}

// ── Filter listeners ───────────────────────────────────────────────────────

searchInput.addEventListener("input", filterMenu);
categorySelect.addEventListener("change", filterMenu);

// ── Checkout & confirmation ────────────────────────────────────────────────

const confirmationSection = document.getElementById("order-confirmation");
const reviewItems         = document.getElementById("order-review-items");
const reviewTotal         = document.getElementById("order-review-total");
const orderForm           = document.getElementById("order-form");
const orderResult         = document.getElementById("order-result");
const backToMenuButton    = document.getElementById("back-to-menu");

function renderOrderReview() {
    reviewItems.replaceChildren();
    let total = 0;

    menuItems.forEach(function (item) {
        const qty = Math.min(Number(item.dataset.quantity), maxQuantityFor(item));
        if (qty === 0) return;

        const name     = item.querySelector("article p:first-of-type").textContent.trim();
        const price    = Number(item.dataset.price);
        const subtotal = price * qty;
        total += subtotal;

        const li = document.createElement("li");
        li.textContent =
            name + " — " + qty + " × " +
            rupiah.format(price) + " = " + rupiah.format(subtotal);
        reviewItems.append(li);
    });

    reviewTotal.textContent = rupiah.format(total);

    // Pre-fill customer name from profile if available.
    const user = getUser();
    const nameField = document.getElementById("customer-name");
    if (nameField && user && user.nama && !nameField.value) {
        nameField.value = user.nama;
    }
}

// ── Order type chooser ────────────────────────────────────────────────────

const ORDER_TYPE_KEY = "ninaRasaOrderType";
const orderTypeModal  = document.getElementById("order-type-modal");
const orderTypeInput  = document.getElementById("order-type");
const orderTypeLabel  = document.getElementById("order-type-display");

/** Human text for the two stored values. */
const ORDER_TYPE_LABEL = {
    "Dine-in":  "Makan di tempat",
    "Takeaway": "Bawa pulang"
};

/** Apply the chosen type to the hidden field and the read-only display. */
function applyOrderType(type) {
    if (orderTypeInput) orderTypeInput.value = type;
    if (orderTypeLabel) orderTypeLabel.textContent = ORDER_TYPE_LABEL[type] || type;
}

/**
 * Show or hide the "dine in or takeaway?" dialog.
 *
 * The dialog is asked every time, including after a table has been booked —
 * one click is cheaper than a customer wondering whether their table still
 * counts. When they do hold one, the two options say what each choice means
 * for it: staying keeps the table, takeaway gives it back.
 */
function showOrderTypeModal(open) {
    if (!orderTypeModal) return;

    const seat = getSelectedSeat();
    const dineInHint = orderTypeModal.querySelector('[data-type="Dine-in"] small');
    const takeawayHint = orderTypeModal.querySelector('[data-type="Takeaway"] small');
    const box = orderTypeModal.querySelector(".order-type-modal__box");

    if (seat && seat.table_id) {
        if (dineInHint) {
            dineInHint.textContent = "Meja " + seat.table_id + " sudah dipesan";
        }

        if (takeawayHint) {
            takeawayHint.textContent = "Meja " + seat.table_id + " akan dilepas";
        }

        if (box) box.classList.add("is-seated");
    } else {
        if (dineInHint) dineInHint.textContent = "Pilih meja dulu, lalu pesan";
        if (takeawayHint) takeawayHint.textContent = "Langsung lanjut ke pesanan";
        if (box) box.classList.remove("is-seated");
    }

    orderTypeModal.hidden = !open;

    if (open) {
        const first = orderTypeModal.querySelector(".order-type__option");
        if (first) first.focus();
    } else {
        checkoutButton.focus({ preventScroll: true });
    }
}

/** Open the confirmation panel, pre-filled with the chosen type. */
function openConfirmation(type) {
    applyOrderType(type);

    orderResult.hidden      = true;
    orderResult.textContent = "";

    confirmationSection.hidden = false;
    renderOrderReview();

    confirmationSection.scrollIntoView({ behavior: "smooth", block: "start" });
}

/**
 * Checkout: ask how the order is being taken, then act on the answer.
 *
 * Dine-in needs a table, so it goes to the floor plan. Takeaway does not, so it
 * goes straight to confirmation with the type already selected.
 */
checkoutButton.addEventListener("click", function () {
    if (checkoutButton.disabled) return;

    // Guard: guests cannot check out.
    if (!requireLoginModal()) return;

    // The profile is needed for either type.
    if (!isProfileComplete()) {
        window.location.href = "/Profile.php";
        return;
    }

    // Always asked, even when a table is already held: the customer may want to
    // switch to takeaway, and the order type must follow their choice, not the
    // seat they happen to occupy.
    showOrderTypeModal(true);
});

if (orderTypeModal) {
    orderTypeModal.addEventListener("click", function (event) {
        const option = event.target.closest(".order-type__option");

        if (option) {
            const type = option.dataset.type;

            // Remembered so a reload, or a trip to the profile page, keeps it.
            sessionStorage.setItem(ORDER_TYPE_KEY, type);
            showOrderTypeModal(false);

            if (type === "Dine-in") {
                // Already holding a table? Nothing to pick, go straight on.
                if (hasSeat()) {
                    openConfirmation("Dine-in");
                } else {
                    window.location.href = "/Kursi.php";
                }
                return;
            }

            openConfirmation("Takeaway");
            return;
        }

        // Clicking the backdrop, or the cancel link, closes it.
        if (event.target === orderTypeModal || event.target.id === "order-type-cancel") {
            showOrderTypeModal(false);
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !orderTypeModal.hidden) {
            showOrderTypeModal(false);
        }
    });
}

// Return to the menu.
backToMenuButton.addEventListener("click", function () {
    confirmationSection.hidden = true;
    document.querySelector(".menu-tools").scrollIntoView({
        behavior: "smooth",
        block:    "start"
    });
});

// Validate and simulate order confirmation.
orderForm.addEventListener("submit", function (event) {
    event.preventDefault();

    const customerName = document.getElementById("customer-name").value.trim();
    const orderType    = document.getElementById("order-type").value;
    const orderNotes   = document.getElementById("order-notes").value.trim();

    const totalQtyStr = totalQuantityDisplay.textContent;
    const totalQty    = Number(totalQtyStr.split(" ")[0]);

    if (!customerName || totalQty === 0) {
        orderResult.textContent =
            "Nama pemesan wajib diisi dan pesanan harus memiliki item.";
        orderResult.hidden = false;
        return;
    }

    // The table is chosen by the server from the active reservation, so it is
    // deliberately absent from this payload.
    const seat = getSelectedSeat();

    const payload = {
        nama:    customerName,
        jenis:   orderType,
        catatan: orderNotes,
        items:   buildCartArray().map(function (line) {
            return { menu_id: Number(line.menuId), jumlah: line.quantity };
        })
    };

    orderResult.hidden = false;
    orderResult.textContent = "Menyimpan pesanan...";

    fetch("/api/orders.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify(payload)
    })
        .then(function (res) {
            return res.json().then(function (data) {
                return { status: res.status, data: data };
            });
        })
        .then(function (result) {
            const data = result.data;

            if (!data || !data.ok) {
                // The server knows better where this visitor belongs.
                if (result.status === 409 && data && data.code === "seat_required") {
                    window.location.href = "/Kursi.php?need_seat=1";
                    return;
                }

                if (result.status === 403 && data && data.code === "profile_incomplete") {
                    window.location.href = "/Profile.php";
                    return;
                }

                orderResult.textContent = (data && data.error) || "Pesanan gagal disimpan.";
                return;
            }

            const total = new Intl.NumberFormat("id-ID", {
                style: "currency", currency: "IDR", maximumFractionDigits: 0
            }).format(data.order.total);

            setCart([]);

            // Reset quantities in the DOM.
            menuItems.forEach(function (item) {
                item.dataset.quantity = "0";
                updateQuantityControls(item);
            });
            updateCart();

            orderResult.textContent =
                "✔ Pesanan #" + data.order.pesanan_id + " tersimpan untuk " + customerName +
                ". Jenis: " + orderType +
                ". Meja: " + (seat && seat.table_id ? seat.table_id : "-") +
                ". Total: " + total + ". Menyiapkan pembayaran...";
            confirmationSection.hidden = true;

            orderResult.scrollIntoView({ behavior: "smooth", block: "nearest" });

            // The order is committed and its stock reserved. Payment is what
            // decides whether it survives, so every outcome lands on the page
            // that can retry it.
            const payment = data.payment || {};

            function toOrdersPage(state) {
                window.location.href = "/PesananSaya.php?" + state + "=" + encodeURIComponent(data.order.pesanan_id);
            }

            if (!payment.token) {
                // Snap could not be opened; the order is safe and payable later.
                toOrdersPage("unpaid");
                return;
            }

            if (typeof window.snap === "undefined") {
                if (payment.redirect_url) {
                    window.location.href = payment.redirect_url;
                    return;
                }
                toOrdersPage("unpaid");
                return;
            }

            window.snap.pay(payment.token, {
                onSuccess: function () { toOrdersPage("paid"); },
                onPending: function () { toOrdersPage("pending"); },
                onError:   function () { toOrdersPage("failed"); },
                onClose:   function () { toOrdersPage("unpaid"); }
            });
        })
        .catch(function () {
            orderResult.textContent = "Pesanan gagal disimpan. Silakan coba lagi.";
        });
});

// ── Initial render ─────────────────────────────────────────────────────────

// Restore the type the customer already chose, so coming back to the menu does
// not silently reset it to Dine-in.
(function restoreOrderType() {
    const saved = sessionStorage.getItem(ORDER_TYPE_KEY);

    if (saved) {
        applyOrderType(saved);
    }
})();

filterMenu();
updateCart();
loadStock();

// Show any pending flash message (e.g., redirected from Dashboard).
showFlashMessage();
