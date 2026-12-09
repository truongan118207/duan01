<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$navigation = [
    ['index.php', 'layout-dashboard', 'Tổng quan'],
    ['orders.php', 'shopping-cart', 'Đơn hàng'],
    ['products.php', 'package', 'Sản phẩm'],
    ['consultations.php', 'messages-square', 'Tư vấn'],
    ['promotions.php', 'ticket-percent', 'Khuyến mãi & vận chuyển'],
];
?>
<aside class="admin-sidebar">
    <a class="brand" href="index.php"><span class="brand-mark"><i data-lucide="shirt"></i></span><span>SHOP ADMIN<small>Quản trị cửa hàng</small></span></a>
    <nav class="side-nav" aria-label="Điều hướng quản trị">
        <span class="nav-caption">MENU</span>
        <?php foreach ($navigation as [$href, $icon, $label]): ?>
            <a class="nav-link <?= $currentPage === $href ? 'active' : '' ?>" href="<?= admin_e($href) ?>" <?= $currentPage === $href ? 'aria-current="page"' : '' ?>>
                <i data-lucide="<?= admin_e($icon) ?>"></i><span><?= admin_e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-bottom">
        <a class="nav-link" href="../index.php"><i data-lucide="store"></i><span>Xem cửa hàng</span></a>
        <a class="nav-link" href="logout.php"><i data-lucide="log-out"></i><span>Đăng xuất</span></a>
    </div>
</aside>