<?php
require_once '../../config/db.php';
require_once '../auth.php';
require_once '../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

function order_update_error(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

$id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
$status = trim($_POST['status'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !admin_verify_csrf($_POST['csrf_token'] ?? null)) {
    order_update_error('Phiên làm việc hết hạn. Tải lại trang và thử lại.', 403);
}
if (!$id || !in_array($status, admin_statuses(), true)) {
    order_update_error('Thông tin cập nhật không hợp lệ.');
}

try {
    mysqli_begin_transaction($conn);
    $orderStmt = $conn->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE');
    $orderStmt->bind_param('i', $id);
    $orderStmt->execute();
    $current = $orderStmt->get_result()->fetch_assoc();
    if (!$current) {
        throw new RuntimeException('Không tìm thấy đơn hàng.');
    }
    if ($current['status'] === 'Đã hủy') {
        throw new RuntimeException('Đơn đã hủy không thể thay đổi trạng thái.');
    }
    if ($status === 'Đã hủy') {
        $detailStmt = $conn->prepare('SELECT product_id, variant_id, product_name, quantity FROM order_details WHERE order_id = ? ORDER BY id FOR UPDATE');
        $detailStmt->bind_param('i', $id);
        $detailStmt->execute();
        $details = $detailStmt->get_result();
        $restoreProduct = $conn->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
        $restoreVariant = $conn->prepare('UPDATE product_variants SET stock = stock + ? WHERE id = ? AND product_id = ?');
        $findProduct = $conn->prepare('SELECT id FROM products WHERE name = ? LIMIT 2');
        $detailCount = 0;
        while ($detail = $details->fetch_assoc()) {
            $detailCount++;
            $quantity = (int)$detail['quantity'];
            $productId = (int)($detail['product_id'] ?? 0);
            $variantId = (int)($detail['variant_id'] ?? 0);
            if ($productId < 1) {
                $name = $detail['product_name'];
                $findProduct->bind_param('s', $name);
                $findProduct->execute();
                $matches = $findProduct->get_result();
                if ($matches->num_rows === 1) {
                    $matched = $matches->fetch_assoc();
                    $productId = (int)$matched['id'];
                } else {
                    throw new RuntimeException('Không xác định được sản phẩm để hoàn tồn kho cho đơn hàng.');
                }
            }
            if ($variantId > 0) {
                $restoreVariant->bind_param('iii', $quantity, $variantId, $productId);
                if (!$restoreVariant->execute() || $restoreVariant->affected_rows !== 1) {
                    throw new RuntimeException('Không thể hoàn tồn kho biến thể của đơn hàng.');
                }
            }
            if ($productId > 0) {
                $restoreProduct->bind_param('ii', $quantity, $productId);
                if (!$restoreProduct->execute() || $restoreProduct->affected_rows !== 1) {
                    throw new RuntimeException('Không thể hoàn tồn kho sản phẩm của đơn hàng.');
                }
            }
        }
        if ($detailCount === 0) {
            throw new RuntimeException('Không thể hoàn kho vì đơn hàng không có chi tiết sản phẩm.');
        }
    }
    $update = $conn->prepare('UPDATE orders SET status = ? WHERE id = ?');
    $update->bind_param('si', $status, $id);
    if (!$update->execute()) {
        throw new RuntimeException('Không thể cập nhật trạng thái đơn hàng.');
    }
    if (!mysqli_commit($conn)) {
        throw new RuntimeException('Không thể hoàn tất cập nhật đơn hàng.');
    }
    echo json_encode(['success' => true, 'order_id' => $id, 'status' => $status], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    mysqli_rollback($conn);
    order_update_error($exception->getMessage(), $exception instanceof RuntimeException ? 400 : 500);
}
