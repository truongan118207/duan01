<?php
/**
 * Hero Banner, Quick Category Pills & Brand Commitments - Senior Minimalist Standard
 */
?>

<!-- Story Circles - Lựa Chọn Phân Khúc Thời Trang -->
<div class="story-categories-wrapper">
    <div class="story-categories-scroll">
        <a href="index.php?gender=all" class="story-item <?= (empty($current_gender) || $current_gender === 'all') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('grid', '', 18) ?></div>
            </div>
            <span class="story-title">Tất Cả</span>
        </a>
        <a href="index.php?gender=nam" class="story-item <?= ($current_gender === 'nam') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('user', '', 18) ?></div>
                <span class="story-badge">NAM</span>
            </div>
            <span class="story-title">Đồ Nam</span>
        </a>
        <a href="index.php?gender=nu" class="story-item <?= ($current_gender === 'nu') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('sparkles', '', 18) ?></div>
                <span class="story-badge">NỮ</span>
            </div>
            <span class="story-title">Đồ Nữ</span>
        </a>
        <a href="index.php?gender=tre_em" class="story-item <?= ($current_gender === 'tre_em') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('package', '', 18) ?></div>
                <span class="story-badge">KIDS</span>
            </div>
            <span class="story-title">Trẻ Em</span>
        </a>
        <a href="index.php?cat=Sơ Mi" class="story-item <?= ($category_filter === 'Sơ Mi') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('tag', '', 18) ?></div>
            </div>
            <span class="story-title">Áo Sơ Mi</span>
        </a>
        <a href="index.php?cat=Polo" class="story-item <?= ($category_filter === 'Polo') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('tag', '', 18) ?></div>
            </div>
            <span class="story-title">Áo Polo</span>
        </a>
        <a href="index.php?cat=Jean" class="story-item <?= ($category_filter === 'Jean') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('tag', '', 18) ?></div>
            </div>
            <span class="story-title">Quần Jean</span>
        </a>
        <a href="index.php?sort=hot" class="story-item <?= (($sort_by ?? '') === 'hot') ? 'active' : '' ?>">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('flame', '', 18) ?></div>
                <span class="story-badge">HOT</span>
            </div>
            <span class="story-title">Nổi Bật</span>
        </a>
        <a href="javascript:void(0)" onclick="openVoucherVaultModal()" class="story-item" title="Xem tất cả mã trong kho voucher">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('ticket', '', 18) ?></div>
                <span class="story-badge">KHO</span>
            </div>
            <span class="story-title">Kho Voucher</span>
        </a>
    </div>
</div>

<!-- KHUNG LƯU VOUCHER NHỎ GỌN TÍCH HỢP ĐỒNG HỒ ĐẾM NGƯỢC KHUNG GIỜ SALE -->
<?php if (!empty($active_coupons)): ?>
<div class="compact-sale-voucher-bar" id="voucherHub">
    <div class="csv-header">
        <div class="csv-title">
            <span class="csv-badge">ƯU ĐÃI</span>
            <span class="csv-heading">Mã giảm giá đang áp dụng</span>
        </div>
        <div class="csv-header-actions">
            <button type="button" class="csv-vault-btn" onclick="openVoucherVaultModal()" title="Mở danh sách tất cả mã giảm giá">
                <?= get_icon('ticket', '', 14) ?>
                <span>Kho Voucher</span>
            </button>
        </div>
    </div>
    
    <div class="csv-vouchers-scroll">
        <?php foreach ($active_coupons as $cp): 
            $val_text = $cp['type'] === 'percent' ? ('Giảm ' . intval($cp['value']) . '%') : ('Giảm ' . number_format($cp['value'], 0, ',', '.') . 'đ');
        ?>
            <button type="button" class="csv-voucher-pill" onclick="copyVoucherPill(this, '<?= htmlspecialchars($cp['code']) ?>')" title="Nhấn để lưu mã">
                <span class="csv-pill-code"><?= htmlspecialchars($cp['code']) ?></span>
                <span class="csv-pill-sep">|</span>
                <span class="csv-pill-val"><?= htmlspecialchars($val_text) ?></span>
                <span class="csv-pill-action">
                    <?= get_icon('copy', 'csv-copy-icon', 12) ?>
                    <span class="csv-pill-action-text">Lưu</span>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Banner 3D Slider Hiện Đại -->
