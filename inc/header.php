<?php
/**
 * Header Module - Senior UI/UX Minimalist Standard
 * Cố định thanh menu (Sticky Header & Navbar), tối giản hóa các nút bấm, bỏ nút quản trị
 */
$current_gender = trim($_GET['gender'] ?? ($_COOKIE['survey_gender'] ?? ''));
$is_homepage = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fashion Studio - Thời Trang Online Trẻ Trung & Đẳng Cấp</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/../style.css') ?>">
    <link rel="stylesheet" href="consultation-chat.css?v=<?= filemtime(__DIR__ . '/../consultation-chat.css') ?>">
</head>
<body class="storefront-page dark-mode<?= $is_homepage ? ' home-page' : '' ?>">

<!-- 1. Thanh Thông Báo Đầu Trang (Top Announcement Bar) -->
<div class="top-ticker-bar">
    <div class="top-ticker-content">
        <span class="ticker-item">
            <span class="ticker-badge">ƯU ĐÃI</span>
            <span>Mã ưu đãi áp dụng theo điều kiện đơn hàng</span>
        </span>
        <span class="ticker-item">
            <?= get_icon('truck', '', 14) ?>
            <span>Miễn phí vận chuyển toàn quốc cho đơn hàng từ 299.000đ</span>
        </span>
        <span class="ticker-item">
            <?= get_icon('refresh-cw', '', 14) ?>
            <span>Hỗ trợ đổi size tận nơi trong 7 ngày</span>
        </span>
    </div>
    <div class="top-ticker-right">
        <a href="tel:0988123456" class="top-link">
            <?= get_icon('phone', '', 14) ?>
            <span>Hotline: <b>0988 123 456</b></span>
        </a>
        <a href="consult.php" class="top-link">
            <?= get_icon('sparkles', '', 14) ?>
            <span>Tư Vấn Gu</span>
        </a>
    </div>
</div>

<!-- Drawer Overlay & Sidebar Danh Mục -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeCategoryDrawer()"></div>
<div class="category-drawer" id="categoryDrawer">
    <div class="drawer-header">
        <div class="drawer-header-title">
            <?= get_icon('layers', '', 18) ?>
            <span>DANH MỤC THỜI TRANG</span>
        </div>
        <button type="button" class="btn-drawer-close" onclick="closeCategoryDrawer()" aria-label="Đóng danh mục">
            <?= get_icon('x', '', 18) ?>
        </button>
    </div>
    <ul class="drawer-menu">
        <li>
            <a href="index.php?gender=all">
                <?= get_icon('grid', '', 16) ?>
                <span>Tất Cả Sản Phẩm</span>
            </a>
        </li>
        <li>
            <a href="index.php?gender=nam">
                <?= get_icon('user', '', 16) ?>
                <span>Thời Trang Nam</span>
            </a>
        </li>
        <li>
            <a href="index.php?gender=nu">
                <?= get_icon('sparkles', '', 16) ?>
                <span>Thời Trang Nữ</span>
            </a>
        </li>
        <li>
            <a href="index.php?gender=tre_em">
                <?= get_icon('package', '', 16) ?>
                <span>Thời Trang Trẻ Em</span>
            </a>
        </li>
        <li class="drawer-divider"></li>
        <li>
            <a href="index.php?cat=Sơ Mi">
                <?= get_icon('tag', '', 16) ?>
                <span>Áo Sơ Mi Nam & Nữ</span>
            </a>
        </li>
        <li>
            <a href="index.php?cat=Polo">
                <?= get_icon('tag', '', 16) ?>
                <span>Áo Polo Cao Cấp</span>
            </a>
        </li>
        <li>
            <a href="index.php?cat=Jean">
                <?= get_icon('tag', '', 16) ?>
                <span>Quần Jean Thời Trang</span>
            </a>
        </li>
        <li>
            <a href="index.php?cat=Khoác">
                <?= get_icon('tag', '', 16) ?>
                <span>Áo Khoác & Blazer</span>
            </a>
        </li>
        <li>
            <a href="index.php?sort=hot">
                <?= get_icon('flame', '', 16) ?>
                <span>Sản Phẩm Nổi Bật</span>
            </a>
        </li>
        <li class="drawer-divider"></li>
        <li>
            <a href="javascript:void(0)" onclick="openSurveyModal(); closeCategoryDrawer();">
                <?= get_icon('sliders', '', 16) ?>
                <span>Tùy Chỉnh Khảo Sát Gu</span>
            </a>
        </li>
        <li>
            <a href="order_tracking.php">
                <?= get_icon('package', '', 16) ?>
                <span>Tra Cứu Trạng Thái Đơn</span>
            </a>
        </li>
    </ul>
</div>

