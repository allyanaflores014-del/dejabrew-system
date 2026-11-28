// =====================================================
// DejaBrew - staff-orders.js  (Order Management)
// The orders are read from MySQL through order-actions.php (js/orders-data.js).
// A status change is saved in MySQL first. The screen only shows it after MySQL confirmed it
// and the orders were read again, so the screen can never show a status that was not saved.
// =====================================================

// ========== 1. SET UP ==========
// ========== 2. HELPERS ==========
// Makes text safe to put inside HTML
function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// 265 -> "₱265"
function formatPeso(amount) {
    return '₱' + amount.toLocaleString();
}

// "2026-10-09T12:30:00" -> "12:30 PM"
function formatTime(dateText) {
    return new Date(dateText).toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit'
    });
}

// "2026-10-09T12:30:00" -> "Oct 9, 2026"
function formatDate(dateText) {
    return new Date(dateText).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric'
    });
}

// "13:00" -> "1:00 PM"
function formatPickup(timeText) {
    const parts = timeText.split(':').map(Number);
    const ampm = parts[0] >= 12 ? 'PM' : 'AM';
    const hour12 = parts[0] % 12 || 12;
    return hour12 + ':' + String(parts[1]).padStart(2, '0') + ' ' + ampm;
}

// The words shown on the badges
const STATUS_LABELS = {
    pending: 'Pending',
    preparing: 'Preparing',
    completed: 'Completed',
    cancelled: 'Cancelled'
};

// Total number of drinks in an order (2 x Latte + 1 x Frappe = 3)
function countItems(order) {
    let total = 0;
    order.items.forEach(function (item) {
        total += item.quantity;
    });
    return total;
}


// ========== 3. WHICH ORDER IS SELECTED ==========
// null means no order is selected, so the panel stays closed
let selectedOrderId = null;

const main = document.querySelector('.staff-main');
const detailPanel = document.getElementById('order-detail');


// ========== 4. FILTER AND SEARCH ==========
let activeStatus = 'all';   // all | pending | preparing | completed | cancelled
let searchText = '';        // whatever the staff typed in the search box

const searchInput = document.getElementById('order-search');
const filterPills = document.querySelectorAll('.filter-pill');

// Does this order pass the current filter AND the current search?
function matchesFilters(order) {

    // All orders shows active orders only. Cancelled orders have their own tab.
    if (activeStatus === 'all' && order.status === 'cancelled') {
        return false;
    }

    // 1. Status filter
    if (activeStatus !== 'all' && order.status !== activeStatus) {
        return false;
    }

    // 2. Search box (empty search = show everything)
    const text = searchText.trim().toLowerCase();
    if (text === '') {
        return true;
    }

    const idQuery = text.replace('#', '');   // "#1008" and "1008" both work
    const matchesId = idQuery !== '' && String(order.id).includes(idQuery);
    const matchesCustomer = order.customerName.toLowerCase().includes(text);
    const matchesItem = order.items.some(function (item) {
        return item.name.toLowerCase().includes(text);
    });

    return matchesId || matchesCustomer || matchesItem;
}


// ========== 5. SHOW THE ORDER LIST ==========
const ordersList = document.getElementById('orders-list');
const noOrders = document.getElementById('no-orders');

function renderOrders() {
    // Keep only the orders that pass the filter and the search
    const orders = getOrders().filter(matchesFilters);

    // Newest order on top
    orders.sort(function (a, b) {
        return (new Date(b.createdAt) - new Date(a.createdAt)) || (b.id - a.id);
    });

    ordersList.innerHTML = '';

    orders.forEach(function (order) {
        const count = countItems(order);
        const selectedClass = (order.id === selectedOrderId) ? ' is-selected' : '';

        ordersList.innerHTML += `
            <button type="button" class="order-row${selectedClass}" data-id="${order.id}">
                <span class="row-id">#${order.id}</span>
                <span>${escapeHtml(order.customerName)}</span>
                <span>${count} ${count === 1 ? 'item' : 'items'}</span>
                <span>${formatPeso(order.total)}</span>
                <span>${formatTime(order.createdAt)}</span>
                <span class="row-end">
                    <span class="status-badge status-${order.status}">${STATUS_LABELS[order.status]}</span>
                    <span class="row-chevron">›</span>
                </span>
            </button>
        `;
    });

    // Show the "No orders found" message only when the list is empty
    noOrders.hidden = orders.length > 0;
}


