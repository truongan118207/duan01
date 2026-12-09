<?php
require_once '../config/db.php';
require_once 'auth.php';
require_once 'includes/functions.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'save_shipping') {
                $shippingFee = filter_var($_POST['shipping_fee'] ?? null, FILTER_VALIDATE_INT);
                $freeThreshold = filter_var($_POST['free_shipping_threshold'] ?? null, FILTER_VALIDATE_INT);
                if ($shippingFee === false || $shippingFee < 0 || $freeThreshold === false || $freeThreshold < 0) {
                    throw new RuntimeException('Phí vận chuyển và ngưỡng Freeship phải là số không âm.');
                }
                $setting = $conn->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                mysqli_begin_transaction($conn);
                try {
                    $key = 'shipping_fee';
                    $value = (string)$shippingFee;
                    $setting->bind_param('ss', $key, $value);
                    if (!$setting->execute()) {
                        throw new RuntimeException('Không thể lưu phí vận chuyển.');
                    }
                    $key = 'free_shipping_threshold';
                    $value = (string)$freeThreshold;
                    $setting->bind_param('ss', $key, $value);
                    if (!$setting->execute()) {
                        throw new RuntimeException('Không thể lưu ngưỡng Freeship.');
                    }
                    if (!mysqli_commit($conn)) {
                        throw new RuntimeException('Không thể hoàn tất lưu cấu hình vận chuyển.');
                    }
                } catch (Throwable $exception) {
                    mysqli_rollback($conn);
                    throw $exception;
                }
                admin_flash('success', 'Đã lưu cấu hình vận chuyển.');
                header('Location: promotions.php');
                exit;
            }
            if ($action === 'delete_coupon') {
                $couponId = filter_var($_POST['coupon_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$couponId || $couponId < 1) {
                    throw new RuntimeException('Mã khuyến mãi không hợp lệ.');
                }
                $delete = $conn->prepare('DELETE FROM coupons WHERE id = ?');
                $delete->bind_param('i', $couponId);
                $delete->execute();
                admin_flash('success', 'Đã xóa mã khuyến mãi.');
                header('Location: promotions.php');
                exit;
            }
            if ($action === 'save_coupon') {
                $couponId = filter_var($_POST['coupon_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $code = strtoupper(trim($_POST['code'] ?? ''));
                $type = $_POST['type'] ?? '';
                $value = filter_var($_POST['value'] ?? null, FILTER_VALIDATE_FLOAT);
                $minimum = filter_var($_POST['min_order'] ?? null, FILTER_VALIDATE_FLOAT);
                $limitInput = trim($_POST['usage_limit'] ?? '');
                $usageLimit = $limitInput === '' ? null : filter_var($limitInput, FILTER_VALIDATE_INT);
                $expiresAt = trim($_POST['expires_at'] ?? '');
                $expiryDate = $expiresAt === '' ? null : DateTime::createFromFormat('!Y-m-d', $expiresAt);
                if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code) || !in_array($type, ['percent', 'fixed'], true)
                    || $value === false || $value <= 0 || ($type === 'percent' && $value > 100)
                    || $minimum === false || $minimum < 0
                    || ($limitInput !== '' && ($usageLimit === false || $usageLimit < 1))
                    || ($expiresAt !== '' && (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiresAt))) {
                    throw new RuntimeException('Vui lòng kiểm tra mã, mức giảm, đơn tối thiểu, giới hạn lượt dùng và ngày hết hạn.');
                }
                $description = trim($_POST['description'] ?? '');
                $expiry = $expiresAt === '' ? null : $expiresAt;
                if ($couponId > 0) {
                    $save = $conn->prepare('UPDATE coupons SET code = ?, type = ?, value = ?, min_order = ?, description = ?, usage_limit = ?, expires_at = ? WHERE id = ?');
                    $save->bind_param('ssddsisi', $code, $type, $value, $minimum, $description, $usageLimit, $expiry, $couponId);
                } else {
                    $save = $conn->prepare('INSERT INTO coupons (code, type, value, min_order, description, usage_limit, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $save->bind_param('ssddsis', $code, $type, $value, $minimum, $description, $usageLimit, $expiry);
                }
                if (!$save->execute()) {
                    throw new RuntimeException('Không thể lưu mã khuyến mãi. Mã có thể đã tồn tại.');
                }
                admin_flash('success', 'Đã lưu mã khuyến mãi.');
                header('Location: promotions.php');
                exit;
            }
            throw new RuntimeException('Thao tác không hợp lệ.');
        } catch (Throwable $exception) {
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Không thể lưu dữ liệu do lỗi cơ sở dữ liệu.';
        }
    }
}

