<?php
require_once 'config.php';
require_once 'inc/icons.php';
require_once 'inc/product-card.php';

// 1. Xử lý thêm vào giỏ hàng từ Modal
$toast_msg = "";
if (isset($_POST['add_to_cart_modal']) || isset($_POST['buy_now_modal'])) {
    $id       = intval($_POST['product_id'] ?? 0);
    $size     = trim($_POST['size'] ?? 'M');
    $color    = trim($_POST['color'] ?? 'Mặc định');
    $quantity = max(1, intval($_POST['quantity'] ?? 1));

    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();

    if ($product) {
        if ($product['stock'] < $quantity) {
            $toast_msg = "error:Số lượng trong kho không đủ!";
        } else {
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            $cart_key = $id . '_' . $size . '_' . $color;
            $current_qty = isset($_SESSION['cart'][$cart_key]) ? $_SESSION['cart'][$cart_key]['quantity'] : 0;
            if ($current_qty + $quantity > $product['stock']) {
                $toast_msg = "error:Số lượng trong giỏ vượt quá tồn kho hiện tại!";
            } else {
                if (isset($_SESSION['cart'][$cart_key])) {
                    $_SESSION['cart'][$cart_key]['quantity'] += $quantity;
                } else {
                    $_SESSION['cart'][$cart_key] = [
                        'id'       => $product['id'],
                        'name'     => $product['name'],
                        'price'    => $product['price'],
                        'size'     => $size,
                        'color'    => $color,
                        'quantity' => $quantity,
                        'image'    => $product['image'],
                        'stock'    => $product['stock']
                    ];
                }

                if (isset($_POST['buy_now_modal'])) {
                    header('Location: cart.php');
                    exit;
                }
                $toast_msg = "success:Đã thêm " . htmlspecialchars($product['name']) . " vào giỏ hàng!";
            }
        }
    }
}

// 2. Đếm tổng số lượng sản phẩm trong giỏ hàng
$cart_count = 0;
if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'];
    }
}

// 3. Nhận diện bộ lọc: Danh mục, Từ khóa, Giới tính & Độ tuổi (Khảo sát)
$category_filter = trim($_GET['cat'] ?? '');
$search_query    = trim($_GET['q'] ?? '');
$sort_by         = trim($_GET['sort'] ?? 'newest');
$gender_filter   = trim($_GET['gender'] ?? ($_COOKIE['survey_gender'] ?? ''));
$age_filter      = trim($_GET['age'] ?? ($_COOKIE['survey_age'] ?? ''));

$where_clauses = [];
if ($category_filter !== '') {
    $cat_safe = $conn->real_escape_string($category_filter);
    $where_clauses[] = "category LIKE '%$cat_safe%'";
}
if ($search_query !== '') {
    $q_safe = $conn->real_escape_string($search_query);
    $where_clauses[] = "(name LIKE '%$q_safe%' OR description LIKE '%$q_safe%')";
}
if ($gender_filter !== '' && $gender_filter !== 'all') {
    $g_safe = $conn->real_escape_string($gender_filter);
    if ($gender_filter === 'nam') {
        $where_clauses[] = "(gender = 'nam' OR name LIKE '%nam%' OR category = 'Áo Polo' OR category = 'Quần Kaki')";
    } elseif ($gender_filter === 'nu') {
        $where_clauses[] = "(gender = 'nu' OR name LIKE '%nữ%' OR category = 'Đầm Váy' OR category = 'Chân Váy')";
    } elseif ($gender_filter === 'tre_em') {
        $where_clauses[] = "(gender = 'tre_em' OR age_group = 'kids' OR category = 'Thời Trang Trẻ Em' OR name LIKE '%bé%' OR name LIKE '%trẻ em%')";
    }
}

$where_sql = $where_clauses ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Sắp xếp
$order_clause = "ORDER BY id DESC";
if ($sort_by === 'price_asc') {
    $order_clause = "ORDER BY price ASC";
} elseif ($sort_by === 'price_desc') {
    $order_clause = "ORDER BY price DESC";
} elseif ($sort_by === 'hot') {
    $order_clause = "ORDER BY is_hot DESC, id DESC";
} elseif ($sort_by === 'name') {
    $order_clause = "ORDER BY name ASC";
}

