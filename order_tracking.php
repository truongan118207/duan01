<?php
require_once 'config.php';
require_once 'inc/icons.php';

$query = trim($_GET['q'] ?? '');
$order = null;
$order_items = [];
$error_msg = '';

if ($query !== '') {
    $clean_q = ltrim($query, '#');
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? OR phone = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("ss", $clean_q, $query);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();

    if ($order) {
        $order_id = (int)$order['id'];
        $items_stmt = $conn->prepare("SELECT * FROM order_details WHERE order_id = ?");
        $items_stmt->bind_param("i", $order_id);
        $items_stmt->execute();
        $items_result = $items_stmt->get_result();
        while ($item = $items_result->fetch_assoc()) {
            $order_items[] = $item;
        }
        $items_stmt->close();
    } else {
        $error_msg = 'Không tìm thấy đơn hàng. Hãy kiểm tra mã đơn hoặc số điện thoại rồi thử lại.';
    }

    $stmt->close();
}

$cart_count = 0;
if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += (int)$item['quantity'];
    }
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$status = $order['status'] ?? '';
$status_map = [
    'Chờ xác nhận' => ['step' => 0, 'class' => 'status-in-progress', 'icon' => 'clock'],
    'Đang đóng gói' => ['step' => 1, 'class' => 'status-in-progress', 'icon' => 'package'],
    'Đang giao hàng' => ['step' => 2, 'class' => 'status-in-progress', 'icon' => 'truck'],
    'Hoàn thành' => ['step' => 3, 'class' => 'status-complete', 'icon' => 'check'],
    'Đã giao thành công' => ['step' => 3, 'class' => 'status-complete', 'icon' => 'check'],
    'Đã hủy' => ['step' => -1, 'class' => 'status-cancelled', 'icon' => 'x']
];
$status_info = $status_map[$status] ?? ['step' => 0, 'class' => 'status-in-progress', 'icon' => 'clock'];
$tracking_steps = [
    ['label' => 'Chờ xác nhận', 'icon' => 'clock'],
    ['label' => 'Đang đóng gói', 'icon' => 'package'],
    ['label' => 'Đang giao hàng', 'icon' => 'truck'],
    ['label' => 'Đã giao', 'icon' => 'check']
];
$created_at = !empty($order['created_at']) ? strtotime($order['created_at']) : false;
$created_at_label = $created_at ? date('d/m/Y, H:i', $created_at) : 'Chưa có thông tin';
$shipping_header_active = 'tracking';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tra cứu đơn hàng | Fashion Studio</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="shipping-ui.css?v=<?= filemtime(__DIR__ . '/shipping-ui.css') ?>">
    <link rel="stylesheet" href="consultation-chat.css?v=<?= filemtime(__DIR__ . '/consultation-chat.css') ?>">
