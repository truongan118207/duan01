<?php
require_once '../config.php';
require_once 'auth.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id > 0) {
    // Xóa chi tiết đơn hàng trước
    $stmt1 = $conn->prepare("DELETE FROM order_details WHERE order_id = ?");
    $stmt1->bind_param("i", $id);
    $stmt1->execute();

    // Xóa đơn hàng chính
    $stmt2 = $conn->prepare("DELETE FROM orders WHERE id = ?");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
}

header('Location: index.php');
exit;
?>
