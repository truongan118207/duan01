<?php
require_once '../config/db.php';
require_once 'auth.php';
require_once 'includes/functions.php';

$range = is_string($_GET['range'] ?? null) ? $_GET['range'] : '7d';
$today = date('Y-m-d');
$rangeNotice = '';
if ($range === 'month') {
    $from = date('Y-m-01');
    $to = $today;
} elseif ($range === 'custom') {
    $from = is_string($_GET['from'] ?? null) ? $_GET['from'] : $today;
    $to = is_string($_GET['to'] ?? null) ? $_GET['to'] : $today;
    $fromDate = DateTime::createFromFormat('!Y-m-d', $from);
    $toDate = DateTime::createFromFormat('!Y-m-d', $to);
    if (!$fromDate || !$toDate || $fromDate->format('Y-m-d') !== $from || $toDate->format('Y-m-d') !== $to || $from > $to) {
        $from = $today;
        $to = $today;
    } elseif ($fromDate->diff($toDate)->days > 365) {
        $from = $toDate->modify('-365 days')->format('Y-m-d');
        $rangeNotice = 'Khoảng thời gian biểu đồ được giới hạn tối đa 366 ngày.';
    }
} else {
    $range = '7d';
    $from = date('Y-m-d', strtotime('-6 days'));
    $to = $today;
}

