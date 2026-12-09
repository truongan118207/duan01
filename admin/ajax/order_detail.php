<?php
mysqli_report(MYSQLI_REPORT_OFF);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$initialBufferLevel = ob_get_level();
ob_start();

function order_detail_json(array $payload, int $statusCode = 200): void
{
    global $initialBufferLevel;
    while (ob_get_level() > $initialBufferLevel) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function order_detail_fail(string $message, int $statusCode): void
{
    order_detail_json(['success' => false, 'message' => $message], $statusCode);
}

try {
    require_once __DIR__ . '/../../config/db.php';

    if (($_SESSION['admin_logged_in'] ?? false) !== true) {
        order_detail_fail('Phiên quản trị đã hết hạn. Vui lòng đăng nhập lại.', 401);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    require_once __DIR__ . '/../includes/functions.php';

    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        order_detail_fail('Mã đơn không hợp lệ.', 400);
    }

    $stmt = $conn->prepare(
        'SELECT id, fullname, phone, address, payment_method, shipping_fee, total_amount,
                coupon_code, discount_amount, status, created_at
         FROM orders WHERE id = ? LIMIT 1'
    );
    if (!$stmt) {
        throw new RuntimeException('Không thể chuẩn bị truy vấn đơn hàng.');
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Không thể tải thông tin đơn hàng.');
    }
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$order) {
        order_detail_fail('Không tìm thấy đơn hàng.', 404);
    }

    $itemsStmt = $conn->prepare(
        'SELECT product_name, price, quantity, size, color, subtotal
         FROM order_details WHERE order_id = ? ORDER BY id ASC'
    );
    if (!$itemsStmt) {
        throw new RuntimeException('Không thể chuẩn bị truy vấn sản phẩm trong đơn.');
    }
    $itemsStmt->bind_param('i', $id);
    if (!$itemsStmt->execute()) {
        $itemsStmt->close();
        throw new RuntimeException('Không thể tải sản phẩm trong đơn.');
    }

    $items = [];
    $result = $itemsStmt->get_result();
    while ($item = $result->fetch_assoc()) {
        $item['price_formatted'] = admin_money($item['price']);
        $item['subtotal_formatted'] = admin_money($item['subtotal']);
        $items[] = $item;
    }
    $itemsStmt->close();

    $order['items'] = $items;
    $order['shipping_formatted'] = admin_money($order['shipping_fee']);
    $order['discount_formatted'] = admin_money($order['discount_amount']);
    $order['total_formatted'] = admin_money($order['total_amount']);
    order_detail_json(['success' => true, 'order' => $order]);
} catch (Throwable $error) {
    error_log('Admin order detail API failure: ' . $error->getMessage());
    order_detail_fail('Không thể tải chi tiết đơn hàng lúc này.', 500);
}
