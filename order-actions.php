<?php
// Handles customer cart actions, checkout, and staff order actions.
// Database work uses the PDO prepare(), execute(), fetch(), and fetchAll() methods.
// Every answer from this file is JSON: {"success": true/false, "data": ..., "message": "..."}.

// This tells includes/db.php to answer in JSON too if the database connection fails.
define('JSON_RESPONSE', true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// PHP warnings must never be printed here, because they would break the JSON.
// They are still written to the PHP error log.
ini_set('display_errors', '0');

// Last safety net: an error we did not expect is logged privately and the browser still gets JSON.
set_exception_handler(function ($error) {
    error_log($error->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['success' => false, 'data' => [], 'message' => 'Something went wrong on the server. Please try again.']);
});

require_once __DIR__ . '/includes/functions.php';

function sendResult($success, $data = [], $message = '')
{
    echo json_encode(['success' => $success, 'data' => $data, 'message' => $message]);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// $_GET is only for reading data (see the $_GET lesson). Anything that saves or changes data must use POST.
$readOnlyActions = ['orders_list', 'customer_orders'];
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !in_array($action, $readOnlyActions, true)) {
    http_response_code(405);
    sendResult(false, [], 'Method not allowed.');
}
$user = $_SESSION['user'] ?? null;

if (!$user) {
    http_response_code(401);
    sendResult(false, [], 'Please sign in first.');
}

// Every request that changes data must send the CSRF token of this session (same token the staff pages use).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrfTokenIsValid($_POST['csrf'] ?? '')) {
    http_response_code(403);
    sendResult(false, [], 'Your session expired. Please refresh the page and try again.');
}

// The user id always comes from the session, never from the browser.
$userId = (int) $user['user_id'];
$role = $user['role'] ?? 'customer';

// Find or create the logged-in customer's one cart.
function getCartId($pdo, $userId)
{
    $statement = $pdo->prepare('SELECT cart_id FROM cart WHERE user_id = ?');
    $statement->execute([$userId]);
    $cart = $statement->fetch();
    if ($cart)
        return (int) $cart['cart_id'];

    $statement = $pdo->prepare('INSERT INTO cart (user_id) VALUES (?)');
    $statement->execute([$userId]);
    return (int) $pdo->lastInsertId();
}

// Return cart items in the same format used by the existing JavaScript.
function readCart($pdo, $userId)
{
    $statement = $pdo->prepare(
        'SELECT ci.product_id, p.product_name, p.image, ps.size_name,
                ci.sugar_level, ci.quantity, ci.unit_price
         FROM cart c
         JOIN cart_items ci ON ci.cart_id = c.cart_id
         JOIN products p ON p.product_id = ci.product_id
         JOIN product_sizes ps ON ps.size_id = ci.size_id
         WHERE c.user_id = ? ORDER BY ci.cart_item_id'
    );
    $statement->execute([$userId]);
    $rows = $statement->fetchAll();
    $items = [];
    foreach ($rows as $row) {
        $sizeLabel = $row['size_name'] . ($row['size_name'] === 'Small' ? ' 12oz' : ($row['size_name'] === 'Medium' ? ' 16oz' : ' 20oz'));
        $items[] = [
            'id' => $row['product_id'] . '|' . $sizeLabel . '|' . $row['sugar_level'],
            'productId' => (int) $row['product_id'],
            'name' => $row['product_name'],
            'image' => $row['image'],
            'size' => $sizeLabel,
            'sizeName' => $row['size_name'],
            'sugar' => $row['sugar_level'],
            'quantity' => (int) $row['quantity'],
            'price' => (float) $row['unit_price']
        ];
    }
    return $items;
}

// Reads the items of many orders with ONE query. Returns [order_id => [item, item, ...]].
function readOrderItems($pdo, array $orderIds)
{
    $grouped = [];
    if (!$orderIds)
        return $grouped;

    // One "?" for every order id. The ids are still sent as values, never written into the SQL text.
    $marks = implode(',', array_fill(0, count($orderIds), '?'));
    $statement = $pdo->prepare(
        'SELECT order_id, product_name, product_image, size, unit_price, quantity, sugar_level
         FROM order_items WHERE order_id IN (' . $marks . ') ORDER BY order_item_id'
    );
    $statement->execute(array_values($orderIds));
    foreach ($statement->fetchAll() as $row) {
        $grouped[(int) $row['order_id']][] = [
            'name' => $row['product_name'],
            'image' => $row['product_image'],
            'size' => $row['size'],
            'price' => (float) $row['unit_price'],
            'quantity' => (int) $row['quantity'],
            'sugar' => $row['sugar_level']
        ];
    }
    return $grouped;
}

