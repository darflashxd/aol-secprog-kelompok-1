<?php

require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/security.php';
require_once __DIR__ . '/../../app/config/database.php';

/** @var PDO $pdo */

// Wajib login sebagai seller
require_role('seller');
$sellerId = (int)$_SESSION['user']['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /views/seller/index.php');
    exit;
}

if (!verify_csrf_token()) {
    http_response_code(400);
    die('Invalid CSRF token.');
}

$productId = $_POST['id'] ?? null;
$name = $_POST['name'] ?? '';
$description = $_POST['description'] ?? '';
$categoryId = $_POST['category_id'] ?? null;
$price = $_POST['price'] ?? null;
$stockOptions = ['options' => ['min_range' => 0, 'max_range' => 2147483647]];
$stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT, $stockOptions);
$previousStock = filter_var($_POST['stock_before'] ?? null, FILTER_VALIDATE_INT, $stockOptions);

if (!filter_var($productId, FILTER_VALIDATE_INT)) {
    die('Invalid product ID.');
}

if (!is_string($name) || !is_string($description) || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 150) {
    die('Product name is required.');
}

if (!filter_var($categoryId, FILTER_VALIDATE_INT)) {
    die('Invalid category.');
}

if (!is_string($price) || !preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $price)) {
    die('Invalid price.');
}

if ($stock === false || $previousStock === false) {
    http_response_code(400);
    die('Invalid stock.');
}

try {
    auth_write_as_actor($pdo, function () use ($pdo, $categoryId, $name, $description, $price, $stock, $previousStock, $productId, $sellerId) {
        $stmt = $pdo->prepare('SELECT stock FROM products WHERE id = ? AND seller_id = ? FOR UPDATE');
        $stmt->execute([$productId, $sellerId]);
        $currentStock = $stmt->fetchColumn();
        if ($currentStock === false) {
            return;
        }
        if ($stock === $previousStock) {
            $stock = (int) $currentStock;
        } elseif ((int) $currentStock !== $previousStock) {
            throw new DomainException('Stok berubah. Muat ulang halaman sebelum mengubah stok.');
        } else {
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi
                JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = ? AND o.status = 'pending'");
            $stmt->execute([$productId]);
            if ($stock + (int) $stmt->fetchColumn() > 2147483647) {
                throw new DomainException('Stok melebihi batas saat reservasi dikembalikan.');
            }
        }
        $pdo->prepare('UPDATE products SET category_id = ?, name = ?, description = ?, price = ?, stock = ?
            WHERE id = ? AND seller_id = ?')->execute([
                $categoryId, trim($name), trim($description), $price, $stock, $productId, $sellerId,
            ]);
    });
} catch (DomainException $error) {
    $_SESSION['seller_flash'] = ['type' => 'error', 'message' => $error->getMessage()];
    header('Location: /views/seller/edit.php?id=' . (int) $productId, true, 303);
    exit;
}

header('Location: /views/seller/index.php');
exit;
