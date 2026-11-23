<?php
require_once '../config.php';
require_once 'auth.php';

$is_ajax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'json') !== false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id = intval($_POST['order_id'] ?? 0);
    $status   = trim($_POST['status'] ?? 'Chờ xác nhận');

    $valid_statuses = ['Chờ xác nhận', 'Đang đóng gói', 'Đang giao hàng', 'Hoàn thành', 'Đã hủy'];
    if ($order_id > 0 && in_array($status, $valid_statuses)) {
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $order_id);
        if ($stmt->execute()) {
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'success', 'order_id' => $order_id, 'new_status' => $status]);
                exit;
            }
        }
    }
}

if ($is_ajax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Không thể cập nhật trạng thái']);
    exit;
}

header('Location: index.php');
exit;
?>