<div class="banner-container" id="bannerContainer">
    <div class="banner-slider-3d" id="bannerSlider">
        <div class="slide-3d active">
            <a href="consult.php">
                <img src="https://images.unsplash.com/photo-1441986300917-64674bd600d8?w=1200&h=420&fit=crop" alt="Bộ sưu tập hè">
                <div class="banner-text">
                    <span class="banner-tag">BỘ SƯU TẬP MỚI</span>
                    <span class="banner-eyebrow">Thiết kế dễ ứng dụng</span>
                    <h2>MẶC ĐẸP THEO CÁCH CỦA BẠN</h2>
                    <p>Những lựa chọn linh hoạt cho nhiều dịp trong ngày.</p>
                    <span class="banner-cta">Khám phá <span><?= get_icon('chevron-right', '', 16) ?></span></span>
                </div>
                <span class="banner-slide-number">01 <i></i> 03</span>
            </a>
        </div>
        <div class="slide-3d">
            <a href="consult.php">
                <img src="https://images.unsplash.com/photo-1445205170230-053b83016050?w=1200&h=420&fit=crop" alt="Phong cách thanh lịch">
                <div class="banner-text">
                    <span class="banner-tag">CHẤT LIỆU & PHOM DÁNG</span>
                    <span class="banner-eyebrow">Thoải mái trong từng chuyển động</span>
                    <h2>CHỌN SỰ VỪA VẶN, GIỮ NÉT RIÊNG</h2>
                    <p>Phom dáng dễ phối, phù hợp với phong cách hằng ngày.</p>
                    <span class="banner-cta">Xem thiết kế <span><?= get_icon('chevron-right', '', 16) ?></span></span>
                </div>
                <span class="banner-slide-number">02 <i></i> 03</span>
            </a>
        </div>
        <div class="slide-3d">
            <a href="consult.php">
                <img src="https://images.unsplash.com/photo-1490481651871-ab68de25d43d?w=1200&h=420&fit=crop" alt="Phong cách công sở">
                <div class="banner-text">
                    <span class="banner-tag">SMART CASUAL</span>
                    <span class="banner-eyebrow">Từ công sở đến cuối tuần</span>
                    <h2>MỘT LỰA CHỌN, NHIỀU DỊP MẶC</h2>
                    <p>Trang phục gọn gàng, dễ kết hợp trong lịch trình bận rộn.</p>
                    <span class="banner-cta">Tìm phong cách <span><?= get_icon('chevron-right', '', 16) ?></span></span>
                </div>
                <span class="banner-slide-number">03 <i></i> 03</span>
            </a>
        </div>

        <button type="button" class="prev" onclick="moveSlide(-1)" aria-label="Slide trước">
            <?= get_icon('chevron-left', '', 18) ?>
        </button>
        <button type="button" class="next" onclick="moveSlide(1)" aria-label="Slide kế tiếp">
            <?= get_icon('chevron-right', '', 18) ?>
        </button>

        <div class="dots-container">
            <button type="button" class="dot active" onclick="currentSlide(0)" aria-label="Chuyển đến slide 1"></button>
            <button type="button" class="dot" onclick="currentSlide(1)" aria-label="Chuyển đến slide 2"></button>
            <button type="button" class="dot" onclick="currentSlide(2)" aria-label="Chuyển đến slide 3"></button>
        </div>
        <div class="banner-progress" aria-hidden="true"><span></span></div>
    </div>
</div>

<!-- Giới thiệu ưu điểm & Cam kết thương hiệu -->
<div class="about-section">
    <div class="about-header">
        <h2>Hỗ trợ bạn chọn đúng sản phẩm</h2>
        <p>Thông tin cần thiết và hỗ trợ mua sắm ở cùng một nơi.</p>
    </div>
    <div class="about-features">
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('truck', '', 22) ?>
            </div>
            <h4>Vận chuyển</h4>
            <p>Xem phí và thời gian giao ở bước đặt hàng.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('tag', '', 22) ?>
            </div>
            <h4>Thông tin sản phẩm</h4>
            <p>Kiểm tra màu sắc, kích cỡ và tồn kho trước khi mua.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('refresh-cw', '', 22) ?>
            </div>
            <h4>Chính sách đổi trả</h4>
            <p>Liên hệ để được hướng dẫn theo chính sách cửa hàng.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('user', '', 22) ?>
            </div>
            <h4>Tư vấn chọn size</h4>
            <p>Gửi số đo để nhận gợi ý phù hợp.</p>
        </div>
    </div>
</div>