// Turns one row of the orders table into the order format used by receipt.js and staff-orders.js.
function formatOrder($row, $items)
{
    return [
        'id' => (int) $row['order_id'],
        'createdAt' => date('c', strtotime($row['order_date'])),
        'pickupTime' => date('H:i', strtotime($row['pickup_time'])),
        'status' => $row['order_status'],
        'paymentMethod' => $row['payment_method'],
        'note' => $row['order_note'],
        'subtotal' => (float) $row['subtotal'],
        'discount' => (float) $row['discount'],
        'total' => (float) $row['total_amount'],
        // Only filled for cancelled orders (null for every other order).
        'cancellationReason' => $row['cancellation_reason'] ?? null,
        'cancelledAt' => !empty($row['cancelled_at']) ? date('c', strtotime($row['cancelled_at'])) : null,
        'items' => $items
    ];
}

if ($action === 'cart_get' && $role === 'customer') {
    sendResult(true, readCart($pdo, $userId));
}

if ($action === 'cart_add' && $role === 'customer') {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $sizeName = $_POST['size'] ?? '';
    $sugar = $_POST['sugar'] ?? '50%';
    $quantity = (int) ($_POST['quantity'] ?? 1);
    if (
        $productId < 1 || !in_array($sizeName, ['Small', 'Medium', 'Large'], true)
        || !in_array($sugar, ['0%', '25%', '50%', '75%', '100%'], true)
        || $quantity < 1 || $quantity > 20
    ) {
        sendResult(false, [], 'Invalid cart item.');
    }

    $statement = $pdo->prepare(
        'SELECT p.base_price, p.is_available, p.is_archived, ps.size_id, ps.additional_price
         FROM products p JOIN product_sizes ps ON ps.size_name = ?
         WHERE p.product_id = ?'
    );
    $statement->execute([$sizeName, $productId]);
    $product = $statement->fetch();
    if (!$product || !$product['is_available'] || $product['is_archived']) {
        sendResult(false, [], 'This drink is currently unavailable.');
    }

    $cartId = getCartId($pdo, $userId);
    $unitPrice = (float) $product['base_price'] + (float) $product['additional_price'];
    $statement = $pdo->prepare(
        'SELECT cart_item_id, quantity FROM cart_items
         WHERE cart_id = ? AND product_id = ? AND size_id = ? AND sugar_level = ?'
    );
    $statement->execute([$cartId, $productId, $product['size_id'], $sugar]);
    $existing = $statement->fetch();
    if ($existing) {
        $newQuantity = min(20, (int) $existing['quantity'] + $quantity);
        $statement = $pdo->prepare('UPDATE cart_items SET quantity = ?, unit_price = ? WHERE cart_item_id = ?');
        $statement->execute([$newQuantity, $unitPrice, $existing['cart_item_id']]);
    } else {
        $statement = $pdo->prepare(
            'INSERT INTO cart_items (cart_id, product_id, size_id, quantity, sugar_level, unit_price)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([$cartId, $productId, $product['size_id'], $quantity, $sugar, $unitPrice]);
    }
    sendResult(true, readCart($pdo, $userId));
}

if (($action === 'cart_change' || $action === 'cart_remove') && $role === 'customer') {
    $itemId = $_POST['item_id'] ?? '';
    $parts = explode('|', (string) $itemId);
    if (count($parts) !== 3)
        sendResult(false, [], 'Invalid cart item.');
    $productId = (int) $parts[0];
    $sizeText = $parts[1];
    $sizeName = strpos($sizeText, 'Small') === 0 ? 'Small' : (strpos($sizeText, 'Medium') === 0 ? 'Medium' : 'Large');
    $sugar = $parts[2];
    $cartId = getCartId($pdo, $userId);
    $statement = $pdo->prepare(
        'SELECT ci.cart_item_id, ci.quantity FROM cart_items ci
         JOIN product_sizes ps ON ps.size_id = ci.size_id
         WHERE ci.cart_id = ? AND ci.product_id = ? AND ps.size_name = ? AND ci.sugar_level = ?'
    );
    $statement->execute([$cartId, $productId, $sizeName, $sugar]);
    $item = $statement->fetch();
    if (!$item)
        sendResult(false, [], 'Cart item not found.');

    if ($action === 'cart_remove') {
        $statement = $pdo->prepare('DELETE FROM cart_items WHERE cart_item_id = ?');
        $statement->execute([$item['cart_item_id']]);
    } else {
        $quantity = (int) $item['quantity'] + (int) ($_POST['change'] ?? 0);
        if ($quantity < 1)
            $quantity = 1;
        if ($quantity > 20)
            $quantity = 20;
        $statement = $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE cart_item_id = ?');
        $statement->execute([$quantity, $item['cart_item_id']]);
    }
    sendResult(true, readCart($pdo, $userId));
}

if ($action === 'checkout' && $role === 'customer') {
    $pickup = $_POST['pickup_time'] ?? '';
    $note = trim($_POST['note'] ?? '');
    // Check the pickup time again on the server.
    if (!is_string($pickup) || !preg_match('/^(1[1-9]|2[0-2]):(00|15|30|45)$/', $pickup)) {
        sendResult(false, [], 'Please choose a valid pickup time.');
    }

    $pickupMinutes = ((int) substr($pickup, 0, 2) * 60) + (int) substr($pickup, 3, 2);
    $currentMinutes = ((int) date('G') * 60) + (int) date('i');

    if ($pickupMinutes < $currentMinutes + 15 || $pickupMinutes > 1365) {
        sendResult(false, [], 'Pickup time must be at least 15 minutes from now and no later than 10:45 PM.');
    }
    // orders.order_note is VARCHAR(255). A longer note would make the database refuse the whole order.
    if (mb_strlen($note) > 255) {
        sendResult(false, [], 'The note to the barista must be 255 characters or less.');
    }

    $pickupDate = date('Y-m-d') . ' ' . $pickup . ':00';

    try {
        $pdo->beginTransaction();

        // Lock this customer's cart row. If the button is clicked twice (or two requests arrive together),
        // the second request waits here until the first one has committed, and then finds an empty cart.
        // That is what stops duplicate orders.
        $statement = $pdo->prepare('SELECT cart_id FROM cart WHERE user_id = ? FOR UPDATE');
        $statement->execute([$userId]);
        $cart = $statement->fetch();

        // The cart is read AFTER the lock, so it is the same cart that gets cleared below.
        $items = $cart ? readCart($pdo, $userId) : [];
        if (!$items) {
            $pdo->rollBack();
            sendResult(false, [], 'Your cart is empty. If you just placed an order, you can find it in My Activity.');
        }

        // Get the latest product price and availability from the database. Nothing from the browser is trusted.
        $subtotal = 0;
        foreach ($items as $key => $item) {
            $statement = $pdo->prepare(
                'SELECT p.base_price, p.is_available, p.is_archived, ps.additional_price
                 FROM products p
                 JOIN product_sizes ps ON ps.size_name = ?
                 WHERE p.product_id = ?'
            );
            $statement->execute([$item['sizeName'], $item['productId']]);
            $product = $statement->fetch();

            // Archived (is_archived) and unavailable (is_available) products cannot be ordered.
            if (!$product || !$product['is_available'] || $product['is_archived']) {
                $pdo->rollBack();
                sendResult(false, [], 'One or more drinks in your cart are no longer available. Please review your cart.');
            }
            if ($item['quantity'] < 1 || $item['quantity'] > 20) {
                $pdo->rollBack();
                sendResult(false, [], 'Invalid quantity in your cart. Please review your cart.');
            }

            $items[$key]['price'] = (float) $product['base_price'] + (float) $product['additional_price'];
            $subtotal += $items[$key]['price'] * $items[$key]['quantity'];
        }

        $statement = $pdo->prepare(
            "INSERT INTO orders (user_id, pickup_time, payment_method, order_note, subtotal, discount, total_amount)
             VALUES (?, ?, 'Pay upon pickup', ?, ?, 0, ?)"
        );
        $statement->execute([$userId, $pickupDate, $note, $subtotal, $subtotal]);
        $orderId = (int) $pdo->lastInsertId();

        $statement = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, product_image, size, unit_price, quantity, sugar_level, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            $statement->execute([
                $orderId,
                $item['productId'],
                $item['name'],
                $item['image'],
                $item['size'],
                $item['price'],
                $item['quantity'],
                $item['sugar'],
                $item['price'] * $item['quantity']
            ]);
        }

        $statement = $pdo->prepare("INSERT INTO order_status_history (order_id, staff_id, previous_status, new_status) VALUES (?, NULL, NULL, 'pending')");
        $statement->execute([$orderId]);

        // The cart is emptied in the SAME transaction: it is cleared only if the order was saved.
        $statement = $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?');
        $statement->execute([$cart['cart_id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());   // the details stay in the private PHP error log
        sendResult(false, [], 'The order could not be saved. Please try again.');
    }

    sendResult(true, ['id' => $orderId, 'pickupTime' => $pickup]);
}

// Staff: list all real orders and their items (newest first).
if ($action === 'orders_list' && $role === 'staff') {
    $statement = $pdo->prepare(
        'SELECT o.order_id, o.order_date, o.pickup_time, o.payment_method, o.order_note,
                o.subtotal, o.discount, o.total_amount, o.order_status,
                o.cancellation_reason, o.cancelled_at,
                u.username, u.email
         FROM orders o JOIN users u ON u.user_id = o.user_id
         ORDER BY o.order_date DESC, o.order_id DESC'
    );
    $statement->execute();
    $rows = $statement->fetchAll();
    $itemsByOrder = readOrderItems($pdo, array_column($rows, 'order_id'));

    $orders = [];
    foreach ($rows as $row) {
        $order = formatOrder($row, $itemsByOrder[(int) $row['order_id']] ?? []);
        $order['customerName'] = $row['username'];
        $order['customerEmail'] = $row['email'];
        $orders[] = $order;
    }
    sendResult(true, $orders);
}

// Customer: only the orders of the logged-in customer. The user id comes from the session.
if ($action === 'customer_orders' && $role === 'customer') {
    $statement = $pdo->prepare(
        'SELECT order_id, order_date, pickup_time, payment_method, order_note, subtotal, discount, total_amount, order_status,
                cancellation_reason, cancelled_at
         FROM orders WHERE user_id = ? ORDER BY order_date DESC, order_id DESC'
    );
    $statement->execute([$userId]);
    $rows = $statement->fetchAll();
    $itemsByOrder = readOrderItems($pdo, array_column($rows, 'order_id'));

    $orders = [];
    foreach ($rows as $row) {
        $orders[] = formatOrder($row, $itemsByOrder[(int) $row['order_id']] ?? []);
    }
    sendResult(true, $orders);
}

if ($action === 'order_status' && $role === 'staff') {
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';

    if ($orderId < 1 || !in_array($newStatus, ['preparing', 'completed', 'cancelled'], true)) {
        sendResult(false, [], 'Invalid order status.');
    }

    // A cancellation must have a reason. It is checked here again, because the browser is not trusted.
    // orders.cancellation_reason is VARCHAR(255), so a longer reason would make the database refuse the update.
    $reason = null;
    if ($newStatus === 'cancelled') {
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            sendResult(false, [], 'Please give a reason for cancelling this order.');
        }
        if (mb_strlen($reason) > 255) {
            sendResult(false, [], 'The cancellation reason must be 255 characters or less.');
        }
    }

    try {
        $pdo->beginTransaction();

        // Lock the order while its status is checked and changed, so two staff members
        // (or two clicks) cannot both apply a change to the same old status.
        $statement = $pdo->prepare('SELECT order_status, user_id FROM orders WHERE order_id = ? FOR UPDATE');
        $statement->execute([$orderId]);
        $order = $statement->fetch();

        if (!$order) {
            $pdo->rollBack();
            sendResult(false, [], 'Order not found.');
        }

        $oldStatus = $order['order_status'];

        // Only allow the correct order status sequence. The browser is not trusted for this.
        if ($oldStatus === 'pending') {
            $allowed = ($newStatus === 'preparing' || $newStatus === 'cancelled');
        } elseif ($oldStatus === 'preparing') {
            $allowed = ($newStatus === 'completed' || $newStatus === 'cancelled');
        } else {
            $pdo->rollBack();
            sendResult(false, [], 'This order can no longer be updated.');
        }
        if (!$allowed) {
            $pdo->rollBack();
            sendResult(false, [], 'This order cannot be changed to that status.');
        }

        if ($newStatus === 'cancelled') {
            // Save the status together with who cancelled, when, and why.
            $statement = $pdo->prepare(
                'UPDATE orders
                 SET order_status = ?, cancellation_reason = ?, cancelled_by = ?, cancelled_at = NOW()
                 WHERE order_id = ?'
            );
            $statement->execute([$newStatus, $reason, $userId, $orderId]);
        } else {
            $statement = $pdo->prepare('UPDATE orders SET order_status = ? WHERE order_id = ?');
            $statement->execute([$newStatus, $orderId]);
        }

        $statement = $pdo->prepare(
            'INSERT INTO order_status_history (order_id, staff_id, previous_status, new_status)
             VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$orderId, $userId, $oldStatus, $newStatus]);

        // The message the customer sees. For a cancellation it includes the reason.
        if ($newStatus === 'cancelled') {
            $message = 'Your order #' . $orderId . ' was cancelled. Reason: ' . $reason;
            // notifications.message is VARCHAR(255), so a long reason is shortened here.
            $message = mb_substr($message, 0, 255);
        } else {
            $message = 'Your order #' . $orderId . ' is now ' . $newStatus . '.';
        }

        $statement = $pdo->prepare(
            'INSERT INTO notifications (user_id, order_id, type, message)
             VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            $order['user_id'],
            $orderId,
            'order_status',
            $message
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        sendResult(false, [], 'The order status could not be updated. Please try again.');
    }

    sendResult(true, ['id' => $orderId, 'status' => $newStatus]);
}

http_response_code(400);
sendResult(false, [], 'Invalid action or insufficient permission.');