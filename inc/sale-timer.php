<?php
/**
 * inc/sale-timer.php – Premium dark design với hiệu ứng đẹp
 */
if (!isset($conn)) return;

// Đảm bảo charset UTF-8
$conn->set_charset('utf8mb4');

// Lấy sale đang chạy
$activeSale = null;
$rSale = $conn->query("SELECT name, end_at FROM sales WHERE NOW() BETWEEN start_at AND end_at ORDER BY end_at ASC LIMIT 1");
if ($rSale && $rSale->num_rows > 0) $activeSale = $rSale->fetch_assoc();

// Lấy danh sách voucher
$activeVouchers = [];
$rV = $conn->query("SELECT code, label, discount_percent, discount_amount FROM vouchers WHERE NOW() BETWEEN start_date AND end_date ORDER BY id ASC");
if ($rV) while ($v = $rV->fetch_assoc()) $activeVouchers[] = $v;

if (!$activeSale && empty($activeVouchers)) return;

$saleEndTs = $activeSale ? (new DateTime($activeSale['end_at']))->getTimestamp() * 1000 : 0;

// Màu pill cho mỗi voucher
$pillStyles = [
    ['bg'=>'#e65100','glow'=>'#ff6d00'],
    ['bg'=>'#1b5e20','glow'=>'#43a047'],
    ['bg'=>'#1a237e','glow'=>'#3949ab'],
    ['bg'=>'#4a148c','glow'=>'#8e24aa'],
    ['bg'=>'#880e4f','glow'=>'#e91e63'],
];
?>

<div class="sg" id="sgBanner">
    <!-- Hiệu ứng lấp lánh nền -->
    <div class="sg-shine" aria-hidden="true"></div>

    <div class="sg-inner">
        <?php if ($activeSale): ?>
        <!-- Tiêu đề + đếm ngược -->
        <div class="sg-row">
            <div class="sg-title">
                <span class="sg-bolt">⚡</span>
                <span class="sg-title-text"><?= htmlspecialchars($activeSale['name']) ?></span>
            </div>
            <div class="sg-clock">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#f9a825" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <span class="sg-clock-label">Kết thúc sau</span>
                <span id="sgCountdown" class="sg-countdown">00:00:00</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($activeVouchers)): ?>
        <!-- Voucher pills -->
        <div class="sg-pills-row">
            <div class="sg-pills" id="sgPills">
                <?php foreach ($activeVouchers as $i => $v):
                    $desc = $v['label'] ?: ($v['discount_percent'] > 0
                        ? 'Giảm ' . $v['discount_percent'] . '%'
                        : 'Giảm ' . number_format($v['discount_amount'], 0, ',', '.') . 'đ');
                    $st = $pillStyles[$i % count($pillStyles)];
                ?>
                <button type="button"
                    class="sg-pill"
                    style="--pill-bg:<?= $st['bg'] ?>;--pill-glow:<?= $st['glow'] ?>;"
                    onclick="sgCopy(this,'<?= htmlspecialchars($v['code']) ?>')"
                    title="Nhấn để sao chép">
                    <span class="sg-pill-code"><?= htmlspecialchars($v['code']) ?></span>
                    <span class="sg-pill-bar">|</span>
                    <span class="sg-pill-desc"><?= htmlspecialchars($desc) ?></span>
                    <span class="sg-pill-copy-hint">📋</span>
                </button>
                <?php endforeach; ?>
            </div>
            <!-- Gradient fade khi scroll -->
            <div class="sg-pills-fade-right" aria-hidden="true"></div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Toast copy -->
<div id="sgToast" class="sg-toast" aria-live="polite"></div>

<?php if ($activeSale): ?>
<script>
(function(){
    var endTs = <?= $saleEndTs ?>;
    var el    = document.getElementById('sgCountdown');
    function pad(n){return String(n).padStart(2,'0');}
    function tick(){
        var diff = Math.max(0, Math.floor((endTs - Date.now())/1000));
        var h = Math.floor(diff/3600), m = Math.floor((diff%3600)/60), s = diff%60;
        el.textContent = pad(h)+':'+pad(m)+':'+pad(s);
        if(diff<=300) el.style.color='#ff1744'; // đỏ khi < 5 phút
        if(diff===0){ clearInterval(t); el.textContent='ĐÃ KẾT THÚC'; el.style.color='#777'; }
    }
    tick(); var t=setInterval(tick,1000);
})();
</script>
<?php endif; ?>

<script>
function sgCopy(btn, code){
    if(navigator.clipboard) navigator.clipboard.writeText(code);
    var toast = document.getElementById('sgToast');
    toast.textContent = '✅  Đã sao chép: ' + code;
    toast.classList.add('sg-toast--show');
    clearTimeout(toast._t);
    toast._t = setTimeout(function(){ toast.classList.remove('sg-toast--show'); }, 2200);
    // Hiệu ứng ripple trên nút
    btn.classList.add('sg-pill--copied');
    setTimeout(function(){ btn.classList.remove('sg-pill--copied'); }, 600);
}
</script>

<style>
/* ========================================================
   SALE BANNER – Premium Dark + Gold
   ======================================================== */

