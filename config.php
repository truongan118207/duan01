<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Ho_Chi_Minh');

$host = '127.0.0.1';
$user = 'root';
$pass = ''; // Mặc định trên XAMPP để trống
$db   = 'shop_quan_ao';

// Cấu hình địa chỉ cố định của Shop & Tọa độ Google Maps
$SHOP_FIXED_ADDRESS = "Số 14D Đồng Chầm, Sóc Sơn, Hà Nội";
$SHOP_LAT = 21.2825;
$SHOP_LNG = 105.8542;
// Thay thế bằng Google Maps API Key của bạn nếu có (để kích hoạt đầy đủ Places & Directions API)
$GOOGLE_MAPS_API_KEY = ""; 

// Cấu hình tài khoản ngân hàng nhận thanh toán mã VietQR
$BANK_ID      = "MB"; // Mã ngân hàng: MB, VCB, TCB, VPB, ACB, BIDV, CTG, TPB,...
$BANK_NAME    = "MBBank (Ngân Hàng Quân Đội)";
$BANK_ACCOUNT = "0988123456";
$BANK_HOLDER  = "SHOP THOI TRANG ONLINE"; 

// Kết nối đến MySQL server
$conn = @new mysqli($host, $user, $pass);
if ($conn->connect_error) {
    http_response_code(503);
    $is_api_req = (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false)
        || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
    if ($is_api_req) {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode([
            'status'  => 'error',
            'message' => 'Hệ thống đang quá tải kết nối cơ sở dữ liệu, vui lòng thử lại sau giây lát.'
        ], JSON_UNESCAPED_UNICODE));
    }
    die("<div style='font-family:Segoe UI,sans-serif;padding:24px;color:#721c24;background:#f8d7da;border:1px solid #f5c6cb;border-radius:8px;max-width:650px;margin:40px auto;line-height:1.6;'>
        <h3 style='margin-top:0;'>⚠️ Chưa kết nối được MySQL trên XAMPP</h3>
        <p>Vui lòng mở <b>XAMPP Control Panel</b> và nhấn <b>Start</b> dịch vụ <b>MySQL</b> & <b>Apache</b>.</p>
        <small style='color:#666;'>Chi tiết lỗi: " . htmlspecialchars($conn->connect_error) . "</small>
    </div>");
}
$conn->set_charset("utf8mb4");

// Chỉ chạy Auto-Migration một lần (tránh lặp lại DDL/SHOW/COUNT trên mọi HTTP request)
$schema_flag = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shop_quan_ao_schema_v2.flag';
$db_ready = file_exists($schema_flag) && @$conn->select_db($db);

