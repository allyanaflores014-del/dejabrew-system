// ========== 1. SAVING & LOADING THE CART ==========
// ========== 3. CHANGE QUANTITY ==========
// ========== 4. REMOVE ITEM ==========
// ========== 10. CHECKOUT BUTTON ==========
// from the login session
// sold-out items are not counted
// the cart is empty now, so the Empty Cart design appears

// ========== 1. DATABASE CART ==========
let cartItems = [];

function getCart() { return cartItems; }
function saveCart(cart) { cartItems = cart; }

function sendCartAction(action, values) {
    const form = new FormData();
    form.append('action', action);
    Object.keys(values || {}).forEach(function (key) { form.append(key, values[key]); });
    return fetch('order-actions.php', { method: 'POST', body: form })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            if (!result.success) throw new Error(result.message || 'Something went wrong.');
            if (Array.isArray(result.data)) { cartItems = result.data; renderCart(); }
            return result;
        });
}

function loadCartFromDatabase() {
    return sendCartAction('cart_get').catch(function (error) {
        console.error(error);
        const message = document.getElementById('checkout-error');
        if (message) message.textContent = error.message;
    });
}

// Makes text safe to put inside HTML
function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
 
// Is this cart item's drink still available? (staff can turn drinks off in Menu Management)
// The item id looks like "3|Small 12oz|50%", so the product id is the part before the first "|".
// isProductAvailable() comes from js/availability.js. If that file is missing, everything counts as available.
function itemIsAvailable(item) {
    if (typeof isProductAvailable !== 'function') return true;
    return isProductAvailable(String(item.id).split('|')[0]);
}
 
 
// ========== 2. ADD TO CART ==========
// product = { id, name, price, image, size, sugar }
// "id" already includes the size and sugar, so different options = different item.
function addToCart(product, quantity) {
    const parts = String(product.id).split('|');
    const sizeName = parts[1].indexOf('Small') === 0 ? 'Small' : (parts[1].indexOf('Medium') === 0 ? 'Medium' : 'Large');
    sendCartAction('cart_add', { product_id: parts[0], size: sizeName, sugar: parts[2], quantity: quantity || 1 })
        .catch(function (error) { alert(error.message); });
}

function changeQuantity(id, change) {
    sendCartAction('cart_change', { item_id: id, change: change }).catch(function (error) { alert(error.message); });
}

function removeItem(id) {
    sendCartAction('cart_remove', { item_id: id }).catch(function (error) { alert(error.message); });
}

// ========== 6. CALCULATE TOTALS ==========
function formatPeso(amount) {
    return '₱' + amount.toLocaleString();
}
 
// Safely write text into an element (does nothing if the element is missing)
function setText(id, text) {
    const element = document.getElementById(id);
    if (element) {
        element.textContent = text;
    } else {
        console.warn('Missing id in cart.php: ' + id);
    }
}
 
// Does the math in ONE place, so the page and the order always agree
function calculateTotals() {
    const cart = getCart();
    let subtotal = 0;
    let itemCount = 0;
    cart.forEach(function (item) { subtotal += item.price * item.quantity; itemCount += item.quantity; });
    return { subtotal: subtotal, itemCount: itemCount, discount: 0, total: subtotal, code: '', voucher: null };
}

function updateSummary() {
    const totals = calculateTotals();
    setText('item-count', '(' + totals.itemCount + (totals.itemCount === 1 ? ' item)' : ' items)'));
    setText('subtotal', formatPeso(totals.subtotal));
    setText('discount', '-' + formatPeso(0));
    setText('total', formatPeso(totals.total));
}


// ========== 7. ORDER DETAILS: PICKUP, PAYMENT, NOTE ==========
const DETAILS_KEY = 'dejabrewOrderDetails';
 
function saveOrderDetails() {
    const pickup = document.getElementById('pickup-time');
    const payment = document.getElementById('payment-method');
    const note = document.getElementById('barista-note');
    if (!pickup || !payment || !note) return;
 
    const details = {
        pickupTime: pickup.value,
        paymentMethod: payment.value,
        note: note.value
    };
    localStorage.setItem(DETAILS_KEY, JSON.stringify(details));
}
 