<!-- KHUNG CỐ ĐỊNH TOÀN BỘ THANH MENU & HEADER (STICKY NAVIGATION CONTAINER) -->
<div class="sticky-nav-master-wrapper">
    <!-- 2. Header Chính -->
    <header class="header">
        <a href="index.php" class="brand-logo-wrap">
            <img src="logo.jpg" alt="Fashion Studio" class="brand-logo-img" onerror="this.style.display='none'">
            <div class="brand-text-block">
                <span class="brand-title">FASHION STUDIO</span>
                <span class="brand-subtitle">MINIMALIST & CONTEMPORARY</span>
            </div>
        </a>

        <!-- Thanh tìm kiếm nhanh có gợi ý tự động -->
        <div class="search-container-wrap">
            <form action="index.php" method="GET" class="search-bar" id="searchBarForm" autocomplete="off">
                <input type="text" name="q" id="searchInput" placeholder="Tìm kiếm áo sơ mi, polo, quần jean, đầm..." value="<?= htmlspecialchars($search_query ?? '') ?>" oninput="handleSearchInput(this.value)" onfocus="handleSearchFocus()">
                <?php if (!empty($category_filter)): ?>
                    <input type="hidden" name="cat" value="<?= htmlspecialchars($category_filter) ?>">
                <?php endif; ?>
                <?php if (!empty($current_gender)): ?>
                    <input type="hidden" name="gender" value="<?= htmlspecialchars($current_gender) ?>">
                <?php endif; ?>
                <button type="submit" aria-label="Tìm kiếm">
                    <?= get_icon('search', '', 15) ?>
                    <span>Tìm kiếm</span>
                </button>
                <div class="search-suggestions-box" id="searchSuggestionsBox"></div>
            </form>
            <div class="hot-search-tags">
                <span class="hot-search-title">Gợi ý:</span>
                <a href="index.php?cat=Sơ Mi" class="hot-tag-link">Sơ mi oxford</a>
                <a href="index.php?cat=Polo" class="hot-tag-link">Polo pique</a>
                <a href="index.php?gender=nu" class="hot-tag-link">Đầm linen nữ</a>
                <a href="index.php?gender=tre_em" class="hot-tag-link">Đồ trẻ em</a>
            </div>
        </div>
        
        <!-- Action buttons bên phải: Gọn gàng, loại bỏ nút thừa -->
        <div class="header-right">
            <!-- Nút mở Popup khảo sát cá nhân hóa -->
            <button type="button" class="btn-open-survey" onclick="openSurveyModal()" title="Cá nhân hóa theo giới tính và độ tuổi">
                <?= get_icon('sliders', '', 15) ?>
                <span class="survey-btn-text">
                    <?php
                    if ($current_gender === 'nam') echo 'Đồ Nam';
                    elseif ($current_gender === 'nu') echo 'Đồ Nữ';
                    elseif ($current_gender === 'tre_em') echo 'Đồ Trẻ Em';
                    else echo 'Khảo Sát Gu';
                    ?>
                </span>
            </button>

            <!-- Chuyển chế độ Sáng / Tối -->
            <div class="theme-switch-container" title="Chuyển chế độ Sáng / Tối">
                <span id="themeLabel"><?= get_icon('moon', '', 16) ?></span>
                <label class="switch" aria-label="Chuyển chế độ tối">
                    <input type="checkbox" id="darkModeToggle" onchange="toggleDarkMode(this)">
                    <span class="slider-toggle"></span>
                </label>
            </div>

            <!-- Giỏ Hàng -->
            <div class="cart-btn-wrapper">
                <a href="cart.php" class="btn-cart-notify">
                    <?= get_icon('shopping-bag', '', 17) ?>
                    <span class="cart-btn-label">Giỏ Hàng</span>
                    <?php if (($cart_count ?? 0) > 0): ?>
                        <span class="cart-badge"><?= $cart_count ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
    </header>

    <!-- 3. Navbar Điều Hướng Cố Định -->
    <nav class="navbar">
        <button type="button" class="btn-open-category" onclick="openCategoryDrawer()">
            <?= get_icon('menu', '', 16) ?>
            <span>TẤT CẢ DANH MỤC</span>
        </button>
        <a href="index.php?gender=all" class="<?= (!$category_filter && empty($current_gender)) ? 'active' : '' ?>">Tất Cả</a>
        <a href="index.php?gender=nam" class="<?= ($current_gender === 'nam') ? 'active' : '' ?>">Thời Trang Nam</a>
        <a href="index.php?gender=nu" class="<?= ($current_gender === 'nu') ? 'active' : '' ?>">Thời Trang Nữ</a>
        <a href="index.php?gender=tre_em" class="<?= ($current_gender === 'tre_em') ? 'active' : '' ?>">Thời Trang Trẻ Em</a>
        <a href="index.php?cat=Sơ Mi" class="<?= ($category_filter === 'Sơ Mi') ? 'active' : '' ?>">Áo Sơ Mi</a>
        <a href="index.php?cat=Polo" class="<?= ($category_filter === 'Polo') ? 'active' : '' ?>">Áo Polo</a>
        <a href="index.php?cat=Jean" class="<?= ($category_filter === 'Jean') ? 'active' : '' ?>">Quần Jean</a>
        <a href="index.php?sort=hot" class="<?= (($sort_by ?? '') === 'hot') ? 'active' : '' ?>">Nổi Bật</a>
        <a href="order_tracking.php">Tra Cứu Đơn</a>
        <a href="consult.php">Tư Vấn Gu</a>
        <a href="contact.php">Liên Hệ</a>
    </nav>
</div>