// ========== 6. SHOW THE DETAIL PANEL ==========
function showDetail(order) {

    // Title, badge, and date
    document.getElementById('detail-title').textContent = 'Order #' + order.id;

    const badge = document.getElementById('detail-status');
    badge.textContent = STATUS_LABELS[order.status];
    badge.className = 'status-badge status-' + order.status;

    document.getElementById('detail-date').textContent =
        formatDate(order.createdAt) + ' · ' + formatTime(order.createdAt) +
        ' · Pickup ' + formatPickup(order.pickupTime);

    // Customer
    document.getElementById('detail-customer-name').textContent = order.customerName;
    document.getElementById('detail-customer-email').textContent = order.customerEmail;

    // Items: one block for every drink in the order
    const itemsBox = document.getElementById('detail-items');
    itemsBox.innerHTML = '';

    order.items.forEach(function (item) {
        itemsBox.innerHTML += `
            <div class="detail-item">
                <img src="${escapeHtml(item.image)}" alt="">
                <div>
                    <p class="item-title">${escapeHtml(item.name)}</p>
                    <p class="item-meta">${escapeHtml(item.size)} · ${escapeHtml(item.sugar)} sugar</p>
                </div>
                <div class="item-end">
                    ${formatPeso(item.price)}
                    <span class="item-qty">x${item.quantity}</span>
                </div>
            </div>
        `;
    });

    // Subtotal, discount, and total
    const count = countItems(order);
    document.getElementById('detail-subtotal-label').textContent =
        'Subtotal (' + count + (count === 1 ? ' item)' : ' items)');
    document.getElementById('detail-subtotal').textContent = formatPeso(order.subtotal);

    // The discount row only appears when there is a discount
    document.getElementById('detail-discount-row').hidden = !(order.discount > 0);
    document.getElementById('detail-discount').textContent = '-' + formatPeso(order.discount);

    document.getElementById('detail-total').textContent = formatPeso(order.total);

    // Payment and notes
    document.getElementById('detail-payment').textContent = order.paymentMethod;
    document.getElementById('detail-notes').textContent =
        order.note ? order.note : 'No special instructions.';

    // Cancellation reason (only shown for cancelled orders)
    const cancelSection = document.getElementById('detail-cancel-section');
    if (order.status === 'cancelled') {
        document.getElementById('detail-cancel-reason').textContent =
            order.cancellationReason ? order.cancellationReason : 'No reason given.';
        document.getElementById('detail-cancel-meta').textContent =
            order.cancelledAt
                ? 'Cancelled on ' + formatDate(order.cancelledAt) + ' · ' + formatTime(order.cancelledAt)
                : '';
        cancelSection.hidden = false;
    } else {
        cancelSection.hidden = true;
    }

    // Buttons depend on the status:
    //   pending   -> "Start Preparing"      + Cancel
    //   preparing -> "Mark as Completed"    + Cancel
    //   completed / cancelled -> no buttons (nothing left to do)
    const statusBtn = document.getElementById('status-btn');
    const cancelBtn = document.getElementById('cancel-btn');

    if (order.status === 'pending') {
        statusBtn.textContent = 'Start Preparing';
        statusBtn.hidden = false;
        cancelBtn.hidden = false;
    } else if (order.status === 'preparing') {
        statusBtn.textContent = 'Mark as Completed';
        statusBtn.hidden = false;
        cancelBtn.hidden = false;
    } else {
        statusBtn.hidden = true;
        cancelBtn.hidden = true;
    }

    // Finally, show the panel and make room for it
    detailPanel.hidden = false;
    main.classList.add('has-detail');
}

function closeDetail() {
    selectedOrderId = null;
    detailPanel.hidden = true;
    main.classList.remove('has-detail');
    renderOrders();   // removes the highlight from the row
}


