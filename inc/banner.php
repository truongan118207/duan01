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
            <span class="story-title">Bán Chạy</span>
        </a>
        <a href="javascript:void(0)" onclick="openVoucherVaultModal()" class="story-item" title="Xem tất cả mã trong kho voucher">
            <div class="story-avatar-wrap">
                <div class="story-avatar-inner"><?= get_icon('ticket', '', 18) ?></div>
                <span class="story-badge" style="background:#2563eb;">KHO</span>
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
            <span class="csv-badge">FLASH SALE</span>
            <span class="csv-heading">Khung Giờ Săn Sale & Mã Ưu Đãi</span>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <button type="button" class="csv-vault-btn" onclick="openVoucherVaultModal()" title="Mở danh sách tất cả mã giảm giá">
                <?= get_icon('ticket', '', 14) ?>
                <span>Kho Voucher</span>
            </button>
            <div class="csv-countdown-wrap">
                <span class="csv-countdown-label">
                    <?= get_icon('clock', '', 13) ?>
                    <span>Kết thúc sau:</span>
                </span>
                <div class="csv-timer-boxes">
                    <span class="csv-time-unit" id="csvHours">04</span>
                    <span class="csv-time-sep">:</span>
                    <span class="csv-time-unit" id="csvMins">28</span>
                    <span class="csv-time-sep">:</span>
                    <span class="csv-time-unit" id="csvSecs">15</span>
                </div>
            </div>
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
                    <span class="banner-tag">SPRING / SUMMER 2026</span>
                    <span class="banner-eyebrow">Bộ sưu tập mới</span>
                    <h2>BỘ SƯU TẬP MỚI DẪN ĐẦU XU HƯỚNG</h2>
                    <p>Giảm giá lên đến 50% cho tất cả đơn hàng đầu tiên!</p>
                    <span class="banner-cta">Khám phá ngay <span>→</span></span>
                </div>
                <span class="banner-slide-number">01 <i></i> 03</span>
            </a>
        </div>
        <div class="slide-3d">
            <a href="consult.php">
                <img src="https://images.unsplash.com/photo-1445205170230-053b83016050?w=1200&h=420&fit=crop" alt="Phong cách thanh lịch">
                <div class="banner-text">
                    <span class="banner-tag">PREMIUM QUALITY</span>
                    <span class="banner-eyebrow">Tinh tế trong từng đường may</span>
                    <h2>THỜI TRANG CAO CẤP & HIỆN ĐẠI</h2>
                    <p>Chất liệu dệt chuẩn mực, tôn vinh phong cách trẻ trung & thanh lịch</p>
                    <span class="banner-cta">Xem bộ sưu tập <span>→</span></span>
                </div>
                <span class="banner-slide-number">02 <i></i> 03</span>
            </a>
        </div>
        <div class="slide-3d">
            <a href="consult.php">
                <img src="https://images.unsplash.com/photo-1490481651871-ab68de25d43d?w=1200&h=420&fit=crop" alt="Phong cách công sở">
                <div class="banner-text">
                    <span class="banner-tag">SMART CASUAL</span>
                    <span class="banner-eyebrow">Form đẹp - Thoải mái cả ngày</span>
                    <h2>PHONG CÁCH CÔNG SỞ TRẺ TRUNG</h2>
                    <p>Thiết kế tinh tế, form dáng chuẩn mực, thoáng mát suốt cả ngày dài</p>
                    <span class="banner-cta">Chọn outfit của bạn <span>→</span></span>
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
        <h2>Trải Nghiệm Mua Sắm Chuẩn Mực</h2>
        <p>Cam kết chất lượng vải cao cấp, chính sách bảo hành uy tín và dịch vụ chăm sóc tận tâm.</p>
    </div>
    <div class="about-features">
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('truck', '', 22) ?>
            </div>
            <h4>Giao Hàng Hỏa Tốc</h4>
            <p>Vận chuyển toàn quốc 24-48h, đồng kiểm trước khi nhận hàng.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('shield-check', '', 22) ?>
            </div>
            <h4>Chất Lượng Chuẩn Mực</h4>
            <p>Vải sợi tự nhiên thoáng mát, không bai dão, chuẩn phom dáng.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('refresh-cw', '', 22) ?>
            </div>
            <h4>Đổi Trả 7 Ngày</h4>
            <p>Đổi size tận nơi hoàn toàn miễn phí nếu không vừa vặn.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon-wrap">
                <?= get_icon('sparkles', '', 22) ?>
            </div>
            <h4>Stylist Tư Vấn Riêng</h4>
            <p>Tư vấn outfit chuẩn chiều cao, cân nặng & gu thẩm mỹ riêng.</p>
        </div>
    </div>
</div>
