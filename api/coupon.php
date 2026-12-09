<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$action = $_GET['action'] ?? 'apply';

$current_hour     = intval(date('G')); // 0 - 23
$current_date     = date('Y-m-d');
$current_time_str = date('H:i');

// 1. Lấy danh sách các voucher đang mở trong khung giờ / ngày hiện tại
if ($action === 'active_sales' || $action === 'list') {
    $coupons_res = $conn->query("SELECT * FROM coupons ORDER BY is_flash_sale DESC, value DESC");
    $list = [];

    while ($c = $coupons_res->fetch_assoc()) {
        $is_active_now = true;
        $reason = "";

        // Kiểm tra khung giờ
        if ($c['start_hour'] !== null && $c['end_hour'] !== null) {
            $sh = intval($c['start_hour']);
            $eh = intval($c['end_hour']);
            if ($current_hour < $sh || $current_hour >= $eh) {
                $is_active_now = false;
                $reason = "Mở lúc {$sh}:00 - {$eh}:00 hàng ngày";
            }
        }

        // Kiểm tra ngày áp dụng
        if ($c['valid_date'] !== null) {
            if ($c['valid_date'] !== $current_date) {
                $is_active_now = false;
                $reason = "Áp dụng ngày " . date('d/m/Y', strtotime($c['valid_date']));
            }
        }
        if (!empty($c['expires_at']) && $c['expires_at'] < $current_date) {
            $is_active_now = false;
            $reason = 'Mã đã hết hạn ngày ' . date('d/m/Y', strtotime($c['expires_at']));
        }
        if ($c['usage_limit'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) {
            $is_active_now = false;
            $reason = 'Mã đã hết lượt sử dụng';
        }

        $clean_desc = trim(preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', (string)($c['description'] ?? '')));

        $list[] = [
            'id'            => $c['id'],
            'code'          => strtoupper($c['code']),
            'type'          => $c['type'],
            'value'         => floatval($c['value']),
            'value_display' => $c['type'] === 'percent' ? $c['value'] . '%' : number_format($c['value'], 0, ',', '.') . 'đ',
            'min_order'     => floatval($c['min_order']),
            'min_order_text'=> number_format($c['min_order'], 0, ',', '.') . ' VNĐ',
            'description'   => $clean_desc,
            'start_hour'    => $c['start_hour'],
            'end_hour'      => $c['end_hour'],
            'valid_date'    => $c['valid_date'],
            'expires_at'    => $c['expires_at'],
            'usage_limit'   => $c['usage_limit'],
            'used_count'    => intval($c['used_count']),
            'is_flash_sale' => intval($c['is_flash_sale']),
            'is_active_now' => $is_active_now,
            'time_note'     => $reason ?: 'Đang áp dụng'
        ];
    }

    // Tính thời gian đếm ngược đến cuối khung giờ hiện tại (cho đồng hồ đếm ngược)
    $next_cutoff_hour = ($current_hour < 14) ? 14 : (($current_hour < 20) ? 20 : 24);
    $seconds_remaining = (new DateTime(date('Y-m-d') . " $next_cutoff_hour:00:00"))->getTimestamp() - time();
    if ($seconds_remaining < 0) $seconds_remaining = 3600;

    echo json_encode([
        'status'            => 'success',
        'current_time'      => $current_time_str,
        'current_date'      => $current_date,
        'seconds_remaining' => $seconds_remaining,
        'coupons'           => $list
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Xử lý áp dụng mã giảm giá khi thanh toán
$code = trim($_POST['code'] ?? '');
$total_amount = floatval($_POST['total_amount'] ?? 0);

if ($code === '' || $total_amount < 0) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập mã giảm giá!'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $conn->prepare("SELECT * FROM coupons WHERE UPPER(code) = UPPER(?) LIMIT 1");
$stmt->bind_param("s", $code);
$stmt->execute();
$coupon = $stmt->get_result()->fetch_assoc();

if (!$coupon) {
    echo json_encode(['status' => 'error', 'message' => 'Mã giảm giá không tồn tại!'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($coupon['usage_limit'] !== null && (int)$coupon['used_count'] >= (int)$coupon['usage_limit']) {
    echo json_encode(['status' => 'error', 'message' => 'Mã giảm giá đã hết lượt sử dụng.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!empty($coupon['expires_at']) && $coupon['expires_at'] < $current_date) {
    echo json_encode(['status' => 'error', 'message' => 'Mã giảm giá đã hết hạn.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// KIỂM TRA KHUNG GIỜ VÀNG (FLASH SALE HOURS)
if ($coupon['start_hour'] !== null && $coupon['end_hour'] !== null) {
    $sh = intval($coupon['start_hour']);
    $eh = intval($coupon['end_hour']);

    if ($current_hour < $sh || $current_hour >= $eh) {
        echo json_encode([
            'status'  => 'error',
            'message' => "Mã '{$coupon['code']}' chỉ áp dụng trong khung giờ từ {$sh}:00 đến {$eh}:00 (Hiện tại là $current_time_str)."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// KIỂM TRA NGÀY ÁP DỤNG (FLASH SALE DATE)
if ($coupon['valid_date'] !== null) {
    if ($coupon['valid_date'] !== $current_date) {
        $formatted_date = date('d/m/Y', strtotime($coupon['valid_date']));
        echo json_encode([
            'status'  => 'error',
            'message' => "Mã '{$coupon['code']}' chỉ áp dụng duy nhất trong ngày $formatted_date."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// KIỂM TRA ĐIỀU KIỆN ĐƠN HÀNG TỐI THIỂU
if ($total_amount < floatval($coupon['min_order'])) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Mã này chỉ áp dụng cho đơn hàng từ ' . number_format($coupon['min_order'], 0, ',', '.') . ' VNĐ trở lên!'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// TÍNH TOÁN GIẢM GIÁ
$discount = 0;
if ($coupon['type'] === 'percent') {
    $discount = ($total_amount * floatval($coupon['value'])) / 100;
} else {
    $discount = floatval($coupon['value']);
}

$discount = min($discount, $total_amount); // Không giảm quá tổng tiền
$final_total = max(0, $total_amount - $discount);

echo json_encode([
    'status'          => 'success',
    'code'            => strtoupper($coupon['code']),
    'discount'        => $discount,
    'discount_text'   => number_format($discount, 0, ',', '.') . ' VNĐ',
    'description'     => trim(preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', (string)($coupon['description'] ?? ''))),
    'is_flash_sale'   => intval($coupon['is_flash_sale']),
    'new_total'       => $final_total,
    'new_total_text'  => number_format($final_total, 0, ',', '.') . ' VNĐ'
], JSON_UNESCAPED_UNICODE);
?>