function loadOrderDetails() {
    const pickup = document.getElementById('pickup-time');
    const payment = document.getElementById('payment-method');
    const note = document.getElementById('barista-note');
 
    const saved = localStorage.getItem(DETAILS_KEY);
    if (saved && pickup && payment && note) {
        const details = JSON.parse(saved);
        pickup.value = details.pickupTime;
        payment.value = 'cash';   // cash is the only payment method
        note.value = details.note;
    }
 
}
 
document.addEventListener('input', function (event) {
    if (['pickup-time', 'payment-method', 'barista-note'].includes(event.target.id)) {
        saveOrderDetails();
    }
});
 
document.addEventListener('change', function (event) {
    if (['pickup-time', 'payment-method'].includes(event.target.id)) {
        saveOrderDetails();
    }
});
 
 

// ========== 8. PICKUP TIME RULES ==========
const STORE_OPEN = '11:00';    // 11:00 AM
const STORE_CLOSE = '23:00';   // 11:00 PM
const LAST_PICKUP = '22:45';   // 10:45 PM (15 mins before closing)
const PREP_MINUTES = 15;       // the barista needs this long to prepare the order
const SLOT_STEP = 15;          // pickup choices every 15 minutes

// "14:30" -> 870 (minutes since midnight), so we can compare times
function timeToMinutes(timeText) {
    const parts = timeText.split(':');
    return Number(parts[0]) * 60 + Number(parts[1]);
}

// "14:30" -> "2:30 PM" (for friendly messages)
function formatTime(timeText) {
    const parts = timeText.split(':').map(Number);
    const ampm = parts[0] >= 12 ? 'PM' : 'AM';
    const hour12 = parts[0] % 12 || 12;
    return hour12 + ':' + String(parts[1]).padStart(2, '0') + ' ' + ampm;
}

// Fills the Pickup Time dropdown with only the times a customer can really choose
function buildPickupSlots() {
    const select = document.getElementById('pickup-time');
    if (!select) return;

    const rightNow = new Date();
    const nowMinutes = rightNow.getHours() * 60 + rightNow.getMinutes();

    select.innerHTML = '<option value="">Select pickup time</option>';
    let count = 0;

    for (let m = timeToMinutes(STORE_OPEN); m <= timeToMinutes(LAST_PICKUP); m += SLOT_STEP) {
        if (m < nowMinutes + PREP_MINUTES) continue;   // already passed or too soon

        const value = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
        const option = document.createElement('option');
        option.value = value;                    // "13:30" (same format your checkout already reads)
        option.textContent = formatTime(value);  // "1:30 PM"
        select.appendChild(option);
        count++;
    }

    if (count === 0) {
        select.options[0].textContent = 'No more pickup slots today';
    }
}
 
// ========== 9. PLACE THE ORDER ==========
 
// Who is logged in? LOGGED_IN_USER is printed by cart.php from the PHP session:
// { username, email, role }  or  null when nobody is logged in.
function getCurrentUser() {
    return (typeof LOGGED_IN_USER !== 'undefined') ? LOGGED_IN_USER : null;
}
 
// Turns the cart into an order, saves it, and empties the cart.
// Returns the new order (or null if the cart is empty).
function handleCheckout() {
    const error = document.getElementById('checkout-error');
    const pickupField = document.getElementById('pickup-time');
    const user = getCurrentUser();
    function showError(message) { if (error) error.textContent = message; else alert(message); }
    if (!user) { window.location.href = 'login.php?next=cart'; return; }
    if (user.role !== 'customer') { showError('Staff accounts cannot place orders.'); return; }
    if (getCart().length === 0) { showError('Your cart is empty.'); return; }
    const pickup = pickupField ? pickupField.value : '';
    if (!pickup) { showError('Please choose a pickup time.'); return; }
    const now = new Date();
    const nowMinutes = now.getHours() * 60 + now.getMinutes();
    if (timeToMinutes(pickup) < nowMinutes + PREP_MINUTES || timeToMinutes(pickup) > timeToMinutes(LAST_PICKUP)) {
        showError('Please choose a valid pickup time at least 15 minutes from now.'); return;
    }
    const note = document.getElementById('barista-note');
    const form = new FormData();
    form.append('action', 'checkout');
    form.append('pickup_time', pickup);
    form.append('note', note ? note.value : '');
    fetch('order-actions.php', { method: 'POST', body: form })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            if (!result.success) throw new Error(result.message);
            cartItems = [];
            renderCart();
            localStorage.removeItem(DETAILS_KEY);
            if (note) note.value = '';
            alert('Order #' + result.data.id + ' placed! Pay in cash when you pick it up at ' + formatTime(pickup) + '.');
            window.location.href = 'receipt.php?order=' + result.data.id;
        })
        .catch(function (problem) { showError(problem.message || 'The order could not be placed.'); });
}


