// ========== ORDERS DATA (shared by the customer and staff pages) ==========
// MySQL is the only place where orders are saved. This file does NOT save anything in the browser.
// It only has:
//   1. requestJson()            -> one safe way to call order-actions.php (adds the CSRF token, checks the answer)
//   2. loadOrdersFromDatabase() -> asks MySQL for the orders and keeps the latest copy in memory
//   3. getOrders()              -> gives that in-memory copy to staff-orders.js

// ---------- 1. Calling order-actions.php ----------

// The CSRF token is printed by PHP in <meta name="csrf"> (same token the staff pages already use).
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf"]');
    return meta ? meta.content : '';
}

// An Error that also says WHAT went wrong, so each page can react in its own way.
// kind: 'network' (server not reachable) | 'unauthorized' (not signed in / session expired)
//       'invalid' (the answer was not the JSON we expect) | 'server' (the server had an error)
//       'rejected' (the server said no, with a message for the user)
function makeRequestError(kind, message) {
    const error = new Error(message);
    error.kind = kind;
    return error;
}

// Calls a PHP file that answers {success, data, message}.
// Resolves with that answer when success is true. Rejects with makeRequestError(...) in every other case,
// so a failed request can never be mistaken for a successful one.
function requestJson(url, options) {
    const settings = Object.assign({ credentials: 'same-origin', cache: 'no-store' }, options || {});

    // POST requests carry the CSRF token
    if (settings.method === 'POST' && settings.body instanceof FormData && !settings.body.has('csrf')) {
        settings.body.append('csrf', getCsrfToken());
    }

    return fetch(url, settings)
        .catch(function () {
            throw makeRequestError('network', 'Could not reach the server. Please check your connection and try again.');
        })
        .then(function (response) {
            return response.text().then(function (text) {
                let result = null;
                try { result = JSON.parse(text); } catch (parseError) { result = null; }

                if (response.status === 401) {
                    // order-actions.php says "Please sign in first." (guest, or the session ended)
                    throw makeRequestError('unauthorized',
                        (result && result.message) || 'Your session has expired. Please sign in again.');
                }
                if (!result || typeof result !== 'object' || typeof result.success !== 'boolean') {
                    throw makeRequestError('invalid', 'The server sent an unexpected answer. Please try again.');
                }
                if (!result.success) {
                    throw makeRequestError(response.status >= 500 ? 'server' : 'rejected',
                        result.message || 'Something went wrong. Please try again.');
                }
                return result;
            });
        });
}


// ---------- 2. Orders loaded from MySQL ----------
// Only the latest copy of what MySQL returned. It lives in memory and is gone when the page closes.
let loadedOrders = [];

function getOrders() { return loadedOrders; }

// action: 'orders_list' (staff: every order) or 'customer_orders' (customer: only their own orders)
function loadOrdersFromDatabase(action) {
    return requestJson('order-actions.php?action=' + encodeURIComponent(action || 'orders_list'))
        .then(function (result) {
            if (!Array.isArray(result.data)) {
                throw makeRequestError('invalid', 'The server sent an unexpected answer. Please try again.');
            }
            loadedOrders = result.data;
            return loadedOrders;
        });
}
