<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/OrderService.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
    parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) !== '/api/orders') {
    sendJson(['error' => 'Not found'], 404);
}

$dsn = getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=one_order_only;charset=utf8mb4';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: '';

try {
    $db = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    if (!str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        sendJson(['error' => 'Content-Type must be application/json'], 415);
    }
    $rawBody = file_get_contents('php://input', false, null, 0, 4097);
    if ($rawBody === false || strlen($rawBody) > 4096) {
        sendJson(['error' => 'Request body too large'], 413);
    }
    $body = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($body) || !is_string($body['product_id'] ?? null) ||
        !is_int($body['quantity'] ?? null)) {
        sendJson(['error' => 'Invalid request body'], 422);
    }
    $service = new OrderService($db);
    $result = $service->createOrder(
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '',
        (string) ($body['product_id'] ?? ''),
        (int) ($body['quantity'] ?? 0)
    );

    // Do not expose internal idempotency details to the browser.
    unset($result['order']['idempotency_key'], $result['order']['request_hash']);
    sendJson($result, $result['duplicate'] ? 200 : 201);
} catch (InvalidArgumentException $e) {
    sendJson(['error' => $e->getMessage()], 422);
} catch (DomainException $e) {
    sendJson(['error' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log($e->getMessage());
    sendJson(['error' => 'Server error'], 500);
}
