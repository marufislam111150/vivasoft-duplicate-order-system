<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/OrderService.php';

$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$db->exec(
    'CREATE TABLE orders (
        id TEXT PRIMARY KEY,
        idempotency_key TEXT NOT NULL UNIQUE,
        request_hash TEXT NOT NULL,
        product_id TEXT NOT NULL,
        quantity INTEGER NOT NULL,
        total_price INTEGER NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )'
);

$service = new OrderService($db);
$key = 'checkout-attempt-1234567890';

$first = $service->createOrder($key, 'shoe-001', 1);
$second = $service->createOrder($key, 'shoe-001', 1);
$third = $service->createOrder($key, 'shoe-001', 1);

$count = (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();

assert($first['duplicate'] === false);
assert($second['duplicate'] === true);
assert($third['duplicate'] === true);
assert($first['order']['id'] === $second['order']['id']);
assert($count === 1);
assert($first['order']['total_price'] === 2490);

$other = $service->createOrder('checkout-attempt-0987654321', 'shoe-001', 1);
$countAfterNewCheckout = (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
assert($other['duplicate'] === false);
assert($countAfterNewCheckout === 2);

try {
    $service->createOrder($key, 'shoe-001', 2);
    fwrite(STDERR, "FAIL: same key with different payload was accepted\n");
    exit(1);
} catch (DomainException $e) {
    // Expected: a key cannot be reused for a different order.
}

echo "PASS: repeated requests created one order; a new checkout created a second order.\n";