$kpi = $conn->query("SELECT COUNT(*) AS order_count,
    COALESCE(SUM(CASE WHEN status <> 'Đã hủy' THEN total_amount ELSE 0 END), 0) AS revenue
    FROM orders")->fetch_assoc();
$productKpi = $conn->query("SELECT COUNT(*) AS product_count, COALESCE(SUM(stock), 0) AS total_stock FROM products")->fetch_assoc();
$consultKpi = $conn->query("SELECT COUNT(*) AS waiting_count FROM consultations WHERE status = 'pending'")->fetch_assoc();

$daily = [];
$chartStmt = $conn->prepare("SELECT DATE(created_at) AS order_date,
    COALESCE(SUM(CASE WHEN status <> 'Đã hủy' THEN total_amount ELSE 0 END), 0) AS revenue,
    SUM(CASE WHEN status <> 'Đã hủy' THEN 1 ELSE 0 END) AS order_count
    FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY order_date");
$chartStmt->bind_param('ss', $from, $to);
$chartStmt->execute();
$chartResult = $chartStmt->get_result();
while ($row = $chartResult->fetch_assoc()) {
    $daily[$row['order_date']] = $row;
}
$labels = $revenues = $ordersByDay = [];
$periodDays = max(1, (int)((strtotime($to) - strtotime($from)) / 86400) + 1);
for ($i = 0; $i < $periodDays; $i++) {
    $day = date('Y-m-d', strtotime($from . ' +' . $i . ' days'));
    $labels[] = date('d/m', strtotime($day));
    $revenues[] = (float)($daily[$day]['revenue'] ?? 0);
    $ordersByDay[] = (int)($daily[$day]['order_count'] ?? 0);
}

$statusLabels = admin_statuses();
$statusCounts = array_fill_keys($statusLabels, 0);
$statusResult = $conn->query("SELECT status, COUNT(*) AS total FROM orders GROUP BY status");
while ($row = $statusResult->fetch_assoc()) {
    $key = $row['status'] === 'Đã giao thành công' ? 'Hoàn thành' : ($row['status'] ?: 'Chờ xác nhận');
    if (isset($statusCounts[$key])) {
        $statusCounts[$key] += (int)$row['total'];
    }
}
$recentOrders = $conn->query("SELECT id, fullname, phone, total_amount, status, created_at FROM orders ORDER BY id DESC LIMIT 5");
$page_title = 'Tổng quan';
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<main class="admin-main">
    <div class="page-heading"><div><h1>Tổng quan</h1><p>Tình hình hoạt động của cửa hàng</p></div></div>
    <section class="grid kpi-grid">
        <article class="card kpi-card"><div class="kpi-label">Tổng doanh thu</div><div class="kpi-value"><?= admin_money($kpi['revenue']) ?></div><span class="kpi-icon"><i data-lucide="banknote"></i></span></article>
        <article class="card kpi-card"><div class="kpi-label">Đơn hàng đã đặt</div><div class="kpi-value numeric"><?= number_format((int)$kpi['order_count']) ?></div><span class="kpi-icon"><i data-lucide="shopping-bag"></i></span></article>
        <article class="card kpi-card"><div class="kpi-label">Sản phẩm trong kho</div><div class="kpi-value numeric"><?= number_format((int)$productKpi['total_stock']) ?><small class="text-muted"> · <?= number_format((int)$productKpi['product_count']) ?> mẫu</small></div><span class="kpi-icon"><i data-lucide="package"></i></span></article>
        <article class="card kpi-card"><div class="kpi-label">Khách chờ tư vấn</div><div class="kpi-value numeric"><?= number_format((int)$consultKpi['waiting_count']) ?></div><span class="kpi-icon"><i data-lucide="messages-square"></i></span></article>
    </section>
    <section class="grid dashboard-grid">
        <article class="card">
            <div class="card-heading"><h2>Doanh thu và số đơn</h2><span class="text-muted">VNĐ</span></div>
            <form class="filter-row no-print" method="get">
                <div class="field"><label for="range">Khoảng thời gian</label><select class="select" name="range" id="range"><option value="7d" <?= $range === '7d' ? 'selected' : '' ?>>7 ngày qua</option><option value="month" <?= $range === 'month' ? 'selected' : '' ?>>Tháng này</option><option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Tùy chọn</option></select></div>
                <div class="field"><label for="from">Từ ngày</label><input class="input" type="date" name="from" id="from" value="<?= admin_e($from) ?>"></div>
                <div class="field"><label for="to">Đến ngày</label><input class="input" type="date" name="to" id="to" value="<?= admin_e($to) ?>"></div>
                <button class="btn btn-primary" type="submit">Áp dụng</button>
            </form>
            <?php if ($rangeNotice !== ''): ?><p class="text-muted"><?= admin_e($rangeNotice) ?></p><?php endif; ?>
            <div class="chart-wrap"><canvas id="revenueChart" aria-label="Biểu đồ doanh thu và số đơn"></canvas></div>
        </article>
        <article class="card">
            <div class="card-heading"><h2>Tỷ lệ trạng thái đơn hàng</h2></div>
            <div class="chart-wrap donut-wrap"><canvas id="statusChart" aria-label="Biểu đồ trạng thái đơn hàng"></canvas></div>
        </article>
    </section>
    <section class="card">
        <div class="card-heading"><h2>5 đơn hàng mới nhất</h2><a class="btn btn-sm" href="orders.php">Tất cả đơn hàng <i data-lucide="arrow-right"></i></a></div>
        <div class="table-wrap"><table><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Số điện thoại</th><th>Tổng tiền</th><th>Trạng thái</th><th>Ngày đặt</th></tr></thead><tbody>
        <?php if ($recentOrders->num_rows): while ($order = $recentOrders->fetch_assoc()): ?>
            <tr><td><a href="orders.php?detail=<?= (int)$order['id'] ?>"><strong>#<?= (int)$order['id'] ?></strong></a></td><td><?= admin_e($order['fullname']) ?></td><td><?= admin_e($order['phone']) ?></td><td class="money"><?= admin_money($order['total_amount']) ?></td><td><span class="status <?= admin_status_class($order['status'] ?? '') ?>"><?= admin_e($order['status'] ?: 'Chờ xác nhận') ?></span></td><td class="text-muted"><?= admin_e($order['created_at'] ?? '') ?></td></tr>
        <?php endwhile; else: ?><tr><td colspan="6" class="empty">Chưa có đơn hàng.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const chartLabels = <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>;
const revenueValues = <?= json_encode($revenues) ?>;
const orderValues = <?= json_encode($ordersByDay) ?>;
const statusNames = <?= json_encode(array_keys($statusCounts), JSON_UNESCAPED_UNICODE) ?>;
const statusValues = <?= json_encode(array_values($statusCounts)) ?>;
if (window.Chart) {
    new Chart(document.getElementById('revenueChart'), {
        type: 'bar',
        data: { labels: chartLabels, datasets: [
            { type: 'bar', label: 'Số đơn', data: orderValues, yAxisID: 'orders', backgroundColor: '#C7D2FE', borderRadius: 4 },
            { type: 'line', label: 'Doanh thu', data: revenueValues, yAxisID: 'revenue', borderColor: '#4F46E5', backgroundColor: '#EEF2FF', fill: true, tension: .3, pointRadius: 3 }
        ] },
        options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: {
            revenue: { beginAtZero: true, position: 'left', grid: { color: '#E2E8F0' } },
            orders: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } }
        } }
    });
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: { labels: statusNames, datasets: [{ data: statusValues, backgroundColor: ['#4F46E5','#818CF8','#A5B4FC','#C7D2FE','#CBD5E1','#E2E8F0'], borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { position: 'bottom' } } }
    });
}
document.getElementById('range').addEventListener('change', function(){ const custom=this.value==='custom'; document.getElementById('from').disabled=!custom; document.getElementById('to').disabled=!custom; });
document.getElementById('range').dispatchEvent(new Event('change'));
if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.75}});
</script>
</body></html>
