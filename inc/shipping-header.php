<?php
$shipping_header_active = $shipping_header_active ?? '';
?>
<header class="shipping-site-header">
    <div class="shipping-site-header-inner">
        <a class="shipping-brand" href="index.php" aria-label="Fashion Studio - Trang chủ">
            <span class="shipping-brand-mark"><?= get_icon('layers', '', 20) ?></span>
            <span class="shipping-brand-copy">
                <span class="shipping-brand-name">FASHION STUDIO</span>
                <span class="shipping-brand-caption">MINIMALIST &amp; CONTEMPORARY</span>
            </span>
        </a>
        <nav class="shipping-site-nav" aria-label="Điều hướng chính">
            <a href="index.php">
                <?= get_icon('grid', '', 16) ?>
                <span class="nav-label">Cửa hàng</span>
            </a>
            <a href="cart.php" class="<?= $shipping_header_active === 'checkout' ? 'active' : '' ?>" <?= $shipping_header_active === 'checkout' ? 'aria-current="page"' : '' ?>>
                <?= get_icon('shopping-bag', '', 16) ?>
                <span class="nav-label">Thanh toán</span>
            </a>
            <a href="order_tracking.php" class="<?= $shipping_header_active === 'tracking' ? 'active' : '' ?>" <?= $shipping_header_active === 'tracking' ? 'aria-current="page"' : '' ?>>
                <?= get_icon('package', '', 16) ?>
                <span class="nav-label">Tra cứu đơn</span>
            </a>
        </nav>
    </div>
</header>