</head>
<body class="shipping-flow-page storefront-page dark-mode">
    <?php require 'inc/shipping-header.php'; ?>

    <main class="track-page">
        <section class="track-hero" aria-labelledby="track-title">
            <div class="track-hero-copy">
                <p class="shipping-page-eyebrow">HỖ TRỢ ĐƠN HÀNG</p>
                <h1 id="track-title">Theo dõi đơn hàng</h1>
                <p>Tra cứu tiến trình giao hàng bằng mã đơn hoặc số điện thoại đã dùng khi đặt hàng.</p>
            </div>

            <form method="GET" action="order_tracking.php" class="track-search-form" id="track-search">
                <label class="track-search-input-wrap">
                    <?= get_icon('search', '', 18) ?>
                    <span class="visually-hidden">Mã đơn hàng hoặc số điện thoại</span>
                    <input
                        type="text"
                        name="q"
                        value="<?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Ví dụ: #1024 hoặc 0988 123 456"
                        autocomplete="off"
                        required
                    >
                </label>
                <button type="submit">
                    <?= get_icon('search', '', 16) ?>
                    <span>Tra cứu đơn</span>
                </button>
            </form>
            <p class="track-search-help">
                <?= get_icon('shield-check', '', 16) ?>
                <span>Thông tin đơn hàng chỉ hiển thị sau khi mã đơn hoặc số điện thoại khớp với dữ liệu đặt hàng.</span>
            </p>
        </section>

        <?php if ($error_msg !== ''): ?>
            <div class="track-error-state" role="alert">
                <strong>Chưa tìm thấy đơn hàng</strong>
                <div><?= htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php elseif (!$order): ?>
            <section class="track-empty-state" aria-label="Hướng dẫn tra cứu">
                <span class="track-empty-icon"><?= get_icon('package', '', 20) ?></span>
                <div>
                    <h2>Nhập thông tin để bắt đầu tra cứu</h2>
                    <p>Mã đơn được hiển thị sau khi đặt hàng. Bạn cũng có thể dùng số điện thoại nhận hàng để tìm đơn gần nhất.</p>
                </div>
            </section>
        <?php else: ?>
            <section class="track-order-card" aria-labelledby="order-result-title">
                <div class="track-order-heading">
                    <div>
                        <p>Kết quả tra cứu</p>
                        <h2 id="order-result-title">Đơn hàng #<?= (int)$order['id'] ?></h2>
                    </div>
                    <span class="track-status-badge <?= htmlspecialchars($status_info['class'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= get_icon($status_info['icon'], '', 16) ?>
                        <?= htmlspecialchars($status !== '' ? $status : 'Chưa cập nhật', ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>

                <?php if ($status_info['step'] >= 0): ?>
                    <ol class="track-timeline" aria-label="Tiến trình đơn hàng">
                        <?php foreach ($tracking_steps as $index => $step): ?>
                            <?php
                                $step_class = '';
                                if ($index < $status_info['step']) {
                                    $step_class = 'done';
                                } elseif ($index === $status_info['step']) {
                                    $step_class = 'current';
                                }
                            ?>
                            <li class="<?= $step_class ?>" <?= $index === $status_info['step'] ? 'aria-current="step"' : '' ?>>
                                <span class="track-step-icon"><?= get_icon($step['icon'], '', 16) ?></span>
                                <span class="track-step-label"><?= htmlspecialchars($step['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else: ?>
                    <div class="track-cancelled-notice" role="status">
                        Đơn hàng đã được hủy. Nếu bạn cần hỗ trợ thêm, vui lòng liên hệ cửa hàng.
                    </div>
                <?php endif; ?>

                <h3 class="track-section-title">Thông tin nhận hàng</h3>
                <div class="track-order-info">
                    <div class="track-info-cell">
                        <span class="track-info-label">Người nhận</span>
                        <div class="track-info-value"><?= htmlspecialchars($order['fullname'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="track-info-cell">
                        <span class="track-info-label">Số điện thoại</span>
                        <div class="track-info-value"><?= htmlspecialchars($order['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="track-info-cell">
                        <span class="track-info-label">Ngày đặt</span>
                        <div class="track-info-value"><?= htmlspecialchars($created_at_label, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="track-info-cell">
                        <span class="track-info-label">Thanh toán</span>
                        <div class="track-info-value"><?= htmlspecialchars($order['payment_method'] ?? 'Chưa cập nhật', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="track-info-cell full">
                        <span class="track-info-label">Địa chỉ giao hàng</span>
                        <div class="track-info-value"><?= nl2br(htmlspecialchars($order['address'] ?? '', ENT_QUOTES, 'UTF-8')) ?></div>
                    </div>
                </div>

                <h3 class="track-section-title">Sản phẩm trong đơn</h3>
                <div class="track-items-wrap">
                    <table class="track-items-table">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Phân loại</th>
                                <th class="numeric">Đơn giá</th>
                                <th class="numeric">SL</th>
                                <th class="numeric">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($order_items)): ?>
                                <tr class="track-empty-row">
                                    <td colspan="5" class="track-empty-cell">Chưa có thông tin sản phẩm trong đơn hàng.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($order_items as $item): ?>
                                    <tr>
                                        <td data-label="Sản phẩm"><strong><?= htmlspecialchars($item['product_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td data-label="Phân loại">
                                            Size: <?= htmlspecialchars($item['size'] ?? '', ENT_QUOTES, 'UTF-8') ?><br>
                                            Màu: <?= htmlspecialchars($item['color'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td class="numeric" data-label="Đơn giá"><?= number_format((float)($item['price'] ?? 0), 0, ',', '.') ?>đ</td>
                                        <td class="numeric" data-label="Số lượng"><?= (int)($item['quantity'] ?? 0) ?></td>
                                        <td class="numeric" data-label="Thành tiền"><?= number_format((float)($item['subtotal'] ?? 0), 0, ',', '.') ?>đ</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="numeric" data-label="Phí vận chuyển">Phí vận chuyển</td>
                                <td class="numeric"><?= number_format((float)($order['shipping_fee'] ?? 0), 0, ',', '.') ?>đ</td>
                            </tr>
                            <tr class="track-total-row">
                                <td colspan="4" class="numeric" data-label="Tổng thanh toán">Tổng thanh toán</td>
                                <td class="numeric"><?= number_format((float)($order['total_amount'] ?? 0), 0, ',', '.') ?>đ</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="track-order-actions">
                    <a href="#track-search">
                        <?= get_icon('search', '', 15) ?>
                        <span>Tra cứu đơn khác</span>
                    </a>
                </div>
            </section>
        <?php endif; ?>
    </main>
    <?php require 'inc/consultation-chat.php'; ?>
</body>
</html>