/* Reset / Base */
.sg *{ box-sizing: border-box; }
.sg, .sg button, .sg span, .sg-toast {
    font-family: 'Be Vietnam Pro', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

.sg {
    position: relative;
    background: #0d0d0d;
    overflow: hidden;
    padding: 0;
    border-bottom: 2px solid #ff6d00;
}

/* Hiệu ứng shimmer nền */
.sg-shine {
    position: absolute; inset: 0;
    background: linear-gradient(
        105deg,
        transparent 40%,
        rgba(255, 215, 0, .06) 50%,
        transparent 60%
    );
    background-size: 200% 100%;
    animation: sgShine 4s linear infinite;
    pointer-events: none;
}
@keyframes sgShine {
    0%   { background-position: -200% 0; }
    100% { background-position:  200% 0; }
}

.sg-inner {
    position: relative;
    max-width: 1250px;
    margin: 0 auto;
    padding: 10px 20px;
    display: flex;
    flex-direction: column;
    gap: 9px;
}

/* --- Row tiêu đề + đồng hồ --- */
.sg-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.sg-title {
    display: flex;
    align-items: center;
    gap: 8px;
}
.sg-bolt {
    font-size: 22px;
    animation: sgBolt .8s ease-in-out infinite alternate;
    filter: drop-shadow(0 0 6px #ffd600);
}
@keyframes sgBolt {
    from { transform: scale(.9); opacity:.7; }
    to   { transform: scale(1.15); opacity:1; }
}
.sg-title-text {
    font-size: 15px;
    font-weight: 900;
    color: #ffd600;
    text-transform: uppercase;
    letter-spacing: .8px;
    text-shadow: 0 0 12px rgba(255,214,0,.5);
}

/* Đồng hồ đếm ngược */
.sg-clock {
    display: flex;
    align-items: center;
    gap: 7px;
    background: rgba(255,255,255,.05);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 8px;
    padding: 6px 16px;
    backdrop-filter: blur(4px);
}
.sg-clock-label {
    font-size: 12px;
    color: #aaa;
    white-space: nowrap;
}
.sg-countdown {
    font-family: 'Courier New', Courier, monospace;
    font-size: 22px;
    font-weight: 700;
    color: #69f0ae;
    letter-spacing: 2.5px;
    min-width: 76px;
    text-align: center;
    text-shadow: 0 0 10px rgba(105,240,174,.6);
    transition: color .3s;
}

/* --- Vùng pills --- */
.sg-pills-row {
    position: relative;
}
.sg-pills {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 3px;
    scrollbar-width: none;
}
.sg-pills::-webkit-scrollbar { display: none; }

/* Gradient mờ bên phải */
.sg-pills-fade-right {
    position: absolute;
    top: 0; right: 0;
    width: 48px; height: 100%;
    background: linear-gradient(to left, #0d0d0d 30%, transparent);
    pointer-events: none;
}

/* Từng viên voucher */
.sg-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--pill-bg);
    border: 1.5px solid var(--pill-glow);
    border-radius: 6px;
    padding: 6px 14px;
    white-space: nowrap;
    cursor: pointer;
    color: #fff;
    font-family: inherit;
    font-size: 13px;
    transition: transform .18s, box-shadow .18s, opacity .18s;
    box-shadow: 0 2px 10px rgba(0,0,0,.35);
}
.sg-pill:hover {
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 6px 20px rgba(0,0,0,.4), 0 0 12px var(--pill-glow);
}
.sg-pill:active, .sg-pill--copied {
    transform: scale(.95);
    opacity: .8;
}

.sg-pill-code {
    font-weight: 900;
    font-size: 13px;
    letter-spacing: .5px;
    color: #fff;
}
.sg-pill-bar {
    color: rgba(255,255,255,.3);
    font-size: 12px;
}
.sg-pill-desc {
    font-size: 12px;
    color: rgba(255,255,255,.88);
}
.sg-pill-copy-hint {
    font-size: 11px;
    opacity: .5;
    margin-left: 2px;
}
.sg-pill:hover .sg-pill-copy-hint { opacity: 1; }

/* --- Toast thông báo copy --- */
.sg-toast {
    position: fixed;
    bottom: 28px;
    left: 50%;
    transform: translateX(-50%) translateY(70px);
    background: #1b1b1b;
    color: #fff;
    padding: 10px 24px;
    border-radius: 999px;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 6px 24px rgba(0,0,0,.45);
    border: 1px solid rgba(255,255,255,.1);
    opacity: 0;
    pointer-events: none;
    transition: transform .28s cubic-bezier(.34,1.56,.64,1), opacity .28s;
    z-index: 9999;
    white-space: nowrap;
}
.sg-toast--show {
    transform: translateX(-50%) translateY(0);
    opacity: 1;
}

/* --- Responsive --- */
@media (max-width: 640px) {
    .sg-inner { padding: 9px 12px; gap: 7px; }
    .sg-title-text { font-size: 13px; }
    .sg-countdown { font-size: 18px; }
    .sg-pill { padding: 5px 10px; font-size: 12px; }
    .sg-pill-code { font-size: 12px; }
}
</style>
