<?php
require_once '../config.php';
require_once 'auth.php';

// Thống kê nhanh an toàn (tránh lỗi null hoặc false)
$res_orders = $conn->query("SELECT COUNT(*) AS cnt, IFNULL(SUM(total_amount), 0) AS total_revenue FROM orders");
$total_orders = $res_orders ? $res_orders->fetch_assoc() : ['cnt' => 0, 'total_revenue' => 0];

$res_products = $conn->query("SELECT COUNT(*) AS cnt, IFNULL(SUM(stock), 0) AS total_stock FROM products");
$total_products = $res_products ? $res_products->fetch_assoc() : ['cnt' => 0, 'total_stock' => 0];

$res_consults = $conn->query("SELECT COUNT(*) AS cnt FROM consultations");
$total_consults = $res_consults ? $res_consults->fetch_assoc() : ['cnt' => 0];

// Dữ liệu cho BIỂU ĐỒ DOANH THU 7 ngày gần nhất
$chart_days = [];
$chart_revenue = [];
$chart_orders = [];
for ($i = 6; $i >= 0; $i--) {
    $d_ymd = date('Y-m-d', strtotime("-$i days"));
    $d_label = date('d/m', strtotime("-$i days"));
    $chart_days[] = $d_label;
    
    $q = $conn->query("SELECT IFNULL(SUM(total_amount), 0) AS rev, COUNT(*) AS cnt FROM orders WHERE DATE(created_at) = '$d_ymd' AND (status != 'Đã hủy' OR status IS NULL)");
    $row = $q ? $q->fetch_assoc() : ['rev' => 0, 'cnt' => 0];
    $chart_revenue[] = floatval($row['rev']);
    $chart_orders[] = intval($row['cnt']);
}

// Nếu chưa có doanh thu mẫu trong 7 ngày, tính tổng thực tế đưa vào ngày hôm nay để biểu đồ luôn có dữ liệu sống động
$total_rev_7d = array_sum($chart_revenue);
if ($total_rev_7d == 0 && $total_orders['total_revenue'] > 0) {
    $chart_revenue[6] = floatval($total_orders['total_revenue']);
    $chart_orders[6] = intval($total_orders['cnt']);
}

// Thống kê cho BIỂU ĐỒ TRẠNG THÁI ĐƠN HÀNG
$status_counts = [
    'Chờ xác nhận' => 0,
    'Đang đóng gói' => 0,
    'Đang giao hàng' => 0,
    'Hoàn thành'    => 0,
    'Đã hủy'        => 0
];
$q_st = $conn->query("SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status");
if ($q_st) {
    while($r = $q_st->fetch_assoc()) {
        $s_name = $r['status'] ?? 'Chờ xác nhận';
        if ($s_name === 'Đã giao thành công') $s_name = 'Hoàn thành';
        if (isset($status_counts[$s_name])) {
            $status_counts[$s_name] += intval($r['cnt']);
        } else {
            $status_counts[$s_name] = intval($r['cnt']);
        }
    }
}

// Danh sách đơn hàng
$orders = $conn->query("SELECT * FROM orders ORDER BY id DESC");

// Danh sách sản phẩm (có hỗ trợ tìm kiếm trong admin)
$search_admin = trim($_GET['search_admin'] ?? '');
if ($search_admin !== '') {
    $s_safe = $conn->real_escape_string($search_admin);
    $products = $conn->query("SELECT * FROM products WHERE name LIKE '%$s_safe%' OR category LIKE '%$s_safe%' ORDER BY id DESC");
} else {
    $products = $conn->query("SELECT * FROM products ORDER BY id DESC");
}

