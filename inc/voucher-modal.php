<?php
if (!isset($conn)) return;

$all_vault_coupons = [];
$current_voucher_hour = (int)date('G');
$current_voucher_date = date('Y-m-d');
$c_res = $conn->query("SELECT * FROM coupons ORDER BY is_flash_sale DESC, value DESC");
$voucher_query_failed = !$c_res;
if ($c_res) {
    while ($row = $c_res->fetch_assoc()) {
        $all_vault_coupons[] = $row;
    }
}
?>

<div class="voucher-vault-overlay" id="voucherVaultOverlay" aria-hidden="true" onclick="closeVoucherVaultModal(event)">
    <section class="voucher-vault-card" id="voucherVaultCard" role="dialog" aria-modal="true" aria-labelledby="voucherVaultTitle">
        <button type="button" class="voucher-vault-close" id="voucherVaultClose" onclick="closeVoucherVaultModalDirect()" aria-label="Đóng danh sách voucher">
            <?= get_icon('x', '', 18) ?>
        </button>

        <header class="voucher-vault-header">
            <p class="vv-eyebrow">MÃ ƯU ĐÃI</p>
            <h2 class="vv-title" id="voucherVaultTitle">Chọn voucher</h2>
            <p class="vv-desc">Chọn mã phù hợp với giá trị đơn hàng. Mã chưa đủ điều kiện sẽ không thể áp dụng.</p>
        </header>

        <div class="voucher-vault-body">
            <?php if ($voucher_query_failed): ?>
                <div class="vv-empty-state" role="alert">
                    <strong>Không tải được danh sách voucher</strong>
                    <span>Vui lòng đóng cửa sổ và thử lại sau.</span>
                </div>
            <?php elseif (empty($all_vault_coupons)): ?>
                <div class="vv-empty-state">
                    <span class="vv-empty-icon"><?= get_icon('ticket', '', 20) ?></span>
                    <strong>Hiện chưa có voucher</strong>
                    <span>Vui lòng quay lại sau.</span>
                </div>
            <?php else: ?>
                <div class="vv-table-wrap">
                    <table class="vv-table">
                        <thead>
                            <tr>
                                <th scope="col">Mã</th>
                                <th scope="col">Ưu đãi</th>
                                <th scope="col">Điều kiện</th>
                                <th scope="col">Hiệu lực</th>
                                <th scope="col"><span class="visually-hidden">Thao tác</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_vault_coupons as $coupon): ?>
                                <?php
                                    $code = strtoupper((string)$coupon['code']);
                                    $value = $coupon['type'] === 'percent'
                                        ? rtrim(rtrim(number_format((float)$coupon['value'], 2, '.', ''), '0'), '.') . '%'
                                        : number_format((float)$coupon['value'], 0, ',', '.') . 'đ';
                                    $min_order = (float)($coupon['min_order'] ?? 0);
                                    $available = true;
                                    $availability_label = 'Đang áp dụng';

                                    if ($coupon['start_hour'] !== null && $coupon['end_hour'] !== null
                                        && ($current_voucher_hour < (int)$coupon['start_hour'] || $current_voucher_hour >= (int)$coupon['end_hour'])) {
                                        $available = false;
                                        $availability_label = 'Áp dụng ' . $coupon['start_hour'] . ':00–' . $coupon['end_hour'] . ':00';
                                    }
                                    if ($coupon['valid_date'] !== null && $coupon['valid_date'] !== $current_voucher_date) {
                                        $available = false;
                                        $valid_timestamp = strtotime($coupon['valid_date']);
                                        $availability_label = ($valid_timestamp && $coupon['valid_date'] < $current_voucher_date ? 'Đã hết hạn ' : 'Áp dụng ngày ')
                                            . date('d/m/Y', $valid_timestamp ?: time());
                                    }

                                    $description = trim(preg_replace(
                                        '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u',
                                        '',
                                        (string)($coupon['description'] ?? '')
                                    ));
                                ?>
                                <tr
                                    class="vv-table-row"
                                    data-code="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"
                                    data-min-order="<?= htmlspecialchars((string)$min_order, ENT_QUOTES, 'UTF-8') ?>"
                                    data-available="<?= $available ? 'true' : 'false' ?>"
                                    data-availability-label="<?= htmlspecialchars($availability_label, ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <td data-label="Mã">
                                        <span class="vv-code"><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td data-label="Ưu đãi">
                                        <strong class="vv-value"><?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="vv-description"><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td data-label="Điều kiện">
                                        <span class="vv-condition">Đơn từ <?= number_format($min_order, 0, ',', '.') ?>đ</span>
                                    </td>
                                    <td data-label="Hiệu lực">
                                        <span class="vv-availability <?= $available ? 'is-available' : 'is-unavailable' ?>">
                                            <?= htmlspecialchars($availability_label, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="vv-action-cell" data-label="Thao tác">
                                        <button type="button" class="vv-btn-use" data-voucher-use="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $available ? '' : 'disabled' ?>>
                                            Chọn mã
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <footer class="voucher-vault-footer">
            <p class="vv-footer-note">
                <?= get_icon('shield-check', '', 14) ?>
                <span>Điều kiện cuối cùng được xác nhận khi kiểm tra mã.</span>
            </p>
            <button type="button" class="vv-btn-close-bottom" onclick="closeVoucherVaultModalDirect()">Đóng</button>
        </footer>
    </section>
</div>

<script>
    let voucherPreviousFocus = null;

    function updateVoucherEligibility() {
        const orderTotal = typeof baseProductTotal === 'undefined' ? 0 : Number(baseProductTotal);
        document.querySelectorAll('.vv-table-row[data-code]').forEach(row => {
            const minOrder = Number(row.dataset.minOrder) || 0;
            const available = row.dataset.available === 'true';
            const button = row.querySelector('[data-voucher-use]');
            const status = row.querySelector('.vv-availability');
            const meetsMinimum = orderTotal >= minOrder;

            if (!available) {
                row.classList.add('is-unavailable');
                if (status) status.textContent = row.dataset.availabilityLabel;
            } else if (!meetsMinimum) {
                row.classList.add('is-unavailable');
                if (status) status.textContent = 'Chưa đạt đơn tối thiểu';
            } else {
                row.classList.remove('is-unavailable');
                if (status) status.textContent = 'Đang áp dụng';
            }

            if (button) button.disabled = !available || !meetsMinimum;
        });
    }

    function openVoucherVaultModal() {
        const overlay = document.getElementById('voucherVaultOverlay');
        if (!overlay) return;

        voucherPreviousFocus = document.activeElement;
        updateVoucherEligibility();
        overlay.classList.add('active');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        document.getElementById('voucherVaultClose').focus();
    }

    function closeVoucherVaultModalDirect() {
        const overlay = document.getElementById('voucherVaultOverlay');
        if (!overlay || !overlay.classList.contains('active')) return;

        overlay.classList.remove('active');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (voucherPreviousFocus && typeof voucherPreviousFocus.focus === 'function') {
            voucherPreviousFocus.focus();
        }
    }

    function closeVoucherVaultModal(event) {
        if (event.target && event.target.id === 'voucherVaultOverlay') {
            closeVoucherVaultModalDirect();
        }
    }

    function useVoucherDirect(code) {
        const row = Array.from(document.querySelectorAll('.vv-table-row[data-code]'))
            .find(item => item.dataset.code === code);
        const button = row ? row.querySelector('[data-voucher-use]') : null;
        const input = document.getElementById('couponCodeInput');

        if (!button || button.disabled || !input) return;
        input.value = code;
        closeVoucherVaultModalDirect();
        applyCoupon();
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-voucher-use]');
        if (button && !button.disabled) {
            useVoucherDirect(button.dataset.voucherUse);
        }
    });

    document.addEventListener('keydown', event => {
        const overlay = document.getElementById('voucherVaultOverlay');
        if (!overlay || !overlay.classList.contains('active')) return;

        if (event.key === 'Escape') {
            closeVoucherVaultModalDirect();
            return;
        }

        if (event.key === 'Tab') {
            const focusable = overlay.querySelectorAll('button:not(:disabled), [href], input:not(:disabled), [tabindex]:not([tabindex="-1"])');
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
</script>
