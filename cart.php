<?php
require_once 'config.php';
require_once 'inc/icons.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Xóa 1 sản phẩm
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['key'])) {
    $key = $_GET['key'];
    unset($_SESSION['cart'][$key]);
    header('Location: cart.php');
    exit;
}

// Tăng / Giảm số lượng
if (isset($_GET['action']) && $_GET['action'] === 'update' && isset($_GET['key']) && isset($_GET['change'])) {
    $key = $_GET['key'];
    $change = intval($_GET['change']);
    if (isset($_SESSION['cart'][$key])) {
        $new_qty = $_SESSION['cart'][$key]['quantity'] + $change;
        if ($new_qty <= 0) {
            unset($_SESSION['cart'][$key]);
        } else {
            $p_id = $_SESSION['cart'][$key]['id'];
            $stock_check = $conn->query("SELECT stock FROM products WHERE id = $p_id")->fetch_assoc();
            $max_stock = $stock_check ? intval($stock_check['stock']) : 99;
            $_SESSION['cart'][$key]['quantity'] = min($new_qty, $max_stock);
        }
    }
    header('Location: cart.php');
    exit;
}

// Xóa sạch giỏ hàng
if (isset($_GET['action']) && $_GET['action'] === 'clear') {
    $_SESSION['cart'] = [];
    header('Location: cart.php');
    exit;
}

// Tính tổng tiền sản phẩm
$product_total = 0;
$total_items = 0;
foreach ($_SESSION['cart'] as $cart_key => $item) {
    $product_total += $item['price'] * $item['quantity'];
    $total_items += $item['quantity'];
}
$shippingSettings = ['shipping_fee' => 20000, 'free_shipping_threshold' => 500000];
$shippingSettingsResult = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('shipping_fee', 'free_shipping_threshold')");
if ($shippingSettingsResult) {
    while ($setting = $shippingSettingsResult->fetch_assoc()) {
        $shippingSettings[$setting['setting_key']] = max(0, (float)$setting['setting_value']);
    }
}

