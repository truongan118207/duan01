<?php
require_once '../config/db.php';
require_once 'auth.php';
require_once 'includes/functions.php';

$search = trim($_GET['q'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$where = [];
$types = '';
$params = [];
if ($search !== '') {
    if (ctype_digit($search)) {
        $where[] = '(id = ? OR phone LIKE ?)';
        $types .= 'is';
        $params[] = (int)$search;
        $params[] = '%' . $search . '%';
    } else {
        $where[] = 'phone LIKE ?';
        $types .= 's';
        $params[] = '%' . $search . '%';
    }
}
if (in_array($filterStatus, admin_statuses(), true)) {
    $where[] = 'status = ?';
    $types .= 's';
    $params[] = $filterStatus;
}
$sql = 'SELECT id, fullname, phone, address, total_amount, status, created_at FROM orders'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200';
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result();
$page_title = 'Đơn hàng';
include 'includes/header.php';
include 'includes/sidebar.php';
$csrfToken = admin_csrf_token();
?>
<main class="admin-main">
    <div class="page-heading"><div><h1>Đơn hàng</h1><p>Tìm kiếm, xem chi tiết và cập nhật trạng thái đơn hàng</p></div></div>
    <section class="card">
        <form class="filter-row no-print" method="get">
            <div class="field"><label for="q">Mã đơn hoặc số điện thoại</label><input class="input" id="q" name="q" value="<?= admin_e($search) ?>" placeholder="Ví dụ: 105 hoặc 09..."></div>
            <div class="field"><label for="status">Trạng thái</label><select class="select" name="status" id="status"><option value="">Tất cả trạng thái</option><?php foreach (admin_statuses() as $status): ?><option value="<?= admin_e($status) ?>" <?= $filterStatus === $status ? 'selected' : '' ?>><?= admin_e($status) ?></option><?php endforeach; ?></select></div>
            <button class="btn btn-primary" type="submit"><i data-lucide="search"></i>Lọc đơn hàng</button>
            <a class="btn" href="orders.php">Xóa bộ lọc</a>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Mã đơn</th><th>Người nhận</th><th>Số điện thoại</th><th>Địa chỉ</th><th>Tổng tiền</th><th>Trạng thái</th><th>Ngày đặt</th><th></th></tr></thead><tbody>
        <?php if ($orders->num_rows): while ($order = $orders->fetch_assoc()): ?>
            <tr data-order-row="<?= (int)$order['id'] ?>">
                <td><strong>#<?= (int)$order['id'] ?></strong></td><td><?= admin_e($order['fullname']) ?></td><td><?= admin_e($order['phone']) ?></td><td><?= admin_e($order['address']) ?></td>
                <td class="money"><?= admin_money($order['total_amount']) ?></td>
                <td><select class="select order-status" data-id="<?= (int)$order['id'] ?>" data-current="<?= admin_e($order['status'] ?: 'Chờ xác nhận') ?>" aria-label="Trạng thái đơn #<?= (int)$order['id'] ?>" <?= $order['status'] === 'Đã hủy' ? 'disabled' : '' ?>><?php foreach (admin_statuses() as $status): ?><option value="<?= admin_e($status) ?>" <?= $order['status'] === $status || ($status === 'Hoàn thành' && $order['status'] === 'Đã giao thành công') ? 'selected' : '' ?>><?= admin_e($status) ?></option><?php endforeach; ?></select></td>
                <td class="text-muted"><?= admin_e($order['created_at'] ?? '') ?></td><td><button class="btn btn-sm order-detail" type="button" data-id="<?= (int)$order['id'] ?>">Chi tiết</button></td>
            </tr>
        <?php endwhile; else: ?><tr><td colspan="8" class="empty">Không tìm thấy đơn hàng phù hợp.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</main>
<div class="modal" id="orderModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-panel"><div class="modal-head"><h2 id="modalTitle">Chi tiết đơn hàng</h2><button class="btn btn-sm" type="button" id="closeModal" aria-label="Đóng">Đóng</button></div><div id="orderDetailContent"></div><div class="toolbar no-print"><button class="btn btn-primary" id="printInvoice" type="button"><i data-lucide="printer"></i>In hóa đơn</button></div></div>
</div>
<script>
const modal = document.getElementById('orderModal');
const detailContent = document.getElementById('orderDetailContent');
const orderCsrfToken = <?= json_encode($csrfToken) ?>;
async function readJsonResponse(response) {
    try {
        return await response.json();
    } catch (error) {
        throw new Error('Máy chủ trả về dữ liệu không hợp lệ. Hãy tải lại trang và thử lại.');
    }
}
document.querySelectorAll('.order-detail').forEach(button => button.addEventListener('click', async () => {
    detailContent.innerHTML = '<p class="empty">Đang tải chi tiết...</p>';
    modal.classList.add('open');
    try {
        const response = await fetch('ajax/order_detail.php?id=' + encodeURIComponent(button.dataset.id), {headers:{'Accept':'application/json'}});
        const result = await readJsonResponse(response);
        if (!response.ok || !result.success) throw new Error(result.message || 'Không thể tải đơn hàng.');
        const o = result.order;
        const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
        detailContent.innerHTML = `<div class="print-only"><h1>Hóa đơn #${esc(o.id)}</h1></div>
            <div class="order-detail-grid"><div class="detail-item"><small>Người nhận</small>${esc(o.fullname)}</div><div class="detail-item"><small>Số điện thoại</small>${esc(o.phone)}</div><div class="detail-item"><small>Địa chỉ nhận</small>${esc(o.address)}</div><div class="detail-item"><small>Ngày đặt · Trạng thái</small>${esc(o.created_at)} · ${esc(o.status)}</div></div>
            <div class="table-wrap"><table><thead><tr><th>Sản phẩm</th><th>Size / Màu</th><th>SL</th><th>Đơn giá</th><th>Tạm tính</th></tr></thead><tbody>${o.items.map(item => `<tr><td>${esc(item.product_name)}</td><td>${esc(item.size)} / ${esc(item.color)}</td><td>${esc(item.quantity)}</td><td>${esc(item.price_formatted)}</td><td>${esc(item.subtotal_formatted)}</td></tr>`).join('')}</tbody></table></div>
            <div class="order-detail-grid" style="margin-top:16px"><div class="detail-item"><small>Phí vận chuyển</small>${esc(o.shipping_formatted)}</div><div class="detail-item"><small>Mã giảm giá</small>${esc(o.coupon_code || 'Không sử dụng')} · Giảm ${esc(o.discount_formatted)}</div><div class="detail-item"><small>Tổng thanh toán</small><strong>${esc(o.total_formatted)}</strong></div></div>`;
        if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.75}});
    } catch (error) {
        detailContent.innerHTML = '<div class="notice error">' + error.message.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c])) + '</div>';
    }
}));
document.getElementById('closeModal').addEventListener('click', () => modal.classList.remove('open'));
modal.addEventListener('click', event => { if (event.target === modal) modal.classList.remove('open'); });
document.getElementById('printInvoice').addEventListener('click', () => window.print());
document.querySelectorAll('.order-status').forEach(select => select.addEventListener('change', async () => {
    const previous = select.dataset.current;
    if (select.value === 'Đã hủy' && !confirm('Hủy đơn hàng? Tồn kho sẽ được hoàn lại.')) { select.value = previous; return; }
    const body = new URLSearchParams({csrf_token:orderCsrfToken,order_id:select.dataset.id,status:select.value});
    try {
        const response = await fetch('ajax/update_order.php', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body});
        const result = await readJsonResponse(response);
        if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật trạng thái.');
        select.dataset.current = select.value;
        if (select.value === 'Đã hủy') select.disabled = true;
    } catch (error) { alert(error.message); window.location.reload(); }
}));
if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.75}});
</script>
</body></html>
