<?php
require_once '../config.php';
require_once 'auth.php';
header('Location: products.php');
exit;

$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['name'] ?? '');
    $price       = floatval($_POST['price'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $image       = trim($_POST['image_url'] ?? '');
    $stock       = intval($_POST['stock'] ?? 0);
    $sizes       = trim($_POST['sizes'] ?? 'S, M, L, XL');
    $colors      = trim($_POST['colors'] ?? 'Đen, Trắng');
    $category    = trim($_POST['category'] ?? 'Áo Sơ Mi');
    $is_hot      = isset($_POST['is_hot']) ? 1 : 0;

    if ($name === '' || $price <= 0) {
        $error = "Vui lòng nhập tên và giá sản phẩm hợp lệ!";
    } else {
        $stmt = $conn->prepare("INSERT INTO products (name, price, description, image, stock, sizes, colors, category, is_hot) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sdssisssi", $name, $price, $description, $image, $stock, $sizes, $colors, $category, $is_hot);
        if ($stmt->execute()) {
            header('Location: index.php');
            exit;
        } else {
            $error = "Lỗi khi lưu sản phẩm: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm Sản Phẩm Mới - Quản Trị</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: #f0f2f5; padding: 30px 15px; color: #333; }
        .form-card { max-width: 600px; background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); margin: 0 auto; }
        .form-header { margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 12px; }
        .form-header h2 { font-size: 20px; color: #1e3c72; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; }
        input, select, textarea { width: 100%; padding: 10px 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 14px; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #1e3c72; }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .checkbox-group { display: flex; align-items: center; gap: 8px; margin: 15px 0; }
        .checkbox-group input { width: auto; }
        .btn-submit { background: #28a745; color: white; border: none; padding: 12px; border-radius: 6px; font-weight: bold; font-size: 15px; width: 100%; cursor: pointer; }
        .btn-submit:hover { background: #218838; }
        .back-link { display: inline-block; margin-top: 15px; color: #007bff; text-decoration: none; font-size: 14px; }
        .error-msg { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 6px; margin-bottom: 15px; font-size: 13px; }
    </style>
</head>
<body>

<div class="form-card">
    <div class="form-header">
        <h2>Thêm Sản Phẩm Mới</h2>
    </div>

    <?php if ($error): ?>
        <div class="error-msg"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label>Tên sản phẩm (*):</label>
            <input type="text" name="name" required placeholder="Ví dụ: Áo Sơ Mi Nam Oxford">
        </div>

        <div class="row-2">
            <div class="form-group">
                <label>Giá bán (VNĐ) (*):</label>
                <input type="number" name="price" required min="1000" step="1000" placeholder="Ví dụ: 250000">
            </div>
            <div class="form-group">
                <label>Số lượng trong kho (*):</label>
                <input type="number" name="stock" value="50" required min="0">
            </div>
        </div>

        <div class="form-group">
            <label>Danh mục:</label>
            <select name="category">
                <option value="Áo Sơ Mi">Áo Sơ Mi</option>
                <option value="Áo Polo">Áo Polo</option>
                <option value="Áo Thun">Áo Thun</option>
                <option value="Áo Khoác">Áo Khoác</option>
                <option value="Quần Jean">Quần Jean</option>
                <option value="Quần Kaki">Quần Kaki</option>
                <option value="Quần Short">Quần Short</option>
                <option value="Phụ Kiện">Phụ Kiện</option>
                <option value="Khác">Khác</option>
            </select>
        </div>

        <div class="row-2">
            <div class="form-group">
                <label>Kích cỡ (Size - cách nhau dấu phẩy):</label>
                <input type="text" name="sizes" value="S, M, L, XL" required>
            </div>
            <div class="form-group">
                <label>Màu sắc (cách nhau dấu phẩy):</label>
                <input type="text" name="colors" value="Đen, Trắng, Xanh Navy" required>
            </div>
        </div>

        <div class="form-group">
            <label>URL Hình ảnh sản phẩm (*):</label>
            <input type="text" name="image_url" required placeholder="https://images.unsplash.com/...">
        </div>

        <div class="checkbox-group">
            <input type="checkbox" name="is_hot" id="is_hot" value="1">
            <label for="is_hot" style="cursor:pointer; font-weight: 600;">Đặt làm Sản Phẩm Bán Chạy (Hot)</label>
        </div>

        <div class="form-group">
            <label>Mô tả chi tiết sản phẩm:</label>
            <textarea name="description" rows="3" placeholder="Chất liệu cotton co giãn, thoáng mát, form dáng trẻ trung..."></textarea>
        </div>

        <button type="submit" class="btn-submit">Lưu Sản Phẩm</button>
    </form>

    <a href="index.php" class="back-link">← Quay lại danh sách quản trị</a>
</div>

</body>
</html>