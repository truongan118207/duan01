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
foreach ($_SESSION['cart'] as $item) {
    $product_total += $item['price'] * $item['quantity'];
    $total_items += $item['quantity'];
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
        $shipping_fee = floatval($_POST['shipping_fee'] ?? 20000);
        $discount     = floatval($_POST['discount_applied'] ?? 0);

        if ($fullname === '' || $phone === '' || $address === '') {
            $error_checkout = "Vui lòng điền đầy đủ họ tên, số điện thoại và địa chỉ nhận hàng!";
        } else {
            try {
                $conn->begin_transaction();

                // Gom số lượng theo từng sản phẩm để không khóa/khấu trừ hai lần sai.
                $cart_by_product = [];
                foreach ($_SESSION['cart'] as $item) {
                    $p_id = intval($item['id']);
                    $p_qty = intval($item['quantity']);
                    if ($p_id <= 0 || $p_qty <= 0) {
                        throw new Exception("Giỏ hàng có sản phẩm không hợp lệ.");
                    }
                    if (!isset($cart_by_product[$p_id])) {
                        $cart_by_product[$p_id] = ['quantity' => 0, 'items' => []];
                    }
                    $cart_by_product[$p_id]['quantity'] += $p_qty;
                    $cart_by_product[$p_id]['items'][] = $item;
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

                $total_amount = max(0, $server_product_total + $shipping_fee - $discount);
                $stmt = $conn->prepare("INSERT INTO orders (fullname, phone, address, payment_method, shipping_fee, total_amount, status) VALUES (?, ?, ?, ?, ?, ?, 'Chờ xác nhận')");
                $stmt->bind_param("ssssdd", $fullname, $phone, $address, $payment, $shipping_fee, $total_amount);
                if (!$stmt->execute()) {
                    throw new Exception("Có lỗi xảy ra khi tạo đơn hàng.");
                }
                $order_id = $conn->insert_id;
                $stmt->close();

                $detail_stmt = $conn->prepare("INSERT INTO order_details (order_id, product_name, price, quantity, size, color, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");
                foreach ($_SESSION['cart'] as $item) {
                    $p_id = intval($item['id']);
                    $p_qty = intval($item['quantity']);
                    $p_name = $locked_products[$p_id]['name'];
                    $p_price = floatval($locked_products[$p_id]['price']);
                    $p_size = trim($item['size'] ?? 'M');
                    $p_color = trim($item['color'] ?? 'Mặc định');
                    $subtotal = $p_price * $p_qty;

                    $detail_stmt->bind_param("isdissd", $order_id, $p_name, $p_price, $p_qty, $p_size, $p_color, $subtotal);
                    if (!$detail_stmt->execute()) {
                        throw new Exception("Có lỗi xảy ra khi lưu chi tiết đơn hàng.");
                    }
                }
                $detail_stmt->close();

                $conn->commit();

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
    <link rel="stylesheet" href="style.css">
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
</head>
<body>

<!-- Header -->
<div class="header">
    <a href="index.php" class="logo">👕 Thời Trang Online</a>
    <div class="header-right">
        <a href="order_tracking.php" style="color: var(--text-color); text-decoration: none; font-size: 14px; font-weight: 600;">🔍 Tra cứu đơn hàng</a>
        <a href="index.php" style="color: var(--text-color); text-decoration: none; font-weight: 600;">← Tiếp tục mua sắm</a>
    </div>
</div>

<!-- Navbar -->
<div class="navbar">
    <a href="index.php">Trang Chủ</a>
    <a href="order_tracking.php">Tra Cứu Đơn Hàng</a>
    <a href="consult.php">Đăng Ký Tư Vấn</a>
    <a href="contact.php">Liên Hệ</a>
</div>

<div class="cart-wrapper">
    <?php if ($success_order_id): ?>
        <div class="success-box">
            <div class="success-icon">🎉</div>
            <h2 style="color: #28a745; margin-bottom: 8px;">Đặt Hàng Thành Công!</h2>
            <p style="font-size: 16px;">Mã đơn hàng của bạn là: <b style="color: #2563eb;">#<?= $success_order_id ?></b></p>
            <p style="color: #666; margin: 8px 0 20px 0;">Phương thức thanh toán: <b><?= htmlspecialchars($success_order_payment) ?></b></p>

            <?php if (strpos($success_order_payment, 'ngân hàng') !== false || strpos($success_order_payment, 'Chuyển khoản') !== false): ?>
                <div class="success-qr-card">
                    <h3 style="color:#15803d; margin-top:0; font-size:16px;">📱 QUÉT MÃ VIETQR ĐỂ HOÀN TẤT THANH TOÁN</h3>
                    <p style="font-size:13px; color:#475569; margin: 4px 0 16px 0;">Mở ứng dụng ngân hàng bất kỳ để quét mã thanh toán cho đơn hàng <b>#<?= $success_order_id ?></b>:</p>
                    
                    <div style="display:flex; justify-content:center; align-items:center; flex-wrap:wrap; gap:20px;">
                        <div style="background:#fff; padding:10px; border-radius:12px; border:1.5px solid #86efac; box-shadow:0 4px 14px rgba(0,0,0,0.06);">
                            <img src="https://img.vietqr.io/image/<?= $BANK_ID ?>-<?= $BANK_ACCOUNT ?>-compact2.png?amount=<?= intval($success_order_total) ?>&addInfo=DH<?= $success_order_id ?>&accountName=<?= urlencode($BANK_HOLDER) ?>" 
                                 alt="Mã VietQR thanh toán đơn hàng #<?= $success_order_id ?>" 
                                 style="max-width:230px; height:auto; display:block; border-radius:8px;">
                            <div style="font-size:11px; color:#15803d; font-weight:700; margin-top:6px;">Quét qua mọi App Ngân Hàng</div>
                        </div>

                        <div style="text-align:left; max-width:320px; font-size:13.5px;">
                            <div style="margin-bottom:8px;">🏦 <b>Ngân hàng:</b> <?= htmlspecialchars($BANK_NAME) ?></div>
                            <div style="margin-bottom:8px;">💳 <b>Số tài khoản:</b> <span style="font-size:15px; font-weight:800; color:#2563eb;"><?= htmlspecialchars($BANK_ACCOUNT) ?></span> 
                                <button type="button" class="btn-copy-chip" onclick="copyText('<?= htmlspecialchars($BANK_ACCOUNT) ?>', 'Số tài khoản')">📋 Sao chép</button>
                            </div>
                            <div style="margin-bottom:8px;">👤 <b>Chủ tài khoản:</b> <?= htmlspecialchars($BANK_HOLDER) ?></div>
                            <div style="margin-bottom:8px;">💰 <b>Số tiền cần chuyển:</b> <span style="font-size:16px; font-weight:800; color:#e11d48;"><?= number_format($success_order_total, 0, ',', '.') ?> VNĐ</span></div>
                            <div style="margin-bottom:12px;">📝 <b>Nội dung chuyển khoản:</b> <span style="font-weight:800; color:#059669; background:#dcfce7; padding:2px 8px; border-radius:4px;">DH<?= $success_order_id ?></span> 
                                <button type="button" class="btn-copy-chip" onclick="copyText('DH<?= $success_order_id ?>', 'Nội dung chuyển khoản')">📋 Sao chép</button>
                            </div>
                            <div style="font-size:12px; color:#64748b; background:#fff; border:1px solid #e2e8f0; padding:8px 12px; border-radius:6px; line-height:1.4;">
                                ⚡ Sau khi chuyển khoản thành công, shop sẽ xác nhận và lập tức đóng gói giao hàng cho bạn!
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <p style="color: #666; margin: 15px 0 25px 0;">Cửa hàng sẽ liên hệ xác nhận và giao hàng thu tiền tận nơi cho bạn.</p>
            <?php endif; ?>

            <div style="display:flex; justify-content:center; gap:12px; margin-top:20px;">
                <a href="order_tracking.php?q=<?= $success_order_id ?>" class="btn" style="background:#0078d4; color:#fff; padding:10px 20px;">Theo Dõi Đơn Hàng</a>
                <a href="index.php" class="btn btn-buy" style="padding: 10px 20px;">Tiếp Tục Mua Sắm</a>
            </div>
        </div>
    <?php elseif (empty($_SESSION['cart'])): ?>
        <div class="empty-cart-view">
            <div style="font-size: 50px; margin-bottom: 15px;">🛒</div>
            <h3>Giỏ hàng của bạn đang trống!</h3>
            <p style="color: #666; margin: 10px 0 20px 0;">Hãy lựa chọn cho mình những bộ trang phục ưng ý nhất tại cửa hàng.</p>
            <a href="index.php" class="btn btn-buy" style="display:inline-block; padding: 10px 25px;">Khám Phá Sản Phẩm Ngay</a>
        </div>
    <?php else: ?>

        <?php if ($error_checkout): ?>
            <div style="background:#f8d7da; color:#721c24; padding:12px; border-radius:6px; margin-bottom:20px; font-weight:bold;">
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
                            <td>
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
                            <td><?= number_format($item['price'], 0, ',', '.') ?>đ</td>
                            <td>
                                <div class="qty-control">
                                    <a href="cart.php?action=update&key=<?= urlencode($k) ?>&change=-1" class="qty-btn">-</a>
                                    <span class="qty-val"><?= $item['quantity'] ?></span>
                                    <a href="cart.php?action=update&key=<?= urlencode($k) ?>&change=1" class="qty-btn">+</a>
                                </div>
                            </td>
                            <td style="font-weight:bold; color:#d9534f;"><?= number_format($line_total, 0, ',', '.') ?>đ</td>
                            <td>
                                <a href="cart.php?action=delete&key=<?= urlencode($k) ?>" class="btn-del-item" title="Xóa">✕</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Cột phải: Thông tin giao hàng & API Giao hàng & Voucher -->
            <div class="cart-box">
                <h3>Thông Tin Giao Hàng & Thanh Toán</h3>

                <form method="POST" id="checkoutForm">
                    <input type="hidden" name="shipping_fee" id="shippingFeeInput" value="20000">
                    <input type="hidden" name="discount_applied" id="discountInput" value="0">

                    <div class="form-group">
                        <label>Họ và tên người nhận (*):</label>
                        <input type="text" name="fullname" required placeholder="Ví dụ: Nguyễn Văn An">
                    </div>

                    <div class="form-group">
                        <label>Số điện thoại liên hệ (*):</label>
                        <input type="tel" name="phone" id="customerPhone" oninput="updateVietQRCode()" required placeholder="Ví dụ: 0988123456">
                    </div>

                    <!-- API GIAO HÀNG: Chọn Tỉnh/Thành & Đơn vị vận chuyển -->
                    <div class="form-group">
                        <label>Tỉnh / Thành phố nhận hàng (*):</label>
                        <select id="provinceSelect" onchange="onProvinceChange()">
                            <option value="HN" selected>Hà Nội (Giao trong 24h)</option>
                            <option value="HP">Hải Phòng</option>
                            <option value="BN">Bắc Ninh</option>
                            <option value="QN">Quảng Ninh</option>
                            <option value="DN">Đà Nẵng</option>
                            <option value="HUE">Thừa Thiên Huế</option>
                            <option value="HCM">TP. Hồ Chí Minh</option>
                            <option value="BD">Bình Dương</option>
                            <option value="DNI">Đồng Nai</option>
                            <option value="CT">Cần Thơ</option>
                            <option value="OTHER">Các Tỉnh/Thành Phố Khác</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label style="font-weight:700; color:var(--text-color);">Đơn vị vận chuyển linh hoạt:</label>
                        <input type="hidden" name="carrier" id="carrierSelect" value="ghn">
                        
                        <div class="carrier-cards-grid">
                            <div class="carrier-card active" data-carrier="ghn" onclick="selectCarrier('ghn')">
                                <div class="carrier-card-top">
                                    <span class="carrier-badge-tag">GIAO 24H</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </div>
                                <div>
                                    <div class="carrier-name-title">Giao Hàng Nhanh (GHN)</div>
                                    <div class="carrier-sub-desc">Mạng lưới bưu cục phủ khắp xã phường, giao nhanh trong ngày</div>
                                </div>
                                <div class="carrier-fee-preview" id="feePreview_ghn">Đang tính...</div>
                            </div>

                            <div class="carrier-card" data-carrier="ghtk" onclick="selectCarrier('ghtk')">
                                <div class="carrier-card-top">
                                    <span class="carrier-badge-tag">TIẾT KIỆM</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </div>
                                <div>
                                    <div class="carrier-name-title">GHTK Tiết Kiệm</div>
                                    <div class="carrier-sub-desc">Giao Hàng Tiết Kiệm tối ưu chi phí cho kiện hàng thời trang</div>
                                </div>
                                <div class="carrier-fee-preview" id="feePreview_ghtk">Đang tính...</div>
                            </div>

                            <div class="carrier-card" data-carrier="viettel" onclick="selectCarrier('viettel')">
                                <div class="carrier-card-top">
                                    <span class="carrier-badge-tag">AN TOÀN</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </div>
                                <div>
                                    <div class="carrier-name-title">Viettel Post</div>
                                    <div class="carrier-sub-desc">Bưu chính Viettel quân đội an toàn, bảo hiểm hàng hóa 100%</div>
                                </div>
                                <div class="carrier-fee-preview" id="feePreview_viettel">Đang tính...</div>
                            </div>

                            <div class="carrier-card" data-carrier="express" onclick="selectCarrier('express')">
                                <div class="carrier-card-top">
                                    <span class="carrier-badge-tag" style="background:#fee2e2; color:#ef4444;">1 - 3 GIỜ</span>
                                    <span class="carrier-radio-dot"><span class="carrier-radio-dot-inner"></span></span>
                                </div>
                                <div>
                                    <div class="carrier-name-title">Hỏa Tốc Giao Liền</div>
                                    <div class="carrier-sub-desc">Shipper giao ngay trong 1-3 giờ (nội thành & lân cận)</div>
                                </div>
                                <div class="carrier-fee-preview" id="feePreview_express">Đang tính...</div>
                            </div>
                        </div>
                    </div>

                    <!-- Box hiển thị trạng thái API Giao Hàng Linh Hoạt -->
                    <div class="shipping-detail-box" id="shippingStatusBox">
                        <div class="s-detail-header">
                            <span class="s-carrier-brand" id="carrierNameText">Giao Hàng Nhanh (GHN Express)</span>
                            <span class="s-service-tag" id="carrierServiceTag">Chuyển Phát Nhanh Tiêu Chuẩn</span>
                        </div>
                        <div class="s-delivery-estimate">
                            <span>Thời gian dự kiến:</span>
                            <b id="deliveryTimeText">Giao trong 24 giờ</b>
                        </div>
                        <div class="s-perks-list" id="carrierPerksList">
                            <div class="s-perk-item">✓ Cho phép kiểm tra hàng (Đồng kiểm) trước khi thanh toán</div>
                            <div class="s-perk-item">✓ Hỗ trợ đổi size tận nhà trong 7 ngày miễn phí</div>
                            <div class="s-perk-item">✓ Bưu tá liên hệ trước qua số điện thoại khi giao hàng</div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-top:15px;">
                        <label>Địa chỉ nhận hàng cụ thể (*):</label>
                        <textarea name="address" id="customerAddress" rows="2" required placeholder="Số nhà, tên đường, phường/xã, quận/huyện...">Số 14D Đồng Chầm, Sóc Sơn, Hà Nội</textarea>
                    </div>

                    <!-- BẢN ĐỒ GOOGLE MAPS & TUYẾN ĐƯỜNG VẬN CHUYỂN -->
                    <div class="map-route-wrapper" id="mapRouteWrapper">
                        <div id="shippingMap"></div>
                        <div class="route-info-card">
                            <div>
                                <div class="route-stat">
                                    <span>📍</span>
                                    <span>Kho xuất hàng: <b><?= htmlspecialchars($SHOP_FIXED_ADDRESS) ?></b></span>
                                </div>
                                <div class="route-stat" style="margin-top:4px;">
                                    <span>🎯</span>
                                    <span>Giao đến: <b id="routeDestText">Số 14D Đồng Chầm, Sóc Sơn, Hà Nội</b></span>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div class="route-stat" style="justify-content: flex-end;">
                                    <span>Khoảng cách:</span>
                                    <span class="route-stat-val" id="routeDistanceKm">0 km</span>
                                </div>
                                <div class="shop-fixed-tag" id="routeDurationText">Thời gian di chuyển: Đang tính...</div>
                                <div style="font-size: 11px; color: #0284c7; font-weight: 600; margin-top: 3px;" id="routeMethodBadge">🛣️ Đoạn đường xe chạy thực tế (Driving Route)</div>
                            </div>
                        </div>
                    </div>

                    <!-- KHO VOUCHER KHUNG GIỜ VÀNG & THEO NGÀY -->
                    <div class="voucher-wallet-container">
                        <div class="voucher-wallet-header">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span>⚡ KHO VOUCHER ƯU ĐÃI</span>
                                <span style="font-size: 11.5px; color: #b45309; font-weight: 600;">🕒 Giờ: <span id="currentWalletTime">--:--</span></span>
                            </div>
                            <button type="button" class="btn-open-vault-pill" onclick="openVoucherVaultModal()" style="display:inline-flex; align-items:center; gap:5px; background:#eff6ff; color:#2563eb; border:1px solid #bfdbfe; padding:4px 10px; border-radius:6px; font-size:12px; font-weight:600; cursor:pointer;">
                                <?= get_icon('ticket', '', 13) ?>
                                <span>Xem Kho Voucher</span>
                            </button>
                        </div>
                        <div class="voucher-cards-list" id="voucherCardsList">
                            <div style="font-size:12px; color:var(--text-muted); grid-column:1/-1;">Đang tải danh sách voucher...</div>
                        </div>
                    </div>

                    <!-- MÃ GIẢM GIÁ (COUPON API) -->
                    <div class="form-group">
                        <label>Mã giảm giá (Voucher):</label>
                        <div class="coupon-box">
                            <input type="text" id="couponCodeInput" placeholder="Ví dụ: CHAOBAN, VIP50K, NIGHTSALE...">
                            <button type="button" class="btn-coupon" onclick="applyCoupon()">Áp Dụng</button>
                        </div>
                        <div id="couponMsg" class="coupon-msg">💡 Chọn voucher trong kho phía trên hoặc nhập trực tiếp mã ưu đãi.</div>
                    </div>

                    <div class="form-group">
                        <label>Phương thức thanh toán (*):</label>
                        <div class="payment-method-options">
                            <label class="payment-option-card active" id="payOptCOD">
                                <input type="radio" name="payment_method" value="Thanh toán khi nhận hàng (COD)" checked onchange="togglePaymentMethod('COD')">
                                <div class="pay-card-content">
                                    <span class="pay-card-icon">💵</span>
                                    <div>
                                        <div class="pay-card-title">Thanh toán khi nhận hàng (COD)</div>
                                        <div class="pay-card-desc">Thanh toán tiền mặt cho nhân viên giao hàng khi nhận và kiểm tra kiện hàng</div>
                                    </div>
                                </div>
                            </label>

                            <label class="payment-option-card" id="payOptBank">
                                <input type="radio" name="payment_method" value="Chuyển khoản ngân hàng" onchange="togglePaymentMethod('BANK')">
                                <div class="pay-card-content">
                                    <span class="pay-card-icon">📱</span>
                                    <div>
                                        <div class="pay-card-title">Chuyển khoản qua Mã VietQR / Ngân Hàng 24/7</div>
                                        <div class="pay-card-desc">Quét mã QR tự động điền số tiền và nội dung qua bất kỳ App ngân hàng nào (MB, VCB, MoMo...)</div>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- KHUNG HIỂN THỊ MÃ QR NGÂN HÀNG (VIETQR BOX) -->
                    <div class="bank-qr-box" id="bankQRSection" style="display: none;">
                        <div class="qr-box-header">
                            <div class="qr-box-title">
                                <span>⚡ QUÉT MÃ VIETQR ĐỂ THANH TOÁN TỰ ĐỘNG</span>
                            </div>
                            <span class="qr-badge-live">Tự Động Cập Nhật Tiền & Nội Dung</span>
                        </div>

                        <div class="qr-box-body">
                            <div class="qr-image-wrapper">
                                <img id="vietQrImg" src="" alt="Mã VietQR Thanh Toán" class="qr-image">
                                <div class="qr-scan-guide">📱 Mở app Ngân hàng / MoMo quét mã QR trên</div>
                            </div>

                            <div class="bank-info-details">
                                <div class="bank-info-row">
                                    <span class="b-label">Ngân hàng:</span>
                                    <span class="b-val"><?= htmlspecialchars($BANK_NAME) ?></span>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Số tài khoản:</span>
                                    <div class="b-val-copy">
                                        <b id="qrBankAcc" style="color: #2563eb; font-size: 15px;"><?= htmlspecialchars($BANK_ACCOUNT) ?></b>
                                        <button type="button" class="btn-copy-chip" onclick="copyText('<?= htmlspecialchars($BANK_ACCOUNT) ?>', 'Số tài khoản')">📋 Sao chép</button>
                                    </div>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Chủ tài khoản:</span>
                                    <span class="b-val"><?= htmlspecialchars($BANK_HOLDER) ?></span>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Số tiền cần chuyển:</span>
                                    <div class="b-val-copy">
                                        <b id="qrAmountDisplay" style="color: #e11d48; font-size: 15px;">0 VNĐ</b>
                                        <button type="button" class="btn-copy-chip" onclick="copyCurrentAmount()">📋 Sao chép</button>
                                    </div>
                                </div>
                                <div class="bank-info-row">
                                    <span class="b-label">Nội dung chuyển khoản:</span>
                                    <div class="b-val-copy">
                                        <b id="qrContentDisplay" style="color: #059669; background:#dcfce7; padding:2px 6px; border-radius:4px;">THANHTOAN OUTFIT</b>
                                        <button type="button" class="btn-copy-chip" onclick="copyCurrentContent()">📋 Sao chép</button>
                                    </div>
                                </div>

                                <div class="qr-note-box">
                                    💡 <b>Lưu ý:</b> Khi quét mã, ứng dụng ngân hàng sẽ tự động điền sẵn STK, số tiền và nội dung. Sau khi quét thanh toán, bạn nhấn nút <b>"XÁC NHẬN THANH TOÁN & ĐẶT HÀNG"</b> bên dưới để hoàn tất.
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
                            <span id="shippingDisplay">20.000 VNĐ</span>
                        </div>
                        <div class="bill-row discount-row" id="discountRow">
                            <span>Giảm giá Voucher:</span>
                            <span id="discountDisplay">-0 VNĐ</span>
                        </div>
                        <div class="bill-row total">
                            <span>Tổng thanh toán:</span>
                            <span id="finalTotalDisplay"><?= number_format($product_total + 20000, 0, ',', '.') ?> VNĐ</span>
                        </div>
                    </div>

                    <button type="submit" name="checkout" class="btn-checkout">XÁC NHẬN THANH TOÁN & ĐẶT HÀNG</button>
                </form>
            </div>
        </div>

    <?php endif; ?>
</div>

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

    let currentShippingFee = 20000;
    let currentDiscount = 0;
    let currentDistanceKm = 0;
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

    // Tính toán lộ trình và khoảng cách thực tế từ Shop cố định đến người nhận (Đường bộ)
    function calculateMapRoute(destAddress) {
        if (!destAddress || destAddress.trim() === '') {
            destAddress = SHOP_ADDRESS;
        }

        const destTextEl = document.getElementById('routeDestText');
        if (destTextEl) destTextEl.innerText = destAddress;

        // Nếu Google Maps Directions Service có sẵn trên client
        if (directionsService && directionsRenderer) {
            directionsService.route({
                origin: SHOP_ADDRESS,
                destination: destAddress,
                travelMode: google.maps.TravelMode.DRIVING
            }, function(result, status) {
                if (status === google.maps.DirectionsStatus.OK) {
                    directionsRenderer.setDirections(result);
                    const leg = result.routes[0].legs[0];
                    const distKm = parseFloat((leg.distance.value / 1000).toFixed(1));
                    const durText = leg.duration.text;

                    currentDistanceKm = distKm;
                    document.getElementById('routeDistanceKm').innerText = distKm + ' km';
                    document.getElementById('routeDurationText').innerText = 'Thời gian di chuyển: ' + durText;
                    
                    const methodBadge = document.getElementById('routeMethodBadge');
                    if (methodBadge) methodBadge.innerText = '🛣️ Google Maps Directions (Đường bộ xe chạy)';

                    applyDistanceShippingFee(distKm);
                } else {
                    // Dự phòng gọi API tính đường bộ backend
                    fetchRoadDistanceAPI(destAddress);
                }
            });
        } else {
            // Gọi API tính toán đường bộ chuẩn xác từ máy chủ
            fetchRoadDistanceAPI(destAddress);
        }
    }

    // --- METADATA ĐƠN VỊ VẬN CHUYỂN LINH HOẠT ---
    const CARRIER_METADATA = {
        ghn: {
            name: 'Giao Hàng Nhanh (GHN Express)',
            serviceTag: 'Chuyển Phát Nhanh Tiêu Chuẩn',
            defaultTime: 'Giao trong 24 giờ (Ngày mai)',
            perks: [
                'Cho phép kiểm tra hàng (Đồng kiểm) trước khi thanh toán',
                'Hỗ trợ đổi size tận nhà trong 7 ngày miễn phí nếu không vừa',
                'Bưu tá liên hệ trước qua điện thoại khi bắt đầu phát hàng'
            ]
        },
        ghtk: {
            name: 'Giao Hàng Tiết Kiệm (GHTK)',
            serviceTag: 'Dịch Vụ Tiết Kiệm Đường Bộ',
            defaultTime: 'Giao sau 1 - 2 ngày làm việc',
            perks: [
                'Cước phí tối ưu và tiết kiệm nhất cho kiện hàng thời trang',
                'Cập nhật tiến trình lộ trình chi tiết qua hệ thống GHTK',
                'Hỗ trợ nhận hàng và kiểm tra nguyên vẹn cùng shipper'
            ]
        },
        viettel: {
            name: 'Bưu Chính Viettel (Viettel Post)',
            serviceTag: 'Bưu Chính Viettel Fast An Toàn',
            defaultTime: 'Giao sau 2 - 3 ngày làm việc',
            perks: [
                'Mạng lưới bưu cục phủ sóng 100% khắp 63 tỉnh thành cả nước',
                'Bảo hiểm hàng hóa 100% bưu phẩm giá trị cao an toàn tuyệt đối',
                'Bưu tá giao tận tay người nhận có ký nhận minh bạch'
            ]
        },
        express: {
            name: 'Giao Hàng Hỏa Tốc (1 - 3 Giờ)',
            serviceTag: 'Giao Nhận Điểm - Đến - Điểm Trực Tiếp',
            defaultTime: 'Giao ngay trong 1 - 3 giờ (Hôm nay)',
            perks: [
                'Shipper lấy hàng giao thẳng trực tiếp không qua kho trung chuyển',
                'Ưu tiên đặc biệt khi cần outfit gấp cho tiệc tùng / sự kiện',
                'Hỗ trợ theo dõi vị trí tài xế qua cuộc gọi trực tiếp'
            ]
        }
    };

    // Chọn đơn vị vận chuyển linh hoạt
    function selectCarrier(carrierCode) {
        const hiddenInput = document.getElementById('carrierSelect');
        if (hiddenInput) hiddenInput.value = carrierCode;

        document.querySelectorAll('.carrier-card').forEach(card => {
            card.classList.toggle('active', card.getAttribute('data-carrier') === carrierCode);
        });

        updateCarrierDetailBox(carrierCode);
        fetchShippingFee();
    }

    function updateCarrierDetailBox(carrierCode) {
        const meta = CARRIER_METADATA[carrierCode] || CARRIER_METADATA.ghn;
        const nameEl = document.getElementById('carrierNameText');
        const tagEl = document.getElementById('carrierServiceTag');
        const perksEl = document.getElementById('carrierPerksList');

        if (nameEl) nameEl.textContent = meta.name;
        if (tagEl) tagEl.textContent = meta.serviceTag;
        if (perksEl && meta.perks) {
            perksEl.innerHTML = meta.perks.map(p => `<div class="s-perk-item">✓ ${p}</div>`).join('');
        }
    }

    function onProvinceChange() {
        const provSelect = document.getElementById('provinceSelect');
        const addrInput = document.getElementById('customerAddress');
        if (provSelect && addrInput) {
            const provText = provSelect.options[provSelect.selectedIndex].text.split('(')[0].trim();
            if (provSelect.value === 'HN') {
                addrInput.value = 'Số 14D Đồng Chầm, Sóc Sơn, Hà Nội';
            } else {
                addrInput.value = 'Trung tâm ' + provText;
            }
        }
        fetchShippingFee();
    }

    function fetchShippingFee() {
        const addrInput = document.getElementById('customerAddress');
        const addr = addrInput ? addrInput.value : '';
        calculateMapRoute(addr);
    }

    // Cập nhật giá cước dự tính trên cả 4 thẻ đơn vị
    function updateCarrierFeePreviews(baseFee, isFreeship) {
        const ghnFee = isFreeship ? 0 : baseFee;
        const ghtkFee = isFreeship ? 0 : Math.max(15000, baseFee - 2000);
        const viettelFee = isFreeship ? 0 : baseFee;
        const expressFee = isFreeship ? 25000 : baseFee + 25000;

        const formatFee = (f) => f === 0 ? '0 VNĐ (Freeship)' : f.toLocaleString('vi-VN') + ' VNĐ';

        const ghnEl = document.getElementById('feePreview_ghn');
        if (ghnEl) ghnEl.textContent = formatFee(ghnFee);

        const ghtkEl = document.getElementById('feePreview_ghtk');
        if (ghtkEl) ghtkEl.textContent = formatFee(ghtkFee);

        const viettelEl = document.getElementById('feePreview_viettel');
        if (viettelEl) viettelEl.textContent = formatFee(viettelFee);

        const expressEl = document.getElementById('feePreview_express');
        if (expressEl) expressEl.textContent = formatFee(expressFee);
    }

    // Gọi API máy chủ tính khoảng cách đường bộ chuẩn xác theo Google Maps / OSRM Driving Engine
    function fetchRoadDistanceAPI(destAddress) {
        if (!destAddress || destAddress.trim() === '') {
            destAddress = SHOP_ADDRESS;
        }

        const carrier = document.getElementById('carrierSelect') ? document.getElementById('carrierSelect').value : 'ghn';
        const destTextEl = document.getElementById('routeDestText');
        if (destTextEl) destTextEl.innerText = destAddress;

        const durEl = document.getElementById('routeDurationText');
        if (durEl) durEl.innerText = 'Đang tính lộ trình xe chạy...';

        const formData = new FormData();
        formData.append('address', destAddress);
        formData.append('carrier', carrier);
        formData.append('total_amount', baseProductTotal);

        fetch('api/shipping.php?action=calculate_route', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                currentDistanceKm = data.distance_km;
                const kmEl = document.getElementById('routeDistanceKm');
                if (kmEl) kmEl.innerText = data.distance_km + ' km';

                if (durEl) durEl.innerText = 'Thời gian di chuyển: ' + data.duration_text;

                const methodBadge = document.getElementById('routeMethodBadge');
                if (methodBadge) methodBadge.innerText = '🛣️ ' + data.calculation_method;

                currentShippingFee = data.shipping_fee;
                document.getElementById('shippingFeeInput').value = currentShippingFee;

                if (data.is_freeship) {
                    document.getElementById('shippingDisplay').innerHTML = '<span style="color:#28a745; font-weight:bold;">0 VNĐ (🎉 Freeship Đơn ≥500k)</span>';
                } else {
                    document.getElementById('shippingDisplay').innerText = data.shipping_fee_text;
                }

                // Cập nhật thời gian dự kiến linh hoạt
                const delivTimeEl = document.getElementById('deliveryTimeText');
                if (delivTimeEl) delivTimeEl.innerText = data.estimated_time;

                // Cập nhật giá cước dự tính trên cả 4 thẻ đơn vị
                updateCarrierFeePreviews(data.distance_km <= 15 ? 22000 : (data.distance_km <= 35 ? 28000 : 35000), data.is_freeship);

                recalcFinalTotal();
            }
        })
        .catch(err => {
            console.error('Lỗi tính đường bộ qua API:', err);
        });
    }

    // Gọi API tính phí chuẩn theo KM
    function applyDistanceShippingFee(distKm) {
        const carrier = document.getElementById('carrierSelect') ? document.getElementById('carrierSelect').value : 'ghn';
        const formData = new FormData();
        formData.append('distance_km', distKm);
        formData.append('carrier', carrier);
        formData.append('total_amount', baseProductTotal);

        fetch('api/shipping.php?action=calculate_by_distance', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                currentShippingFee = data.shipping_fee;
                document.getElementById('shippingFeeInput').value = currentShippingFee;

                if (data.is_freeship) {
                    document.getElementById('shippingDisplay').innerHTML = '<span style="color:#28a745; font-weight:bold;">0 VNĐ (🎉 Freeship Đơn ≥500k)</span>';
                } else {
                    document.getElementById('shippingDisplay').innerText = data.shipping_fee_text;
                }

                const delivTimeEl = document.getElementById('deliveryTimeText');
                if (delivTimeEl) delivTimeEl.innerText = data.estimated_time;

                updateCarrierFeePreviews(distKm <= 15 ? 22000 : (distKm <= 35 ? 28000 : 35000), data.is_freeship);

                recalcFinalTotal();
            }
        })
        .catch(err => console.error('Lỗi tính phí theo khoảng cách:', err));
    }

    // Chế độ dự phòng thông minh khi chưa có API key Google Maps
    function initFallbackMap() {
        const mapEl = document.getElementById('shippingMap');
        if (mapEl && !mapEl.hasChildNodes()) {
            mapEl.innerHTML = `
                <div style="height:100%; display:flex; flex-direction:column; justify-content:center; align-items:center; background:linear-gradient(135deg, #f8fafc, #edf2f7); text-align:center; padding:20px; box-sizing:border-box;">
                    <div style="display:flex; align-items:center; gap:16px; margin-bottom:12px;">
                        <div style="background:#fee2e2; border:2px solid #ef4444; width:44px; height:44px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:20px; box-shadow:0 4px 10px rgba(239,68,68,0.2);">🏪</div>
                        <div style="height:3px; width:70px; background:repeating-linear-gradient(to right, #2563eb 0, #2563eb 6px, transparent 6px, transparent 12px);"></div>
                        <div style="background:#dbeafe; border:2px solid #2563eb; width:44px; height:44px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:20px; box-shadow:0 4px 10px rgba(37,99,235,0.2);">📦</div>
                    </div>
                    <div style="font-weight:700; font-size:14px; color:#1e293b;">Bản Đồ Tuyến Vận Chuyển Từ Shop</div>
                    <div style="font-size:12.5px; color:#475569; margin-top:4px;">
                        Kho xuất hàng: <b>${SHOP_ADDRESS}</b>
                    </div>
                    <div style="margin-top:8px; font-size:11.5px; color:#0369a1; background:#e0f2fe; padding:4px 12px; border-radius:9999px; font-weight:600;">
                        🗺️ Tính cước đường bộ chuẩn theo khoảng cách xe chạy thực tế (KM)
                    </div>
                </div>`;
        }
        const addrInput = document.getElementById('customerAddress');
        fetchRoadDistanceAPI(addrInput ? addrInput.value : SHOP_ADDRESS);
    }

    // --- 2. KHO VOUCHER KHUNG GIỜ VÀNG & THEO NGÀY ---
    function loadVoucherWallet() {
        fetch('api/coupon.php?action=active_sales')
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const timeEl = document.getElementById('currentWalletTime');
                    if (timeEl) timeEl.innerText = data.current_time;
                    renderVoucherWallet(data.coupons);
                }
            })
            .catch(err => console.error('Lỗi tải ví voucher:', err));
    }

    function renderVoucherWallet(coupons) {
        const listEl = document.getElementById('voucherCardsList');
        if (!listEl) return;

        if (!coupons || coupons.length === 0) {
            listEl.innerHTML = '<div style="font-size:12px; color:var(--text-muted); grid-column:1/-1;">Hiện không có mã giảm giá nào.</div>';
            return;
        }

        let html = '';
        coupons.forEach(c => {
            const isAvailable = c.is_active_now;
            const minOrder = parseFloat(c.min_order) || 0;
            const meetsMin = baseProductTotal >= minOrder;
            
            let badgeText = '';
            let badgeStyle = '';
            let subCondition = '';
            let btnClass = 'btn-apply-vcard';
            let btnText = 'Áp Dụng';
            let btnDisabled = '';
            let cardClass = 'v-card-item';

            if (!isAvailable) {
                cardClass += ' disabled-deal';
                badgeText = '🔒 ' + c.time_note;
                badgeStyle = 'background:#f1f5f9; color:#64748b;';
                btnText = 'Chưa Mở';
                btnDisabled = 'disabled';
            } else if (meetsMin) {
                cardClass += ' active-deal';
                if (c.code === 'VIP100K') {
                    badgeText = '⭐ GIẢM 100K • ĐỦ ĐIỀU KIỆN';
                    badgeStyle = 'background:#dcfce7; color:#15803d; font-weight:700;';
                } else {
                    badgeText = '✅ ĐỦ ĐIỀU KIỆN (' + c.value_display + ')';
                    badgeStyle = 'background:#dcfce7; color:#15803d;';
                }
            } else {
                cardClass += ' pending-deal';
                const diff = minOrder - baseProductTotal;
                badgeText = '⚠️ Cần thêm ' + diff.toLocaleString('vi-VN') + 'đ';
                badgeStyle = 'background:#fef3c7; color:#92400e; font-weight:600;';
                subCondition = `<div style="font-size:11px; color:#d97706; margin-top:2px;">(Đơn tối thiểu ${minOrder.toLocaleString('vi-VN')}đ)</div>`;
            }

            html += `
            <div class="${cardClass}" style="${meetsMin && isAvailable ? 'border-color:#86efac; background:rgba(240,253,244,0.3);' : ''}">
                <div class="v-card-left">
                    <div class="v-code" style="display:flex; align-items:center; gap:6px;">
                        <span>${c.code}</span>
                        ${c.code === 'VIP100K' ? '<span style="font-size:10px; background:#eff6ff; color:#2563eb; border:1px solid #bfdbfe; padding:1px 5px; border-radius:4px; font-weight:700;">VIP 100K</span>' : ''}
                    </div>
                    <div class="v-desc">${c.description}</div>
                    ${subCondition}
                    <span class="v-badge-time" style="${badgeStyle}; margin-top:4px;">${badgeText}</span>
                </div>
                <div>
                    <button type="button" class="${btnClass}" ${btnDisabled} onclick="selectVoucherFromWallet('${c.code}')">${btnText}</button>
                </div>
            </div>`;
        });

        listEl.innerHTML = html;
    }

    function selectVoucherFromWallet(code) {
        const input = document.getElementById('couponCodeInput');
        if (input) {
            input.value = code;
            applyCoupon();
        }
    }

    // --- 3. ÁP DỤNG MÃ GIẢM GIÁ (VOUCHER) ---
    function applyCoupon() {
        const code = document.getElementById('couponCodeInput').value.trim();
        const msgEl = document.getElementById('couponMsg');

        if (!code) {
            msgEl.innerHTML = '<span style="color:red;">Vui lòng nhập mã giảm giá!</span>';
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
                document.getElementById('discountDisplay').innerText = '-' + data.discount_text;
                document.getElementById('discountRow').style.display = 'flex';
                msgEl.innerHTML = '<span style="color:#15803d; font-weight:bold; background:#dcfce7; padding:4px 10px; border-radius:6px; display:inline-block;">✅ Áp dụng thành công mã ' + data.code + ': ' + data.description + '</span>';
                if (typeof showToast === 'function') {
                    showToast('🎉 Đã áp dụng mã ' + data.code + ' (-' + data.discount_text + ')', 'success');
                }
                recalcFinalTotal();
            } else {
                let errHtml = '<span style="color:#dc2626; font-weight:600;">❌ ' + data.message + '</span>';
                if (data.message.indexOf('trở lên') !== -1 || data.message.indexOf('áp dụng cho đơn hàng') !== -1) {
                    errHtml += ' <a href="index.php" style="color:#2563eb; font-weight:700; text-decoration:underline; margin-left:6px;">Mua thêm sản phẩm &rarr;</a>';
                }
                msgEl.innerHTML = errHtml;
                if (typeof showToast === 'function') {
                    showToast(data.message, 'error');
                }
            }
        })
        .catch(err => {
            msgEl.innerHTML = '<span style="color:red;">Có lỗi khi kết nối máy chủ voucher.</span>';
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
                    showToast('📋 Đã sao chép ' + label + ': <b>' + str + '</b>', 'success');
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
            showToast('📋 Đã sao chép ' + label + ': <b>' + str + '</b>', 'success');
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
        loadVoucherWallet();

        const addrInput = document.getElementById('customerAddress');
        if (addrInput) {
            addrInput.addEventListener('blur', function() {
                calculateMapRoute(this.value);
            });
            addrInput.addEventListener('input', function() {
                clearTimeout(routeCalcTimer);
                routeCalcTimer = setTimeout(() => {
                    calculateMapRoute(addrInput.value);
                }, 600);
            });
        }

        const provSelect = document.getElementById('provinceSelect');
        if (provSelect) {
            provSelect.addEventListener('change', function() {
                const selectedText = provSelect.options[provSelect.selectedIndex].text;
                const currentAddr = addrInput ? addrInput.value.trim() : '';
                const queryAddr = currentAddr.length > 5 ? currentAddr : (selectedText + ', Việt Nam');
                calculateMapRoute(queryAddr);
            });
        }

        const carrSelect = document.getElementById('carrierSelect');
        if (carrSelect) {
            carrSelect.addEventListener('change', function() {
                if (currentDistanceKm > 0) {
                    applyDistanceShippingFee(currentDistanceKm);
                } else {
                    calculateMapRoute(addrInput ? addrInput.value : '');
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
</body>
</html>