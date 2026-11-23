<?php
require_once '../config.php';
require_once 'auth.php';

// Đồng bộ hóa với delete_order.php
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if ($id > 0) {
        $stmt1 = $conn->prepare("DELETE FROM order_details WHERE order_id = ?");
        $stmt1->bind_param("i", $id);
        $stmt1->execute();

        $stmt2 = $conn->prepare("DELETE FROM orders WHERE id = ?");
        $stmt2->bind_param("i", $id);
        $stmt2->execute();
    }
}

header('Location: index.php');
exit;
?>