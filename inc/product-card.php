<?php
/**
 * Product Card Component - Senior UI/UX Standard
 * Không dùng emoji, icon SVG Lucide, border 1px tinh tế, căn lề bội số 4px/8px
 */
function render_product_card($row, $is_flash = false) {
    $row_json = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
    $original_price = $row['price'] * 1.25;

    // Phân loại nhãn giới tính
    $gender_tag = '';
    if (($row['gender'] ?? '') === 'nam') $gender_tag = 'NAM';
    elseif (($row['gender'] ?? '') === 'nu') $gender_tag = 'NỮ';
    elseif (($row['gender'] ?? '') === 'tre_em') $gender_tag = 'KIDS';

    ob_start();
    ?>
    <div class="card">
        <div class="card-badges-stack">
            <?php if (!empty($row['is_hot'])): ?>
                <span class="tag-hot">HOT</span>
            <?php endif; ?>
            <?php if ($gender_tag): ?>
                <span class="tag-gender"><?= $gender_tag ?></span>
            <?php endif; ?>
            <?php if ($is_flash): ?>
                <span class="badge-sale">-20%</span>
            <?php endif; ?>
        </div>

        <button type="button" class="btn-wishlist" onclick="toggleWishlist(this, <?= (int)$row['id'] ?>)" aria-label="Thêm vào danh sách yêu thích">
            <?= get_icon('heart', 'icon-heart-outline', 16) ?>
        </button>

        <div class="card-body-wrap">
            <div class="card-img-container" onclick='openModal(<?= $row_json ?>, "cart")'>
                <img src="<?= htmlspecialchars($row['image']) ?>" onerror="this.src='https://images.unsplash.com/photo-1521572267360-ee0c2909d518?w=400&h=400&fit=crop'" alt="<?= htmlspecialchars($row['name']) ?>" loading="lazy">
            </div>

            <div class="prod-meta-row">
                <span class="prod-cat"><?= htmlspecialchars($row['category'] ?? 'Thời trang') ?></span>
                <div class="prod-rating-stars">
                    <?= get_icon('star', 'icon-star-filled', 12) ?>
                    <span class="prod-rating-num">4.9</span>
                    <span class="prod-sold-count">(100+ đã bán)</span>
                </div>
            </div>

            <h3 class="prod-title" title="<?= htmlspecialchars($row['name']) ?>" onclick='openModal(<?= $row_json ?>, "cart")'>
                <?= htmlspecialchars($row['name']) ?>
            </h3>

            <div class="card-price-row">
                <span class="price-main"><?= number_format($row['price'], 0, ',', '.') ?>đ</span>
                <span class="price-del"><?= number_format($original_price, 0, ',', '.') ?>đ</span>
            </div>

            <?php if ($row['stock'] > 0): ?>
                <div class="stock-status-pill in">
                    <span class="stock-pulse-dot"></span>
                    <span>Còn <?= (int)$row['stock'] ?> chiếc</span>
                </div>
            <?php else: ?>
                <div class="stock-status-pill out">
                    <span class="stock-pulse-dot"></span>
                    <span>Tạm hết hàng</span>
                </div>
            <?php endif; ?>
        </div>

        <div class="btn-group">
            <?php if ($row['stock'] > 0): ?>
                <button type="button" class="btn btn-cart" onclick='openModal(<?= $row_json ?>, "cart")'>
                    <?= get_icon('shopping-bag', '', 14) ?>
                    <span>Thêm Giỏ</span>
                </button>
                <button type="button" class="btn btn-buy" onclick='openModal(<?= $row_json ?>, "buy")'>
                    <span>Mua Ngay</span>
                </button>
            <?php else: ?>
                <button type="button" class="btn btn-disabled" disabled>Hết Hàng</button>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