$couponRows = $conn->query('SELECT id, code, type, value, min_order, description, usage_limit, used_count, COALESCE(expires_at, valid_date) AS expires_at FROM coupons ORDER BY id DESC');
$editCoupon = null;
$editCouponId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
if ($editCouponId > 0) {
    $editCouponStmt = $conn->prepare('SELECT id, code, type, value, min_order, description, usage_limit, expires_at FROM coupons WHERE id = ?');
    $editCouponStmt->bind_param('i', $editCouponId);
    $editCouponStmt->execute();
    $editCoupon = $editCouponStmt->get_result()->fetch_assoc();
}
$settings = ['shipping_fee' => '20000', 'free_shipping_threshold' => '500000'];
$settingsResult = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('shipping_fee', 'free_shipping_threshold')");
while ($row = $settingsResult->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$csrfToken = admin_csrf_token();
$page_title = 'Khuyến mãi & vận chuyển';
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<main class="admin-main">
    <div class="page-heading"><div><h1>Khuyến mãi & vận chuyển</h1><p>Quản lý mã giảm giá, giới hạn sử dụng và phí giao hàng</p></div></div>
    <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= admin_e($error) ?></div><?php endif; ?>
    <section class="card">
        <div class="card-heading"><h2>Cấu hình vận chuyển</h2></div>
        <form method="post" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= admin_e($csrfToken) ?>"><input type="hidden" name="action" value="save_shipping">
            <div class="field"><label for="shipping_fee">Phí vận chuyển mặc định (VNĐ)</label><input class="input" type="number" min="0" id="shipping_fee" name="shipping_fee" required value="<?= admin_e($settings['shipping_fee']) ?>"></div>
            <div class="field"><label for="free_shipping_threshold">Ngưỡng Freeship (VNĐ)</label><input class="input" type="number" min="0" id="free_shipping_threshold" name="free_shipping_threshold" required value="<?= admin_e($settings['free_shipping_threshold']) ?>"></div>
            <div class="field-full form-actions"><button class="btn btn-primary" type="submit">Lưu cấu hình</button></div>
        </form>
    </section>
    <section class="card" style="margin-top:20px">
        <div class="card-heading"><h2><?= $editCoupon ? 'Cập nhật mã giảm giá' : 'Thêm mã giảm giá' ?></h2><?php if ($editCoupon): ?><a class="btn btn-sm" href="promotions.php">Hủy sửa</a><?php endif; ?></div>
        <form method="post" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= admin_e($csrfToken) ?>"><input type="hidden" name="action" value="save_coupon"><input type="hidden" name="coupon_id" value="<?= (int)($editCoupon['id'] ?? 0) ?>">
            <div class="field"><label for="code">Mã code</label><input class="input" id="code" name="code" required maxlength="50" pattern="[A-Za-z0-9_-]{3,50}" placeholder="VD: SALE10" value="<?= admin_e($editCoupon['code'] ?? '') ?>"></div>
            <div class="field"><label for="type">Loại giảm</label><select class="select" id="type" name="type"><option value="percent" <?= ($editCoupon['type'] ?? '') === 'percent' ? 'selected' : '' ?>>Phần trăm (%)</option><option value="fixed" <?= ($editCoupon['type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Số tiền (VNĐ)</option></select></div>
            <div class="field"><label for="value">Mức giảm</label><input class="input" id="value" type="number" name="value" min="1" step="0.01" required value="<?= admin_e($editCoupon['value'] ?? '') ?>"></div>
            <div class="field"><label for="min_order">Đơn hàng tối thiểu (VNĐ)</label><input class="input" id="min_order" type="number" name="min_order" min="0" value="<?= admin_e($editCoupon['min_order'] ?? '0') ?>" required></div>
            <div class="field"><label for="usage_limit">Giới hạn lượt dùng (để trống = không giới hạn)</label><input class="input" id="usage_limit" type="number" name="usage_limit" min="1" value="<?= admin_e($editCoupon['usage_limit'] ?? '') ?>"></div>
            <div class="field"><label for="expires_at">Ngày hết hạn</label><input class="input" id="expires_at" type="date" name="expires_at" value="<?= admin_e($editCoupon['expires_at'] ?? '') ?>"></div>
            <div class="field field-full"><label for="description">Mô tả</label><input class="input" id="description" name="description" maxlength="255" value="<?= admin_e(admin_without_emoji($editCoupon['description'] ?? '')) ?>"></div>
            <div class="field-full form-actions"><button class="btn btn-primary" type="submit"><?= $editCoupon ? 'Lưu thay đổi' : 'Tạo mã giảm giá' ?></button></div>
        </form>
    </section>
    <section class="card" style="margin-top:20px">
        <div class="card-heading"><h2>Danh sách mã giảm giá</h2></div>
        <div class="table-wrap"><table><thead><tr><th>Mã</th><th>Mức giảm</th><th>Đơn tối thiểu</th><th>Lượt dùng</th><th>Hết hạn</th><th>Mô tả</th><th></th></tr></thead><tbody>
        <?php if ($couponRows->num_rows): while ($coupon = $couponRows->fetch_assoc()): ?>
            <tr><td><strong><?= admin_e($coupon['code']) ?></strong></td><td><?= $coupon['type'] === 'percent' ? admin_e($coupon['value']) . '%' : admin_money($coupon['value']) ?></td><td><?= admin_money($coupon['min_order']) ?></td><td class="numeric"><?= (int)$coupon['used_count'] ?> / <?= $coupon['usage_limit'] === null ? 'Không giới hạn' : (int)$coupon['usage_limit'] ?></td><td><?= admin_e($coupon['expires_at'] ?: 'Không hết hạn') ?></td><td><?= admin_e(admin_without_emoji($coupon['description'])) ?></td><td><div class="toolbar"><a class="btn btn-sm" href="promotions.php?edit=<?= (int)$coupon['id'] ?>">Sửa</a><form method="post" onsubmit="return confirm('Xóa mã giảm giá này?')"><input type="hidden" name="csrf_token" value="<?= admin_e($csrfToken) ?>"><input type="hidden" name="action" value="delete_coupon"><input type="hidden" name="coupon_id" value="<?= (int)$coupon['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Xóa</button></form></div></td></tr>
        <?php endwhile; else: ?><tr><td colspan="7" class="empty">Chưa có mã khuyến mãi.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</main>
<script>document.getElementById('type').addEventListener('change', function(){document.getElementById('value').max=this.value==='percent'?'100':'';}); if(window.lucide) lucide.createIcons({attrs:{'stroke-width':1.75}});</script>
</body></html>
