<?php
/**
 * products.php - loads products and categories from the database.
 * Gives the pages two variables:
 *   $products   -> same shape as before (id, prefix, name, category, image, description, price)
 *                  plus: full_name, category_name, available, archived
 *   $categories -> list of [id, name]
 * 'category' is the category ID (as text). The filter buttons use the same value.
 *
 * Archived products (is_archived = 1) are hidden by default, so the customer pages never see them.
 * staff-menu.php sets $includeArchivedProducts = true BEFORE including this file to get them too.
 */
require_once __DIR__ . '/db.php';

// "Caramel Macchiato" -> ["Caramel", "Macchiato"]. One word -> ["", "Americano"].
function splitProductName(string $fullName): array
{
    $fullName = trim($fullName);
    $space = strpos($fullName, ' ');

    if ($space === false) {
        return ['', $fullName];
    }
    return [substr($fullName, 0, $space), substr($fullName, $space + 1)];
}

// false (default) = customer pages: active products only. true = staff page: active + archived.
$includeArchived = $includeArchivedProducts ?? false;

$products = [];
$result = $pdo->query(
    'SELECT p.product_id, p.product_name, p.description, p.image, p.base_price,
            p.is_available, p.is_archived, p.category_id, c.category_name
     FROM products p
     JOIN categories c ON c.category_id = p.category_id'
    . ($includeArchived ? '' : ' WHERE p.is_archived = 0')
    . ' ORDER BY p.product_id'
);

while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    [$prefix, $name] = splitProductName($row['product_name']);

    $products[] = [
        'id' => (int) $row['product_id'],
        'prefix' => $prefix,
        'name' => $name,
        'full_name' => $row['product_name'],
        'category' => (string) $row['category_id'],
        'category_name' => $row['category_name'],
        'image' => $row['image'],
        'description' => $row['description'],
        'price' => (int) $row['base_price'],
        'available' => (int) $row['is_available'] === 1,
        'archived' => (int) $row['is_archived'] === 1,
    ];
}

$categories = [];
$result = $pdo->query(
    'SELECT category_id, category_name FROM categories ORDER BY category_name'
);

while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    $categories[] = [
        'id' => (int) $row['category_id'],
        'name' => $row['category_name'],
    ];
}
