<?php
require_once 'config.php';

$msg_status = "";
$status_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $message  = trim($_POST['message'] ?? '');

    if ($fullname === '' || $email === '' || $message === '') {
        $msg_status = "Vui lòng nhập đầy đủ họ tên, email và nội dung liên hệ!";
        $status_type = "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO contacts (fullname, email, phone, message) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $fullname, $email, $phone, $message);
        if ($stmt->execute()) {
            $msg_status = "Cảm ơn bạn đã liên hệ! Bộ phận CSKH sẽ phản hồi trong thời gian sớm nhất.";
            $status_type = "success";
        } else {
            $msg_status = "Lỗi gửi liên hệ, vui lòng thử lại!";
            $status_type = "error";
        }
    }
}

// Giỏ hàng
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
    <title>Liên Hệ Với Cửa Hàng - Thời Trang Online</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="stylesheet" href="style.css">
    <style>
        .contact-wrapper { max-width: 950px; margin: 40px auto; padding: 0 15px; }
        .contact-grid { display: grid; grid-template-columns: 1fr; gap: 30px; }
        @media(min-width: 768px) {
            .contact-grid { grid-template-columns: 1fr 1.2fr; }
        }
        .contact-card { background: var(--bg-card); padding: 30px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 15px var(--card-shadow); }
        .contact-info-list { list-style: none; padding: 0; margin: 20px 0; }
        .contact-info-list li { margin-bottom: 15px; font-size: 14px; line-height: 1.6; display: flex; gap: 12px; }
        .contact-info-list li .icon { font-size: 20px; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 5px; }
        .form-group input, .form-group textarea { width: 100%; padding: 11px; border: 1px solid var(--border-color); border-radius: 6px; box-sizing: border-box; background: var(--bg-body); color: var(--text-color); font-size: 14px; }
        .btn-submit { width: 100%; padding: 12px; background: #0078d4; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 15px; }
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
    <a href="consult.php">Đăng Ký Tư Vấn</a>
    <a href="contact.php" style="background:#495057;">Liên Hệ</a>
</div>

<div class="contact-wrapper">
    <div class="contact-grid">
        <!-- Thông tin liên hệ -->
        <div class="contact-card">
            <h2 style="color: #0078d4; margin-bottom: 10px;">Thông Tin Liên Hệ</h2>
            <p style="color: #666; font-size: 14px;">Chúng tôi luôn sẵn sàng lắng nghe và giải đáp mọi thắc mắc của bạn.</p>

            <ul class="contact-info-list">
                <li>
                    <span class="icon">📍</span>
                    <div>
                        <b>Địa chỉ cửa hàng:</b><br>
                        Số 14D Đồng Chầm, Sóc Sơn, Hà Nội
                    </div>
                </li>
                <li>
                    <span class="icon">📞</span>
                    <div>
                        <b>Hotline hỗ trợ:</b><br>
                        <a href="tel:0988123456" style="color: inherit; text-decoration: none;">0988 123 456</a> (8:00 - 22:00)
                    </div>
                </li>
                <li>
                    <span class="icon">✉️</span>
                    <div>
                        <b>Email dịch vụ:</b><br>
                        cskh@thoitrangonline.com
                    </div>
                </li>
                <li>
                    <span class="icon">⏰</span>
                    <div>
                        <b>Thời gian mở cửa:</b><br>
                        8:00 - 21:30 tất cả các ngày trong tuần
                    </div>
                </li>
            </ul>
        </div>

        <!-- Form gửi tin nhắn -->
        <div class="contact-card">
            <h2 style="margin-bottom: 10px;">Gửi Tin Nhắn Phản Hồi</h2>
            <p style="color: #666; font-size: 14px; margin-bottom: 20px;">Vui lòng điền thông tin để chúng tôi liên hệ lại sớm nhất.</p>

            <?php if ($msg_status): ?>
                <div class="alert-box <?= $status_type === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= $status_type === 'success' ? '🎉 ' : '⚠️ ' ?><?= htmlspecialchars($msg_status) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Họ và tên (*):</label>
                    <input type="text" name="fullname" required placeholder="Nhập họ và tên">
                </div>

                <div class="form-group">
                    <label>Địa chỉ Email (*):</label>
                    <input type="email" name="email" required placeholder="vidu@gmail.com">
                </div>

                <div class="form-group">
                    <label>Số điện thoại:</label>
                    <input type="tel" name="phone" placeholder="Nhập số điện thoại">
                </div>

                <div class="form-group">
                    <label>Nội dung lời nhắn (*):</label>
                    <textarea name="message" rows="4" required placeholder="Nhập câu hỏi hoặc phản hồi của bạn..."></textarea>
                </div>

                <button type="submit" class="btn-submit">Gửi Tin Nhắn Cho Chúng Tôi</button>
            </form>
        </div>
    </div>
</div>

<script src="send-animation.js"></script>
</body>
</html>