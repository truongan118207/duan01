<?php
require_once 'config.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Công Cụ Kiểm Thử API Tính Đường Bộ - Shop Thời Trang</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --bg: #f8fafc;
            --card-bg: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --border: #e2e8f0;
            --success: #10b981;
            --danger: #ef4444;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 25px 15px;
            line-height: 1.5;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
        }
        .header-box {
            background: linear-gradient(135deg, #1e293b, #0f172a);
            color: #fff;
            padding: 24px 28px;
            border-radius: 16px;
            margin-bottom: 24px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.15);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .header-box h1 {
            margin: 0 0 6px 0;
            font-size: 22px;
            font-weight: 800;
        }
        .header-box p {
            margin: 0;
            color: #cbd5e1;
            font-size: 13.5px;
        }
        .btn-home {
            background: rgba(255, 255, 255, 0.15);
            color: #fff;
            padding: 8px 16px;
            border-radius: 9999px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s;
            border: 1px solid rgba(255, 255, 255, 0.25);
        }
        .btn-home:hover {
            background: #fff;
            color: #0f172a;
        }
        .card {
            background: var(--card-bg);
            border-radius: 16px;
            padding: 24px;
            border: 1px solid var(--border);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
            margin-bottom: 24px;
        }
        .section-title {
            font-size: 16px;
            font-weight: 700;
            margin: 0 0 16px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .preset-buttons-group {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
        }
        .btn-preset {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 7px 14px;
            border-radius: 9999px;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-preset:hover {
            background: #e2e8f0;
            border-color: #94a3b8;
            color: #0f172a;
            transform: translateY(-1px);
        }
        .form-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }
        @media(max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--text);
        }
        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 14px;
            box-sizing: border-box;
            outline: none;
            transition: border-color 0.2s;
            background: #fff;
            color: var(--text);
        }
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }
        .btn-submit {
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            color: #fff;
            border: none;
            padding: 13px 28px;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.25s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(37, 99, 235, 0.4);
        }
        .btn-submit:active {
            transform: translateY(0);
        }

        /* Result Cards */
        .result-container {
            display: none;
            margin-top: 25px;
            animation: fadeIn 0.3s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .metric-box {
            background: #f8fafc;
            border: 1.5px solid var(--border);
            border-radius: 14px;
            padding: 16px;
            text-align: center;
            position: relative;
        }
        .metric-box.highlight {
            border-color: var(--primary);
            background: rgba(37, 99, 235, 0.04);
        }
        .metric-box.success {
            border-color: var(--success);
            background: rgba(16, 185, 129, 0.04);
        }
        .metric-title {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 6px;
            letter-spacing: 0.5px;
        }
        .metric-value {
            font-size: 22px;
            font-weight: 800;
            color: var(--text);
        }
        .metric-sub {
            font-size: 11.5px;
            color: var(--muted);
            margin-top: 4px;
        }
        .compare-banner {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            padding: 14px 18px;
            font-size: 13.5px;
            color: #1e40af;
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }
        .json-viewer {
            background: #0f172a;
            color: #38bdf8;
            padding: 18px;
            border-radius: 12px;
            font-family: Consolas, Monaco, 'Courier New', monospace;
            font-size: 13px;
            overflow-x: auto;
            max-height: 380px;
        }
        .loading-spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header-box">
        <div>
            <h1>🧪 Kiểm Thử API Tính Đường Bộ Thực Tế</h1>
            <p>Kho xuất hàng: <b><?= htmlspecialchars($SHOP_FIXED_ADDRESS) ?></b> (Tọa độ: <?= $SHOP_LAT ?>, <?= $SHOP_LNG ?>)</p>
        </div>
        <div style="display:flex; gap:10px;">
            <a href="cart.php" class="btn-home">🛒 Đến Giỏ Hàng</a>
            <a href="index.php" class="btn-home">🏪 Trang Chủ</a>
        </div>
    </div>

    <div class="card">
        <div class="section-title">
            <span>📍 Chọn nhanh địa chỉ mẫu để kiểm thử:</span>
        </div>
        <div class="preset-buttons-group">
            <button type="button" class="btn-preset" onclick="setPreset('UBND Huyện Sóc Sơn, Hà Nội')">📍 Sóc Sơn (~3.5 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Thị trấn Đông Anh, Hà Nội')">📍 Đông Anh (~17 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Đại học Quốc gia, Cầu Giấy, Hà Nội')">📍 Cầu Giấy (~33 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Hồ Hoàn Kiếm, Hà Nội')">📍 Hoàn Kiếm (~32.8 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Quận Hà Đông, Hà Nội')">📍 Hà Đông (~42 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('TP. Bắc Ninh, Tỉnh Bắc Ninh')">📍 Bắc Ninh (~36.5 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Quận Ngô Quyền, TP. Hải Phòng')">📍 Hải Phòng (~128 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Cầu Rồng, Quận Hải Châu, TP. Đà Nẵng')">📍 Đà Nẵng (~810 km)</button>
            <button type="button" class="btn-preset" onclick="setPreset('Chợ Bến Thành, Quận 1, TP. Hồ Chí Minh')">📍 TP. Hồ Chí Minh (~1,520 km)</button>
        </div>

        <form id="testForm" onsubmit="runTest(event)">
            <div class="form-grid">
                <div class="form-group">
                    <label>Địa chỉ nhận hàng (*):</label>
                    <input type="text" id="testAddress" class="form-control" placeholder="Nhập địa chỉ bất kỳ, quận/huyện, tỉnh thành..." value="Đại học Quốc gia, Cầu Giấy, Hà Nội" required>
                </div>
                <div class="form-group">
                    <label>Đơn vị vận chuyển:</label>
                    <select id="testCarrier" class="form-control">
                        <option value="ghn">Giao Hàng Nhanh (GHN)</option>
                        <option value="ghtk">Giao Hàng Tiết Kiệm (GHTK)</option>
                        <option value="viettel">Viettel Post</option>
                        <option value="express">Hỏa Tốc Giao Liền (1 - 3h)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Giá trị đơn hàng (VNĐ):</label>
                    <input type="number" id="testTotal" class="form-control" value="250000" step="10000" placeholder="Tổng tiền hàng">
                </div>
            </div>

            <button type="submit" class="btn-submit" id="btnSubmit">
                <span>⚡ Chạy Kiểm Thử API</span>
            </button>
        </form>

        <!-- KẾT QUẢ KIỂM THỬ -->
        <div class="result-container" id="resultContainer">
            <hr style="border:0; border-top:1px solid var(--border); margin:25px 0 20px;">
            
            <div class="section-title">
                <span>🎯 Kết Quả Tính Toán Đường Bộ Thực Tế:</span>
            </div>

            <div class="compare-banner" id="compareBanner">
                <span style="font-size:22px;">🛣️</span>
                <div>
                    <b>Xác nhận:</b> Đoạn đường được tính toán theo <b>lộ trình xe chạy thực tế</b> (Driving Route qua mạng lưới giao thông đường bộ / cầu vượt / quốc lộ), <b>tuyệt đối không dùng đường thẳng chim bay</b>!
                </div>
            </div>

            <div class="metrics-grid">
                <div class="metric-box highlight">
                    <div class="metric-title">Khoảng cách xe chạy</div>
                    <div class="metric-value" style="color:var(--primary);" id="resDistanceKm">0 km</div>
                    <div class="metric-sub" id="resMethod">Đường bộ xe chạy</div>
                </div>

                <div class="metric-box">
                    <div class="metric-title">Thời gian di chuyển</div>
                    <div class="metric-value" id="resDuration">0 phút</div>
                    <div class="metric-sub" id="resEstimate">Giao hàng ước tính</div>
                </div>

                <div class="metric-box success">
                    <div class="metric-title">Cước phí vận chuyển</div>
                    <div class="metric-value" style="color:var(--success);" id="resFee">0 VNĐ</div>
                    <div class="metric-sub" id="resFreeship">Chưa bao gồm KM</div>
                </div>

                <div class="metric-box">
                    <div class="metric-title">Đơn vị vận chuyển</div>
                    <div class="metric-value" style="font-size:17px; padding-top:4px;" id="resCarrier">GHN</div>
                    <div class="metric-sub">Hãng chuyển phát</div>
                </div>
            </div>

            <div style="font-size:13px; font-weight:700; color:var(--text); margin-bottom:8px;">
                📄 Phản hồi JSON thực tế từ API (<code>/api/shipping.php?action=calculate_route</code>):
            </div>
            <pre class="json-viewer" id="jsonViewer">{}</pre>
        </div>
    </div>
</div>

<script>
    function setPreset(address) {
        document.getElementById('testAddress').value = address;
        runTest(new Event('submit'));
    }

    function runTest(e) {
        e.preventDefault();

        const address = document.getElementById('testAddress').value.trim();
        const carrier = document.getElementById('testCarrier').value;
        const total = document.getElementById('testTotal').value;

        const btn = document.getElementById('btnSubmit');
        btn.innerHTML = '<span class="loading-spinner"></span> <span>Đang gọi API & tính toán lộ trình...</span>';
        btn.disabled = true;

        const formData = new FormData();
        formData.append('address', address);
        formData.append('carrier', carrier);
        formData.append('total_amount', total);

        fetch('api/shipping.php?action=calculate_route', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            btn.innerHTML = '<span>⚡ Chạy Kiểm Thử API</span>';
            btn.disabled = false;

            if (data.status === 'success') {
                document.getElementById('resDistanceKm').innerText = data.distance_km + ' km';
                document.getElementById('resDuration').innerText = data.duration_text;
                document.getElementById('resFee').innerText = data.shipping_fee_text;
                document.getElementById('resMethod').innerText = data.calculation_method;
                document.getElementById('resCarrier').innerText = data.carrier_name;
                document.getElementById('resEstimate').innerText = data.estimated_time;

                if (data.is_freeship) {
                    document.getElementById('resFreeship').innerHTML = '<b style="color:#10b981;">🎉 Đạt mức Freeship đơn ≥500k</b>';
                } else {
                    document.getElementById('resFreeship').innerText = 'Tính chuẩn theo bảng cước KM';
                }

                document.getElementById('jsonViewer').innerText = JSON.stringify(data, null, 2);
                document.getElementById('resultContainer').style.display = 'block';
            } else {
                alert('Có lỗi xảy ra: ' + (data.message || 'Không thể tính toán'));
            }
        })
        .catch(err => {
            btn.innerHTML = '<span>⚡ Chạy Kiểm Thử API</span>';
            btn.disabled = false;
            console.error(err);
            alert('Lỗi kết nối API: ' + err.message);
        });
    }

    // Tự động chạy lần đầu khi mở trang
    document.addEventListener('DOMContentLoaded', () => {
        runTest(new Event('submit'));
    });
</script>

</body>
</html>
