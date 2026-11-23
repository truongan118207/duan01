<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = $_REQUEST['action'] ?? 'get';

// 1. Lấy thông tin giỏ hàng hiện tại
if ($action === 'get') {
    $items = [];
    $total_amount = 0;
    $total_quantity = 0;

    foreach ($_SESSION['cart'] as $k => $item) {
        $subtotal = $item['price'] * $item['quantity'];
        $total_amount += $subtotal;
        $total_quantity += $item['quantity'];

        $items[] = [
            'key'           => $k,
            'id'            => $item['id'],
            'name'          => $item['name'],
            'price'         => $item['price'],
            'price_text'    => number_format($item['price'], 0, ',', '.') . ' VNĐ',
            'quantity'      => $item['quantity'],
            'size'          => $item['size'],
            'color'         => $item['color'],
            'image'         => $item['image'],
            'subtotal'      => $subtotal,
            'subtotal_text' => number_format($subtotal, 0, ',', '.') . ' VNĐ'
        ];
    }

    echo json_encode([
        'status'         => 'success',
        'items'          => $items,
        'count'          => $total_quantity,
        'total'          => $total_amount,
        'total_text'     => number_format($total_amount, 0, ',', '.') . ' VNĐ'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Thêm vào giỏ hàng
if ($action === 'add') {
    $id       = intval($_POST['product_id'] ?? 0);
    $size     = trim($_POST['size'] ?? 'M');
    $color    = trim($_POST['color'] ?? 'Mặc định');
    $quantity = max(1, intval($_POST['quantity'] ?? 1));

    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();

    if (!$product) {
        echo json_encode(['status' => 'error', 'message' => 'Sản phẩm không tồn tại!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($product['stock'] < $quantity) {
        echo json_encode(['status' => 'error', 'message' => 'Số lượng trong kho không đủ! Chỉ còn ' . $product['stock'] . ' sản phẩm.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cart_key = $id . '_' . $size . '_' . $color;
    $current_qty = isset($_SESSION['cart'][$cart_key]) ? $_SESSION['cart'][$cart_key]['quantity'] : 0;

    if ($current_qty + $quantity > $product['stock']) {
        echo json_encode(['status' => 'error', 'message' => 'Số lượng trong giỏ hàng vượt quá tồn kho hiện tại!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (isset($_SESSION['cart'][$cart_key])) {
        $_SESSION['cart'][$cart_key]['quantity'] += $quantity;
    } else {
        $_SESSION['cart'][$cart_key] = [
            'id'       => $product['id'],
            'name'     => $product['name'],
            'price'    => floatval($product['price']),
            'size'     => $size,
            'color'    => $color,
            'quantity' => $quantity,
            'image'    => $product['image'],
            'stock'    => $product['stock']
        ];
    }

    // Đếm lại tổng số lượng
    $total_count = 0;
    foreach ($_SESSION['cart'] as $it) { $total_count += $it['quantity']; }

    echo json_encode([
        'status'       => 'success',
        'message'      => 'Đã thêm "' . $product['name'] . '" vào giỏ hàng!',
        'total_count'  => $total_count,
        'product_name' => $product['name']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Cập nhật số lượng (+ / -)
if ($action === 'update') {
    $key    = $_POST['key'] ?? '';
    $change = intval($_POST['change'] ?? 0);

    if (isset($_SESSION['cart'][$key])) {
        $new_qty = $_SESSION['cart'][$key]['quantity'] + $change;
        if ($new_qty <= 0) {
            unset($_SESSION['cart'][$key]);
        } else {
            $p_id = $_SESSION['cart'][$key]['id'];
            $stk = $conn->query("SELECT stock FROM products WHERE id = $p_id")->fetch_assoc();
            $max_s = $stk ? intval($stk['stock']) : 99;
            $_SESSION['cart'][$key]['quantity'] = min($new_qty, $max_s);
        }
    }

    // Tính lại tổng
    $subtotal_line = isset($_SESSION['cart'][$key]) ? $_SESSION['cart'][$key]['price'] * $_SESSION['cart'][$key]['quantity'] : 0;
    $grand_total = 0;
    $grand_count = 0;
    foreach ($_SESSION['cart'] as $it) {
        $grand_total += $it['price'] * $it['quantity'];
        $grand_count += $it['quantity'];
    }

    echo json_encode([
        'status'         => 'success',
        'item_qty'       => $_SESSION['cart'][$key]['quantity'] ?? 0,
        'item_subtotal'  => number_format($subtotal_line, 0, ',', '.') . ' VNĐ',
        'total_count'    => $grand_count,
        'grand_total'    => $grand_total,
        'grand_total_text' => number_format($grand_total, 0, ',', '.') . ' VNĐ'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 4. Xóa sản phẩm
if ($action === 'delete') {
    $key = $_POST['key'] ?? '';
    unset($_SESSION['cart'][$key]);

    $grand_total = 0;
    $grand_count = 0;
    foreach ($_SESSION['cart'] as $it) {
        $grand_total += $it['price'] * $it['quantity'];
        $grand_count += $it['quantity'];
    }

    echo json_encode([
        'status'         => 'success',
        'total_count'    => $grand_count,
        'grand_total'    => $grand_total,
        'grand_total_text' => number_format($grand_total, 0, ',', '.') . ' VNĐ'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 5. Xóa toàn bộ
if ($action === 'clear') {
    $_SESSION['cart'] = [];
    echo json_encode(['status' => 'success', 'total_count' => 0, 'grand_total' => 0], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