if (!$db_ready) {
// 1. Tự động tạo cơ sở dữ liệu nếu chưa tồn tại
$conn->query("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($db);

// 2. Tự động khởi tạo các bảng nếu chưa có
$conn->query("CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(255) NOT NULL,
    `price` DECIMAL(12, 2) NOT NULL DEFAULT 0,
    `description` TEXT NULL,
    `image` VARCHAR(500) NOT NULL,
    `stock` INT NOT NULL DEFAULT 50,
    `sizes` VARCHAR(100) DEFAULT 'S, M, L, XL',
    `colors` VARCHAR(100) DEFAULT 'Đen, Trắng',
    `category` VARCHAR(100) DEFAULT 'Áo Sơ Mi',
    `is_hot` TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `fullname` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NOT NULL,
    `payment_method` VARCHAR(100) DEFAULT 'COD',
    `shipping_fee` DECIMAL(10, 2) DEFAULT 0,
    `total_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0,
    `status` VARCHAR(50) DEFAULT 'Chờ xác nhận',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Đảm bảo cột status tồn tại nếu bảng orders đã tạo từ trước
$check_status_col = $conn->query("SHOW COLUMNS FROM `orders` LIKE 'status'");
if ($check_status_col && $check_status_col->num_rows == 0) {
    $conn->query("ALTER TABLE `orders` ADD COLUMN `status` VARCHAR(50) DEFAULT 'Chờ xác nhận' AFTER `total_amount`");
}

$conn->query("CREATE TABLE IF NOT EXISTS `coupons` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
    `value` DECIMAL(10, 2) NOT NULL,
    `min_order` DECIMAL(10, 2) DEFAULT 0,
    `description` VARCHAR(255) NULL,
    `start_hour` INT NULL DEFAULT NULL,
    `end_hour` INT NULL DEFAULT NULL,
    `valid_date` DATE NULL DEFAULT NULL,
    `is_flash_sale` TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Tự động thêm cột khung giờ sale nếu bảng coupons đã tồn tại từ trước
$chk_cp = $conn->query("SHOW COLUMNS FROM `coupons` LIKE 'start_hour'");
if ($chk_cp && $chk_cp->num_rows == 0) {
    $conn->query("ALTER TABLE `coupons` 
        ADD COLUMN `start_hour` INT NULL DEFAULT NULL AFTER `description`,
        ADD COLUMN `end_hour` INT NULL DEFAULT NULL AFTER `start_hour`,
        ADD COLUMN `valid_date` DATE NULL DEFAULT NULL AFTER `end_hour`,
        ADD COLUMN `is_flash_sale` TINYINT(1) DEFAULT 0 AFTER `valid_date`");
}

// Nạp các mã giảm giá mẫu nếu bảng trống
$check_c = $conn->query("SELECT COUNT(*) AS total FROM coupons");
if ($check_c && $check_c->fetch_assoc()['total'] == 0) {
    $conn->query("INSERT INTO `coupons` (`code`, `type`, `value`, `min_order`, `description`, `start_hour`, `end_hour`, `valid_date`, `is_flash_sale`) VALUES
    ('CHAOBAN', 'percent', 10, 200000, 'Giảm 10% cho đơn hàng từ 200k (Mọi lúc)', NULL, NULL, NULL, 0),
    ('FREESHIP', 'fixed', 25000, 300000, 'Hỗ trợ 25k phí ship cho đơn từ 300k', NULL, NULL, NULL, 0),
    ('VIP50K', 'fixed', 50000, 500000, 'Giảm ngay 50.000đ cho đơn VIP từ 500k', NULL, NULL, NULL, 0),
    ('NIGHTSALE', 'fixed', 40000, 200000, '⚡ Flash Sale Khung Giờ Đêm (20h - 24h) Giảm 40k', 20, 24, NULL, 1),
    ('FLASH12', 'percent', 20, 200000, '⚡ Khung Giờ Vàng Trưa (11h - 14h) Giảm 20%', 11, 14, NULL, 1),
    ('GOLDENHOUR', 'percent', 25, 300000, '⚡ Khung Giờ Vàng Tối (17h - 20h) Giảm 25%', 17, 20, NULL, 1),
    ('SALE1111', 'percent', 30, 150000, '🎉 Siêu Hội Sale 11/11 Giảm Sâu 30%', NULL, NULL, '2026-11-11', 1);");
} else {
    // Tự động chuẩn hóa dấu tiếng Việt cho bảng coupons nếu trước đó bị lỗi mã hóa font/dấu (?)
    $chk_q = $conn->query("SELECT COUNT(*) as q_cnt FROM `coupons` WHERE `description` LIKE '%?%'");
    if ($chk_q && $chk_q->fetch_assoc()['q_cnt'] > 0) {
        $conn->query("UPDATE `coupons` SET `description` = 'Giảm 10% cho đơn hàng từ 200k (Mọi lúc)' WHERE `code` = 'CHAOBAN'");
        $conn->query("UPDATE `coupons` SET `description` = 'Hỗ trợ 25k phí ship cho đơn từ 300k' WHERE `code` = 'FREESHIP'");
        $conn->query("UPDATE `coupons` SET `description` = 'Giảm ngay 50.000đ cho đơn VIP từ 500k' WHERE `code` = 'VIP50K'");
        $conn->query("UPDATE `coupons` SET `description` = '⚡ Flash Sale Khung Giờ Đêm (20h - 24h) Giảm 40k' WHERE `code` = 'NIGHTSALE'");
        $conn->query("UPDATE `coupons` SET `description` = '⚡ Khung Giờ Vàng Trưa (11h - 14h) Giảm 20%' WHERE `code` = 'FLASH12'");
        $conn->query("UPDATE `coupons` SET `description` = '⚡ Khung Giờ Vàng Tối (17h - 20h) Giảm 25%' WHERE `code` = 'GOLDENHOUR'");
        $conn->query("UPDATE `coupons` SET `description` = '🎉 Siêu Hội Sale 11/11 Giảm Sâu 30%' WHERE `code` = 'SALE1111'");
    }

    // Tự động bổ sung mã VIP100K (Giảm 100k cho đơn từ 500k) nếu chưa có
    $chk_vip100 = $conn->query("SELECT id FROM `coupons` WHERE `code` = 'VIP100K'");
    if ($chk_vip100 && $chk_vip100->num_rows == 0) {
        $conn->query("INSERT INTO `coupons` (`code`, `type`, `value`, `min_order`, `description`, `is_flash_sale`) VALUES ('VIP100K', 'fixed', 100000, 500000, 'Giảm ngay 100.000đ cho đơn hàng từ 500.000đ', 0)");
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS `order_details` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `price` DECIMAL(12, 2) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `size` VARCHAR(50) DEFAULT 'M',
    `color` VARCHAR(50) DEFAULT 'Mặc định',
    `subtotal` DECIMAL(12, 2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS `consultations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `fullname` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `height` VARCHAR(50) NULL,
    `weight` VARCHAR(50) NULL,
    `color` VARCHAR(100) NULL,
    `message` TEXT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS `contacts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `fullname` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(50) NULL,
    `message` TEXT NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// 3. Tự động chèn sản phẩm mẫu ban đầu nếu bảng sản phẩm đang trống
$check_p = $conn->query("SELECT COUNT(*) AS total FROM products");
$count = $check_p ? $check_p->fetch_assoc()['total'] : 0;
if ($count == 0) {
    $conn->query("INSERT INTO `products` (`name`, `price`, `description`, `image`, `stock`, `sizes`, `colors`, `category`, `is_hot`) VALUES
    ('Áo Sơ Mi Nam Oxford Trắng', 280000, 'Chất liệu vải Oxford dày dặn, thấm hút mồ hôi tốt, chống nhăn, phù hợp công sở và đi tiệc.', 'https://images.unsplash.com/photo-1596755094514-f87e34085b2c?w=600&h=600&fit=crop', 45, 'S, M, L, XL', 'Trắng, Xanh Nhạt', 'Áo Sơ Mi', 1),
    ('Áo Polo Nam Classic Phối Bo', 250000, 'Áo polo vải cá sấu cotton co giãn 4 chiều mềm mịn, bo cổ phối màu cá tính trẻ trung.', 'https://images.unsplash.com/photo-1581655353564-df123a1eb820?w=600&h=600&fit=crop', 60, 'M, L, XL, XXL', 'Đen, Trắng, Xanh Navy', 'Áo Polo', 1),
    ('Áo Thun Cổ Tròn Basic Cotton', 180000, 'Chất liệu 100% cotton định lượng 250gsm dày dặn, thoáng mát, form regular fit chuẩn Hàn Quốc.', 'https://images.unsplash.com/photo-1521572267360-ee0c2909d518?w=600&h=600&fit=crop', 100, 'S, M, L, XL', 'Đen, Trắng, Xám', 'Áo Thun', 1),
    ('Quần Jean Nam Slimfit Co Giãn', 390000, 'Quần jean chất liệu denim cao cấp co giãn nhẹ, tôn dáng, đường may chỉ đôi chắc chắn bền đẹp.', 'https://images.unsplash.com/photo-1542272604-780c96856592?w=600&h=600&fit=crop', 35, '29, 30, 31, 32', 'Xanh Đậm, Xanh Nhạt, Đen', 'Quần Jean', 1),
    ('Áo Khoác Gió Nam 2 Lớp Chống Nước', 350000, 'Áo khoác dù lót nỉ mềm ấm áp, lớp ngoài cản gió chống thấm nước đi mưa nhẹ tiện dụng.', 'https://images.unsplash.com/photo-1551028719-00167b16eac5?w=600&h=600&fit=crop', 40, 'M, L, XL', 'Đen, Xám Ghi', 'Áo Khoác', 0),
    ('Quần Kaki Công Sở Co Giãn Form Đứng', 320000, 'Vải kaki mềm mịn, bền màu, không xù lông, lịch sự sang trọng khi đi làm hoặc đi chơi.', 'https://images.unsplash.com/photo-1473966968600-fa801b869a1a?w=600&h=600&fit=crop', 50, '29, 30, 31, 32', 'Be, Đen, Xanh Rêu', 'Quần Kaki', 0);");
}

// Tạo index tối ưu truy vấn lọc/trạng thái nếu chưa có
$ensure_index = function($table, $index_name, $cols) use ($conn) {
    $chk = $conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '$index_name'");
    if ($chk && $chk->num_rows == 0) {
        @$conn->query("ALTER TABLE `$table` ADD INDEX `$index_name` ($cols)");
    }
};
$ensure_index('products', 'idx_products_hot_id', '`is_hot`, `id`');
$ensure_index('products', 'idx_products_cat', '`category`');
$ensure_index('orders', 'idx_orders_status', '`status`');
$ensure_index('orders', 'idx_orders_phone', '`phone`');

@file_put_contents($schema_flag, (string)time(), LOCK_EX);
} // End if (!$db_ready)

// Hàm trợ giúp định dạng tiền tệ VNĐ
function format_price($price) {
    return number_format($price, 0, ',', '.') . ' VNĐ';
}

// Hàm tự động cập nhật tiến trình trạng thái đơn hàng theo thời gian thực (có throttle 15s tránh quét bảng ở mọi request)
function auto_update_order_statuses($conn, $force = false) {
    if (!$conn) return;
    $sync_file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shop_quan_ao_order_sync.lock';
    if (!$force && file_exists($sync_file) && (time() - @filemtime($sync_file)) < 15) {
        return;
    }
    $fp = @fopen($sync_file, 'c+');
    if (!$fp) return;
    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        @fclose($fp);
        return;
    }
    clearstatcache(true, $sync_file);
    if (!$force && filesize($sync_file) > 0 && (time() - @filemtime($sync_file)) < 15) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return;
    }

    $now = time();
    // Lấy các đơn hàng chưa hoàn thành và chưa bị hủy
    $res = $conn->query("SELECT id, status, created_at FROM orders WHERE status NOT IN ('Hoàn thành', 'Đã giao thành công', 'Đã hủy')");
    if ($res) {
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        while ($row = $res->fetch_assoc()) {
            $created_time = !empty($row['created_at']) ? strtotime($row['created_at']) : $now;
            $diff_minutes = ($now - $created_time) / 60;
            $new_status = null;

            // Sau 1 phút kể từ khi đặt: tự động chuyển sang Đang đóng gói
            if ($row['status'] === 'Chờ xác nhận' && $diff_minutes >= 1) {
                $new_status = 'Đang đóng gói';
            // Sau 3 phút: tự động chuyển sang Đang giao hàng
            } elseif ($row['status'] === 'Đang đóng gói' && $diff_minutes >= 3) {
                $new_status = 'Đang giao hàng';
            // Sau 6 phút: tự động chuyển sang Hoàn thành (Đã giao hàng)
            } elseif ($row['status'] === 'Đang giao hàng' && $diff_minutes >= 6) {
                $new_status = 'Hoàn thành';
            }

            if ($new_status && $stmt) {
                $stmt->bind_param("si", $new_status, $row['id']);
                $stmt->execute();
            }
        }
        if ($stmt) $stmt->close();
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, (string)$now);
    fflush($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);
}

// Chạy tự động cập nhật trạng thái (được throttle mỗi 15 giây)
auto_update_order_statuses($conn);
?>