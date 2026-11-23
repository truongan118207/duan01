<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';

function remove_vn_accents($str) {
    $accents = [
        'a' => 'á|à|ả|ã|ạ|ă|ắ|ằ|ẳ|ẵ|ặ|â|ấ|ầ|ẩ|ẫ|ậ',
        'd' => 'đ',
        'e' => 'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ',
        'i' => 'í|ì|ỉ|ĩ|ị',
        'o' => 'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ',
        'u' => 'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự',
        'y' => 'ý|ỳ|ỷ|ỹ|ỵ',
    ];
    $str = mb_strtolower($str, 'UTF-8');
    foreach ($accents as $nonAccent => $accentRegex) {
        $str = preg_replace("/($accentRegex)/u", $nonAccent, $str);
    }
    return $str;
}

$query = trim($_GET['q'] ?? '');

$keyword_suggestions = [];
$product_suggestions = [];

// Danh sách từ khóa phổ biến cho ngành thời trang
$common_keywords = [
    'Áo sơ mi', 'Áo sơ mi nam', 'Áo sơ mi trắng', 'Áo sơ mi oxford', 'Áo sơ mi công sở',
    'Áo polo', 'Áo polo nam', 'Áo polo classic', 'Áo polo phối bo',
    'Áo thun', 'Áo thun cotton', 'Áo thun basic', 'Áo thun cổ tròn',
    'Quần jean', 'Quần jean nam', 'Quần jean nữ', 'Quần jean ống rộng', 'Quần jean slimfit',
    'Quần kaki', 'Quần kaki công sở', 'Áo khoác', 'Áo khoác gió'
];

if ($query === '') {
    // Trả về từ khóa nổi bật khi chưa gõ
    foreach (array_slice($common_keywords, 0, 5) as $kw) {
        $keyword_suggestions[] = [
            'title' => $kw,
            'type'  => 'keyword',
            'url'   => 'index.php?q=' . urlencode($kw)
        ];
    }
} else {
    $q_safe = $conn->real_escape_string($query);
    $q_clean = remove_vn_accents($query);

    // 1. Tìm các danh mục khớp
    $cat_res = $conn->query("SELECT DISTINCT category FROM products WHERE category LIKE '%$q_safe%' LIMIT 3");
    if ($cat_res) {
        while ($row = $cat_res->fetch_assoc()) {
            if (!empty($row['category'])) {
                $keyword_suggestions[] = [
                    'title' => $row['category'],
                    'type'  => 'category',
                    'url'   => 'index.php?cat=' . urlencode($row['category'])
                ];
            }
        }
    }

    // 2. Tìm trong danh sách từ khóa phổ biến (hỗ trợ cả có dấu và không dấu)
    foreach ($common_keywords as $kw) {
        $kw_clean = remove_vn_accents($kw);
        if (mb_stripos($kw, $query, 0, 'UTF-8') !== false || mb_stripos($kw_clean, $q_clean, 0, 'UTF-8') !== false) {
            $already_has = false;
            foreach ($keyword_suggestions as $ks) {
                if (mb_strtolower($ks['title'], 'UTF-8') === mb_strtolower($kw, 'UTF-8')) {
                    $already_has = true;
                    break;
                }
            }
            if (!$already_has && count($keyword_suggestions) < 6) {
                $keyword_suggestions[] = [
                    'title' => $kw,
                    'type'  => 'keyword',
                    'url'   => 'index.php?q=' . urlencode($kw)
                ];
            }
        }
    }

    // 3. Tìm các sản phẩm khớp với từ khóa
    $prod_sql = "SELECT id, name, price, image, category, stock, sizes, colors, description 
                 FROM products 
                 WHERE name LIKE '%$q_safe%' OR category LIKE '%$q_safe%' OR description LIKE '%$q_safe%' 
                 ORDER BY is_hot DESC, id DESC LIMIT 5";
    $prod_res = $conn->query($prod_sql);
    if ($prod_res) {
        while ($p = $prod_res->fetch_assoc()) {
            $product_suggestions[] = [
                'id'          => $p['id'],
                'name'        => $p['name'],
                'price'       => floatval($p['price']),
                'price_text'  => number_format($p['price'], 0, ',', '.') . ' VNĐ',
                'image'       => $p['image'],
                'category'    => $p['category'],
                'stock'       => intval($p['stock']),
                'sizes'       => $p['sizes'],
                'colors'      => $p['colors'],
                'description' => $p['description']
            ];
        }
    }
}

echo json_encode([
    'status'      => 'success',
    'query'       => $query,
    'keywords'    => $keyword_suggestions,
    'products'    => $product_suggestions
], JSON_UNESCAPED_UNICODE);
?>