// ========== 7. CLICKING AN ORDER ROW ==========
ordersList.addEventListener('click', function (event) {
    const row = event.target.closest('.order-row');
    if (!row) return;

    const id = Number(row.dataset.id);

    // Clicking the row that is already open closes the panel
    if (id === selectedOrderId) {
        closeDetail();
        return;
    }

    const order = getOrders().find(function (o) {
        return o.id === id;
    });
    if (!order) return;

    selectedOrderId = id;
    renderOrders();     // redraw the list so the right row is highlighted
    showDetail(order);
});


// ========== 8. CHANGING THE STATUS ==========

// What comes next for each status. Completed and cancelled have no next step.
const NEXT_STATUS = {
    pending: 'preparing',
    preparing: 'completed'
};

// True while a status request is running, so a double click cannot send the change twice
let statusRequestRunning = false;

function setStatusButtonsDisabled(disabled) {
    document.getElementById('status-btn').disabled = disabled;
    document.getElementById('cancel-btn').disabled = disabled;
}

// Save a new status in MySQL, then read the orders again and redraw the list and the panel.
// "reason" is only used when the new status is "cancelled".
function updateOrderStatus(id, newStatus, reason) {
    if (statusRequestRunning) return;
    statusRequestRunning = true;
    setStatusButtonsDisabled(true);

    const form = new FormData();
    form.append('action', 'order_status');
    form.append('order_id', id);
    form.append('status', newStatus);
    if (reason) form.append('reason', reason);

    let saved = false;

    requestJson('order-actions.php', { method: 'POST', body: form })
        .then(function () {
            saved = true;
            // The order in the browser is NOT edited by hand. The real data is read from MySQL again.
            return refreshOrdersFromDatabase();
        })
        .then(function () {
            if (newStatus === 'cancelled') closeDetail();
        })
        .catch(function (error) {
            if (error.kind === 'unauthorized') {
                window.location.href = 'login.php';
                return;
            }
            if (saved) {
                alert('The status was saved, but the list could not be refreshed. ' + error.message);
                return;
            }
            // Nothing was saved, so nothing was changed on the screen. Read the orders again anyway:
            // maybe another staff member already changed this order.
            alert(error.message);
            return refreshOrdersFromDatabase().catch(function () { /* the automatic refresh will try again */ });
        })
        .then(function () {
            statusRequestRunning = false;
            setStatusButtonsDisabled(false);
        });
}

// "Start Preparing" / "Mark as Completed" button
document.getElementById('status-btn').addEventListener('click', function () {
    if (selectedOrderId === null) return;

    const order = getOrders().find(function (o) {
        return o.id === selectedOrderId;
    });
    if (!order) return;

    const next = NEXT_STATUS[order.status];
    if (next) {
        updateOrderStatus(order.id, next);
    }
});


// ========== 8B. CANCEL ORDER (with a reason) ==========
const cancelModal = document.getElementById('cancel-modal');
const cancelReasonSelect = document.getElementById('cancel-reason');
const cancelOther = document.getElementById('cancel-other');
const cancelError = document.getElementById('cancel-error');

function openCancelModal() {
    document.getElementById('cancel-order-id').textContent = '#' + selectedOrderId;
    cancelReasonSelect.value = '';
    cancelOther.value = '';
    cancelOther.hidden = true;
    cancelError.hidden = true;
    cancelModal.hidden = false;
}

function closeCancelModal() {
    cancelModal.hidden = true;
}

// The textbox only appears when "Other" is picked
cancelReasonSelect.addEventListener('change', function () {
    cancelOther.hidden = cancelReasonSelect.value !== 'Other';
    cancelError.hidden = true;
});

// "Cancel Order" button opens the modal first. Nothing is cancelled yet.
document.getElementById('cancel-btn').addEventListener('click', function () {
    if (selectedOrderId === null) return;
    openCancelModal();
});

// "Go back" closes the modal and nothing is cancelled
document.getElementById('cancel-back').addEventListener('click', closeCancelModal);

