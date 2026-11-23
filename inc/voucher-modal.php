<?php
/**
 * Modal Kho Voucher / Ví Voucher Ưu Đãi - Senior UI/UX Minimalist Standard
 */
if (!isset($conn)) return;

// Lấy danh sách tất cả mã giảm giá
$all_vault_coupons = [];
$c_res = $conn->query("SELECT * FROM coupons ORDER BY is_flash_sale DESC, value DESC");
if ($c_res) {
    while ($r = $c_res->fetch_assoc()) {
        $all_vault_coupons[] = $r;
    }
}
?>

<div class="voucher-vault-overlay" id="voucherVaultOverlay" onclick="closeVoucherVaultModal(event)">
    <div class="voucher-vault-card" id="voucherVaultCard" onclick="event.stopPropagation()">
        <!-- Nút đóng Modal -->
        <button type="button" class="voucher-vault-close" onclick="closeVoucherVaultModalDirect()" aria-label="Đóng kho voucher">
            <?= get_icon('x', '', 18) ?>
        </button>

        <!-- Tiêu đề Kho Voucher -->
        <div class="voucher-vault-header">
            <div class="vv-badge">
                <?= get_icon('ticket', '', 14) ?>
                <span>KHO VOUCHER KHÁCH HÀNG</span>
            </div>
            <h3 class="vv-title">Ưu đãi dành riêng cho bạn</h3>
            <p class="vv-desc">Lưu mã vào ví hoặc chọn “Dùng Ngay” để áp dụng giảm giá cho đơn hàng.</p>

            <!-- Bộ lọc Tab -->
            <div class="vv-tabs">
                <button type="button" class="vv-tab-btn active" data-tab="all" onclick="filterVoucherTab('all', this)">
                    <?= get_icon('grid', '', 14) ?>
                    <span>Tất Cả (<?= count($all_vault_coupons) ?>)</span>
                </button>
                <button type="button" class="vv-tab-btn" data-tab="vip" onclick="filterVoucherTab('vip', this)">
                    <?= get_icon('sparkles', '', 14) ?>
                    <span>Đơn VIP Từ 500K</span>
                </button>
                <button type="button" class="vv-tab-btn" data-tab="freeship" onclick="filterVoucherTab('freeship', this)">
                    <?= get_icon('truck', '', 14) ?>
                    <span>Freeship</span>
                </button>
                <button type="button" class="vv-tab-btn" data-tab="flash" onclick="filterVoucherTab('flash', this)">
                    <?= get_icon('clock', '', 14) ?>
                    <span>Khung Giờ Sale</span>
                </button>
            </div>
        </div>

        <!-- Danh Sách Voucher -->
        <div class="voucher-vault-body" id="voucherVaultList">
            <?php foreach ($all_vault_coupons as $c): 
                $code = strtoupper($c['code']);
                $val_display = $c['type'] === 'percent' ? ($c['value'] . '%') : (number_format($c['value'], 0, ',', '.') . 'đ');
                $min_val = floatval($c['min_order']);
                $min_text = $min_val > 0 ? ('Đơn từ ' . number_format($min_val / 1000, 0, ',', '.') . 'k') : 'Mọi đơn hàng';

                // Phân loại danh mục
                $cat = 'all';
                if ($code === 'VIP100K' || $code === 'VIP50K' || $min_val >= 500000) {
                    $cat .= ' vip';
                }
                if ($code === 'FREESHIP' || stripos($c['description'], 'ship') !== false) {
                    $cat .= ' freeship';
                }
                if (intval($c['is_flash_sale']) === 1 || $c['start_hour'] !== null) {
                    $cat .= ' flash';
                }
            ?>
            <div class="vv-ticket-card" data-category="<?= $cat ?>" data-code="<?= $code ?>">
                <!-- Cột trái: Giá trị giảm -->
                <div class="vv-ticket-left">
                    <span class="vv-ticket-type"><?= $c['type'] === 'percent' ? 'CHIẾT KHẤU' : 'GIẢM NGAY' ?></span>
                    <span class="vv-ticket-val"><?= $val_display ?></span>
                    <span class="vv-ticket-min"><?= $min_text ?></span>
                </div>

                <!-- Cột giữa: Chi tiết điều kiện -->
                <div class="vv-ticket-center">
                    <div class="vv-ticket-head">
                        <span class="vv-code-badge" onclick="copyVoucherCode('<?= $code ?>')" title="Bấm để sao chép mã">
                            <?= $code ?>
                            <?= get_icon('copy', '', 11) ?>
                        </span>
                        <?php if ($code === 'VIP100K'): ?>
                            <span class="vv-pill-highlight">ƯU ĐÃI ĐẶC BIỆT</span>
                        <?php elseif ($code === 'VIP50K'): ?>
                            <span class="vv-pill-highlight">VIP KHÁCH QUEN</span>
                        <?php elseif ($c['is_flash_sale']): ?>
                            <span class="vv-pill-flash">GIỜ VÀNG</span>
                        <?php endif; ?>
                    </div>

                    <div class="vv-ticket-desc"><?= htmlspecialchars($c['description'] ?: "Áp dụng giảm $val_display cho đơn hàng.") ?></div>

                    <div class="vv-ticket-meta">
                        <span class="vv-meta-item">
                            <?= get_icon('tag', '', 12) ?>
                            <span>Đơn tối thiểu: <b><?= number_format($min_val, 0, ',', '.') ?> VNĐ</b></span>
                        </span>
                        <?php if ($c['start_hour'] !== null && $c['end_hour'] !== null): ?>
                            <span class="vv-meta-item">
                                <?= get_icon('clock', '', 12) ?>
                                <span>Khung giờ: <?= $c['start_hour'] ?>h - <?= $c['end_hour'] ?>h</span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Cột phải: Nút Thao tác -->
                <div class="vv-ticket-right">
                    <button type="button" class="vv-btn-use" onclick="useVoucherDirect('<?= $code ?>')">
                        Dùng Ngay
                    </button>
                    <button type="button" class="vv-btn-save" onclick="saveVoucherToWallet(this, '<?= $code ?>')">
                        <?= get_icon('copy', '', 12) ?>
                        <span>Lưu Mã</span>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Footer Modal -->
        <div class="voucher-vault-footer">
            <div class="vv-footer-note">
                <?= get_icon('shield-check', '', 14) ?>
                <span>Mỗi đơn hàng được áp dụng 01 mã voucher ưu đãi cao nhất khi thanh toán.</span>
            </div>
            <button type="button" class="vv-btn-close-bottom" onclick="closeVoucherVaultModalDirect()">Đóng</button>
        </div>
    </div>
