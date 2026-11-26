// ========== ORDERS DATA ==========
// ========== SAMPLE ORDERS ==========
// Prices and image names match includes/products.php.

// Orders are loaded from MySQL through order-actions.php.
let savedOrders = [];

function getOrders() { return savedOrders; }
function saveOrders(orders) { savedOrders = orders; }
function getNextOrderId() { return 0; } // MySQL assigns the real order number during checkout.
function getOrdersForCustomer() { return savedOrders; }

function loadOrdersFromDatabase(action) {
    return fetch('order-actions.php?action=' + (action || 'orders_list'))
        .then(function (response) { return response.json(); })
        .then(function (result) {
            if (!result.success) throw new Error(result.message || 'Could not load orders.');
            savedOrders = result.data;
            return savedOrders;
        });
}
