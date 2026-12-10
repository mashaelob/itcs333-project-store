
<?php
declare(strict_types=1);

$rest = trim($GLOBALS['__route']['rest'] ?? '', '/');
$method = http_method();

// Only logged-in users can access the cart.
if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$userId = (int) $_SESSION['user_id'];
$pdo = db();

// Execute a prepared SQL statement.
function cartQuery(PDO $pdo, string $sql, array $values = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($values);
    return $statement;
}

// Find a cart item belonging to the current user.
function findCartItem(PDO $pdo, int $itemId, int $userId)
{
    return cartQuery(
        $pdo,
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.id = ? AND c.user_id = ?',
        [$itemId, $userId]
    )->fetch();
}

// Format a cart item for the JSON response.
function formatCartItem(array $item): array
{
    $quantity = (int) $item['qty'];
    $price = (float) $item['price'];

    return [
        'id' => (int) $item['id'],
        'product_id' => (int) $item['product_id'],
        'qty' => $quantity,
        'unit_price' => $price,
        'subtotal' => round($quantity * $price, 2)
    ];
}

// Validate the requested quantity.
function validateCartQuantity(array $body): int
{
    $quantity = filter_var(
        $body['qty'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($quantity === false || $quantity < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['qty' => 'must be >= 1']
        ]);
    }

    return $quantity;
}

// GET: Display the current user's cart.
if ($method === 'GET' && $rest === '') {
    $statement = cartQuery(
        $pdo,
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ?
         ORDER BY c.id',
        [$userId]
    );

    $items = [];
    $total = 0;

    foreach ($statement->fetchAll() as $row) {
        $item = formatCartItem($row);
        $items[] = $item;
        $total += $item['subtotal'];
    }

    send_json(200, [
        'data' => $items,
        'total' => round($total, 2)
    ]);
}

// POST: Add a product to the cart.
if ($method === 'POST' && $rest === '') {
    $body = json_body();

    $productId = filter_var(
        $body['product_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($productId === false || $productId < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['product_id' => 'required']
        ]);
    }

    $quantity = validateCartQuantity($body);

    $product = cartQuery(
        $pdo,
        'SELECT id, price FROM products WHERE id = ?',
        [$productId]
    )->fetch();

    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $itemId = db_insert_and_get_id(
        $pdo,
        'cart_items',
        [
            'user_id' => $userId,
            'product_id' => $productId,
            'qty' => $quantity
        ]
    );

    $item = findCartItem($pdo, $itemId, $userId);

    send_json(201, formatCartItem($item));
}

// Validate the cart item ID.
if (!ctype_digit($rest) || (int) $rest < 1) {
    send_error(404, 'NOT_FOUND');
}

$itemId = (int) $rest;

// PATCH: Update the quantity.
if ($method === 'PATCH') {
    $body = json_body();
    $quantity = validateCartQuantity($body);

    $item = findCartItem($pdo, $itemId, $userId);

    if (!$item) {
        send_error(404, 'NOT_FOUND');
    }

    cartQuery(
        $pdo,
        'UPDATE cart_items
         SET qty = ?
         WHERE id = ? AND user_id = ?',
        [$quantity, $itemId, $userId]
    );

    $item['qty'] = $quantity;

    send_json(200, formatCartItem($item));
}

// DELETE: Remove an item from the cart.
if ($method === 'DELETE') {
    $statement = cartQuery(
        $pdo,
        'DELETE FROM cart_items
         WHERE id = ? AND user_id = ?',
        [$itemId, $userId]
    );

    if ($statement->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }

    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');