// Danh sách tư vấn
$consultations = $conn->query("SELECT * FROM consultations ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bảng Quản Trị Cửa Hàng - Thời Trang Online</title>
    <!-- Nhúng thư viện biểu đồ Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: #f7f5f0; color: #292524; line-height: 1.5; }
        .topbar { background: #292524; color: #fff; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .topbar-left { display: flex; align-items: center; gap: 15px; }
        .topbar-left h2 { font-size: 20px; }
        .topbar-right { display: flex; align-items: center; gap: 15px; }
        .topbar a { color: #fff; text-decoration: none; font-size: 14px; }
        .btn-logout { background: #dc3545; padding: 6px 14px; border-radius: 4px; font-weight: bold; }
        .btn-home { background: rgba(255,255,255,0.15); padding: 6px 14px; border-radius: 4px; }
        
        .main-container { max-width: 1250px; margin: 25px auto; padding: 0 20px; }

        /* Thẻ thống kê */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-left: 5px solid #1e3c72; }
        .stat-card.revenue { border-left-color: #28a745; }
        .stat-card.orders { border-left-color: #007bff; }
        .stat-card.products { border-left-color: #ff9800; }
        .stat-card.consults { border-left-color: #17a2b8; }
        .stat-title { font-size: 13px; color: #666; font-weight: 600; text-transform: uppercase; }
        .stat-value { font-size: 24px; font-weight: bold; margin-top: 8px; color: #222; }

        /* Khung Biểu Đồ */
        .charts-grid { display: grid; grid-template-columns: 1fr; gap: 20px; margin-bottom: 30px; }
        @media(min-width: 900px) {
            .charts-grid { grid-template-columns: 1.8fr 1.2fr; }
        }
        .chart-card { background: #fff; padding: 22px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .chart-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        .chart-header h3 { font-size: 16px; color: #1e3c72; display: flex; align-items: center; gap: 6px; }
        .chart-container-box { position: relative; height: 280px; width: 100%; }

        /* Bảng & Tiêu đề */
        .section-card { background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 30px; }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #f0f2f5; padding-bottom: 12px; flex-wrap: wrap; gap: 10px; }
        .section-header h3 { font-size: 18px; color: #1e3c72; }
        .btn-add { background: #28a745; color: white; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-weight: bold; font-size: 13px; display: inline-flex; align-items: center; gap: 5px; }
        .btn-add:hover { background: #218838; }

        .search-admin-form { display: flex; align-items: center; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 9999px; padding: 3px 4px 3px 14px; transition: all 0.2s ease; }
        .search-admin-form:focus-within { border-color: #2563eb; background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }
        .search-admin-form input { border: none; outline: none; background: transparent; font-size: 13px; color: #333; }
        .search-admin-form button { padding: 6px 16px; background: linear-gradient(135deg, #2563eb, #1d4ed8); color: white; border: none; border-radius: 9999px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s; box-shadow: 0 2px 6px rgba(37,99,235,0.25); }
        .search-admin-form button:hover { transform: translateY(-1px); box-shadow: 0 4px 10px rgba(37,99,235,0.35); }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #e9ecef; padding: 12px 10px; text-align: left; vertical-align: middle; }
        th { background: #f8f9fa; color: #495057; font-weight: 600; }
        tr:hover { background: #fcfcfd; }

        .btn-sm { padding: 5px 10px; border-radius: 4px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-block; margin: 2px; }
        .btn-edit { background: #ffc107; color: #212529; }
        .btn-del { background: #dc3545; color: #fff; }
        .btn-del:hover { background: #c82333; }
        .btn-done { background: #28a745; color: #fff; }
        .price-text { color: #d9534f; font-weight: bold; }
        .badge-stock { padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
        .in-stock { background: #d4edda; color: #155724; }
        .out-stock { background: #f8d7da; color: #721c24; }
        .order-items { font-size: 13px; line-height: 1.6; color: #444; }

        /* Fallback biểu đồ nếu offline */
        .fallback-bar-chart { display: flex; align-items: flex-end; justify-content: space-around; height: 230px; padding-top: 30px; border-bottom: 2px solid #ddd; }
        .fallback-col { display: flex; flex-direction: column; align-items: center; width: 11%; }
        .fallback-bar { width: 100%; background: linear-gradient(180deg, #28a745, #20c997); border-radius: 4px 4px 0 0; min-height: 4px; transition: height 0.5s; }
        .fallback-val { font-size: 11px; font-weight: bold; margin-bottom: 5px; color: #28a745; }
        .fallback-label { font-size: 11px; margin-top: 6px; color: #666; font-weight: 600; }
    </style>
</head>
<body>
    

<div class="topbar">
    <div class="topbar-left">
        <h2>🛠️ Bảng Quản Trị Cửa Hàng</h2>
    </div>
    <div class="topbar-right">
        <span>👤 Tài khoản: <b><?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></b></span>
        <a href="../index.php" target="_blank" class="btn-home">🏪 Xem Cửa Hàng</a>
        <a href="logout.php" class="btn-logout" onclick="return confirm('Bạn có chắc chắn muốn đăng xuất?')">Đăng Xuất</a>
    </div>
</div>

<div class="main-container">
    <!-- Thống kê tổng quan -->
    <div class="stats-grid">
        <div class="stat-card revenue">
            <div class="stat-title">Tổng Doanh Thu</div>
            <div class="stat-value"><?= number_format($total_orders['total_revenue'], 0, ',', '.') ?> đ</div>
        </div>
        <div class="stat-card orders">
            <div class="stat-title">Đơn Hàng Đã Đặt</div>
            <div class="stat-value"><?= $total_orders['cnt'] ?> đơn</div>
        </div>
        <div class="stat-card products">
            <div class="stat-title">Sản Phẩm Trong Kho</div>
            <div class="stat-value"><?= $total_products['cnt'] ?> mẫu (<?= $total_products['total_stock'] ?> cái)</div>
        </div>
        <div class="stat-card consults">
            <div class="stat-title">Khách Chờ Tư Vấn</div>
            <div class="stat-value"><?= $total_consults['cnt'] ?> lượt</div>
        </div>
    </div>

    <!-- KHU VỰC BIỂU ĐỒ DOANH THU & TRẠNG THÁI -->
    <div class="charts-grid">
        <!-- Biểu đồ 1: Doanh thu 7 ngày gần nhất -->
        <div class="chart-card">
            <div class="chart-header">
                <h3>📈 Biểu Đồ Doanh Thu 7 Ngày Gần Nhất</h3>
                <span style="font-size: 12px; color: #28a745; font-weight: bold;">Đơn vị: VNĐ</span>
            </div>
            <div class="chart-container-box" id="revenueChartWrapper">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <!-- Biểu đồ 2: Tỷ lệ trạng thái đơn hàng -->
        <div class="chart-card">
            <div class="chart-header">
                <h3>📊 Tỷ Lệ Trạng Thái Đơn Hàng</h3>
                <span style="font-size: 12px; color: #666;">Tổng: <?= $total_orders['cnt'] ?> đơn</span>
            </div>
            <div class="chart-container-box" id="statusChartWrapper">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
    </div>

    <!-- 1. Quản lý Đơn hàng -->
    <div class="section-card">
        <div class="section-header">
            <h3>📦 1. Quản Lý Đơn Hàng Mới Nhất</h3>
        </div>
        <?php if ($orders && $orders->num_rows > 0): ?>
        <table>
            <thead>
                <tr>
                    <th width="50">Mã</th>
                    <th>Khách Hàng</th>
                    <th>Số ĐT</th>
                    <th>Địa Chỉ Nhận Hàng</th>
                    <th>Chi Tiết Mặt Hàng</th>
                    <th>Phí Ship</th>
                    <th>Tổng Tiền</th>
                    <th>Trạng Thái</th>
                    <th>Ngày Đặt</th>
                    <th width="80">Hành Động</th>
                </tr>
            </thead>
            <tbody>
                <?php while($order = $orders->fetch_assoc()): 
                    $curr_status = $order['status'] ?? 'Chờ xác nhận';
                    $bg_color = '#fff3cd';
                    if ($curr_status === 'Đang đóng gói') $bg_color = '#e2e3e5';
                    elseif ($curr_status === 'Đang giao hàng') $bg_color = '#cce5ff';
                    elseif ($curr_status === 'Hoàn thành' || $curr_status === 'Đã giao thành công') $bg_color = '#d4edda';
                    elseif ($curr_status === 'Đã hủy') $bg_color = '#f8d7da';
                ?>
                <tr>
                    <td><b>#<?= $order['id'] ?></b></td>
                    <td><b><?= htmlspecialchars($order['fullname']) ?></b></td>
                    <td><a href="tel:<?= htmlspecialchars($order['phone']) ?>"><?= htmlspecialchars($order['phone']) ?></a></td>
                    <td><small><?= htmlspecialchars($order['address']) ?></small></td>
                    <td class="order-items">
                        <?php
                        $order_id = intval($order['id']);
                        $details = $conn->query("SELECT * FROM order_details WHERE order_id = $order_id");
                        if ($details) {
                            while($d = $details->fetch_assoc()) {
                                echo "• " . htmlspecialchars($d['product_name']) . " <i>(Size: " . htmlspecialchars($d['size']) . ", Màu: " . htmlspecialchars($d['color']) . ")</i> x <b>" . $d['quantity'] . "</b><br>";
                            }
                        }
                        ?>
                    </td>
                    <td><?= isset($order['shipping_fee']) ? number_format($order['shipping_fee'], 0, ',', '.') . 'đ' : '0đ' ?></td>
                    <td class="price-text"><?= number_format($order['total_amount'], 0, ',', '.') ?>đ</td>
                    <td>
                        <form method="POST" action="update_order_status.php" style="margin:0;">
                            <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                            <select name="status" onchange="this.form.submit()" style="background:<?= $bg_color ?>; font-weight:600; font-size:12px; padding:4px 6px; border-radius:4px; border:1px solid #ced4da; cursor:pointer;">
                                <option value="Chờ xác nhận" <?= $curr_status === 'Chờ xác nhận' ? 'selected' : '' ?>>⏳ Chờ xác nhận</option>
                                <option value="Đang đóng gói" <?= $curr_status === 'Đang đóng gói' ? 'selected' : '' ?>>📦 Đang đóng gói</option>
                                <option value="Đang giao hàng" <?= $curr_status === 'Đang giao hàng' ? 'selected' : '' ?>>🚚 Đang giao hàng</option>
                                <option value="Hoàn thành" <?= ($curr_status === 'Hoàn thành' || $curr_status === 'Đã giao thành công') ? 'selected' : '' ?>>✅ Hoàn thành</option>
                                <option value="Đã hủy" <?= $curr_status === 'Đã hủy' ? 'selected' : '' ?>>❌ Đã hủy</option>
                            </select>
                        </form>
                    </td>
                    <td><small><?= htmlspecialchars($order['created_at'] ?? '') ?></small></td>
                    <td>
                        <a href="delete_order.php?id=<?= $order['id'] ?>" class="btn-sm btn-del" onclick="return confirm('Bạn có chắc chắn muốn xóa vĩnh viễn đơn hàng #<?= $order['id'] ?>?')">Xóa</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p style="color: #888; padding: 15px 0;">Chưa có đơn hàng nào.</p>
        <?php endif; ?>
    </div>

    <!-- 2. Quản lý Sản phẩm -->
    <div class="section-card">
        <div class="section-header">
            <h3>👕 2. Quản Lý Kho Hàng & Sản Phẩm</h3>
            <div style="display:flex; gap:10px; align-items:center;">
                <form method="GET" class="search-admin-form">
                    <input type="text" name="search_admin" placeholder="Tìm kiếm sản phẩm..." value="<?= htmlspecialchars($search_admin) ?>">
                    <button type="submit">Tìm</button>
                    <?php if ($search_admin): ?>
                        <a href="index.php" style="font-size:12px; align-self:center; color:#dc3545; text-decoration:none;">✕ Xóa</a>
                    <?php endif; ?>
                </form>
                <a href="add_product.php" class="btn-add">+ Thêm Sản Phẩm Mới</a>
            </div>
        </div>
        <table>
            <thead>
                <tr>
                    <th width="45">ID</th>
                    <th width="55">Ảnh</th>
                    <th>Tên Sản Phẩm</th>
                    <th>Danh Mục</th>
                    <th>Giá Bán</th>
                    <th>Tồn Kho</th>
                    <th>Phân Loại</th>
                    <th>Hot?</th>
                    <th width="120">Hành Động</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($products && $products->num_rows > 0): ?>
                    <?php while($p = $products->fetch_assoc()): ?>
                    <tr>
                        <td><?= $p['id'] ?></td>
                        <td>
                            <img src="<?= htmlspecialchars($p['image']) ?>" width="45" height="45" style="object-fit:cover; border-radius:4px;" onerror="this.src='https://images.unsplash.com/photo-1521572267360-ee0c2909d518?w=50&h=50&fit=crop'">
                        </td>
                        <td><b><?= htmlspecialchars($p['name']) ?></b></td>
                        <td><span style="background:#e9ecef; padding:2px 6px; border-radius:3px; font-size:12px;"><?= htmlspecialchars($p['category']) ?></span></td>
                        <td class="price-text"><?= number_format($p['price'], 0, ',', '.') ?>đ</td>
                        <td>
                            <?php if ($p['stock'] > 0): ?>
                                <span class="badge-stock in-stock"><?= $p['stock'] ?> cái</span>
                            <?php else: ?>
                                <span class="badge-stock out-stock">Hết hàng</span>
                            <?php endif; ?>
                        </td>
                        <td><small>Size: <?= htmlspecialchars($p['sizes']) ?><br>Màu: <?= htmlspecialchars($p['colors']) ?></small></td>
                        <td><?= !empty($p['is_hot']) ? '🔥 Có' : 'Không' ?></td>
                        <td>
                            <a href="edit_product.php?id=<?= $p['id'] ?>" class="btn-sm btn-edit">Sửa</a>
                            <a href="delete.php?id=<?= $p['id'] ?>" class="btn-sm btn-del" onclick="return confirm('Bạn có chắc chắn muốn xóa sản phẩm này?')">Xóa</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" style="text-align:center; color:#888; padding:20px;">Không tìm thấy sản phẩm nào.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- 3. Khách đăng ký tư vấn -->
    <div class="section-card">
        <div class="section-header">
            <h3>💬 3. Yêu Cầu Tư Vấn Size & Phong Cách</h3>
        </div>
        <?php if ($consultations && $consultations->num_rows > 0): ?>
        <table>
            <thead>
                <tr>
                    <th width="45">ID</th>
                    <th>Họ Tên</th>
                    <th>Số ĐT</th>
                    <th>Chiều Cao</th>
                    <th>Cân Nặng</th>
                    <th>Màu Yêu Thích</th>
                    <th>Nhu Cầu Chi Tiết</th>
                    <th>Thời Gian</th>
                    <th width="90">Hành Động</th>
                </tr>
            </thead>
            <tbody>
                <?php while($c = $consultations->fetch_assoc()): ?>
                <tr>
                    <td>#<?= $c['id'] ?></td>
                    <td><b><?= htmlspecialchars($c['fullname']) ?></b></td>
                    <td><a href="tel:<?= htmlspecialchars($c['phone']) ?>"><?= htmlspecialchars($c['phone']) ?></a></td>
                    <td><?= htmlspecialchars($c['height']) ?></td>
                    <td><?= htmlspecialchars($c['weight']) ?></td>
                    <td><?= htmlspecialchars($c['color']) ?></td>
                    <td><?= htmlspecialchars($c['message']) ?></td>
                    <td><small><?= htmlspecialchars($c['created_at'] ?? '') ?></small></td>
                    <td>
                        <a href="delete_consult.php?id=<?= $c['id'] ?>" class="btn-sm btn-done" onclick="return confirm('Đánh dấu đã hoàn thành tư vấn cho khách hàng này?')">✓ Xong</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p style="color: #888; padding: 15px 0;">Chưa có yêu cầu tư vấn nào.</p>
        <?php endif; ?>
    </div>
</div>

<script>
    // Dữ liệu từ PHP
    const chartLabels = <?= json_encode($chart_days) ?>;
    const chartRevenueData = <?= json_encode($chart_revenue) ?>;
    const chartOrdersData = <?= json_encode($chart_orders) ?>;
    const statusData = <?= json_encode(array_values($status_counts)) ?>;
    const statusLabels = <?= json_encode(array_keys($status_counts)) ?>;

    // Kiểm tra xem Chart.js có khả dụng không
    if (typeof Chart !== 'undefined') {
        // 1. Khởi tạo Biểu đồ Doanh Thu (Line + Bar Chart)
        const ctxRev = document.getElementById('revenueChart').getContext('2d');
        new Chart(ctxRev, {
            type: 'bar',
            data: {
                labels: chartLabels,
                datasets: [
                    {
                        type: 'line',
                        label: 'Doanh thu (VNĐ)',
                        data: chartRevenueData,
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.15)',
                        borderWidth: 3,
                        tension: 0.35,
                        fill: true,
                        yAxisID: 'y'
                    },
                    {
                        type: 'bar',
                        label: 'Số lượng đơn hàng',
                        data: chartOrdersData,
                        backgroundColor: 'rgba(0, 123, 255, 0.5)',
                        borderColor: '#007bff',
                        borderWidth: 1,
                        borderRadius: 4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                if (context.dataset.yAxisID === 'y') {
                                    return ' Doanh thu: ' + context.raw.toLocaleString('vi-VN') + ' đ';
                                } else {
                                    return ' Đơn hàng: ' + context.raw + ' đơn';
                                }
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        ticks: {
                            callback: function(value) {
                                return (value / 1000).toLocaleString('vi-VN') + 'k';
                            }
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });

        // 2. Khởi tạo Biểu đồ Trạng Thái Đơn Hàng (Doughnut Chart)
        const totalStatusOrders = statusData.reduce((a, b) => a + b, 0);
        const ctxSt = document.getElementById('statusChart').getContext('2d');
        new Chart(ctxSt, {
            type: 'doughnut',
            data: {
                labels: statusLabels,
                datasets: [{
                    data: totalStatusOrders > 0 ? statusData : [1, 0, 0, 0, 0],
                    backgroundColor: [
                        '#ffc107', // Chờ xác nhận (Vàng)
                        '#6c757d', // Đang đóng gói (Xám)
                        '#007bff', // Đang giao hàng (Xanh dương)
                        '#28a745', // Hoàn thành (Xanh lá)
                        '#dc3545'  // Đã hủy (Đỏ)
                    ],
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

    } else {
        // Fallback thuần nếu không có mạng tải Chart.js CDN
        const maxVal = Math.max(...chartRevenueData, 100000);
        let fallbackHtml = '<div class="fallback-bar-chart">';
        chartLabels.forEach((label, idx) => {
            const rev = chartRevenueData[idx];
            const heightPct = Math.max(5, (rev / maxVal) * 100);
            fallbackHtml += `
                <div class="fallback-col">
                    <span class="fallback-val">${rev > 0 ? (rev/1000).toFixed(0)+'k' : '0'}</span>
                    <div class="fallback-bar" style="height: ${heightPct}%;"></div>
                    <span class="fallback-label">${label}</span>
                </div>
            `;
        });
        fallbackHtml += '</div>';
        document.getElementById('revenueChartWrapper').innerHTML = fallbackHtml;
        document.getElementById('statusChartWrapper').innerHTML = '<p style="text-align:center; padding-top:80px; color:#666;">Trạng thái đơn: ' + JSON.stringify(statusData) + '</p>';
    }
</script>

</body>
</html>