<?php
require_once 'config.php';

$message_status = "";
$status_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $height   = trim($_POST['height'] ?? '');
    $weight   = trim($_POST['weight'] ?? '');
    $color    = trim($_POST['color'] ?? '');
    $msg      = trim($_POST['message'] ?? '');

    if ($fullname === '' || $phone === '') {
        $message_status = "Vui lòng nhập họ tên và số điện thoại!";
        $status_type = "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO consultations (fullname, phone, height, weight, color, message) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $fullname, $phone, $height, $weight, $color, $msg);
                
        if ($stmt->execute()) {
            $message_status = "Đăng ký nhận tư vấn thành công! Chuyên viên thời trang sẽ liên hệ sớm nhất để gợi ý outfit chuẩn size cho bạn.";
            $status_type = "success";
        } else {
            $message_status = "Có lỗi xảy ra, vui lòng thử lại!";
            $status_type = "error";
        }
    }
}

// Số lượng giỏ hàng
$cart_count = 0;
if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) { $cart_count += $item['quantity']; }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng Ký Tư Vấn Phong Cách & Chọn Size</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="stylesheet" href="style.css">
    <style>
        .consult-wrapper { max-width: 650px; margin: 40px auto; padding: 0 15px; }
        .consult-card { background: var(--bg-card); padding: 35px 30px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 15px var(--card-shadow); }
        .consult-header { text-align: center; margin-bottom: 25px; }
        .consult-header h2 { color: #0078d4; margin-bottom: 8px; font-size: 24px; }
        .consult-header p { color: #666; font-size: 14px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; }
        .form-group input, .form-group textarea { width: 100%; padding: 11px; border: 1px solid var(--border-color); border-radius: 6px; box-sizing: border-box; background: var(--bg-body); color: var(--text-color); font-size: 14px; }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .btn-submit { width: 100%; padding: 13px; background: #0078d4; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 15px; transition: background .2s; }
        .btn-submit:hover { background: #005a9e; }
        .alert-box { padding: 12px 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; font-weight: 500; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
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
    <a href="consult.php" style="background:#495057;">Đăng Ký Tư Vấn</a>
    <a href="contact.php">Liên Hệ</a>
</div>

<div class="consult-wrapper">
    <div class="consult-card">
        <div class="consult-header">
            <h2>✨ Nhận Tư Vấn Chọn Size & Phong Cách</h2>
            <p>Điền thông tin bên dưới để stylist của shop liên hệ gợi ý trang phục tôn dáng nhất cho bạn!</p>
        </div>

        <?php if ($message_status): ?>
            <div class="alert-box <?= $status_type === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= $status_type === 'success' ? '🎉 ' : '⚠️ ' ?><?= htmlspecialchars($message_status) ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>Họ và tên của bạn (*):</label>
                <input type="text" name="fullname" required placeholder="Ví dụ: Hoàng Tuấn Anh">
            </div>

            <div class="form-group">
                <label>Số điện thoại / Zalo để liên hệ (*):</label>
                <input type="tel" name="phone" required placeholder="Ví dụ: 0912345678">
            </div>

            <div class="row-2">
                <div class="form-group">
                    <label>Chiều cao (cm):</label>
                    <input type="text" name="height" placeholder="Ví dụ: 172 cm">
                </div>
                <div class="form-group">
                    <label>Cân nặng (kg):</label>
                    <input type="text" name="weight" placeholder="Ví dụ: 68 kg">
                </div>
            </div>

            <div class="form-group">
                <label>Màu sắc bạn yêu thích:</label>
                <input type="text" name="color" placeholder="Ví dụ: Đen, Trắng, Be, Xanh Navy...">
            </div>

            <div class="form-group">
                <label>Nhu cầu hoặc thắc mắc cần tư vấn:</label>
                <textarea name="message" rows="3" placeholder="Ví dụ: Cần phối đồ đi tiệc, trang phục công sở thoải mái, form rộng..."></textarea>
            </div>

            <button type="submit" class="btn-submit">GỬI YÊU CẦU TƯ VẤN NGAY</button>
        </form>

        <p style="text-align: center; margin-top: 15px;">
            <a href="index.php" style="color: #0078d4; text-decoration: none; font-size: 13px;">← Quay lại trang chủ mua sắm</a>
        </p>
    </div>
</div>

<script src="send-animation.js"></script>
</body>
</html>