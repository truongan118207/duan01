<?php
/**
 * Product Card Component - Senior UI/UX Standard
 * Không dùng emoji, icon SVG Lucide, border 1px tinh tế, căn lề bội số 4px/8px
 */
function render_product_card($row) {
    $row['name'] = str_replace(['sơm mi', 'Sơm mi'], ['sơ mi', 'Sơ mi'], (string) $row['name']);
    static $emitted_products = [];
    $pid = (int)$row['id'];
    $need_script = !isset($emitted_products[$pid]);
    if ($need_script) {
        $emitted_products[$pid] = true;
        $row_json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
    // Phân loại nhãn giới tính
    $gender_tag = '';
    if (($row['gender'] ?? '') === 'nam') $gender_tag = 'NAM';
    elseif (($row['gender'] ?? '') === 'nu') $gender_tag = 'NỮ';
    elseif (($row['gender'] ?? '') === 'tre_em') $gender_tag = 'KIDS';

    ob_start();
    if ($need_script): ?>
    <script>window.__SHOP_PRODUCTS__=window.__SHOP_PRODUCTS__||{};window.__SHOP_PRODUCTS__[<?= $pid ?>]=<?= $row_json ?>;</script>
    <?php endif; ?>
    <div class="card">
        <div class="card-badges-stack">
            <?php if (!empty($row['is_hot'])): ?>
                <span class="tag-hot">NỔI BẬT</span>
            <?php endif; ?>
            <?php if ($gender_tag): ?>
                <span class="tag-gender"><?= $gender_tag ?></span>
            <?php endif; ?>
        </div>

        <button type="button" class="btn-wishlist" onclick="toggleWishlist(this, <?= $pid ?>)" aria-label="Thêm vào danh sách yêu thích">
            <?= get_icon('heart', 'icon-heart-outline', 16) ?>
        </button>

        <div class="card-body-wrap">
            <button type="button" class="card-img-container" onclick='openModal(window.__SHOP_PRODUCTS__[<?= $pid ?>], "cart")' aria-label="Xem chi tiết <?= htmlspecialchars($row['name']) ?>">
                <img src="<?= htmlspecialchars($row['image']) ?>" onerror="this.remove(); this.parentElement.classList.add('image-unavailable')" alt="<?= htmlspecialchars($row['name']) ?>" loading="lazy">
            </button>

            <div class="prod-meta-row">
                <span class="prod-cat"><?= htmlspecialchars($row['category'] ?? 'Thời trang') ?></span>
            </div>

            <h3 class="prod-title" title="<?= htmlspecialchars($row['name']) ?>">
                <button type="button" class="prod-title-button" onclick='openModal(window.__SHOP_PRODUCTS__[<?= $pid ?>], "cart")'>
                    <?= htmlspecialchars($row['name']) ?>
                </button>
            </h3>

            <div class="card-price-row">
                <span class="price-main"><?= number_format($row['price'], 0, ',', '.') ?>đ</span>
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
                <button type="button" class="btn btn-cart" onclick='openModal(window.__SHOP_PRODUCTS__[<?= $pid ?>], "cart")'>
                    <?= get_icon('shopping-bag', '', 14) ?>
                    <span>Thêm Giỏ</span>
                </button>
                <button type="button" class="btn btn-buy" onclick='openModal(window.__SHOP_PRODUCTS__[<?= $pid ?>], "buy")'>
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