// Clicking the dark area outside the box also closes the modal
cancelModal.addEventListener('click', function (event) {
    if (event.target === cancelModal) closeCancelModal();
});

// "Confirm cancel" checks the reason, then saves the cancellation
document.getElementById('cancel-confirm').addEventListener('click', function () {
    let reason = cancelReasonSelect.value;

    if (reason === '') {
        cancelError.textContent = 'Please select a reason.';
        cancelError.hidden = false;
        return;
    }

    if (reason === 'Other') {
        reason = cancelOther.value.trim();
        if (reason === '') {
            cancelError.textContent = 'Please type the reason.';
            cancelError.hidden = false;
            return;
        }
    }

    const orderId = selectedOrderId;
    closeCancelModal();
    updateOrderStatus(orderId, 'cancelled', reason);
});


// ========== 9. FILTER BUTTONS AND SEARCH BOX ==========

// Redraw the list. If the open order is no longer in the list, close its panel.
function refreshList() {
    renderOrders();

    if (selectedOrderId !== null) {
        const stillVisible = getOrders().some(function (order) {
            return order.id === selectedOrderId && matchesFilters(order);
        });

        if (!stillVisible) {
            closeDetail();
        }
    }
}

// Clicking All orders / Pending / Preparing / Completed / Cancelled
filterPills.forEach(function (pill) {
    pill.addEventListener('click', function () {
        activeStatus = pill.dataset.status;

        // Only the clicked button looks "active" (dark)
        filterPills.forEach(function (other) {
            other.classList.toggle('is-active', other === pill);
        });

        refreshList();
    });
});

// Typing in the search box
searchInput.addEventListener('input', function () {
    searchText = searchInput.value;
    refreshList();
});

// ========== "BACK TO ORDERS" BUTTON AND ESC KEY ==========
const closeButton = document.getElementById('detail-close');
if (closeButton) {
    closeButton.addEventListener('click', closeDetail);
}

// Pressing Esc closes the cancel modal first. If it is not open, it closes the panel.
document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;

    if (!cancelModal.hidden) {
        closeCancelModal();
    } else if (selectedOrderId !== null) {
        closeDetail();
    }
});


// ========== 10. LOADING THE ORDERS FROM MYSQL ==========
const NO_ORDERS_TEXT = noOrders.textContent;   // "No orders found."
let lastOrdersSignature = '';                  // the last answer from MySQL that was drawn
let ordersLoadFailed = false;

// Reads all orders from MySQL and redraws only when something changed.
// The open order panel is refreshed too, so a status changed by another staff member shows up.
function refreshOrdersFromDatabase() {
    return loadOrdersFromDatabase('orders_list').then(function (orders) {
        const signature = JSON.stringify(orders);
        const changed = signature !== lastOrdersSignature || ordersLoadFailed;

        lastOrdersSignature = signature;
        ordersLoadFailed = false;
        noOrders.textContent = NO_ORDERS_TEXT;
        if (!changed) return;

        refreshList();   // redraws the list (and closes the panel if that order is no longer shown)

        if (selectedOrderId !== null) {
            const openOrder = getOrders().find(function (o) {
                return o.id === selectedOrderId;
            });
            if (openOrder && !detailPanel.hidden) showDetail(openOrder);
        }
    });
}

// A failed request is NOT "No orders found.", so it gets its own message.
function showOrdersLoadProblem(error) {
    if (error.kind === 'unauthorized') {
        window.location.href = 'login.php';
        return;
    }
    ordersLoadFailed = true;
    noOrders.textContent = error.message + ' It will try again automatically.';
    noOrders.hidden = false;
}

refreshOrdersFromDatabase().catch(showOrdersLoadProblem);

// New customer orders (and status changes from another staff member) appear without a manual refresh
setInterval(function () {
    if (document.hidden || statusRequestRunning) return;
    refreshOrdersFromDatabase().catch(showOrdersLoadProblem);
}, 8000);

document.addEventListener('visibilitychange', function () {
    if (!document.hidden && !statusRequestRunning) {
        refreshOrdersFromDatabase().catch(showOrdersLoadProblem);
    }
});