</div>

<script>
// Quản lý Modal Kho Voucher
function openVoucherVaultModal() {
    const overlay = document.getElementById('voucherVaultOverlay');
    if (overlay) {
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        checkSavedVouchersState();
    }
}

function closeVoucherVaultModalDirect() {
    const overlay = document.getElementById('voucherVaultOverlay');
    if (overlay) {
        overlay.classList.remove('active');
        document.body.style.overflow = '';
    }
}

function closeVoucherVaultModal(e) {
    if (e.target && e.target.id === 'voucherVaultOverlay') {
        closeVoucherVaultModalDirect();
    }
}

// Chuyển Tab phân loại trong Kho Voucher
function filterVoucherTab(tab, btn) {
    document.querySelectorAll('.vv-tab-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');

    const cards = document.querySelectorAll('.vv-ticket-card');
    cards.forEach(card => {
        const cat = card.getAttribute('data-category') || '';
        if (tab === 'all' || cat.includes(tab)) {
            card.style.display = 'grid';
        } else {
            card.style.display = 'none';
        }
    });
}

// Lưu mã voucher vào localStorage
function saveVoucherToWallet(btn, code) {
    let saved = [];
    try {
        saved = JSON.parse(localStorage.getItem('saved_vouchers') || '[]');
    } catch(e) { saved = []; }

    if (!saved.includes(code)) {
        saved.push(code);
        localStorage.setItem('saved_vouchers', JSON.stringify(saved));
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).catch(() => {});
    }

    btn.classList.add('saved');
    btn.innerHTML = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> <span>Đã Lưu</span>`;

    if (typeof showToast === 'function') {
        showToast('Đã lưu mã ' + code + ' vào ví voucher của bạn!', 'success');
    }
}

function copyVoucherCode(code) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).then(() => {
            if (typeof showToast === 'function') {
                showToast('Đã sao chép mã ' + code, 'success');
            }
        });
    }
}

// Kiểm tra trạng thái mã đã lưu
function checkSavedVouchersState() {
    let saved = [];
    try {
        saved = JSON.parse(localStorage.getItem('saved_vouchers') || '[]');
    } catch(e) { saved = []; }

    document.querySelectorAll('.vv-ticket-card').forEach(card => {
        const code = card.getAttribute('data-code');
        const saveBtn = card.querySelector('.vv-btn-save');
        if (saveBtn && saved.includes(code)) {
            saveBtn.classList.add('saved');
            saveBtn.innerHTML = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> <span>Đã Lưu</span>`;
        }
    });
}

// Dùng ngay voucher: Chuyển hướng tới cart.php kèm tham số coupon
function useVoucherDirect(code) {
    closeVoucherVaultModalDirect();
    window.location.href = 'cart.php?coupon=' + encodeURIComponent(code);
}

// Đóng modal bằng phím ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeVoucherVaultModalDirect();
    }
});
</script>

