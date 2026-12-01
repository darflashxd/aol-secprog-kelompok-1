<?php

function expire_pending_orders(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        $orderIds = $pdo->query("SELECT id FROM orders WHERE status = 'pending'
            AND created_at <= NOW() - INTERVAL 30 MINUTE
            ORDER BY created_at, id LIMIT 20 FOR UPDATE SKIP LOCKED")->fetchAll(PDO::FETCH_COLUMN);
        if ($orderIds) {
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $items = $pdo->prepare("SELECT product_id, SUM(quantity) AS quantity FROM order_items
                WHERE order_id IN ($placeholders) GROUP BY product_id ORDER BY product_id");
            $items->execute($orderIds);
            $restock = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
            foreach ($items->fetchAll() as $item) {
                $restock->execute([$item['quantity'], $item['product_id']]);
            }
            $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id IN ($placeholders)")->execute($orderIds);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function create_order(PDO $pdo, int $customerId, int $productId, int $quantity, string $address, string $key, ?int $sessionVersion = null): int
{
    if ($quantity < 1 || $quantity > 100 || $address === '' || strlen($address) > 2000) {
        throw new DomainException('Kuantitas atau alamat tidak valid.');
    }
    expire_pending_orders($pdo);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' AND status = 'active'
            AND (? IS NULL OR session_version = ?) FOR UPDATE");
        $stmt->execute([$customerId, $sessionVersion, $sessionVersion]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Akun tidak aktif.');
        }

        $stmt = $pdo->prepare('SELECT order_id FROM checkout_requests WHERE customer_id = ? AND request_key = ?');
        $stmt->execute([$customerId, $key]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            $pdo->commit();
            return (int) $existing;
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'pending'");
        $stmt->execute([$customerId]);
        if ((int) $stmt->fetchColumn() >= 5) {
            throw new DomainException('Selesaikan pesanan tertunda sebelum membuat pesanan baru.');
        }

        $stmt = $pdo->prepare('SELECT seller_id FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $sellerId = $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'seller' AND status = 'active' FOR SHARE");
        $stmt->execute([$sellerId ?: null]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Produk tidak tersedia.');
        }
        $stmt = $pdo->prepare('SELECT price, stock FROM products WHERE id = ? AND seller_id = ? FOR UPDATE');
        $stmt->execute([$productId, $sellerId]);
        $product = $stmt->fetch();
        if (!$product || $quantity > (int) $product['stock']) {
            throw new DomainException('Stok tidak cukup atau produk tidak tersedia.');
        }

        $stmt = $pdo->prepare('INSERT INTO orders (customer_id, total_amount, shipping_address)
            VALUES (?, CAST(? AS DECIMAL(12,2)) * ?, ?)');
        $stmt->execute([$customerId, $product['price'], $quantity, $address]);
        $orderId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, price_per_unit) VALUES (?, ?, ?, ?)')
            ->execute([$orderId, $productId, $quantity, $product['price']]);
        $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')->execute([$quantity, $productId]);
        $pdo->prepare('INSERT INTO checkout_requests (customer_id, request_key, order_id) VALUES (?, ?, ?)')
            ->execute([$customerId, $key, $orderId]);
        $pdo->commit();
        return $orderId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function change_order(PDO $pdo, int $userId, string $role, int $orderId, string $action, ?int $sessionVersion = null): void
{
    $transition = match ([$role, $action]) {
        ['customer', 'pay'] => ['pending', 'paid'],
        ['customer', 'cancel'] => ['pending', 'cancelled'],
        ['seller', 'ship'] => ['paid', 'shipped'],
        ['customer', 'complete'] => ['shipped', 'completed'],
        default => throw new DomainException('Aksi tidak diizinkan.'),
    };

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = ? AND status = 'active'
            AND (? IS NULL OR session_version = ?) FOR UPDATE");
        $stmt->execute([$userId, $role, $sessionVersion, $sessionVersion]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Akun tidak aktif.');
        }

        $stmt = $pdo->prepare('SELECT customer_id, status, created_at <= NOW() - INTERVAL 30 MINUTE AS expired
            FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order || ($role === 'customer' && (int) $order['customer_id'] !== $userId)) {
            throw new DomainException('Pesanan tidak tersedia.');
        }
        $stmt = $pdo->prepare('SELECT oi.product_id, oi.quantity, p.seller_id, u.status AS seller_status, u.role AS seller_role
            FROM order_items oi JOIN products p ON p.id = oi.product_id JOIN users u ON u.id = p.seller_id
            WHERE oi.order_id = ? ORDER BY oi.product_id');
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll();
        if (!$items) {
            throw new DomainException('Pesanan tidak tersedia.');
        }
        if ($role === 'seller') {
            foreach ($items as $item) {
                if ((int) $item['seller_id'] !== $userId) {
                    throw new DomainException('Pesanan tidak tersedia.');
                }
            }
        }
        if ($order['status'] !== $transition[0]) {
            throw new DomainException('Status pesanan tidak bisa diubah.');
        }
        if ($action === 'pay') {
            if ((bool) $order['expired']) {
                throw new DomainException('Pesanan sudah kedaluwarsa.');
            }
            foreach ($items as $item) {
                if ($item['seller_status'] !== 'active' || $item['seller_role'] !== 'seller') {
                    throw new DomainException('Penjual tidak tersedia.');
                }
            }
        }
        if ($action === 'cancel') {
            $stmt = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
            foreach ($items as $item) {
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
        }
        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$transition[1], $orderId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
