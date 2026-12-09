<?php
require_once 'config.php';
require_once 'inc/icons.php';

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
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="consultation-chat.css?v=<?= filemtime(__DIR__ . '/consultation-chat.css') ?>">
    <style>
        .consult-wrapper { max-width: 650px; margin: 40px auto; padding: 0 15px; }
        .consult-card { background: var(--bg-card); padding: 35px 30px; border-radius: 8px; border: 1px solid var(--border-color); box-shadow: none; }
        .consult-header { text-align: center; margin-bottom: 25px; }
        .consult-header h2 { color: var(--text-color); margin-bottom: 8px; font-size: 24px; }
        .consult-header p { color: var(--text-muted); font-size: 14px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; }
        .form-group input, .form-group textarea { width: 100%; padding: 11px; border: 1px solid var(--border-color); border-radius: 6px; box-sizing: border-box; background: var(--bg-body); color: var(--text-color); font-size: 14px; }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .btn-submit { width: 100%; padding: 13px; background: var(--primary-color); color: #111; border: 1px solid var(--primary-color); border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 15px; transition: opacity .2s; }
        .btn-submit:hover { opacity: .9; }
        .alert-box { padding: 12px 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; font-weight: 500; }
        .alert-success, .alert-error { background: var(--bg-body); color: var(--text-color); border: 1px solid var(--border-color); }
    </style>
</head>
<body class="storefront-page dark-mode">

<!-- Header -->
<div class="header">
    <a href="index.php" class="logo">FASHION STUDIO</a>
    <div class="header-right">
        <div class="cart-btn-wrapper">
            <a href="cart.php" class="btn-cart-notify"><?= get_icon('shopping-bag', '', 16) ?> Giỏ Hàng</a>
            <?php if ($cart_count > 0): ?>
                <span class="cart-badge"><?= $cart_count ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Navbar -->
<div class="navbar">
    <a href="index.php">Trang Chủ</a>
    <a href="consult.php" class="active">Đăng Ký Tư Vấn</a>
    <a href="contact.php">Liên Hệ</a>
</div>

<div class="consult-wrapper">
    <div class="consult-card">
        <div class="consult-header">
            <h2>Nhận tư vấn chọn size &amp; phong cách</h2>
            <p>Điền thông tin bên dưới để stylist của shop liên hệ gợi ý trang phục tôn dáng nhất cho bạn!</p>
        </div>

        <div class="alert-box" id="consultationFormNotice" role="status" aria-live="polite" hidden></div>
        <form id="consultationRequestForm" method="POST" action="api/consultation.php">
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

                <div class="form-group">
                    <label>Phong cách bạn yêu thích:</label>
                    <input type="text" name="style_tag" maxlength="100" placeholder="Ví dụ: Tối giản, công sở, năng động">
                </div>

                <div class="form-group">
                    <label>Khoảng ngân sách:</label>
                    <input type="text" name="budget_range" maxlength="100" placeholder="Ví dụ: 500.000–1.000.000đ">
                </div>
            </div>

            <div class="form-group">
                <label>Màu sắc bạn yêu thích:</label>
                <input type="text" name="color" placeholder="Ví dụ: Đen, Trắng, Be, Xanh Navy...">
            </div>

            <div class="form-group">
                <label>Sản phẩm đang quan tâm:</label>
                <input type="text" name="product_name" maxlength="255" placeholder="Ví dụ: Áo sơ mi Oxford">
            </div>

            <div class="form-group">
                <label>Nhu cầu hoặc thắc mắc cần tư vấn:</label>
                <textarea name="message" rows="3" placeholder="Ví dụ: Cần phối đồ đi tiệc, trang phục công sở thoải mái, form rộng..."></textarea>
            </div>

            <button type="submit" class="btn-submit">GỬI YÊU CẦU TƯ VẤN NGAY</button>
        </form>

        <p style="text-align: center; margin-top: 15px;">
            <a href="index.php" class="consult-back-link">Quay lại trang chủ mua sắm</a>
        </p>
    </div>
</div>

<?php require 'inc/consultation-chat.php'; ?>
</body>
</html>