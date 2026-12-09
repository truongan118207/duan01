<?php
require_once '../../config/db.php';
require_once '../auth.php';
require_once '../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Mã đơn không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmt = $conn->prepare('SELECT id, fullname, phone, address, payment_method, shipping_fee, total_amount, coupon_code, discount_amount, status, created_at FROM orders WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Không tìm thấy đơn hàng.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$itemsStmt = $conn->prepare('SELECT product_name, price, quantity, size, color, subtotal FROM order_details WHERE order_id = ? ORDER BY id');
$itemsStmt->bind_param('i', $id);
$itemsStmt->execute();
$items = [];
$result = $itemsStmt->get_result();
while ($item = $result->fetch_assoc()) {
    $item['price_formatted'] = admin_money($item['price']);
    $item['subtotal_formatted'] = admin_money($item['subtotal']);
    $items[] = $item;
}
$order['items'] = $items;
$order['shipping_formatted'] = admin_money($order['shipping_fee']);
$order['discount_formatted'] = admin_money($order['discount_amount']);
$order['total_formatted'] = admin_money($order['total_amount']);
echo json_encode(['success' => true, 'order' => $order], JSON_UNESCAPED_UNICODE);