// Xử lý Đặt hàng
$success_order_id = null;
$success_order_payment = "";
$success_order_total = 0;
$error_checkout = "";

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['checkout'])) {
    if (!empty($_SESSION['cart'])) {
        $fullname     = trim($_POST['fullname'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $address      = trim($_POST['address'] ?? '');
        $payment      = trim($_POST['payment_method'] ?? 'Thanh toán khi nhận hàng (COD)');
        $submittedShippingFee = filter_var($_POST['shipping_fee'] ?? null, FILTER_VALIDATE_FLOAT);
        $shipping_fee = $submittedShippingFee === false || $submittedShippingFee === null
            ? $shippingSettings['shipping_fee']
            : max(0, min(100000, (float)$submittedShippingFee));
        $couponCode = strtoupper(trim($_POST['coupon_code'] ?? ''));
        $discount = 0.0;

        if ($fullname === '' || $phone === '' || $address === '') {
            $error_checkout = "Vui lòng điền đầy đủ họ tên, số điện thoại và địa chỉ nhận hàng!";
        } else {
            try {
                $conn->begin_transaction();

                // Gom số lượng theo từng sản phẩm để không khóa/khấu trừ hai lần sai.
                $cart_by_product = [];
                foreach ($_SESSION['cart'] as $cart_key => $item) {
                    $p_id = intval($item['id']);
                    $p_qty = intval($item['quantity']);
                    if ($p_id <= 0 || $p_qty <= 0) {
                        throw new Exception("Giỏ hàng có sản phẩm không hợp lệ.");
                    }
                    if (!isset($cart_by_product[$p_id])) {
                        $cart_by_product[$p_id] = ['quantity' => 0, 'items' => []];
                    }
                    $cart_by_product[$p_id]['quantity'] += $p_qty;
                    $cart_by_product[$p_id]['items'][] = ['cart_key' => $cart_key, 'item' => $item];
                }

                // Lấy ID theo thứ tự để khóa dòng dữ liệu nhất quán, hạn chế deadlock.
                ksort($cart_by_product);

                $locked_products = [];
                $server_product_total = 0.0;
                $lock_stmt = $conn->prepare("SELECT id, name, price, stock FROM products WHERE id = ? FOR UPDATE");

                foreach ($cart_by_product as $p_id => &$cart_group) {
                    $lock_stmt->bind_param("i", $p_id);
                    $lock_stmt->execute();
                    $product = $lock_stmt->get_result()->fetch_assoc();

                    if (!$product) {
                        throw new Exception("Sản phẩm vừa hết hàng");
                    }

                    $available_stock = intval($product['stock']);
                    $needed_quantity = intval($cart_group['quantity']);
                    if ($available_stock < $needed_quantity) {
                        throw new Exception("Sản phẩm vừa hết hàng");
                    }

                    $locked_products[$p_id] = $product;
                    $server_product_total += floatval($product['price']) * $needed_quantity;
                }
                unset($cart_group);
                $lock_stmt->close();

                $locked_variants = [];
                $cart_variant_ids = [];
                $variant_stmt = $conn->prepare("SELECT id, size, color, stock FROM product_variants WHERE product_id = ? ORDER BY id FOR UPDATE");
                foreach ($cart_by_product as $p_id => $cart_group) {
                    $variant_stmt->bind_param("i", $p_id);
                    $variant_stmt->execute();
                    $variant_result = $variant_stmt->get_result();
                    $available_variants = [];
                    while ($variant = $variant_result->fetch_assoc()) {
                        $available_variants[$variant['size'] . "\0" . $variant['color']] = $variant;
                    }
                    if (!$available_variants) {
                        continue;
                    }
                    foreach ($cart_group['items'] as $cart_entry) {
                        $cart_item = $cart_entry['item'];
                        $variant_key = trim($cart_item['size'] ?? 'M') . "\0" . trim($cart_item['color'] ?? 'Mặc định');
                        if (!isset($available_variants[$variant_key])) {
                            throw new Exception("Biến thể vừa chọn không còn kinh doanh.");
                        }
                        $variant_id = (int)$available_variants[$variant_key]['id'];
                        if (!isset($locked_variants[$variant_id])) {
                            $locked_variants[$variant_id] = [
                                'product_id' => $p_id,
                                'stock' => (int)$available_variants[$variant_key]['stock'],
                                'quantity' => 0
                            ];
                        }
                        $locked_variants[$variant_id]['quantity'] += (int)$cart_item['quantity'];
                        $cart_variant_ids[$cart_entry['cart_key']] = $variant_id;
                    }
                }
                $variant_stmt->close();
                foreach ($locked_variants as $variant_id => $variant) {
                    if ($variant['stock'] < $variant['quantity']) {
                        throw new Exception("Biến thể vừa chọn không đủ tồn kho.");
                    }
                }
                // Sau khi dòng được khóa, cập nhật tồn kho ngay trong cùng transaction.
                $stock_stmt = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                foreach ($cart_by_product as $p_id => $cart_group) {
                    $p_qty = intval($cart_group['quantity']);
                    $stock_stmt->bind_param("iii", $p_qty, $p_id, $p_qty);
                    if (!$stock_stmt->execute() || $stock_stmt->affected_rows !== 1) {
                        throw new Exception("Sản phẩm vừa hết hàng");
                    }
                }
                $stock_stmt->close();
                $variant_stock_stmt = $conn->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?");
                foreach ($locked_variants as $variant_id => $variant) {
                    $variant_quantity = (int)$variant['quantity'];
                    $variant_stock_stmt->bind_param("iii", $variant_quantity, $variant_id, $variant_quantity);
                    if (!$variant_stock_stmt->execute() || $variant_stock_stmt->affected_rows !== 1) {
                        throw new Exception("Biến thể vừa chọn không đủ tồn kho.");
                    }
                }
                $variant_stock_stmt->close();

                $carrier = trim($_POST['carrier'] ?? '');
                if ($server_product_total >= $shippingSettings['free_shipping_threshold'] && $carrier !== 'express') {
                    $shipping_fee = 0;
                } else {
                    $shipping_fee = max($shippingSettings['shipping_fee'], $shipping_fee);
                }
                if ($couponCode !== '') {
                    $couponStmt = $conn->prepare('SELECT id, type, value, min_order, usage_limit, used_count, expires_at, valid_date, start_hour, end_hour FROM coupons WHERE UPPER(code) = ? LIMIT 1 FOR UPDATE');
                    $couponStmt->bind_param('s', $couponCode);
                    $couponStmt->execute();
                    $coupon = $couponStmt->get_result()->fetch_assoc();
                    if (!$coupon || ($coupon['usage_limit'] !== null && (int)$coupon['used_count'] >= (int)$coupon['usage_limit'])
                        || (!empty($coupon['expires_at']) && $coupon['expires_at'] < date('Y-m-d'))
                        || (!empty($coupon['valid_date']) && $coupon['valid_date'] !== date('Y-m-d'))
                        || ($coupon['start_hour'] !== null && (int)date('G') < (int)$coupon['start_hour'])
                        || ($coupon['end_hour'] !== null && (int)date('G') >= (int)$coupon['end_hour'])
                        || $server_product_total < (float)$coupon['min_order']) {
                        throw new Exception('Mã giảm giá không còn hợp lệ hoặc không đạt điều kiện áp dụng.');
                    }
                    $discount = $coupon['type'] === 'percent'
                        ? ($server_product_total * (float)$coupon['value'] / 100)
                        : (float)$coupon['value'];
                    $discount = min($discount, $server_product_total);
                    $useCoupon = $conn->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ? AND (usage_limit IS NULL OR used_count < usage_limit)');
                    $couponId = (int)$coupon['id'];
                    $useCoupon->bind_param('i', $couponId);
                    if (!$useCoupon->execute() || $useCoupon->affected_rows !== 1) {
                        throw new Exception('Mã giảm giá vừa hết lượt sử dụng.');
                    }
                } else {
                    $couponCode = '';
                }
                $total_amount = max(0, $server_product_total + $shipping_fee - $discount);
                $stmt = $conn->prepare("INSERT INTO orders (fullname, phone, address, payment_method, shipping_fee, total_amount, coupon_code, discount_amount, status) VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ''), ?, 'Chờ xác nhận')");
                $stmt->bind_param("ssssddsd", $fullname, $phone, $address, $payment, $shipping_fee, $total_amount, $couponCode, $discount);
                if (!$stmt->execute()) {
                    throw new Exception("Có lỗi xảy ra khi tạo đơn hàng.");
                }
                $order_id = $conn->insert_id;
                $stmt->close();

                $detail_stmt = $conn->prepare("INSERT INTO order_details (order_id, product_id, variant_id, product_name, price, quantity, size, color, subtotal) VALUES (?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?)");
                foreach ($_SESSION['cart'] as $cart_key => $item) {
                    $p_id = intval($item['id']);
                    $p_qty = intval($item['quantity']);
                    $p_name = $locked_products[$p_id]['name'];
                    $p_price = floatval($locked_products[$p_id]['price']);
                    $p_size = trim($item['size'] ?? 'M');
                    $p_color = trim($item['color'] ?? 'Mặc định');
                    $subtotal = $p_price * $p_qty;
                    $variant_id = (int)($cart_variant_ids[$cart_key] ?? 0);

                    $detail_stmt->bind_param("iiisdissd", $order_id, $p_id, $variant_id, $p_name, $p_price, $p_qty, $p_size, $p_color, $subtotal);
                    if (!$detail_stmt->execute()) {
                        throw new Exception("Có lỗi xảy ra khi lưu chi tiết đơn hàng.");
                    }
                }
                $detail_stmt->close();

                if (!$conn->commit()) {
                    throw new Exception("Không thể hoàn tất đơn hàng.");
                }

                $_SESSION['cart'] = [];
                $success_order_id = $order_id;
                $success_order_payment = $payment;
                $success_order_total = $total_amount;
            } catch (Throwable $e) {
                $conn->rollback();

                $conflict_message = in_array((int)$e->getCode(), [1205, 1213], true)
                    || stripos($e->getMessage(), 'deadlock') !== false
                    || stripos($e->getMessage(), 'lock wait timeout') !== false;

                if ($conflict_message) {
                    $error_checkout = "Sản phẩm vừa hết hàng";
                } else {
                    $error_checkout = $e->getMessage();
                    if (strpos($error_checkout, 'Sản phẩm vừa hết hàng') === false &&
                        strpos($error_checkout, 'Giỏ hàng có sản phẩm không hợp lệ') === false) {
                        $error_checkout = "Có lỗi xảy ra khi đặt hàng: " . $error_checkout;
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giỏ Hàng & Thanh Toán - Shop Thời Trang</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <style>
        .cart-wrapper { max-width: 1150px; margin: 30px auto; padding: 0 15px; }
        .cart-grid { display: grid; grid-template-columns: 1fr; gap: 25px; }
        @media(min-width: 850px) {
            .cart-grid { grid-template-columns: 1.5fr 1.2fr; }
        }
        .cart-box { background: var(--bg-card); padding: 25px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 3px 12px var(--card-shadow); }
        .cart-box h3 { margin-top: 0; margin-bottom: 20px; font-size: 18px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px; }
        
        .cart-table { width: 100%; border-collapse: collapse; }
        .cart-table th, .cart-table td { padding: 12px 8px; text-align: left; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
        .cart-table th { font-size: 13px; color: #777; text-transform: uppercase; }
        .prod-cell { display: flex; align-items: center; gap: 12px; }
        .prod-cell img { width: 55px; height: 55px; object-fit: cover; border-radius: 6px; }
        
        .qty-control { display: inline-flex; align-items: center; border: 1px solid var(--border-color); border-radius: 4px; overflow: hidden; }
        .qty-btn { background: var(--bg-body); border: none; padding: 4px 10px; cursor: pointer; font-weight: bold; text-decoration: none; color: var(--text-color); }
        .qty-btn:hover { background: #ddd; }
        .qty-val { padding: 4px 10px; font-weight: bold; font-size: 14px; }
        
        .btn-del-item { color: #dc3545; text-decoration: none; font-size: 14px; font-weight: bold; }

        .bill-summary { background: var(--bg-body); padding: 18px; border-radius: 8px; margin: 20px 0; font-size: 14px; }
        .bill-row { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .bill-row.discount-row { color: #28a745; font-weight: 600; display: none; }
        .bill-row.total { border-top: 2px dashed var(--border-color); padding-top: 12px; margin-top: 10px; font-size: 19px; font-weight: bold; color: #d9534f; }

        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 5px; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; box-sizing: border-box; background: var(--bg-card); color: var(--text-color); font-size: 14px; }

        .coupon-box { display: flex; align-items: center; background: var(--bg-body); border: 1.5px dashed var(--primary-color); border-radius: 9999px; padding: 4px 5px 4px 16px; margin-bottom: 15px; transition: border-color 0.2s; }
        .coupon-box:focus-within { border-color: var(--primary-hover); box-shadow: 0 0 0 3px var(--primary-light); }
        .coupon-box input { flex: 1; border: none; background: transparent; text-transform: uppercase; font-weight: 700; font-size: 13.5px; outline: none; padding: 6px 0; color: var(--text-color); }
        .btn-coupon { background: linear-gradient(135deg, var(--primary-color), var(--primary-hover)); color: white; border: none; padding: 8px 18px; border-radius: 9999px; font-weight: 600; cursor: pointer; transition: all 0.2s; box-shadow: 0 2px 6px rgba(37,99,235,0.25); white-space: nowrap; }
        .btn-coupon:hover { transform: translateY(-1px); box-shadow: 0 4px 10px rgba(37,99,235,0.35); }
        .coupon-msg { font-size: 12px; margin-top: 4px; }

        /* Khối Đơn Vị Vận Chuyển Linh Hoạt */
        .carrier-cards-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-top: 8px;
            margin-bottom: 12px;
        }
        .carrier-card {
            border: 1.5px solid var(--border-color);
            border-radius: 8px;
            padding: 12px;
            background: var(--bg-card);
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .carrier-card:hover {
            border-color: #0f172a;
            background: var(--primary-light);
        }
        .carrier-card.active {
            border-color: #0f172a;
            background: rgba(15, 23, 42, 0.04);
            box-shadow: 0 0 0 1px #0f172a;
        }
        body.dark-mode .carrier-card:hover,
        body.dark-mode .carrier-card.active {
            border-color: #3b82f6;
            background: rgba(59, 130, 246, 0.08);
            box-shadow: 0 0 0 1px #3b82f6;
        }
        .carrier-card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }
        .carrier-badge-tag {
            font-size: 10px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            background: #e2e8f0;
            color: #334155;
            letter-spacing: 0.3px;
        }
        .carrier-card.active .carrier-badge-tag {
            background: #0f172a;
            color: #ffffff;
        }
        body.dark-mode .carrier-card.active .carrier-badge-tag {
            background: #2563eb;
        }
        .carrier-radio-dot {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 1.5px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .carrier-card.active .carrier-radio-dot {
            border-color: #0f172a;
            background: #0f172a;
        }
        body.dark-mode .carrier-card.active .carrier-radio-dot {
            border-color: #3b82f6;
            background: #3b82f6;
        }
        .carrier-radio-dot-inner {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #ffffff;
            display: none;
        }
        .carrier-card.active .carrier-radio-dot-inner {
            display: block;
        }
        .carrier-name-title {
            font-weight: 700;
            font-size: 13.5px;
            color: var(--text-color);
            margin-bottom: 2px;
        }
        .carrier-sub-desc {
            font-size: 11.5px;
            color: var(--text-muted);
            line-height: 1.35;
        }
        .carrier-fee-preview {
            font-size: 12px;
            font-weight: 700;
            color: #e11d48;
            margin-top: 6px;
        }

        /* Khung Chi Tiết Trạng Thái Vận Chuyển Linh Hoạt */
        .shipping-detail-box {
            background: var(--bg-body);
            border: 1px solid var(--border-color);
            border-left: 4px solid #0f172a;
            border-radius: 8px;
            padding: 14px 16px;
            margin-top: 10px;
            font-size: 13px;
            color: var(--text-color);
            transition: all 0.25s ease;
        }
        body.dark-mode .shipping-detail-box {
            border-left-color: #3b82f6;
        }
        .s-detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            flex-wrap: wrap;
            gap: 6px;
        }
        .s-carrier-brand {
            font-weight: 800;
            font-size: 14px;
            color: var(--text-color);
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .s-service-tag {
            font-size: 11px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 4px;
            background: #e2e8f0;
            color: #475569;
        }
        body.dark-mode .s-service-tag {
            background: #334155;
            color: #e2e8f0;
        }
        .s-delivery-estimate {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--text-color);
            margin-bottom: 8px;
        }
        .s-delivery-estimate b {
            color: #0284c7;
        }
        body.dark-mode .s-delivery-estimate b {
            color: #38bdf8;
        }
        .s-perks-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding-top: 8px;
            border-top: 1px dashed var(--border-color);
            font-size: 12px;
            color: var(--text-muted);
        }
        .s-perk-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        @media (max-width: 640px) {
            .carrier-cards-grid {
                grid-template-columns: 1fr;
            }
        }

        .btn-checkout { background: #28a745; color: white; border: none; padding: 14px; width: 100%; border-radius: 6px; font-size: 16px; font-weight: bold; cursor: pointer; transition: background .2s; }
        .btn-checkout:hover { background: #218838; }

        .success-box { text-align: center; padding: 40px 20px; background: var(--bg-card); border-radius: 12px; border: 1px solid var(--border-color); max-width: 650px; margin: 40px auto; }
        .success-icon { font-size: 55px; margin-bottom: 15px; }
        .empty-cart-view { text-align: center; padding: 50px 20px; background: var(--bg-card); border-radius: 12px; }

        /* Khối Phương Thức Thanh Toán Thẻ */
        .payment-method-options { display: flex; flex-direction: column; gap: 10px; margin-top: 6px; }
        .payment-option-card {
            display: flex;
            align-items: center;
            padding: 12px 14px;
            border: 1.5px solid var(--border-color);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            background: var(--bg-card);
        }
        .payment-option-card:hover { border-color: var(--primary-color); background: var(--primary-light); }
        .payment-option-card.active { border-color: var(--primary-color); background: rgba(37, 99, 235, 0.05); box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2); }
        .payment-option-card input[type="radio"] { margin-right: 12px; width: 18px; height: 18px; accent-color: var(--primary-color); cursor: pointer; }
        .pay-card-content { display: flex; align-items: center; gap: 12px; flex: 1; }
        .pay-card-icon { font-size: 24px; }
        .pay-card-title { font-weight: 700; font-size: 14px; color: var(--text-color); }
        .pay-card-desc { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

        /* Khung Hiển Thị Mã VietQR Ngân Hàng */
        .bank-qr-box {
            background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%);
            border: 2px solid #22c55e;
            border-radius: 14px;
            padding: 18px;
            margin: 16px 0;
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.12);
            animation: fadeIn 0.3s ease;
        }
        .qr-box-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px dashed #bbf7d0; }
        .qr-box-title { font-weight: 800; font-size: 14.5px; color: #15803d; display: flex; align-items: center; gap: 6px; }
        .qr-badge-live { background: #dcfce7; color: #166534; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 9999px; }
        .qr-box-body { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; }
        .qr-image-wrapper { text-align: center; background: #ffffff; padding: 10px; border-radius: 12px; border: 1.5px solid #bbf7d0; box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        .qr-image { width: 180px; height: 180px; object-fit: contain; display: block; border-radius: 8px; }
        .qr-scan-guide { font-size: 11px; color: #15803d; font-weight: 600; margin-top: 6px; max-width: 180px; line-height: 1.3; }
        .bank-info-details { flex: 1; min-width: 220px; font-size: 13px; }
        .bank-info-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; border-bottom: 1px solid rgba(0,0,0,0.05); }
        .b-label { color: #4b5563; font-weight: 600; }
        .b-val { color: #111827; font-weight: 700; text-align: right; }
        .b-val-copy { display: flex; align-items: center; gap: 6px; }
        .btn-copy-chip { background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 9999px; cursor: pointer; transition: all 0.2s; }
        .btn-copy-chip:hover { background: #0284c7; color: #fff; }
        .qr-note-box { margin-top: 10px; background: #fefce8; border: 1px solid #fef08a; padding: 8px 10px; border-radius: 6px; font-size: 11.5px; color: #854d0e; line-height: 1.4; }
        .success-qr-card { background: #f0fdf4; border: 2px solid #22c55e; border-radius: 14px; padding: 20px; margin: 20px 0; text-align: center; }
    </style>
    <link rel="stylesheet" href="shipping-ui.css?v=<?= filemtime(__DIR__ . '/shipping-ui.css') ?>">
    <link rel="stylesheet" href="consultation-chat.css?v=<?= filemtime(__DIR__ . '/consultation-chat.css') ?>">
</head>
<body class="shipping-flow-page storefront-page dark-mode">
<?php
$shipping_header_active = 'checkout';
require 'inc/shipping-header.php';
?>

<main class="shipping-page shipping-checkout-wrapper">
    <?php if ($success_order_id): ?>
        <section class="shipping-success-card">
            <span class="shipping-success-mark"><?= get_icon('check', '', 24) ?></span>
            <p class="shipping-page-eyebrow">ĐẶT HÀNG HOÀN TẤT</p>
            <h1>Đặt hàng thành công</h1>
            <p>Đơn hàng đã được ghi nhận. Hãy lưu mã đơn để tiện theo dõi.</p>
            <div class="shipping-order-number">
                <?= get_icon('package', '', 16) ?>
                <span>Mã đơn #<?= (int)$success_order_id ?></span>
            </div>
            <p>Phương thức thanh toán: <strong><?= htmlspecialchars($success_order_payment, ENT_QUOTES, 'UTF-8') ?></strong></p>

            <?php if (strpos($success_order_payment, 'ngân hàng') !== false || strpos($success_order_payment, 'Chuyển khoản') !== false): ?>
                <div class="shipping-success-qr">
                    <h2>Thanh toán qua mã VietQR</h2>
                    <p>Mở ứng dụng ngân hàng để quét mã và kiểm tra thông tin chuyển khoản cho đơn hàng #<?= (int)$success_order_id ?>.</p>

                    <div class="shipping-success-qr-content">
                        <div>
                            <img src="https://img.vietqr.io/image/<?= $BANK_ID ?>-<?= $BANK_ACCOUNT ?>-compact2.png?amount=<?= intval($success_order_total) ?>&addInfo=DH<?= $success_order_id ?>&accountName=<?= urlencode($BANK_HOLDER) ?>" 
                                 alt="Mã VietQR thanh toán đơn hàng #<?= $success_order_id ?>" 
                                 class="shipping-success-qr-image">
                        </div>

                        <div class="shipping-bank-details">
                            <div>Ngân hàng: <strong><?= htmlspecialchars($BANK_NAME, ENT_QUOTES, 'UTF-8') ?></strong></div>
                            <div>
                                Số tài khoản:
                                <strong><?= htmlspecialchars($BANK_ACCOUNT, ENT_QUOTES, 'UTF-8') ?></strong>
                                <button type="button" class="btn-copy-chip" onclick="copyText('<?= htmlspecialchars($BANK_ACCOUNT, ENT_QUOTES, 'UTF-8') ?>', 'số tài khoản')">
                                    <?= get_icon('copy', '', 13) ?><span>Sao chép</span>
                                </button>
                            </div>
                            <div>Chủ tài khoản: <strong><?= htmlspecialchars($BANK_HOLDER, ENT_QUOTES, 'UTF-8') ?></strong></div>
                            <div>Số tiền: <strong><?= number_format($success_order_total, 0, ',', '.') ?> VNĐ</strong></div>
                            <div>
                                Nội dung chuyển khoản:
                                <strong>DH<?= (int)$success_order_id ?></strong>
                                <button type="button" class="btn-copy-chip" onclick="copyText('DH<?= (int)$success_order_id ?>', 'nội dung chuyển khoản')">
                                    <?= get_icon('copy', '', 13) ?><span>Sao chép</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <p>Cửa hàng sẽ liên hệ để xác nhận thông tin giao hàng và thanh toán khi nhận hàng.</p>
            <?php endif; ?>

            <div class="shipping-success-actions">
                <a class="primary" href="order_tracking.php?q=<?= (int)$success_order_id ?>">
                    <?= get_icon('package', '', 16) ?><span>Theo dõi đơn hàng</span>
                </a>
                <a href="index.php"><span>Tiếp tục mua sắm</span></a>
            </div>
        </section>
    <?php elseif (empty($_SESSION['cart'])): ?>
        <section class="shipping-empty-card">
            <span class="shipping-success-mark"><?= get_icon('shopping-bag', '', 24) ?></span>
            <p class="shipping-page-eyebrow">GIỎ HÀNG</p>
            <h1>Chưa có sản phẩm</h1>
            <p>Thêm sản phẩm vào giỏ để tiếp tục đến bước giao hàng và thanh toán.</p>
            <a href="index.php" class="btn-buy">Khám phá sản phẩm</a>
        </section>
    <?php else: ?>
        <section class="shipping-page-intro" aria-labelledby="checkout-title">
            <div>
                <p class="shipping-page-eyebrow">THANH TOÁN</p>
                <h1 id="checkout-title">Giao hàng &amp; thanh toán</h1>
                <p>Kiểm tra sản phẩm, nhập thông tin nhận hàng và chọn phương thức thanh toán.</p>
            </div>
            <ol class="shipping-step-list" aria-label="Các bước đặt hàng">
                <li><span class="shipping-step-number">1</span>Giỏ hàng</li>
                <li class="active" aria-current="step"><span class="shipping-step-number">2</span>Giao hàng</li>
                <li><span class="shipping-step-number">3</span>Xác nhận</li>
            </ol>
        </section>

        <?php if ($error_checkout): ?>
            <div class="shipping-error-message" role="alert">
                <?= htmlspecialchars($error_checkout) ?>
            </div>
        <?php endif; ?>

        <div class="cart-grid">
            <!-- Cột trái: Danh sách sản phẩm trong giỏ -->
            <div class="cart-box">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                    <h3>Sản Phẩm Trong Giỏ (<?= $total_items ?> món)</h3>
                    <a href="cart.php?action=clear" onclick="return confirm('Bạn có chắc muốn xóa tất cả sản phẩm trong giỏ?')" style="font-size:12px; color:#dc3545; text-decoration:none;">Xóa tất cả</a>
                </div>

                <div class="cart-items-table-wrap">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Đơn giá</th>
                                <th>Số lượng</th>
                                <th>Thành tiền</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($_SESSION['cart'] as $k => $item):
                                $line_total = $item['price'] * $item['quantity'];
                            ?>
                            <tr>
                                <td data-label="Sản phẩm">
                                    <div class="prod-cell">
                                        <img src="<?= htmlspecialchars($item['image']) ?>" onerror="this.src='https://images.unsplash.com/photo-1521572267360-ee0c2909d518?w=80&h=80&fit=crop'">
                                        <div>
                                            <b><?= htmlspecialchars($item['name']) ?></b>
                                            <div style="font-size:12px; color:#777; margin-top:3px;">
                                                Size: <b><?= htmlspecialchars($item['size']) ?></b> | Màu: <b><?= htmlspecialchars($item['color']) ?></b>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Đơn giá"><?= number_format($item['price'], 0, ',', '.') ?>đ</td>
                                <td data-label="Số lượng">
                                    <div class="qty-control">
                                        <a href="cart.php?action=update&key=<?= urlencode($k) ?>&change=-1" class="qty-btn" aria-label="Giảm số lượng">-</a>
                                        <span class="qty-val"><?= $item['quantity'] ?></span>
                                        <a href="cart.php?action=update&key=<?= urlencode($k) ?>&change=1" class="qty-btn" aria-label="Tăng số lượng">+</a>
                                    </div>
                                </td>
                                <td data-label="Thành tiền" style="font-weight:bold; color:#d9534f;"><?= number_format($line_total, 0, ',', '.') ?>đ</td>
                                <td data-label="Thao tác">
                                    <a href="cart.php?action=delete&key=<?= urlencode($k) ?>" class="btn-del-item" title="Xóa" aria-label="Xóa sản phẩm"><?= get_icon('x', '', 16) ?></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Cột phải: Thông tin giao hàng & API Giao hàng & Voucher -->
            <div class="cart-box">
                <h3>Thông tin giao hàng</h3>
                <p class="shipping-panel-description">Nhập địa chỉ nhận hàng để xem ước tính phí và thời gian giao.</p>

                <form method="POST" id="checkoutForm">
                    <input type="hidden" name="shipping_fee" id="shippingFeeInput" value="<?= (int)$shippingSettings['shipping_fee'] ?>">
                    <input type="hidden" name="discount_applied" id="discountInput" value="0">
                    <input type="hidden" name="coupon_code" id="couponCodeHidden" value="">

                    <div class="form-group">
                        <label for="customerFullname">Họ tên người nhận *</label>
                        <input type="text" name="fullname" id="customerFullname" autocomplete="name" required placeholder="Tên người nhận">
                    </div>

                    <div class="form-group">
                        <label for="customerPhone">Số điện thoại *</label>
                        <input type="tel" name="phone" id="customerPhone" autocomplete="tel" inputmode="tel" oninput="updateVietQRCode()" required placeholder="Số điện thoại liên hệ">
                    </div>

                    <div class="form-group">
                        <label>Hình thức giao hàng</label>
                        <input type="hidden" name="carrier" id="carrierSelect" value="ghn">
                        
                        <div class="carrier-cards-grid">
                            <button type="button" class="carrier-card active" data-carrier="ghn" aria-pressed="true" onclick="selectCarrier('ghn')">
                                <span class="carrier-card-top">
                                    <span class="carrier-badge-tag">NHANH</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </span>
                                <span class="carrier-name-title">Giao Hàng Nhanh (GHN)</span>
                                <span class="carrier-sub-desc">Ước tính theo địa chỉ nhận hàng</span>
                                <span class="carrier-fee-preview" id="feePreview_ghn">Chưa tính</span>
                            </button>

                            <button type="button" class="carrier-card" data-carrier="ghtk" aria-pressed="false" onclick="selectCarrier('ghtk')">
                                <span class="carrier-card-top">
                                    <span class="carrier-badge-tag">TIẾT KIỆM</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </span>
                                <span class="carrier-name-title">GHTK Tiết Kiệm</span>
                                <span class="carrier-sub-desc">Mức phí dự kiến thấp hơn</span>
                                <span class="carrier-fee-preview" id="feePreview_ghtk">Chưa tính</span>
                            </button>

                            <button type="button" class="carrier-card" data-carrier="viettel" aria-pressed="false" onclick="selectCarrier('viettel')">
                                <span class="carrier-card-top">
                                    <span class="carrier-badge-tag">TIÊU CHUẨN</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </span>
                                <span class="carrier-name-title">Viettel Post</span>
                                <span class="carrier-sub-desc">Ước tính theo địa chỉ nhận hàng</span>
                                <span class="carrier-fee-preview" id="feePreview_viettel">Chưa tính</span>
                            </button>

                            <button type="button" class="carrier-card" data-carrier="express" aria-pressed="false" onclick="selectCarrier('express')">
                                <span class="carrier-card-top">
                                    <span class="carrier-badge-tag">HỎA TỐC</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </span>
                                <span class="carrier-name-title">Hỏa tốc</span>
                                <span class="carrier-sub-desc">Có phụ phí theo lựa chọn này</span>
                                <span class="carrier-fee-preview" id="feePreview_express">Chưa tính</span>
                            </button>
                        </div>
                    </div>

                    <!-- Box hiển thị trạng thái API Giao Hàng Linh Hoạt -->
                    <div class="shipping-detail-box" id="shippingStatusBox">
                        <div class="s-detail-header">
                            <span class="s-carrier-brand" id="carrierNameText">Giao Hàng Nhanh (GHN Express)</span>
                            <span class="s-service-tag" id="carrierServiceTag">Chuyển Phát Nhanh Tiêu Chuẩn</span>
                        </div>
                        <div class="s-delivery-estimate">
                            <span>Thời gian ước tính:</span>
                            <b id="deliveryTimeText">Chưa có địa chỉ nhận hàng</b>
                        </div>
                        <p class="shipping-quote-feedback" id="shippingQuoteFeedback" role="status" aria-live="polite">
                            Nhập địa chỉ nhận hàng để xem ước tính phí và thời gian giao.
                        </p>
                        <p class="s-perks-list" id="carrierPerksList">Phí và thời gian giao hàng chỉ mang tính ước tính.</p>
                    </div>

                    <div class="form-group" style="margin-top:15px;">
                        <label for="customerAddress">Địa chỉ nhận hàng (*):</label>
                        <input type="text" name="address" id="customerAddress" autocomplete="street-address" required placeholder="Số nhà, đường, phường/xã, quận/huyện, tỉnh/thành">
                    </div>

                    <!-- BẢN ĐỒ GOOGLE MAPS & TUYẾN ĐƯỜNG VẬN CHUYỂN -->
                    <div class="map-route-wrapper" id="mapRouteWrapper" hidden>
                        <div id="shippingMap"></div>
                        <div class="route-info-card">
                            <div>
                                <div class="route-stat">
                                    <?= get_icon('package', '', 15) ?>
                                    <span>Điểm gửi: <b><?= htmlspecialchars($SHOP_FIXED_ADDRESS) ?></b></span>
                                </div>
                                <div class="route-stat" style="margin-top:4px;">
                                    <?= get_icon('truck', '', 15) ?>
                                    <span>Điểm nhận: <b id="routeDestText">Chưa nhập địa chỉ</b></span>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div class="route-stat" style="justify-content: flex-end;">
                                    <span>Khoảng cách:</span>
                                    <span class="route-stat-val" id="routeDistanceKm">—</span>
                                </div>
                                <div class="shop-fixed-tag" id="routeDurationText">Nhập địa chỉ để ước tính lộ trình</div>
                                <div class="route-method-badge" id="routeMethodBadge">Lộ trình ước tính</div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Voucher và mã giảm giá</label>
                        <div class="checkout-voucher-picker">
                            <div class="checkout-voucher-copy">
                                <strong>Chọn ưu đãi cho đơn hàng</strong>
                                <p id="couponMsg" class="coupon-msg" role="status" aria-live="polite">Xem các mã hiện có và điều kiện áp dụng.</p>
                            </div>
                            <button type="button" class="btn-open-vault-pill" onclick="openVoucherVaultModal()" aria-haspopup="dialog" aria-controls="voucherVaultOverlay">
                                <?= get_icon('ticket', '', 15) ?>
                                <span>Chọn voucher</span>
                            </button>
                        </div>
                        <div class="manual-coupon-entry">
                            <label for="couponCodeInput">Hoặc nhập mã</label>
                            <div class="coupon-box">
                                <input type="text" id="couponCodeInput" placeholder="Nhập mã giảm giá">
                                <button type="button" class="btn-coupon" onclick="applyCoupon()">Áp dụng</button>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Phương thức thanh toán (*):</label>
                        <div class="payment-method-options">
                            <label class="payment-option-card active" id="payOptCOD">
                                <input type="radio" name="payment_method" value="Thanh toán khi nhận hàng (COD)" checked onchange="togglePaymentMethod('COD')">
                                <div class="pay-card-content">
                                    <span class="pay-card-icon">COD</span>
                                    <div>
                                        <div class="pay-card-title">Thanh toán khi nhận hàng (COD)</div>
                                        <div class="pay-card-desc">Thanh toán khi nhận kiện hàng</div>
                                    </div>
                                </div>
                            </label>

                            <label class="payment-option-card" id="payOptBank">
                                <input type="radio" name="payment_method" value="Chuyển khoản ngân hàng" onchange="togglePaymentMethod('BANK')">
                                <div class="pay-card-content">
                                    <span class="pay-card-icon">QR</span>
                                    <div>
                                        <div class="pay-card-title">Chuyển khoản qua VietQR</div>
                                        <div class="pay-card-desc">Quét mã để điền thông tin chuyển khoản</div>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- KHUNG HIỂN THỊ MÃ QR NGÂN HÀNG (VIETQR BOX) -->
                    <div class="bank-qr-box" id="bankQRSection" style="display: none;">
                        <div class="qr-box-header">
                            <div class="qr-box-title">
                                <span>Thanh toán qua VietQR</span>
                            </div>
                            <span class="qr-badge-live">Thông tin chuyển khoản cập nhật theo đơn</span>
                        </div>

                        <div class="qr-box-body">
                            <div class="qr-image-wrapper">
                                <img id="vietQrImg" src="" alt="Mã VietQR Thanh Toán" class="qr-image">
                                <div class="qr-scan-guide">Mở ứng dụng ngân hàng và quét mã QR</div>
                            </div>

                            <div class="bank-info-details">
                                <div class="bank-info-row">
                                    <span class="b-label">Ngân hàng:</span>
                                    <span class="b-val"><?= htmlspecialchars($BANK_NAME) ?></span>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Số tài khoản:</span>
                                    <div class="b-val-copy">
                                        <b id="qrBankAcc"><?= htmlspecialchars($BANK_ACCOUNT) ?></b>
                                        <button type="button" class="btn-copy-chip" onclick="copyText('<?= htmlspecialchars($BANK_ACCOUNT) ?>', 'Số tài khoản')"><?= get_icon('copy', '', 13) ?><span>Sao chép</span></button>
                                    </div>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Chủ tài khoản:</span>
                                    <span class="b-val"><?= htmlspecialchars($BANK_HOLDER) ?></span>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Số tiền cần chuyển:</span>
                                    <div class="b-val-copy">
                                        <b id="qrAmountDisplay">0 VNĐ</b>
                                        <button type="button" class="btn-copy-chip" onclick="copyCurrentAmount()"><?= get_icon('copy', '', 13) ?><span>Sao chép</span></button>
                                    </div>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Nội dung chuyển khoản:</span>
                                    <div class="b-val-copy">
                                        <b id="qrContentDisplay">THANHTOAN OUTFIT</b>
                                        <button type="button" class="btn-copy-chip" onclick="copyCurrentContent()"><?= get_icon('copy', '', 13) ?><span>Sao chép</span></button>
                                    </div>
                                </div>

                                <div class="qr-note-box">
                                    <b>Lưu ý:</b> Kiểm tra số tiền và nội dung chuyển khoản trước khi xác nhận đặt hàng.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bảng tóm tắt thanh toán -->
                    <div class="bill-summary">
                        <div class="bill-row">
                            <span>Tổng tiền hàng:</span>
                            <span><b><?= number_format($product_total, 0, ',', '.') ?> VNĐ</b></span>
                        </div>
                        <div class="bill-row">
                            <span>Phí vận chuyển:</span>
                            <span id="shippingDisplay">Nhập địa chỉ để tính</span>
                        </div>
                        <div class="bill-row discount-row" id="discountRow">
                            <span>Giảm giá Voucher:</span>
                            <span id="discountDisplay">-0 VNĐ</span>
                        </div>
                        <div class="bill-row total">
                            <span>Tổng thanh toán:</span>
                            <span id="finalTotalDisplay"><?= number_format($product_total, 0, ',', '.') ?> VNĐ</span>
                        </div>
                    </div>

                    <button type="submit" name="checkout" class="btn-checkout">Xác nhận đặt hàng</button>
                </form>
            </div>
        </div>

    <?php endif; ?>
</main>

<script src="cart.js"></script>
<script>
    const baseProductTotal = <?= isset($product_total) ? $product_total : 0 ?>;
    const SHOP_ADDRESS = <?= json_encode($SHOP_FIXED_ADDRESS) ?>;
    const SHOP_LAT = <?= floatval($SHOP_LAT) ?>;
    const SHOP_LNG = <?= floatval($SHOP_LNG) ?>;
    const GOOGLE_API_KEY = <?= json_encode($GOOGLE_MAPS_API_KEY) ?>;

    const BANK_ID = <?= json_encode($BANK_ID) ?>;
    const BANK_NAME = <?= json_encode($BANK_NAME) ?>;
    const BANK_ACCOUNT = <?= json_encode($BANK_ACCOUNT) ?>;
    const BANK_HOLDER = <?= json_encode($BANK_HOLDER) ?>;

    let currentShippingFee = 0;
    let currentDiscount = 0;
    let currentDistanceKm = 0;
    let shippingQuoteReady = false;
    let shippingQuoteRequestId = 0;
    let map = null;
    let directionsService = null;
    let directionsRenderer = null;
    let autocomplete = null;
    let routeCalcTimer = null;

    // --- 1. KHỞI TẠO BẢN ĐỒ GOOGLE MAPS & TÍNH TUYẾN ĐƯỜNG ---
    function initGoogleMap() {
        const mapEl = document.getElementById('shippingMap');
        if (!mapEl) return;

        try {
            const shopPos = { lat: SHOP_LAT, lng: SHOP_LNG };
            map = new google.maps.Map(mapEl, {
                center: shopPos,
                zoom: 12,
                mapTypeControl: false,
                streetViewControl: false,
                styles: [
                    { featureType: "poi", elementType: "labels", stylers: [{ visibility: "off" }] }
                ]
            });

            directionsService = new google.maps.DirectionsService();
            directionsRenderer = new google.maps.DirectionsRenderer({
                map: map,
                suppressMarkers: false,
                polylineOptions: {
                    strokeColor: '#2563eb',
                    strokeWeight: 5,
                    strokeOpacity: 0.85
                }
            });

            // Gợi ý địa chỉ tự động bằng Google Places Autocomplete
            const addrInput = document.getElementById('customerAddress');
            if (addrInput && google.maps.places) {
                autocomplete = new google.maps.places.Autocomplete(addrInput, {
                    componentRestrictions: { country: 'vn' },
                    fields: ['formatted_address', 'geometry', 'name']
                });

                autocomplete.addListener('place_changed', function() {
                    const place = autocomplete.getPlace();
                    const dest = (place && place.formatted_address) ? place.formatted_address : addrInput.value;
                    calculateMapRoute(dest);
                });
            }

            // Tính tuyến đường ban đầu
            const initialAddr = addrInput ? addrInput.value.trim() : SHOP_ADDRESS;
            calculateMapRoute(initialAddr);

        } catch (e) {
            console.warn('Lỗi khởi tạo Google Maps:', e);
            initFallbackMap();
        }
    }

    function handleGoogleMapsError() {
        console.warn('Không thể kết nối Google Maps API (hoặc chưa cấu hình Key), tự động kích hoạt chế độ tính đường bộ chính xác.');
        initFallbackMap();
    }

    function setShippingQuoteFeedback(state, message) {
        const feedback = document.getElementById('shippingQuoteFeedback');
        if (feedback) {
            feedback.dataset.state = state;
            feedback.textContent = message;
        }
    }

    function calculateMapRoute(destAddress) {
        const address = (destAddress || '').trim();
        const mapWrapper = document.getElementById('mapRouteWrapper');
        const destTextEl = document.getElementById('routeDestText');

        if (address.length < 5) {
            shippingQuoteRequestId += 1;
            shippingQuoteReady = false;
            currentDistanceKm = 0;
            currentShippingFee = 0;
            document.getElementById('shippingFeeInput').value = '0';
            document.getElementById('shippingDisplay').textContent = 'Nhập địa chỉ để tính';
            document.getElementById('deliveryTimeText').textContent = 'Chưa có địa chỉ nhận hàng';
            document.getElementById('routeDistanceKm').textContent = '—';
            document.getElementById('routeDurationText').textContent = 'Nhập địa chỉ để ước tính lộ trình';
            if (destTextEl) destTextEl.textContent = 'Chưa nhập địa chỉ';
            if (mapWrapper) mapWrapper.hidden = true;
            setShippingQuoteFeedback('idle', 'Nhập địa chỉ nhận hàng để xem ước tính phí và thời gian giao.');
            ['ghn', 'ghtk', 'viettel', 'express'].forEach(code => {
                const feeEl = document.getElementById('feePreview_' + code);
                if (feeEl) feeEl.textContent = 'Chưa tính';
            });
            recalcFinalTotal();
            return;
        }

        const requestId = ++shippingQuoteRequestId;
        shippingQuoteReady = false;
        currentShippingFee = 0;
        document.getElementById('shippingFeeInput').value = '0';
        document.getElementById('shippingDisplay').textContent = 'Đang tính...';
        document.getElementById('routeDistanceKm').textContent = '—';
        if (mapWrapper) mapWrapper.hidden = false;
        if (destTextEl) destTextEl.textContent = address;
        setShippingQuoteFeedback('loading', 'Đang ước tính phí và thời gian giao hàng…');
        recalcFinalTotal();
        if (map && window.google && google.maps) google.maps.event.trigger(map, 'resize');

        // Nếu Google Maps Directions Service có sẵn trên client
        if (directionsService && directionsRenderer) {
            directionsService.route({
                origin: SHOP_ADDRESS,
                destination: address,
                travelMode: google.maps.TravelMode.DRIVING
            }, function(result, status) {
                if (requestId !== shippingQuoteRequestId) return;
                if (status === google.maps.DirectionsStatus.OK) {
                    directionsRenderer.setDirections(result);
                    const leg = result.routes[0].legs[0];
                    const distKm = parseFloat((leg.distance.value / 1000).toFixed(1));
                    const durText = leg.duration.text;

                    currentDistanceKm = distKm;
                    document.getElementById('routeDistanceKm').innerText = distKm + ' km';
                    document.getElementById('routeDurationText').innerText = 'Thời gian di chuyển: ' + durText;
                    
                    const methodBadge = document.getElementById('routeMethodBadge');
                    if (methodBadge) methodBadge.textContent = 'Tuyến đường ước tính từ Google Maps';

                    applyDistanceShippingFee(distKm, requestId);
                } else {
                    fetchRoadDistanceAPI(address, requestId);
                }
            });
        } else {
            fetchRoadDistanceAPI(address, requestId);
        }
    }

    const CARRIER_METADATA = {
        ghn: {
            name: 'Giao Hàng Nhanh (GHN Express)',
            serviceTag: 'Ước tính theo địa chỉ'
        },
        ghtk: {
            name: 'Giao Hàng Tiết Kiệm (GHTK)',
            serviceTag: 'Ước tính theo địa chỉ'
        },
        viettel: {
            name: 'Bưu Chính Viettel (Viettel Post)',
            serviceTag: 'Ước tính theo địa chỉ'
        },
        express: {
            name: 'Giao hàng hỏa tốc',
            serviceTag: 'Ước tính theo địa chỉ'
        }
    };

    function selectCarrier(carrierCode) {
        const hiddenInput = document.getElementById('carrierSelect');
        if (hiddenInput) hiddenInput.value = carrierCode;

        document.querySelectorAll('.carrier-card').forEach(card => {
            const selected = card.getAttribute('data-carrier') === carrierCode;
            card.classList.toggle('active', selected);
            card.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        updateCarrierDetailBox(carrierCode);
        const address = document.getElementById('customerAddress');
        if (currentDistanceKm > 0) {
            applyDistanceShippingFee(currentDistanceKm);
        } else {
            calculateMapRoute(address ? address.value : '');
        }
    }

    function updateCarrierDetailBox(carrierCode) {
        const meta = CARRIER_METADATA[carrierCode] || CARRIER_METADATA.ghn;
        const nameEl = document.getElementById('carrierNameText');
        const tagEl = document.getElementById('carrierServiceTag');
        if (nameEl) nameEl.textContent = meta.name;
        if (tagEl) tagEl.textContent = meta.serviceTag;
    }

    // Cập nhật giá cước dự tính trên cả 4 thẻ đơn vị
    function updateCarrierFeePreviews(baseFee, isFreeship) {
        const ghnFee = isFreeship ? 0 : baseFee;
        const ghtkFee = isFreeship ? 0 : Math.max(15000, baseFee - 2000);
        const viettelFee = isFreeship ? 0 : baseFee;
        const expressFee = isFreeship ? 25000 : baseFee + 25000;

        const formatFee = (f) => f === 0 ? '0 VNĐ · Miễn phí' : f.toLocaleString('vi-VN') + ' VNĐ';

        const ghnEl = document.getElementById('feePreview_ghn');
        if (ghnEl) ghnEl.textContent = formatFee(ghnFee);

        const ghtkEl = document.getElementById('feePreview_ghtk');
        if (ghtkEl) ghtkEl.textContent = formatFee(ghtkFee);

        const viettelEl = document.getElementById('feePreview_viettel');
        if (viettelEl) viettelEl.textContent = formatFee(viettelFee);

        const expressEl = document.getElementById('feePreview_express');
        if (expressEl) expressEl.textContent = formatFee(expressFee);
    }

    function getBaseFeeForDistance(distanceKm) {
        if (distanceKm <= 5) return 15000;
        if (distanceKm <= 15) return 22000;
        if (distanceKm <= 35) return 28000;
        if (distanceKm <= 100) return 32000;
        if (distanceKm <= 300) return 35000;
        return Math.min(45000, Math.round(35000 + (distanceKm - 300) * 15));
    }

    function fetchRoadDistanceAPI(destAddress, requestId) {
        const address = (destAddress || '').trim();
        if (address.length < 5) return;

        const carrier = document.getElementById('carrierSelect') ? document.getElementById('carrierSelect').value : 'ghn';
        const destTextEl = document.getElementById('routeDestText');
        if (destTextEl) destTextEl.textContent = address;

        const durEl = document.getElementById('routeDurationText');
        if (durEl) durEl.textContent = 'Đang ước tính lộ trình...';

        const formData = new FormData();
        formData.append('address', address);
        formData.append('carrier', carrier);
        formData.append('total_amount', baseProductTotal);

        fetch('api/shipping.php?action=calculate_route', {
            method: 'POST',
            body: formData
        })
        .then(res => {
            if (!res.ok) throw new Error('Shipping estimate request failed');
            return res.json();
        })
        .then(data => {
            if (requestId !== shippingQuoteRequestId) return;
            if (data.status !== 'success') {
                document.getElementById('shippingDisplay').textContent = 'Chưa tính được';
                setShippingQuoteFeedback('error', data.message || 'Chưa thể ước tính phí. Hãy kiểm tra địa chỉ và thử lại.');
                return;
            }

            currentDistanceKm = Number(data.distance_km) || 0;
            document.getElementById('routeDistanceKm').textContent = data.distance_km + ' km';
            if (durEl) durEl.textContent = 'Thời gian di chuyển ước tính: ' + data.duration_text;

            const methodBadge = document.getElementById('routeMethodBadge');
            if (methodBadge) methodBadge.textContent = data.calculation_method || 'Lộ trình ước tính';

            currentShippingFee = Number(data.shipping_fee) || 0;
            document.getElementById('shippingFeeInput').value = currentShippingFee;
            document.getElementById('shippingDisplay').textContent = data.is_freeship
                ? '0 VNĐ · Miễn phí giao hàng'
                : data.shipping_fee_text;
            document.getElementById('deliveryTimeText').textContent = data.estimated_time;

            updateCarrierFeePreviews(getBaseFeeForDistance(currentDistanceKm), data.is_freeship);
            shippingQuoteReady = true;
            setShippingQuoteFeedback('success', 'Đã tính phí theo địa chỉ. Thời gian giao hàng là ước tính.');
            recalcFinalTotal();
        })
        .catch(err => {
            console.error('Lỗi tính đường bộ qua API:', err);
            if (requestId === shippingQuoteRequestId) {
                document.getElementById('shippingDisplay').textContent = 'Chưa tính được';
                setShippingQuoteFeedback('error', 'Chưa thể ước tính phí giao hàng. Kiểm tra địa chỉ và thử lại.');
            }
        });
    }

    function applyDistanceShippingFee(distKm, requestId) {
        if (requestId === undefined) {
            requestId = ++shippingQuoteRequestId;
        }
        shippingQuoteReady = false;
        currentShippingFee = 0;
        document.getElementById('shippingFeeInput').value = '0';
        document.getElementById('shippingDisplay').textContent = 'Đang tính...';
        recalcFinalTotal();
        setShippingQuoteFeedback('loading', 'Đang cập nhật phí theo hình thức giao hàng đã chọn…');
        const carrier = document.getElementById('carrierSelect') ? document.getElementById('carrierSelect').value : 'ghn';
        const formData = new FormData();
        formData.append('distance_km', distKm);
        formData.append('carrier', carrier);
        formData.append('total_amount', baseProductTotal);

        fetch('api/shipping.php?action=calculate_by_distance', {
            method: 'POST',
            body: formData
        })
        .then(res => {
            if (!res.ok) throw new Error('Shipping fee request failed');
            return res.json();
        })
        .then(data => {
            if (requestId !== shippingQuoteRequestId) return;
            if (data.status !== 'success') {
                document.getElementById('shippingDisplay').textContent = 'Chưa tính được';
                setShippingQuoteFeedback('error', data.message || 'Chưa thể cập nhật phí giao hàng. Hãy thử lại.');
                return;
            }

            currentShippingFee = Number(data.shipping_fee) || 0;
            document.getElementById('shippingFeeInput').value = currentShippingFee;
            document.getElementById('shippingDisplay').textContent = data.is_freeship
                ? '0 VNĐ · Miễn phí giao hàng'
                : data.shipping_fee_text;
            document.getElementById('deliveryTimeText').textContent = data.estimated_time;
            updateCarrierFeePreviews(getBaseFeeForDistance(distKm), data.is_freeship);
            shippingQuoteReady = true;
            setShippingQuoteFeedback('success', 'Đã cập nhật ước tính cho hình thức giao hàng đã chọn.');
            recalcFinalTotal();
        })
        .catch(err => {
            console.error('Lỗi tính phí theo khoảng cách:', err);
            if (requestId === shippingQuoteRequestId) {
                document.getElementById('shippingDisplay').textContent = 'Chưa tính được';
                setShippingQuoteFeedback('error', 'Chưa thể cập nhật phí giao hàng. Hãy thử lại.');
            }
        });
    }

    function initFallbackMap() {
        const mapEl = document.getElementById('shippingMap');
        if (mapEl && !mapEl.hasChildNodes()) {
            mapEl.innerHTML = `
                <div class="route-map-fallback">
                    <span class="route-map-point">Điểm gửi</span>
                    <span class="route-map-connector" aria-hidden="true"></span>
                    <span class="route-map-point">Điểm nhận</span>
                    <p>Hiển thị lộ trình ước tính dựa trên địa chỉ đã nhập.</p>
                </div>`;
        }
        const addrInput = document.getElementById('customerAddress');
        if (addrInput && addrInput.value.trim().length >= 5) {
            calculateMapRoute(addrInput.value);
        }
    }

    // --- ÁP DỤNG MÃ GIẢM GIÁ ---
    function applyCoupon() {
        const code = document.getElementById('couponCodeInput').value.trim();
        const msgEl = document.getElementById('couponMsg');

        if (!code) {
            msgEl.dataset.state = 'error';
            msgEl.textContent = 'Nhập mã giảm giá để tiếp tục.';
            return;
        }

        const formData = new FormData();
        formData.append('code', code);
        formData.append('total_amount', baseProductTotal);

        fetch('api/coupon.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                currentDiscount = data.discount;
                document.getElementById('discountInput').value = currentDiscount;
                document.getElementById('couponCodeHidden').value = data.code;
                document.getElementById('discountDisplay').innerText = '-' + data.discount_text;
                document.getElementById('discountRow').style.display = 'flex';
                msgEl.dataset.state = 'success';
                const description = String(data.description || '').replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '').trim();
                msgEl.textContent = 'Đã áp dụng mã ' + data.code + ': ' + description;
                if (typeof showToast === 'function') {
                    showToast('Đã áp dụng mã ' + data.code + ' (-' + data.discount_text + ')', 'success');
                }
                recalcFinalTotal();
            } else {
                currentDiscount = 0;
                document.getElementById('discountInput').value = 0;
                document.getElementById('couponCodeHidden').value = '';
                document.getElementById('discountRow').style.display = 'none';
                recalcFinalTotal();
                msgEl.dataset.state = 'error';
                const message = String(data.message || 'Mã giảm giá không thể áp dụng.').replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '').trim();
                msgEl.textContent = message;
                if (typeof showToast === 'function') {
                    showToast(message, 'error');
                }
            }
        })
        .catch(err => {
            console.error('Lỗi áp dụng mã giảm giá:', err);
            currentDiscount = 0;
            document.getElementById('discountInput').value = 0;
            document.getElementById('couponCodeHidden').value = '';
            document.getElementById('discountRow').style.display = 'none';
            recalcFinalTotal();
            msgEl.dataset.state = 'error';
            msgEl.textContent = 'Không thể kết nối để kiểm tra mã giảm giá. Vui lòng thử lại.';
        });
    }

    function recalcFinalTotal() {
        const grandTotal = Math.max(0, baseProductTotal + currentShippingFee - currentDiscount);
        const finalEl = document.getElementById('finalTotalDisplay');
        if (finalEl) finalEl.innerText = grandTotal.toLocaleString('vi-VN') + ' VNĐ';
        updateVietQRCode();
    }

    // --- 4. XỬ LÝ THANH TOÁN MÃ VIETQR NGÂN HÀNG ---
    function togglePaymentMethod(method) {
        const qrSection = document.getElementById('bankQRSection');
        const optCOD = document.getElementById('payOptCOD');
        const optBank = document.getElementById('payOptBank');

        if (method === 'BANK') {
            if (optBank) optBank.classList.add('active');
            if (optCOD) optCOD.classList.remove('active');
            if (qrSection) {
                qrSection.style.display = 'block';
                updateVietQRCode();
            }
        } else {
            if (optCOD) optCOD.classList.add('active');
            if (optBank) optBank.classList.remove('active');
            if (qrSection) qrSection.style.display = 'none';
        }
    }

    function updateVietQRCode() {
        const grandTotal = Math.max(0, baseProductTotal + currentShippingFee - currentDiscount);
        const phoneInput = document.getElementById('customerPhone');
        const rawPhone = phoneInput ? phoneInput.value.trim() : '';
        const cleanPhone = rawPhone.replace(/[^0-9]/g, '') || 'OUTFIT';
        const transferNote = 'THANHTOAN ' + cleanPhone;

        const qrImg = document.getElementById('vietQrImg');
        const amountDisplay = document.getElementById('qrAmountDisplay');
        const contentDisplay = document.getElementById('qrContentDisplay');

        if (amountDisplay) amountDisplay.innerText = grandTotal.toLocaleString('vi-VN') + ' VNĐ';
        if (contentDisplay) contentDisplay.innerText = transferNote;

        if (qrImg) {
            // Sử dụng chuẩn VietQR API tự sinh mã QR chuẩn Napas247 của tất cả các ngân hàng
            const qrUrl = `https://img.vietqr.io/image/${BANK_ID}-${BANK_ACCOUNT}-compact2.png?amount=${grandTotal}&addInfo=${encodeURIComponent(transferNote)}&accountName=${encodeURIComponent(BANK_HOLDER)}`;
            qrImg.src = qrUrl;
        }
    }

    function copyText(str, label = 'Nội dung') {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(str).then(() => {
                if (typeof showToast === 'function') {
                    showToast('Đã sao chép ' + label + ': ' + str, 'success');
                } else {
                    alert('Đã sao chép: ' + str);
                }
            }).catch(() => {
                fallbackCopy(str, label);
            });
        } else {
            fallbackCopy(str, label);
        }
    }

    function fallbackCopy(str, label) {
        const el = document.createElement('textarea');
        el.value = str;
        document.body.appendChild(el);
        el.select();
        document.execCommand('copy');
        document.body.removeChild(el);
        if (typeof showToast === 'function') {
            showToast('Đã sao chép ' + label + ': ' + str, 'success');
        } else {
            alert('Đã sao chép: ' + str);
        }
    }

    function copyCurrentAmount() {
        const grandTotal = Math.max(0, baseProductTotal + currentShippingFee - currentDiscount);
        copyText(String(grandTotal), 'Số tiền chuyển khoản');
    }

    function copyCurrentContent() {
        const contentEl = document.getElementById('qrContentDisplay');
        const text = contentEl ? contentEl.innerText : 'THANHTOAN OUTFIT';
        copyText(text, 'Nội dung chuyển khoản');
    }

    // --- 4. GẮN SỰ KIỆN TỰ ĐỘNG ---
    document.addEventListener('DOMContentLoaded', () => {
        const addrInput = document.getElementById('customerAddress');
        if (addrInput) {
            addrInput.addEventListener('blur', function() {
                clearTimeout(routeCalcTimer);
                calculateMapRoute(this.value);
            });
            addrInput.addEventListener('input', function() {
                shippingQuoteRequestId += 1;
                shippingQuoteReady = false;
                currentDistanceKm = 0;
                clearTimeout(routeCalcTimer);
                if (this.value.trim().length < 5) {
                    calculateMapRoute(this.value);
                    return;
                }
                currentShippingFee = 0;
                document.getElementById('shippingFeeInput').value = '0';
                document.getElementById('shippingDisplay').textContent = 'Đang tính...';
                recalcFinalTotal();
                setShippingQuoteFeedback('loading', 'Đang chờ hoàn tất địa chỉ để tính phí giao hàng…');
                routeCalcTimer = setTimeout(() => {
                    calculateMapRoute(addrInput.value);
                }, 600);
            });
        }

        const checkoutForm = document.getElementById('checkoutForm');
        if (checkoutForm) {
            checkoutForm.addEventListener('submit', event => {
                if (!shippingQuoteReady) {
                    event.preventDefault();
                    setShippingQuoteFeedback(
                        'error',
                        addrInput && addrInput.value.trim().length >= 5
                            ? 'Vui lòng đợi hệ thống tính xong phí giao hàng trước khi đặt đơn.'
                            : 'Nhập địa chỉ nhận hàng đầy đủ để tính phí giao hàng.'
                    );
                    if (addrInput && !addrInput.value.trim()) addrInput.focus();
                }
            });
        }

        // Tự động nhận diện và áp dụng voucher khi có link (?coupon=CODE)
        const urlParams = new URLSearchParams(window.location.search);
        const couponFromUrl = urlParams.get('coupon');
        if (couponFromUrl) {
            const input = document.getElementById('couponCodeInput');
            if (input) {
                input.value = couponFromUrl.toUpperCase();
                setTimeout(() => {
                    applyCoupon();
                }, 350);
            }
        }
    });
</script>

<?php if (!empty($GOOGLE_MAPS_API_KEY)): ?>
<script src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars($GOOGLE_MAPS_API_KEY) ?>&libraries=places,geometry&callback=initGoogleMap" async defer onerror="handleGoogleMapsError()"></script>
<?php else: ?>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        initFallbackMap();
    });
</script>
<?php endif; ?>

<?php require_once 'inc/voucher-modal.php'; ?>
<?php require_once 'inc/consultation-chat.php'; ?>
</body>
</html>