// 4. Truy vấn sản phẩm Hot & Danh mục sản phẩm chính
$sql_hot = "SELECT * FROM products " . ($where_sql ? "$where_sql AND is_hot = 1" : "WHERE is_hot = 1") . " ORDER BY id DESC LIMIT 8";
$hot_products = $conn->query($sql_hot);

$sql_all = "SELECT * FROM products " . ($where_sql ? "$where_sql" : "") . " $order_clause LIMIT 48";
$all_products = $conn->query($sql_all);
$total_matching = $all_products ? $all_products->num_rows : 0;

// Lấy danh sách Voucher đang hoạt động
$active_coupons = [];
$cp_query = $conn->query("SELECT * FROM coupons ORDER BY value DESC LIMIT 8");
if ($cp_query) {
    while ($cp = $cp_query->fetch_assoc()) $active_coupons[] = $cp;
}

// 5. Nạp Module Header, Survey Modal & Kho Voucher
require_once 'inc/header.php';
require_once 'inc/survey-modal.php';
require_once 'inc/voucher-modal.php';
?>

<!-- Thông báo Toast -->
<div id="toastNotification" class="toast-popup <?= $toast_msg ? 'show ' . (strpos($toast_msg, 'error:') === 0 ? 'toast-error' : 'toast-success') : '' ?>">
    <span id="toastText"><?= $toast_msg ? htmlspecialchars(substr($toast_msg, strpos($toast_msg, ':') + 1)) : '' ?></span>
</div>

<!-- Thanh Trạng Thái Khảo Sát Cá Nhân Hóa (Personalized Status Strip) -->
<?php if (!empty($gender_filter) && $gender_filter !== 'all'): ?>
<div class="personalized-preference-strip">
    <div class="pref-info-left">
        <span class="pref-badge">
            <?= get_icon('sliders', '', 12) ?>
            <span>ĐỀ XUẤT CHO BẠN</span>
        </span>
        <span>
            Đang ưu tiên hiển thị: 
            <b>
                <?php
                if ($gender_filter === 'nam') echo 'Thời Trang Nam';
                elseif ($gender_filter === 'nu') echo 'Thời Trang Nữ';
                elseif ($gender_filter === 'tre_em') echo 'Thời Trang Trẻ Em';
                ?>
            </b>
            <?php if (!empty($age_filter)): ?>
                • <span style="color:var(--text-muted); font-size:12.5px;">
                    <?php
                    if ($age_filter === 'kids') echo 'Dưới 18 tuổi';
                    elseif ($age_filter === 'young') echo '18 - 25 tuổi';
                    elseif ($age_filter === 'adult') echo '26 - 40 tuổi';
                    elseif ($age_filter === 'mature') echo 'Trên 40 tuổi';
                    ?>
                </span>
            <?php endif; ?>
        </span>
    </div>
    <div style="display:flex; align-items:center; gap:8px;">
        <button type="button" class="btn-change-pref" onclick="openSurveyModal()">
            <?= get_icon('refresh-cw', '', 12) ?>
            <span>Đổi sở thích</span>
        </button>
        <a href="index.php?gender=all" class="btn-change-pref" style="text-decoration:none;">
            <span>Xem tất cả</span>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- 6. Hero Banner, Voucher Hub & Cam Kết (Chỉ hiển thị tại Trang Chủ) -->
<?php if (empty($search_query) && empty($category_filter)): ?>
    <?php require_once 'inc/banner.php'; ?>
<?php endif; ?>

