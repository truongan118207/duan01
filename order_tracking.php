<?php
require_once 'config.php';

$query = trim($_GET['q'] ?? '');
$order = null;
$order_items = [];
$error_msg = "";

if ($query !== '') {
    $clean_q = ltrim($query, '#');

    // Tìm kiếm theo ID hoặc theo số điện thoại
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? OR phone = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("ss", $clean_q, $query);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();

    if ($order) {
        $oid = $order['id'];
        $res_d = $conn->query("SELECT * FROM order_details WHERE order_id = $oid");
        while($d = $res_d->fetch_assoc()) {
            $order_items[] = $d;
        }
    } else {
        $error_msg = "Không tìm thấy đơn hàng nào với thông tin '$query'. Vui lòng kiểm tra lại mã đơn hoặc số điện thoại!";
    }
}

// Giỏ hàng
$cart_count = 0;
if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $it) { $cart_count += $it['quantity']; }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tra Cứu Đơn Hàng & Vận Chuyển - Shop Thời Trang</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="stylesheet" href="style.css">
    <style>
        .tracking-wrapper { max-width: 850px; margin: 35px auto; padding: 0 15px; }
        .tracking-card { background: var(--bg-card); padding: 30px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 15px var(--card-shadow); }
        .tracking-header { text-align: center; margin-bottom: 25px; }
        .tracking-header h2 { color: #0078d4; margin-bottom: 6px; }

        .search-track-box { display: flex; align-items: center; max-width: 550px; margin: 0 auto 30px auto; background: var(--search-bg); border: 1.5px solid var(--border-color); border-radius: 9999px; padding: 4px 5px 4px 18px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03); transition: all 0.25s ease; }
        .search-track-box:focus-within { border-color: var(--primary-color); background: var(--bg-card); box-shadow: 0 0 0 4px var(--primary-light), 0 4px 16px rgba(0, 0, 0, 0.08); }
        .search-track-box input { flex: 1; border: none; background: transparent; font-size: 14.5px; outline: none; padding: 10px 10px 10px 0; color: var(--text-color); font-family: inherit; }
        .search-track-box button { padding: 9px 24px; background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-hover) 100%); color: white; border: none; border-radius: 9999px; font-weight: 600; cursor: pointer; font-size: 14px; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.3); transition: all 0.2s ease; white-space: nowrap; }
        .search-track-box button:hover { background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%); transform: translateY(-1px); box-shadow: 0 4px 14px rgba(37, 99, 235, 0.45); }

        /* Timeline tiến trình */
        .stepper { display: flex; justify-content: space-between; position: relative; margin: 30px 0 40px 0; }
        .stepper::before { content: ''; position: absolute; top: 18px; left: 10%; right: 10%; height: 3px; background: var(--border-color); z-index: 1; }
        .step { position: relative; z-index: 2; text-align: center; width: 25%; }
        .step-circle { width: 38px; height: 38px; border-radius: 50%; background: var(--bg-card); border: 3px solid var(--border-color); display: flex; align-items: center; justify-content: center; margin: 0 auto 8px auto; font-weight: bold; font-size: 14px; }
        .step.active .step-circle { border-color: #28a745; background: #28a745; color: white; box-shadow: 0 0 10px rgba(40,167,69,0.4); }
        .step.done .step-circle { border-color: #0078d4; background: #0078d4; color: white; }
        .step-title { font-size: 12px; font-weight: 600; color: var(--text-muted); }
        .step.active .step-title { color: #28a745; font-weight: 700; }

        .order-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; background: var(--bg-body); padding: 18px; border-radius: 8px; margin-bottom: 25px; font-size: 14px; }
        .order-detail-table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 14px; }
        .order-detail-table th, .order-detail-table td { padding: 10px; border-bottom: 1px solid var(--border-color); text-align: left; }
        .order-detail-table th { color: #777; font-size: 13px; }

        .status-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-weight: bold; font-size: 13px; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-shipping { background: #cce5ff; color: #004085; }
        .badge-completed { background: #d4edda; color: #155724; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>

<!-- Header -->
<div class="header">
    <a href="index.php" class="logo">👕 Thời Trang Online</a>
    <div class="header-right">
        <div class="cart-btn-wrapper">
            <a href="cart.php" class="btn-cart-notify">🛒 Giỏ Hàng</a>
            <?php if ($cart_count > 0): ?>
                <span class="cart-badge"><?= $cart_count ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Navbar -->
<div class="navbar">
    <a href="index.php">Trang Chủ</a>
    <a href="order_tracking.php" style="background:#495057;">Tra Cứu Đơn Hàng</a>
    <a href="consult.php">Đăng Ký Tư Vấn</a>
    <a href="contact.php">Liên Hệ</a>
</div>

<div class="tracking-wrapper">
    <div class="tracking-card">
        <div class="tracking-header">
            <h2>🔍 Tra Cứu Vận Đơn & Trạng Thái Đơn Hàng</h2>
            <p>Nhập <b>Mã đơn hàng</b> (ví dụ: <code>#1</code>) hoặc <b>Số điện thoại</b> bạn đã dùng để đặt hàng:</p>
        </div>

        <form method="GET" class="search-track-box">
            <input type="text" name="q" placeholder="Nhập mã đơn hàng hoặc số điện thoại..." value="<?= htmlspecialchars($query) ?>" required>
            <button type="submit">Kiểm Tra</button>
        </form>

        <?php if ($error_msg): ?>
            <div style="background:#f8d7da; color:#721c24; padding:15px; border-radius:8px; text-align:center; font-weight:bold; margin-bottom:20px;">
                ⚠️ <?= htmlspecialchars($error_msg) ?>
            </div>
        <?php endif; ?>

        <?php if ($order): 
            $status = $order['status'] ?? 'Chờ xác nhận';
            $step_num = 1;
            if ($status === 'Đang đóng gói') $step_num = 2;
            elseif ($status === 'Đang giao hàng') $step_num = 3;
            elseif ($status === 'Đã giao thành công' || $status === 'Hoàn thành') $step_num = 4;
            elseif ($status === 'Đã hủy') $step_num = 0;
        ?>
            <!-- Thanh trạng thái đơn hàng -->
            <?php if ($step_num > 0): ?>
            <div class="stepper">
                <div class="step <?= $step_num >= 1 ? ($step_num == 1 ? 'active' : 'done') : '' ?>">
                    <div class="step-circle">1</div>
                    <div class="step-title">Chờ Xác Nhận</div>
                </div>
                <div class="step <?= $step_num >= 2 ? ($step_num == 2 ? 'active' : 'done') : '' ?>">
                    <div class="step-circle">2</div>
                    <div class="step-title">Đang Đóng Hàng</div>
                </div>
                <div class="step <?= $step_num >= 3 ? ($step_num == 3 ? 'active' : 'done') : '' ?>">
                    <div class="step-circle">3</div>
                    <div class="step-title">Đang Giao Hàng</div>
                </div>
                <div class="step <?= $step_num == 4 ? 'active' : '' ?>">
                    <div class="step-circle">4</div>
                    <div class="step-title">Đã Nhận Hàng</div>
                </div>
            </div>
            <?php endif; ?>

            <div class="order-info-grid">
                <div>
                    <p>Mã đơn hàng: <b>#<?= $order['id'] ?></b></p>
                    <p>Người nhận: <b><?= htmlspecialchars($order['fullname']) ?></b></p>
                    <p>Số điện thoại: <b><?= htmlspecialchars($order['phone']) ?></b></p>
                    <p>Địa chỉ giao: <?= htmlspecialchars($order['address']) ?></p>
                </div>
                <div>
                    <p>Ngày đặt: <?= htmlspecialchars($order['created_at'] ?? 'Hôm nay') ?></p>
                    <p>Thanh toán: <?= htmlspecialchars($order['payment_method']) ?></p>
                    <p>Trạng thái hiện tại: 
                        <?php if ($status === 'Đang giao hàng'): ?>
                            <span class="status-badge badge-shipping">🚚 Đang giao hàng</span>
                        <?php elseif ($status === 'Đã giao thành công' || $status === 'Hoàn thành'): ?>
                            <span class="status-badge badge-completed">✅ Đã giao thành công</span>
                        <?php elseif ($status === 'Đã hủy'): ?>
                            <span class="status-badge badge-cancelled">❌ Đã hủy</span>
                        <?php else: ?>
                            <span class="status-badge badge-pending">⏳ Chờ xác nhận</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <h4>Mặt hàng đã đặt:</h4>
            <table class="order-detail-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Phân loại</th>
                        <th>Đơn giá</th>
                        <th>SL</th>
                        <th>Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order_items as $item): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($item['product_name']) ?></b></td>
                        <td>Size: <?= htmlspecialchars($item['size']) ?> | Màu: <?= htmlspecialchars($item['color']) ?></td>
                        <td><?= number_format($item['price'], 0, ',', '.') ?>đ</td>
                        <td>x <?= $item['quantity'] ?></td>
                        <td style="font-weight:bold; color:#d9534f;"><?= number_format($item['subtotal'], 0, ',', '.') ?>đ</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align:right; padding-top:15px;">Phí vận chuyển:</td>
                        <td style="padding-top:15px;"><?= number_format($order['shipping_fee'] ?? 0, 0, ',', '.') ?>đ</td>
                    </tr>
                    <tr>
                        <td colspan="4" style="text-align:right; font-weight:bold; font-size:16px;">Tổng thanh toán:</td>
                        <td style="font-weight:bold; font-size:17px; color:#d9534f;"><?= number_format($order['total_amount'], 0, ',', '.') ?>đ</td>
                    </tr>
                </tfoot>
            </table>

        <?php endif; ?>
    </div>
</div>

</body>
</html>
