<?php
require_once 'config.php';
require_once 'inc/icons.php';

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
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="consultation-chat.css?v=<?= filemtime(__DIR__ . '/consultation-chat.css') ?>">
    <style>
        .contact-wrapper { max-width: 950px; margin: 40px auto; padding: 0 15px; }
        .contact-grid { display: grid; grid-template-columns: 1fr; gap: 30px; }
        @media(min-width: 768px) {
            .contact-grid { grid-template-columns: 1fr 1.2fr; }
        }
        .contact-card { background: var(--bg-card); padding: 30px; border-radius: 8px; border: 1px solid var(--border-color); box-shadow: none; }
        .contact-info-list { list-style: none; padding: 0; margin: 20px 0; }
        .contact-info-list li { margin-bottom: 15px; font-size: 14px; line-height: 1.6; display: flex; gap: 12px; }
        .contact-info-list li .icon { color: var(--text-muted); }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 5px; }
        .form-group input, .form-group textarea { width: 100%; padding: 11px; border: 1px solid var(--border-color); border-radius: 6px; box-sizing: border-box; background: var(--bg-body); color: var(--text-color); font-size: 14px; }
        .btn-submit { width: 100%; padding: 12px; background: var(--primary-color); color: #111; border: 1px solid var(--primary-color); border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 15px; }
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
    <a href="consult.php">Đăng Ký Tư Vấn</a>
    <a href="contact.php" class="active">Liên Hệ</a>
</div>

<div class="contact-wrapper">
    <div class="contact-grid">
        <!-- Thông tin liên hệ -->
        <div class="contact-card">
            <h2>Thông tin liên hệ</h2>
            <p class="contact-intro">Chúng tôi luôn sẵn sàng lắng nghe và giải đáp mọi thắc mắc của bạn.</p>

            <ul class="contact-info-list">
                <li>
                    <span class="icon"><?= get_icon('map-pin', '', 18) ?></span>
                    <div>
                        <b>Địa chỉ cửa hàng:</b><br>
                        Số 14D Đồng Chầm, Sóc Sơn, Hà Nội
                    </div>
                </li>
                <li>
                    <span class="icon"><?= get_icon('phone', '', 18) ?></span>
                    <div>
                        <b>Hotline hỗ trợ:</b><br>
                        <a href="tel:0988123456">0988 123 456</a> (8:00 - 22:00)
                    </div>
                </li>
                <li>
                    <span class="icon"><?= get_icon('mail', '', 18) ?></span>
                    <div>
                        <b>Email dịch vụ:</b><br>
                        cskh@thoitrangonline.com
                    </div>
                </li>
                <li>
                    <span class="icon"><?= get_icon('clock', '', 18) ?></span>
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
            <p class="contact-intro">Vui lòng điền thông tin để chúng tôi liên hệ lại sớm nhất.</p>

            <?php if ($msg_status): ?>
                <div class="alert-box <?= $status_type === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= htmlspecialchars($msg_status) ?>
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
<?php require 'inc/consultation-chat.php'; ?>
</body>
</html>