<!-- 7. Danh Sách Sản Phẩm & Thanh Công Cụ Lọc -->
<main class="container">
    <?php if (!empty($search_query) || !empty($category_filter)): ?>
        <div class="filter-status-bar">
            <span>Đang lọc theo: 
                <?= $search_query ? "Từ khóa <b>'" . htmlspecialchars($search_query) . "'</b>" : "" ?>
                <?= ($search_query && $category_filter) ? " và " : "" ?>
                <?= $category_filter ? "Danh mục <b>'" . htmlspecialchars($category_filter) . "'</b>" : "" ?>
            </span>
            <a href="index.php" class="btn-clear-filter">
                <?= get_icon('x', '', 12) ?>
                <span>Xóa bộ lọc</span>
            </a>
        </div>
    <?php endif; ?>

    <!-- Flash Sale / Sản Phẩm Nổi Bật -->
    <?php if (empty($search_query) && empty($category_filter) && $hot_products && $hot_products->num_rows > 0): ?>
    <section class="flash-sale-section" style="margin-bottom: 32px;">
        <div class="catalog-toolbar" style="margin-bottom: 16px;">
            <div class="catalog-toolbar-left">
                <span class="ticker-badge" style="background:#0f172a; padding:4px 8px;">TOP PICK</span>
                <span style="font-size:15px; font-weight:700; color:var(--text-color);">Sản Phẩm Bán Chạy Trong Tuần</span>
            </div>
            <a href="index.php?sort=hot" style="font-size:13px; font-weight:600; color:var(--text-color); text-decoration:none;">Xem tất cả &rarr;</a>
        </div>
        <div class="grid">
            <?php 
            while ($row = $hot_products->fetch_assoc()) {
                echo render_product_card($row, true);
            }
            ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Thanh Sắp Xếp & Lọc Danh Mục Chính -->
    <div class="catalog-toolbar">
        <div class="catalog-toolbar-left">
            <span style="font-weight:700; color:var(--text-color); font-size:15px;">
                <?php
                if (!empty($gender_filter) && $gender_filter === 'nam') echo 'Bộ Sưu Tập Nam';
                elseif (!empty($gender_filter) && $gender_filter === 'nu') echo 'Bộ Sưu Tập Nữ';
                elseif (!empty($gender_filter) && $gender_filter === 'tre_em') echo 'Bộ Sưu Tập Trẻ Em';
                elseif (!empty($category_filter)) echo 'Danh mục: ' . htmlspecialchars($category_filter);
                elseif (!empty($search_query)) echo 'Kết Quả Tìm Kiếm';
                else echo 'Tất Cả Sản Phẩm';
                ?>
            </span>
            <span class="prod-count-badge"><?= $total_matching ?> sản phẩm</span>
        </div>

        <div class="catalog-sort-pills">
            <span style="font-size: 13px; color: var(--text-muted); font-weight: 500;">Sắp xếp:</span>
            <a href="index.php?<?= http_build_query(array_merge($_GET, ['sort' => 'newest'])) ?>" class="sort-pill <?= $sort_by === 'newest' ? 'active' : '' ?>">Mới nhất</a>
            <a href="index.php?<?= http_build_query(array_merge($_GET, ['sort' => 'hot'])) ?>" class="sort-pill <?= $sort_by === 'hot' ? 'active' : '' ?>">Bán chạy</a>
            <a href="index.php?<?= http_build_query(array_merge($_GET, ['sort' => 'price_asc'])) ?>" class="sort-pill <?= $sort_by === 'price_asc' ? 'active' : '' ?>">Giá tăng dần</a>
            <a href="index.php?<?= http_build_query(array_merge($_GET, ['sort' => 'price_desc'])) ?>" class="sort-pill <?= $sort_by === 'price_desc' ? 'active' : '' ?>">Giá giảm dần</a>
        </div>
    </div>

    <!-- Grid Sản Phẩm Chính -->
    <div class="grid">
        <?php 
        $has_any_product = false;
        if ($all_products && $all_products->num_rows > 0): 
            $has_any_product = true;
            while ($row = $all_products->fetch_assoc()) {
                echo render_product_card($row, false);
            }
        endif; 
        ?>
    </div>

    <!-- Trạng Thái Trống (Empty State) -->
    <?php if (!$has_any_product): ?>
        <div class="empty-state">
            <div style="width:48px; height:48px; border-radius:50%; background:var(--bg-body); border:1px solid var(--border-color); display:inline-flex; align-items:center; justify-content:center; margin-bottom:16px;">
                <?= get_icon('search', '', 22) ?>
            </div>
            <h3 style="font-size: 18px; font-weight: 700; margin: 0 0 8px 0; color:var(--text-color);">Không tìm thấy sản phẩm phù hợp</h3>
            <p style="color: var(--text-muted); font-size: 13.5px; margin: 0 0 20px 0;">Vui lòng thử tìm kiếm bằng từ khóa khác hoặc xóa bộ lọc để khám phá toàn bộ sản phẩm.</p>
            <a href="index.php?gender=all" class="btn btn-buy" style="display:inline-flex; width:auto; padding:10px 24px; border-radius:8px;">Xem Tất Cả Sản Phẩm</a>
        </div>
    <?php endif; ?>
</main>

<!-- 8. Modal Tùy Chọn Sản Phẩm (Size, Màu, Số lượng) & Footer -->
<?php 
require_once 'inc/product-modal.php';
require_once 'inc/footer.php';
?>