// ========== 11. CART ICON BADGE ==========
// Shows the total number of drinks on the cart icon in the navbar
function updateCartCount() {
    const badge = document.getElementById('cart-count');
    if (!badge) return;
 
    let total = 0;
    getCart().forEach(function (item) {
        total += item.quantity;
    });
 
    badge.textContent = total;
    badge.hidden = (total === 0);
}
 
 
// ========== 12. DISPLAY THE CART ITEMS ==========
function renderCart() {
    updateCartCount();   // works on every page that has the navbar
 
    const container = document.getElementById('cart-items');
    if (!container) return;   // not the cart page, so stop here
 
    const cart = getCart();
 
    const emptySection = document.getElementById('empty-cart');
    const itemsSection = document.getElementById('cart-with-items');
 
    if (emptySection && itemsSection) {
        if (cart.length === 0) {
            emptySection.style.display = 'flex';
            itemsSection.style.display = 'none';
        } else {
            emptySection.style.display = 'none';
            itemsSection.style.display = 'grid';
        }
    }
 
    container.innerHTML = '';
 
    cart.forEach(function (item) {
        // "item" only exists inside this function, so the check must be written HERE
        const unavailable = !itemIsAvailable(item);
 
        // Show size and sugar only if the item has them
        const options = item.size
            ? `<p class="item-options">${escapeHtml(item.size)} · ${escapeHtml(item.sugar)} sugar</p>`
            : '';
 
        container.innerHTML += `
            <div class="cart-item${unavailable ? ' is-unavailable' : ''}">
                <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}">
                <div class="item-info">
                    <p class="item-name">${escapeHtml(item.name)}</p>
                    ${options}
                    ${unavailable ? '<p class="item-unavailable">No longer available. Please remove this item.</p>' : ''}
                    <p class="item-price">₱${item.price}</p>
                </div>
                <div class="item-actions">
                    <div class="quantity-controls">
                        <button class="qty-btn" data-id="${escapeHtml(item.id)}" data-change="-1">−</button>
                        <span>${item.quantity}</span>
                        <button class="qty-btn" data-id="${escapeHtml(item.id)}" data-change="1">+</button>
                    </div>
                    <button class="remove-btn" data-id="${escapeHtml(item.id)}">Remove</button>
                </div>
            </div>
        `;
    });
 
    updateSummary();
}
 
 
// ========== 13. BUTTON CLICKS ==========
document.addEventListener('click', function (event) {
 
    // + and − buttons
    const qtyButton = event.target.closest('.qty-btn');
    if (qtyButton) {
        changeQuantity(qtyButton.dataset.id, Number(qtyButton.dataset.change));
        return;
    }
 
    // Remove buttons
    const removeButton = event.target.closest('.remove-btn');
    if (removeButton) {
        removeItem(removeButton.dataset.id);
        return;
    }
 
    // Apply voucher button
    if (event.target.closest('#apply-voucher-btn')) {
        applyVoucher();
        return;
    }
 
    // Proceed to Checkout button
    if (event.target.closest('#checkout-btn')) {
        handleCheckout();
    }
});
 
 
// ========== 14. WHEN THE PAGE LOADS ==========
buildPickupSlots();
loadOrderDetails();
loadCartFromDatabase();
renderCart();