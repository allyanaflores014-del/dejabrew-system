<?php
// Tells the customer pages which products are available: {"1": true, "2": false}
// Archived products are left out, so the customer pages treat them as "no longer available".
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$list = [];
$result = $pdo->query('SELECT product_id, is_available FROM products WHERE is_archived = 0');

while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    $list[$row['product_id']] = ((int) $row['is_available'] === 1);
}

echo json_encode((object) $list);
