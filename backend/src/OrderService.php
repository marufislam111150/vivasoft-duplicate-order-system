<?php
declare(strict_types=1);

final class OrderService
{
    public function __construct(private PDO $db) {}

    /**
     * Create an order once for a given idempotency key.
     *
     * The database UNIQUE constraint is the final protection. Even if two
     * identical requests reach PHP at the same moment, only one INSERT can
     * succeed; the other request reads and returns the first order.
     *
     * @return array{order: array, duplicate: bool}
     */
    public function createOrder(string $idempotencyKey, string $productId, int $quantity): array
    {
        if (!preg_match('/^[A-Za-z0-9-]{16,128}$/', $idempotencyKey)) {
            throw new InvalidArgumentException('A valid Idempotency-Key header is required.');
        }
        // Server-side whitelist: never trust a product or price sent by
        // the browser. Only known products can be ordered.
        $catalog = ['shoe-001' => 2490];
        if (!isset($catalog[$productId]) || $quantity < 1 || $quantity > 5) {
            throw new InvalidArgumentException('Invalid product or quantity.');
        }

        $requestHash = hash('sha256', $productId . '|' . $quantity);
        $totalPrice = $catalog[$productId] * $quantity;
        $orderId = 'ord_' . bin2hex(random_bytes(10));

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO orders (id, idempotency_key, request_hash, product_id, quantity, total_price)
                 VALUES (:id, :idempotency_key, :request_hash, :product_id, :quantity, :total_price)'
            );
            $stmt->execute([
                ':id' => $orderId,
                ':idempotency_key' => $idempotencyKey,
                ':request_hash' => $requestHash,
                ':product_id' => $productId,
                ':quantity' => $quantity,
                ':total_price' => $totalPrice,
            ]);

            return [
                'order' => $this->findByIdempotencyKey($idempotencyKey),
                'duplicate' => false,
            ];
        } catch (PDOException $e) {
            if (!$this->isUniqueConstraintViolation($e)) {
                throw $e;
            }

            $existing = $this->findByIdempotencyKey($idempotencyKey);
            if ($existing === null) {
                throw $e;
            }
            if (!hash_equals($existing['request_hash'], $requestHash)) {
                throw new DomainException(
                    'This Idempotency-Key was already used for a different order.'
                );
            }

            return ['order' => $existing, 'duplicate' => true];
        }
    }

    private function findByIdempotencyKey(string $key): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, idempotency_key, request_hash, product_id, quantity, total_price, created_at
             FROM orders WHERE idempotency_key = :key'
        );
        $stmt->execute([':key' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $row['quantity'] = (int) $row['quantity'];
        $row['total_price'] = (int) $row['total_price'];
        return $row;
    }

    private function isUniqueConstraintViolation(PDOException $e): bool
    {
        // MySQL duplicate key: 1062. SQLite constraint: 19 / SQLSTATE 23000.
        return (string) $e->getCode() === '23000'
            || str_contains($e->getMessage(), '1062')
            || str_contains(strtolower($e->getMessage()), 'unique constraint');
    }
}
