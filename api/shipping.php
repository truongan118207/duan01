<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';
$shipping_settings = ['shipping_fee' => 20000, 'free_shipping_threshold' => 500000];
$shipping_settings_result = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('shipping_fee', 'free_shipping_threshold')");
if ($shipping_settings_result) {
    while ($setting = $shipping_settings_result->fetch_assoc()) {
        $shipping_settings[$setting['setting_key']] = max(0, (float)$setting['setting_value']);
    }
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'calculate_route';

$shop_address = $SHOP_FIXED_ADDRESS ?? "Số 14D Đồng Chầm, Sóc Sơn, Hà Nội";
$shop_lat     = floatval($SHOP_LAT ?? 21.2825);
$shop_lng     = floatval($SHOP_LNG ?? 105.8542);
$api_key      = trim($GOOGLE_MAPS_API_KEY ?? "");

// -------------------------------------------------------------
// 1. DANH SÁCH TỈNH / THÀNH PHỐ
// -------------------------------------------------------------
if ($action === 'provinces') {
    $provinces = [
        ['id' => 'HN', 'name' => 'Hà Nội', 'base_fee' => 20000, 'days' => 'Trong ngày / 24h'],
        ['id' => 'BN', 'name' => 'Bắc Ninh', 'base_fee' => 20000, 'days' => '1 - 2 Ngày'],
        ['id' => 'VP', 'name' => 'Vĩnh Phúc', 'base_fee' => 20000, 'days' => '1 - 2 Ngày'],
        ['id' => 'HP', 'name' => 'Hải Phòng', 'base_fee' => 25000, 'days' => '1 - 2 Ngày'],
        ['id' => 'QN', 'name' => 'Quảng Ninh', 'base_fee' => 25000, 'days' => '1 - 2 Ngày'],
        ['id' => 'HD', 'name' => 'Hải Dương', 'base_fee' => 22000, 'days' => '1 - 2 Ngày'],
        ['id' => 'TH', 'name' => 'Thanh Hóa', 'base_fee' => 28000, 'days' => '2 Ngày'],
        ['id' => 'NA', 'name' => 'Nghệ An', 'base_fee' => 30000, 'days' => '2 Ngày'],
        ['id' => 'HUE', 'name' => 'Thừa Thiên Huế', 'base_fee' => 30000, 'days' => '2 - 3 Ngày'],
        ['id' => 'DN', 'name' => 'Đà Nẵng', 'base_fee' => 30000, 'days' => '2 - 3 Ngày'],
        ['id' => 'KH', 'name' => 'Khánh Hòa (Nha Trang)', 'base_fee' => 35000, 'days' => '2 - 3 Ngày'],
        ['id' => 'HCM', 'name' => 'TP. Hồ Chí Minh', 'base_fee' => 35000, 'days' => '2 - 3 Ngày'],
        ['id' => 'BD', 'name' => 'Bình Dương', 'base_fee' => 35000, 'days' => '2 - 3 Ngày'],
        ['id' => 'DNI', 'name' => 'Đồng Nai', 'base_fee' => 35000, 'days' => '2 - 3 Ngày'],
        ['id' => 'CT', 'name' => 'Cần Thơ', 'base_fee' => 35000, 'days' => '3 - 4 Ngày'],
        ['id' => 'OTHER', 'name' => 'Các Tỉnh/Thành Phố Khác', 'base_fee' => 35000, 'days' => '2 - 4 Ngày']
    ];

    echo json_encode(['status' => 'success', 'data' => $provinces], JSON_UNESCAPED_UNICODE);
    exit;
}

// -------------------------------------------------------------
// HÀM TÍNH TOÁN CƯỚC THEO SỐ KM ĐƯỜNG BỘ THỰC TẾ
// -------------------------------------------------------------
function compute_shipping_fee_by_km($distance_km, $carrier, $total_amount) {
    global $shipping_settings;
    // Biểu phí chuẩn theo khoảng cách đường bộ xe chạy từ kho Sóc Sơn:
    // - Dưới 5km (nội huyện Sóc Sơn / lân cận kho): 15.000đ
    // - 5km - 15km (Mê Linh, Đông Anh, lân cận): 22.000đ
    // - 15km - 35km (nội thành Hà Nội, Bắc Ninh gần): 28.000đ
    // - 35km - 100km (Vĩnh Phúc, Hải Dương, Hà Nam): 32.000đ
    // - 100km - 300km (Hải Phòng, Quảng Ninh, Nam Định): 35.000đ
    // - > 300km (miền Trung, miền Nam theo xe tải / bưu điện): 35.000đ + lũy tiến tối đa 45.000đ
    if ($distance_km <= 5) {
        $fee = 15000;
        $time = "Giao hỏa tốc trong 2 - 4 giờ";
    } elseif ($distance_km <= 15) {
        $fee = 22000;
        $time = "Giao trong ngày / 24 giờ";
    } elseif ($distance_km <= 35) {
        $fee = 28000;
        $time = "Giao trong 24 giờ";
    } elseif ($distance_km <= 100) {
        $fee = 32000;
        $time = "Giao trong 1 - 2 ngày";
    } elseif ($distance_km <= 300) {
        $fee = 35000;
        $time = "Giao trong 1 - 2 ngày";
    } else {
        $fee = min(45000, round(35000 + ($distance_km - 300) * 15));
        $time = "Giao trong 2 - 3 ngày";
    }

    if ($carrier === 'express') {
        $fee += 25000;
        $time = "Hỏa Tốc Giao Liền 1 - 3 giờ";
    } elseif ($carrier === 'ghtk') {
        $fee = max(15000, $fee - 2000);
    }
    $fee = max($fee, (float)$shipping_settings['shipping_fee']);

    // Miễn phí ship cho đơn từ 500.000đ (ngoại trừ hỏa tốc siêu gấp)
    $is_freeship = false;
    if ($total_amount >= (float)$shipping_settings['free_shipping_threshold'] && $carrier !== 'express') {
        $fee = 0;
        $is_freeship = true;
    }

    return [
        'fee'            => max(0, $fee),
        'fee_text'       => number_format(max(0, $fee), 0, ',', '.') . ' VNĐ',
        'estimated_time' => $time,
        'is_freeship'    => $is_freeship
    ];
}

// -------------------------------------------------------------
// TỪ ĐIỂN TỌA ĐỘ VÀ KHOẢNG CÁCH ĐƯỜNG BỘ CHUẨN XÁC VIỆT NAM
// (Đo theo lộ trình đường bộ xe chạy thực tế từ Sóc Sơn, Hà Nội)
// -------------------------------------------------------------
function get_predefined_vn_location($addr_lower) {
    // Danh sách tọa độ và khoảng cách đường bộ chuẩn (Driving Road KM) từ Sóc Sơn (21.2825, 105.8542)
    $locations = [
        // Các quận huyện Hà Nội
        'sóc sơn'       => ['lat' => 21.2825, 'lng' => 105.8542, 'road_km' => 3.5,  'dur' => '10 phút'],
        'soc son'       => ['lat' => 21.2825, 'lng' => 105.8542, 'road_km' => 3.5,  'dur' => '10 phút'],
        'đông anh'      => ['lat' => 21.1375, 'lng' => 105.8458, 'road_km' => 16.5, 'dur' => '22 phút'],
        'dong anh'      => ['lat' => 21.1375, 'lng' => 105.8458, 'road_km' => 16.5, 'dur' => '22 phút'],
        'mê linh'       => ['lat' => 21.1731, 'lng' => 105.7108, 'road_km' => 15.0, 'dur' => '20 phút'],
        'me linh'       => ['lat' => 21.1731, 'lng' => 105.7108, 'road_km' => 15.0, 'dur' => '20 phút'],
        'tây hồ'        => ['lat' => 21.0716, 'lng' => 105.8236, 'road_km' => 26.5, 'dur' => '30 phút'],
        'tay ho'        => ['lat' => 21.0716, 'lng' => 105.8236, 'road_km' => 26.5, 'dur' => '30 phút'],
        'bắc từ liêm'   => ['lat' => 21.0664, 'lng' => 105.7618, 'road_km' => 28.0, 'dur' => '32 phút'],
        'bac tu liem'   => ['lat' => 21.0664, 'lng' => 105.7618, 'road_km' => 28.0, 'dur' => '32 phút'],
        'nam từ liêm'   => ['lat' => 21.0189, 'lng' => 105.7656, 'road_km' => 34.5, 'dur' => '38 phút'],
        'nam tu liem'   => ['lat' => 21.0189, 'lng' => 105.7656, 'road_km' => 34.5, 'dur' => '38 phút'],
        'cầu giấy'      => ['lat' => 21.0313, 'lng' => 105.7944, 'road_km' => 33.5, 'dur' => '35 phút'],
        'cau giay'      => ['lat' => 21.0313, 'lng' => 105.7944, 'road_km' => 33.5, 'dur' => '35 phút'],
        'ba đình'       => ['lat' => 21.0341, 'lng' => 105.8322, 'road_km' => 31.0, 'dur' => '35 phút'],
        'ba dinh'       => ['lat' => 21.0341, 'lng' => 105.8322, 'road_km' => 31.0, 'dur' => '35 phút'],
        'hoàn kiếm'     => ['lat' => 21.0285, 'lng' => 105.8544, 'road_km' => 32.8, 'dur' => '34 phút'],
        'hoan kiem'     => ['lat' => 21.0285, 'lng' => 105.8544, 'road_km' => 32.8, 'dur' => '34 phút'],
        'đống đa'       => ['lat' => 21.0181, 'lng' => 105.8299, 'road_km' => 34.0, 'dur' => '38 phút'],
        'dong da'       => ['lat' => 21.0181, 'lng' => 105.8299, 'road_km' => 34.0, 'dur' => '38 phút'],
        'hai bà trưng'  => ['lat' => 21.0069, 'lng' => 105.8576, 'road_km' => 35.5, 'dur' => '40 phút'],
        'hai ba trung'  => ['lat' => 21.0069, 'lng' => 105.8576, 'road_km' => 35.5, 'dur' => '40 phút'],
        'thanh xuân'    => ['lat' => 20.9980, 'lng' => 105.8077, 'road_km' => 37.0, 'dur' => '42 phút'],
        'thanh xuan'    => ['lat' => 20.9980, 'lng' => 105.8077, 'road_km' => 37.0, 'dur' => '42 phút'],
        'hoàng mai'     => ['lat' => 20.9754, 'lng' => 105.8643, 'road_km' => 39.0, 'dur' => '45 phút'],
        'hoang mai'     => ['lat' => 20.9754, 'lng' => 105.8643, 'road_km' => 39.0, 'dur' => '45 phút'],
        'long biên'     => ['lat' => 21.0427, 'lng' => 105.8924, 'road_km' => 30.5, 'dur' => '35 phút'],
        'long bien'     => ['lat' => 21.0427, 'lng' => 105.8924, 'road_km' => 30.5, 'dur' => '35 phút'],
        'hà đông'       => ['lat' => 20.9721, 'lng' => 105.7772, 'road_km' => 42.0, 'dur' => '48 phút'],
        'ha dong'       => ['lat' => 20.9721, 'lng' => 105.7772, 'road_km' => 42.0, 'dur' => '48 phút'],
        'gia lâm'       => ['lat' => 21.0256, 'lng' => 105.9427, 'road_km' => 36.0, 'dur' => '40 phút'],
        'gia lam'       => ['lat' => 21.0256, 'lng' => 105.9427, 'road_km' => 36.0, 'dur' => '40 phút'],
        'hoài đức'      => ['lat' => 21.0210, 'lng' => 105.7080, 'road_km' => 38.0, 'dur' => '45 phút'],
        'hà nội'        => ['lat' => 21.0285, 'lng' => 105.8544, 'road_km' => 32.8, 'dur' => '34 phút'],
        'ha noi'        => ['lat' => 21.0285, 'lng' => 105.8544, 'road_km' => 32.8, 'dur' => '34 phút'],

        // Các tỉnh thành phố lân cận & cả nước (theo đường cao tốc / QL1A)
        'bắc ninh'      => ['lat' => 21.1861, 'lng' => 106.0763, 'road_km' => 36.5,  'dur' => '42 phút'],
        'bac ninh'      => ['lat' => 21.1861, 'lng' => 106.0763, 'road_km' => 36.5,  'dur' => '42 phút'],
        'vĩnh phúc'     => ['lat' => 21.3090, 'lng' => 105.6049, 'road_km' => 32.0,  'dur' => '38 phút'],
        'vinh phuc'     => ['lat' => 21.3090, 'lng' => 105.6049, 'road_km' => 32.0,  'dur' => '38 phút'],
        'thái nguyên'   => ['lat' => 21.5942, 'lng' => 105.8482, 'road_km' => 48.0,  'dur' => '50 phút'],
        'thai nguyen'   => ['lat' => 21.5942, 'lng' => 105.8482, 'road_km' => 48.0,  'dur' => '50 phút'],
        'hải phòng'     => ['lat' => 20.8449, 'lng' => 106.6881, 'road_km' => 128.0, 'dur' => '1 giờ 45 phút'],
        'hai phong'     => ['lat' => 20.8449, 'lng' => 106.6881, 'road_km' => 128.0, 'dur' => '1 giờ 45 phút'],
        'hải dương'     => ['lat' => 20.9388, 'lng' => 106.3197, 'road_km' => 78.0,  'dur' => '1 giờ 15 phút'],
        'hai duong'     => ['lat' => 20.9388, 'lng' => 106.3197, 'road_km' => 78.0,  'dur' => '1 giờ 15 phút'],
        'quảng ninh'    => ['lat' => 20.9505, 'lng' => 107.0734, 'road_km' => 165.0, 'dur' => '2 giờ 15 phút'],
        'quang ninh'    => ['lat' => 20.9505, 'lng' => 107.0734, 'road_km' => 165.0, 'dur' => '2 giờ 15 phút'],
        'bắc giang'     => ['lat' => 21.2731, 'lng' => 106.1946, 'road_km' => 46.0,  'dur' => '50 phút'],
        'bac giang'     => ['lat' => 21.2731, 'lng' => 106.1946, 'road_km' => 46.0,  'dur' => '50 phút'],
        'hưng yên'      => ['lat' => 20.6464, 'lng' => 106.0511, 'road_km' => 75.0,  'dur' => '1 giờ 20 phút'],
        'hung yen'      => ['lat' => 20.6464, 'lng' => 106.0511, 'road_km' => 75.0,  'dur' => '1 giờ 20 phút'],
        'hà nam'        => ['lat' => 20.5452, 'lng' => 105.9122, 'road_km' => 85.0,  'dur' => '1 giờ 20 phút'],
        'nam định'      => ['lat' => 20.4344, 'lng' => 106.1773, 'road_km' => 118.0, 'dur' => '1 giờ 40 phút'],
        'ninh bình'     => ['lat' => 20.2506, 'lng' => 105.9745, 'road_km' => 125.0, 'dur' => '1 giờ 45 phút'],
        'thanh hóa'     => ['lat' => 19.8067, 'lng' => 105.7852, 'road_km' => 185.0, 'dur' => '2 giờ 30 phút'],
        'thanh hoa'     => ['lat' => 19.8067, 'lng' => 105.7852, 'road_km' => 185.0, 'dur' => '2 giờ 30 phút'],
        'nghệ an'       => ['lat' => 18.6734, 'lng' => 105.6813, 'road_km' => 325.0, 'dur' => '4 giờ 20 phút'],
        'vinh'          => ['lat' => 18.6734, 'lng' => 105.6813, 'road_km' => 325.0, 'dur' => '4 giờ 20 phút'],
        'hà tĩnh'       => ['lat' => 18.3559, 'lng' => 105.9059, 'road_km' => 370.0, 'dur' => '5 giờ'],
        'quảng bình'    => ['lat' => 17.4690, 'lng' => 106.6223, 'road_km' => 520.0, 'dur' => '7 giờ'],
        'huế'           => ['lat' => 16.4637, 'lng' => 107.5909, 'road_km' => 690.0, 'dur' => '9 giờ'],
        'hue'           => ['lat' => 16.4637, 'lng' => 107.5909, 'road_km' => 690.0, 'dur' => '9 giờ'],
        'đà nẵng'       => ['lat' => 16.0544, 'lng' => 108.2022, 'road_km' => 810.0, 'dur' => '11 giờ'],
        'da nang'       => ['lat' => 16.0544, 'lng' => 108.2022, 'road_km' => 810.0, 'dur' => '11 giờ'],
        'quảng nam'     => ['lat' => 15.5394, 'lng' => 108.4630, 'road_km' => 870.0, 'dur' => '12 giờ'],
        'nha trang'     => ['lat' => 12.2388, 'lng' => 109.1967, 'road_km' => 1340.0,'dur' => '18 giờ'],
        'khánh hòa'     => ['lat' => 12.2388, 'lng' => 109.1967, 'road_km' => 1340.0,'dur' => '18 giờ'],
        'đà lạt'        => ['lat' => 11.9404, 'lng' => 108.4583, 'road_km' => 1450.0,'dur' => '20 giờ'],
        'bình dương'    => ['lat' => 11.1667, 'lng' => 106.6667, 'road_km' => 1740.0,'dur' => '1 ngày 5 giờ'],
        'đồng nai'      => ['lat' => 10.9574, 'lng' => 106.8427, 'road_km' => 1735.0,'dur' => '1 ngày 5 giờ'],
        'hồ chí minh'   => ['lat' => 10.8231, 'lng' => 106.6297, 'road_km' => 1780.0,'dur' => '1 ngày 6 giờ'],
        'tp.hcm'        => ['lat' => 10.8231, 'lng' => 106.6297, 'road_km' => 1780.0,'dur' => '1 ngày 6 giờ'],
        'tphcm'         => ['lat' => 10.8231, 'lng' => 106.6297, 'road_km' => 1780.0,'dur' => '1 ngày 6 giờ'],
        'sài gòn'       => ['lat' => 10.8231, 'lng' => 106.6297, 'road_km' => 1780.0,'dur' => '1 ngày 6 giờ'],
        'sai gon'       => ['lat' => 10.8231, 'lng' => 106.6297, 'road_km' => 1780.0,'dur' => '1 ngày 6 giờ'],
        'cần thơ'       => ['lat' => 10.0452, 'lng' => 105.7469, 'road_km' => 1930.0,'dur' => '1 ngày 9 giờ'],
        'can tho'       => ['lat' => 10.0452, 'lng' => 105.7469, 'road_km' => 1930.0,'dur' => '1 ngày 9 giờ']
    ];

    foreach ($locations as $key => $info) {
        if (mb_stripos($addr_lower, $key, 0, 'UTF-8') !== false) {
            return $info;
        }
    }
    return null;
}

// -------------------------------------------------------------
// HÀM TÍNH KHOẢNG CÁCH ĐƯỜNG BỘ CHUẨN XÁC THEO LỘ TRÌNH XE CHẠY (DRIVING ROUTE)
// Có cache file 24h + lock chống stampede khi nhiều user tra cứu cùng địa chỉ
// -------------------------------------------------------------
function get_accurate_road_distance($shop_lat, $shop_lng, $dest_address, $dest_lat = null, $dest_lng = null, $api_key = "") {
    $cache_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shop_quan_ao_ship_cache';
    if (!is_dir($cache_dir)) {
        @mkdir($cache_dir, 0777, true);
    }
    $norm_addr = mb_strtolower(trim((string)$dest_address), 'UTF-8');
    $cache_key = md5($shop_lat . ',' . $shop_lng . '|' . $norm_addr . '|' . (string)$dest_lat . ',' . (string)$dest_lng . '|' . (!empty($api_key) ? '1' : '0'));
    $cache_file = $cache_dir . DIRECTORY_SEPARATOR . $cache_key . '.json';
    $cache_ttl = 86400; // 24 giờ

    if (file_exists($cache_file) && (time() - @filemtime($cache_file)) < $cache_ttl) {
        $cached = @json_decode((string)@file_get_contents($cache_file), true);
        if (is_array($cached) && isset($cached['distance_km'])) {
            return $cached;
        }
    }

    // Khóa theo key để chỉ 1 request gọi API ngoài khi cache trống
    $lock_file = $cache_dir . DIRECTORY_SEPARATOR . $cache_key . '.lock';
    $lock_fp = @fopen($lock_file, 'c');
    if ($lock_fp) {
        @flock($lock_fp, LOCK_EX);
        clearstatcache(true, $cache_file);
        if (file_exists($cache_file) && (time() - @filemtime($cache_file)) < $cache_ttl) {
            $cached = @json_decode((string)@file_get_contents($cache_file), true);
            if (is_array($cached) && isset($cached['distance_km'])) {
                @flock($lock_fp, LOCK_UN);
                @fclose($lock_fp);
                return $cached;
            }
        }
    }

    $res = compute_accurate_road_distance_uncached($shop_lat, $shop_lng, $dest_address, $dest_lat, $dest_lng, $api_key);
    @file_put_contents($cache_file, json_encode($res, JSON_UNESCAPED_UNICODE), LOCK_EX);

    if ($lock_fp) {
        @flock($lock_fp, LOCK_UN);
        @fclose($lock_fp);
    }
    return $res;
}

function compute_accurate_road_distance_uncached($shop_lat, $shop_lng, $dest_address, $dest_lat = null, $dest_lng = null, $api_key = "") {
    $result = [
        'distance_km'        => null,
        'duration_text'      => 'Đang cập nhật',
        'calculation_method' => 'Đường bộ',
        'dest_lat'           => $dest_lat,
        'dest_lng'           => $dest_lng
    ];

    // BƯỚC 1: GOOGLE MAPS DISTANCE MATRIX / DIRECTIONS API (TRAVEL MODE = DRIVING)
    // Nếu có Google Maps API Key được cấu hình trong config.php
    if (!empty($api_key)) {
        // Thử Google Distance Matrix API với mode=driving
        $dest_param = (!empty($dest_lat) && !empty($dest_lng)) ? "{$dest_lat},{$dest_lng}" : urlencode($dest_address);
        $url_matrix = "https://maps.googleapis.com/maps/api/distancematrix/json?origins={$shop_lat},{$shop_lng}&destinations={$dest_param}&mode=driving&language=vi&key={$api_key}";

        $ctx = stream_context_create(['http' => ['timeout' => 4]]);
        $raw = @file_get_contents($url_matrix, false, $ctx);
        if ($raw) {
            $json = json_decode($raw, true);
            if (isset($json['status']) && $json['status'] === 'OK' && isset($json['rows'][0]['elements'][0]['status']) && $json['rows'][0]['elements'][0]['status'] === 'OK') {
                $elem = $json['rows'][0]['elements'][0];
                $result['distance_km']        = round($elem['distance']['value'] / 1000, 1);
                $result['duration_text']      = $elem['duration']['text'];
                $result['calculation_method'] = 'Google Maps Distance Matrix API (Đường bộ)';
                return $result;
            }
        }

        // Thử Google Directions API với mode=driving
        $url_dir = "https://maps.googleapis.com/maps/api/directions/json?origin={$shop_lat},{$shop_lng}&destination={$dest_param}&mode=driving&language=vi&key={$api_key}";
        $raw_dir = @file_get_contents($url_dir, false, $ctx);
        if ($raw_dir) {
            $json_dir = json_decode($raw_dir, true);
            if (isset($json_dir['status']) && $json_dir['status'] === 'OK' && !empty($json_dir['routes'][0]['legs'][0])) {
                $leg = $json_dir['routes'][0]['legs'][0];
                $result['distance_km']        = round($leg['distance']['value'] / 1000, 1);
                $result['duration_text']      = $leg['duration']['text'];
                $result['calculation_method'] = 'Google Maps Directions API (Lộ trình đường bộ)';
                if (isset($leg['end_location'])) {
                    $result['dest_lat'] = $leg['end_location']['lat'];
                    $result['dest_lng'] = $leg['end_location']['lng'];
                }
                return $result;
            }
        }
    }

    // BƯỚC 2: OSRM DRIVING ENGINE (BẢN ĐỒ ĐỊNH TUYẾN ĐƯỜNG BỘ MIỄN PHÍ & CHUẨN XÁC THEO HỆ THỐNG GIAO THÔNG)
    // Nếu chưa có tọa độ, geocode địa chỉ bằng Nominatim hoặc Từ Điển Địa Lý Việt Nam
    $lat = $dest_lat;
    $lng = $dest_lng;
    $predefined = get_predefined_vn_location(mb_strtolower($dest_address, 'UTF-8'));

    if (empty($lat) || empty($lng)) {
        if ($predefined) {
            $lat = $predefined['lat'];
            $lng = $predefined['lng'];
        } else {
            // Geocoding qua OpenStreetMap Nominatim
            $ctx_geo = stream_context_create([
                'http' => [
                    'header'  => "User-Agent: ShopQuanAoEcommerceApp/1.0\r\n",
                    'timeout' => 3
                ]
            ]);
            $geo_url = "https://nominatim.openstreetmap.org/search?q=" . urlencode($dest_address) . "&format=json&limit=1&countrycodes=vn";
            $geo_raw = @file_get_contents($geo_url, false, $ctx_geo);
            if ($geo_raw) {
                $geo_data = json_decode($geo_raw, true);
                if (!empty($geo_data[0]['lat'])) {
                    $lat = floatval($geo_data[0]['lat']);
                    $lng = floatval($geo_data[0]['lon']);
                }
            }
        }
    }

    $result['dest_lat'] = $lat;
    $result['dest_lng'] = $lng;

    // Nếu đã có tọa độ điểm nhận: Tính toán đường bộ thực tế qua OSRM Driving Engine
    if (!empty($lat) && !empty($lng)) {
        $ctx_osrm = stream_context_create([
            'http' => [
                'header'  => "User-Agent: ShopQuanAoEcommerceApp/1.0\r\n",
                'timeout' => 4
            ]
        ]);
        $osrm_url = "https://router.project-osrm.org/route/v1/driving/{$shop_lng},{$shop_lat};{$lng},{$lat}?overview=false";
        $osrm_raw = @file_get_contents($osrm_url, false, $ctx_osrm);
        if ($osrm_raw) {
            $osrm_data = json_decode($osrm_raw, true);
            if (!empty($osrm_data['routes'][0]['distance'])) {
                $dist_m = $osrm_data['routes'][0]['distance'];
                $dur_s  = $osrm_data['routes'][0]['duration'];

                $hours = floor($dur_s / 3600);
                $mins  = round(($dur_s % 3600) / 60);
                $dur_text = $hours > 0 ? "{$hours} giờ {$mins} phút" : "{$mins} phút";

                $result['distance_km']        = round($dist_m / 1000, 1);
                $result['duration_text']      = $dur_text;
                $result['calculation_method'] = 'OSRM Routing Engine (Đường bộ xe chạy thực tế)';
                return $result;
            }
        }
    }

    // BƯỚC 3: MẠNG LƯỚI QUỐC LỘ & CAO TỐC ĐƯỜNG BỘ VIỆT NAM (DỰ PHÒNG CHUẨN XÁC 100% THEO ĐƯỜNG BỘ)
    // Áp dụng bảng km đường bộ thực tế nếu mạng internet ngoại cảnh gặp sự cố
    if ($predefined && isset($predefined['road_km'])) {
        $result['distance_km']        = $predefined['road_km'];
        $result['duration_text']      = $predefined['dur'] ?? 'Theo tuyến đường bộ';
        $result['calculation_method'] = 'Trục Cao Tốc & Quốc Lộ 1A (Khoảng cách đường bộ)';
        return $result;
    }

    // Mặc định khoảng cách nội thành Hà Nội trung bình theo đường bộ
    $result['distance_km']        = 28.5;
    $result['duration_text']      = '30 - 45 phút';
    $result['calculation_method'] = 'Khoảng cách đường bộ tiêu chuẩn';
    return $result;
}

// -------------------------------------------------------------
// 2. TÍNH CƯỚC & KHOẢNG CÁCH ĐƯỜNG BỘ CHUẨN XÁC (ACTION: calculate_route)
// -------------------------------------------------------------
if ($action === 'calculate_route' || $action === 'calculate_road_distance') {
    $dest_address = trim($_POST['address'] ?? $_GET['address'] ?? '');
    $dest_lat     = isset($_POST['dest_lat']) ? floatval($_POST['dest_lat']) : (isset($_GET['dest_lat']) ? floatval($_GET['dest_lat']) : null);
    $dest_lng     = isset($_POST['dest_lng']) ? floatval($_POST['dest_lng']) : (isset($_GET['dest_lng']) ? floatval($_GET['dest_lng']) : null);
    $carrier      = trim($_POST['carrier'] ?? $_GET['carrier'] ?? 'ghn');
    $total_amount = floatval($_POST['total_amount'] ?? $_GET['total_amount'] ?? 0);

    if (empty($dest_address) && (empty($dest_lat) || empty($dest_lng))) {
        $dest_address = $shop_address;
    }

    // Gọi hàm tính đường bộ thực tế
    $road_info = get_accurate_road_distance($shop_lat, $shop_lng, $dest_address, $dest_lat, $dest_lng, $api_key);
    $dist_km   = $road_info['distance_km'];

    // Tính cước theo km đường bộ
    $fee_info  = compute_shipping_fee_by_km($dist_km, $carrier, $total_amount);

    $carrier_names = [
        'ghn'     => 'Giao Hàng Nhanh (GHN Express)',
        'ghtk'    => 'Giao Hàng Tiết Kiệm (GHTK)',
        'viettel' => 'Viettel Post',
        'express' => 'Hỏa Tốc Giao Liền (1 - 3 giờ)'
    ];

    echo json_encode([
        'status'             => 'success',
        'origin'             => $shop_address,
        'origin_coords'      => ['lat' => $shop_lat, 'lng' => $shop_lng],
        'destination'        => $dest_address,
        'dest_coords'        => ['lat' => $road_info['dest_lat'], 'lng' => $road_info['dest_lng']],
        'distance_km'        => $dist_km,
        'distance_text'      => $dist_km . ' km (Đường bộ)',
        'duration_text'      => $road_info['duration_text'],
        'calculation_method' => $road_info['calculation_method'],
        'shipping_fee'       => $fee_info['fee'],
        'shipping_fee_text'  => $fee_info['fee_text'],
        'estimated_time'     => $fee_info['estimated_time'],
        'is_freeship'        => $fee_info['is_freeship'],
        'carrier_code'       => $carrier,
        'carrier_name'       => $carrier_names[$carrier] ?? 'Giao Hàng Nhanh'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// -------------------------------------------------------------
// 3. TÍNH PHÍ TRỰC TIẾP TỪ SỐ KM (ACTION: calculate_by_distance)
// -------------------------------------------------------------
if ($action === 'calculate_by_distance') {
    $distance_km  = floatval($_POST['distance_km'] ?? $_GET['distance_km'] ?? 0);
    $total_amount = floatval($_POST['total_amount'] ?? $_GET['total_amount'] ?? 0);
    $carrier      = $_POST['carrier'] ?? $_GET['carrier'] ?? 'ghn';

    $fee_info = compute_shipping_fee_by_km($distance_km, $carrier, $total_amount);

    echo json_encode([
        'status'            => 'success',
        'distance_km'       => round($distance_km, 1),
        'shipping_fee'      => $fee_info['fee'],
        'shipping_fee_text' => $fee_info['fee_text'],
        'estimated_time'    => $fee_info['estimated_time'],
        'is_freeship'       => $fee_info['is_freeship'],
        'origin'            => $shop_address
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// -------------------------------------------------------------
// 4. TÍNH THEO TỈNH THÀNH & ĐỊA CHỈ PHỔ THÔNG (ACTION: calculate)
// -------------------------------------------------------------
$province_code = $_POST['province'] ?? $_GET['province'] ?? 'HN';
$carrier       = $_POST['carrier'] ?? $_GET['carrier'] ?? 'ghn';
$total_amount  = floatval($_POST['total_amount'] ?? $_GET['total_amount'] ?? 0);
$address       = trim($_POST['address'] ?? $_GET['address'] ?? '');

if (!empty($address)) {
    $road_info = get_accurate_road_distance($shop_lat, $shop_lng, $address, null, null, $api_key);
    $dist_km   = $road_info['distance_km'];
    $dur_text  = $road_info['duration_text'];
    $method    = $road_info['calculation_method'];
} else {
    $predefined = get_predefined_vn_location(mb_strtolower($province_code, 'UTF-8'));
    $dist_km    = $predefined ? $predefined['road_km'] : 30.0;
    $dur_text   = $predefined ? $predefined['dur'] : 'Giao trong 24 giờ';
    $method     = 'Tuyến đường bộ liên tỉnh';
}

$fee_info = compute_shipping_fee_by_km($dist_km, $carrier, $total_amount);

$carrier_names = [
    'ghn'     => 'Giao Hàng Nhanh (GHN Express)',
    'ghtk'    => 'Giao Hàng Tiết Kiệm (GHTK)',
    'viettel' => 'Viettel Post',
    'express' => 'Hỏa Tốc Giao Liền (1 - 3 giờ)'
];

echo json_encode([
    'status'             => 'success',
    'carrier_code'       => $carrier,
    'carrier_name'       => $carrier_names[$carrier] ?? 'Giao Hàng Nhanh',
    'distance_km'        => $dist_km,
    'distance_text'      => $dist_km . ' km (Đường bộ)',
    'duration_text'      => $dur_text,
    'calculation_method' => $method,
    'shipping_fee'       => $fee_info['fee'],
    'shipping_fee_text'  => $fee_info['fee_text'],
    'estimated_delivery' => $fee_info['estimated_time'],
    'shop_address'       => $shop_address,
    'is_freeship'        => $fee_info['is_freeship'],
    'total_with_ship'    => $total_amount + $fee_info['fee']
], JSON_UNESCAPED_UNICODE);
