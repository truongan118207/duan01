<?php
require_once '../config/db.php';
require_once 'auth.php';
require_once 'includes/functions.php';

$productId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editing = null;
$editVariants = [];
if ($productId > 0) {
    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $editing = $stmt->get_result()->fetch_assoc();
    if (!$editing) {
        http_response_code(404);
        exit('Không tìm thấy sản phẩm.');
    }
    $variantStmt = $conn->prepare('SELECT id, size, color, stock FROM product_variants WHERE product_id = ? ORDER BY size, color');
    $variantStmt->bind_param('i', $productId);
    $variantStmt->execute();
    $variantResult = $variantStmt->get_result();
    while ($variant = $variantResult->fetch_assoc()) {
        $editVariants[] = $variant;
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $action = $_POST['action'] ?? 'save';
        $postId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
        if ($action === 'delete' && $postId > 0) {
            try {
                $reference = $conn->prepare("SELECT COUNT(*) AS total FROM order_details od LEFT JOIN orders o ON o.id = od.order_id WHERE (od.product_id = ? OR (od.product_id IS NULL AND od.product_name = (SELECT name FROM products WHERE id = ?))) AND COALESCE(o.status, '') NOT IN ('Đã hủy', 'Hoàn thành', 'Đã giao thành công')");
                $reference->bind_param('ii', $postId, $postId);
                $reference->execute();
                if ((int)$reference->get_result()->fetch_assoc()['total'] > 0) {
                    throw new RuntimeException('Không thể xóa sản phẩm đã có trong đơn hàng.');
                }
                $delete = $conn->prepare('DELETE FROM products WHERE id = ?');
                $delete->bind_param('i', $postId);
                $delete->execute();
                admin_flash('success', 'Đã xóa sản phẩm.');
                header('Location: products.php');
                exit;
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        } elseif ($action === 'delete') {
            $error = 'Sản phẩm không hợp lệ.';
        } elseif ($action === 'save') {
            $name = trim($_POST['name'] ?? '');
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $category = trim($_POST['category'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $image = trim($_POST['image_url'] ?? '');
            $legacyStock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
            $legacySizes = trim($_POST['sizes'] ?? '');
            $legacyColors = trim($_POST['colors'] ?? '');
            $rows = $_POST['variants'] ?? [];
            $isHot = (int)($_POST['is_hot'] ?? 0) === 1 ? 1 : 0;
            $variantRows = [];
            foreach ($rows['size'] ?? [] as $index => $size) {
                $size = trim((string)$size);
                $color = trim((string)($rows['color'][$index] ?? ''));
                $stock = filter_var($rows['stock'][$index] ?? null, FILTER_VALIDATE_INT);
                $variantRowId = filter_var($rows['id'][$index] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                if ($size === '' && $color === '' && ($stock === false || $stock === null)) {
                    continue;
                }
                if ($size === '' || $color === '' || $stock === false || $stock < 0) {
                    $error = 'Mỗi biến thể cần có size, màu sắc và tồn kho từ 0 trở lên.';
                    break;
                }
                $variantRows[] = ['id' => $variantRowId, 'size' => $size, 'color' => $color, 'stock' => $stock];
            }
            if ($error === '') {
                $seenVariantIds = [];
                $seenVariantNames = [];
                foreach ($variantRows as $variantRow) {
                    $variantName = strtolower($variantRow['size'] . "\0" . $variantRow['color']);
                    if (($variantRow['id'] > 0 && in_array($variantRow['id'], $seenVariantIds, true)) || isset($seenVariantNames[$variantName])) {
                        $error = 'Không thể lưu biến thể bị lặp.';
                        break;
                    }
                    if ($variantRow['id'] > 0) {
                        $seenVariantIds[] = $variantRow['id'];
                    }
                    $seenVariantNames[$variantName] = true;
                }
            }
            if ($error === '' && ($name === '' || $price === false || $price <= 0 || $category === '')) {
                $error = 'Vui lòng nhập tên, danh mục và giá bán hợp lệ.';
            } elseif ($error === '' && !$variantRows && ($postId < 1 || $editVariants)) {
                $error = 'Cần ít nhất một biến thể size / màu.';
            } elseif ($error === '' && !$variantRows && ($legacyStock === false || $legacyStock < 0 || $legacySizes === '' || $legacyColors === '')) {
                $error = 'Tồn kho, danh sách size và màu sắc cần hợp lệ.';
            }

            if ($error === '' && isset($_FILES['image_file']) && $_FILES['image_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = $_FILES['image_file'];
                if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5 * 1024 * 1024) {
                    $error = 'Ảnh tải lên không hợp lệ hoặc vượt quá 5 MB.';
                } else {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $finfo ? finfo_file($finfo, $upload['tmp_name']) : '';
                    if ($finfo) {
                        finfo_close($finfo);
                    }
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    if (!isset($extensions[$mime])) {
                        $error = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.';
                    } else {
                        $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
                        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                            $error = 'Không thể tạo thư mục lưu ảnh.';
                        } else {
                            $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                            if (!move_uploaded_file($upload['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
                                $error = 'Không thể lưu ảnh tải lên.';
                            } else {
                                $image = 'admin/uploads/' . $fileName;
                            }
                        }
                    }
                }
            }
            if ($error === '' && $image === '') {
                $error = 'Vui lòng chọn ảnh tải lên hoặc nhập URL ảnh.';
            } elseif ($error === '' && !(filter_var($image, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($image, PHP_URL_SCHEME)), ['http', 'https'], true))
                && (!preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9._-]+)*$~', $image) || strpos($image, '..') !== false)) {
                $error = 'Ảnh phải là URL http(s) hoặc ảnh đã tải lên trong thư mục uploads.';
            }

            if ($error === '') {
                $aggregateStock = $variantRows ? array_sum(array_column($variantRows, 'stock')) : $legacyStock;
                $sizeList = $variantRows ? implode(', ', array_unique(array_column($variantRows, 'size'))) : $legacySizes;
                $colorList = $variantRows ? implode(', ', array_unique(array_column($variantRows, 'color'))) : $legacyColors;
                try {
                    mysqli_begin_transaction($conn);
                    if ($postId > 0) {
                        $productLock = $conn->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
                        $productLock->bind_param('i', $postId);
                        $productLock->execute();
                        if (!$productLock->get_result()->num_rows) {
                            throw new RuntimeException('Không tìm thấy sản phẩm cần cập nhật.');
                        }
                        $save = $conn->prepare('UPDATE products SET name = ?, price = ?, description = ?, image = ?, stock = ?, sizes = ?, colors = ?, category = ?, is_hot = ? WHERE id = ?');
                        $save->bind_param('sdssisssii', $name, $price, $description, $image, $aggregateStock, $sizeList, $colorList, $category, $isHot, $postId);
                    } else {
                        $save = $conn->prepare('INSERT INTO products (name, price, description, image, stock, sizes, colors, category, is_hot) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $save->bind_param('sdssisssi', $name, $price, $description, $image, $aggregateStock, $sizeList, $colorList, $category, $isHot);
                    }
                    if (!$save->execute()) {
                        throw new RuntimeException('Không thể lưu thông tin sản phẩm.');
                    }
                    $savedProductId = $postId > 0 ? $postId : (int)$conn->insert_id;
                    $existingVariants = [];
                    if ($postId > 0) {
                        $existingStmt = $conn->prepare('SELECT id, size, color FROM product_variants WHERE product_id = ? FOR UPDATE');
                        $existingStmt->bind_param('i', $savedProductId);
                        $existingStmt->execute();
                        $existingResult = $existingStmt->get_result();
                        while ($existing = $existingResult->fetch_assoc()) {
                            $existingVariants[(int)$existing['id']] = $existing;
                        }
                    }
                    foreach ($variantRows as &$variantRow) {
                        if ($variantRow['id'] > 0) {
                            continue;
                        }
                        foreach ($existingVariants as $existingId => $existing) {
                            if ($existing['size'] === $variantRow['size'] && $existing['color'] === $variantRow['color']) {
                                $variantRow['id'] = $existingId;
                                break;
                            }
                        }
                    }
                    unset($variantRow);
                    $submittedIds = [];
                    foreach ($variantRows as $variantRow) {
                        if ($variantRow['id'] > 0) {
                            if (!isset($existingVariants[$variantRow['id']])) {
                                throw new RuntimeException('Biến thể không thuộc sản phẩm đang sửa.');
                            }
                            $submittedIds[] = $variantRow['id'];
                            $existing = $existingVariants[$variantRow['id']];
                            if ($existing['size'] !== $variantRow['size'] || $existing['color'] !== $variantRow['color']) {
                                $history = $conn->prepare('SELECT COUNT(*) AS total FROM order_details WHERE variant_id = ?');
                                $history->bind_param('i', $variantRow['id']);
                                $history->execute();
                                if ((int)$history->get_result()->fetch_assoc()['total'] > 0) {
                                    throw new RuntimeException('Không thể đổi size / màu của biến thể đã xuất hiện trong đơn hàng.');
                                }
                            }
                        }
                    }
                    $insertVariant = $conn->prepare('INSERT INTO product_variants (product_id, size, color, stock) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                    $updateVariant = $conn->prepare('UPDATE product_variants SET size = ?, color = ?, stock = ? WHERE id = ? AND product_id = ?');
                    foreach ($variantRows as $variantRow) {
                        if ($variantRow['id'] > 0) {
                            $updateVariant->bind_param('ssiii', $variantRow['size'], $variantRow['color'], $variantRow['stock'], $variantRow['id'], $savedProductId);
                            if (!$updateVariant->execute()) {
                                throw new RuntimeException('Không thể cập nhật biến thể. Kiểm tra size / màu có bị trùng không.');
                            }
                        } else {
                            $insertVariant->bind_param('issi', $savedProductId, $variantRow['size'], $variantRow['color'], $variantRow['stock']);
                            if (!$insertVariant->execute()) {
                                throw new RuntimeException('Không thể lưu biến thể. Kiểm tra size / màu có bị trùng không.');
                            }
                        }
                    }
                    foreach ($existingVariants as $existingId => $existing) {
                        if (in_array($existingId, $submittedIds, true)) {
                            continue;
                        }
                        $history = $conn->prepare('SELECT COUNT(*) AS total FROM order_details WHERE variant_id = ?');
                        $history->bind_param('i', $existingId);
                        $history->execute();
                        if ((int)$history->get_result()->fetch_assoc()['total'] > 0) {
                            throw new RuntimeException('Không thể xóa biến thể đã xuất hiện trong đơn hàng.');
                        }
                        $removeVariant = $conn->prepare('DELETE FROM product_variants WHERE id = ? AND product_id = ?');
                        $removeVariant->bind_param('ii', $existingId, $savedProductId);
                        $removeVariant->execute();
                    }
                    if (!mysqli_commit($conn)) {
                        throw new RuntimeException('Không thể hoàn tất lưu sản phẩm.');
                    }
                    admin_flash('success', 'Đã lưu sản phẩm và tồn kho biến thể.');
                    header('Location: products.php');
                    exit;
                } catch (Throwable $exception) {
                    mysqli_rollback($conn);
                    $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Không thể lưu sản phẩm do lỗi cơ sở dữ liệu.';
                }
            }
        }
    }
}

$search = trim($_GET['q'] ?? '');
$productsStmt = $conn->prepare('SELECT id, name, price, image, stock, category, is_hot FROM products WHERE name LIKE ? OR category LIKE ? ORDER BY id DESC LIMIT 200');
$like = '%' . $search . '%';
$productsStmt->bind_param('ss', $like, $like);
$productsStmt->execute();
$products = $productsStmt->get_result();

$page_title = 'Sản phẩm';
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<main class="admin-main">
    <div class="page-heading"><div><h1>Quản lý sản phẩm</h1><p>Thông tin sản phẩm và tồn kho theo size / màu sắc</p></div></div>
    <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= admin_e($error) ?></div><?php endif; ?>
    <section class="card" id="productForm">
        <div class="card-heading"><h2><?= $editing ? 'Cập nhật sản phẩm #' . (int)$editing['id'] : 'Thêm sản phẩm mới' ?></h2><?php if ($editing): ?><a class="btn btn-sm" href="products.php">Hủy sửa</a><?php endif; ?></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= admin_e(admin_csrf_token()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="product_id" value="<?= (int)($editing['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="field"><label for="name">Tên sản phẩm</label><input class="input" id="name" name="name" maxlength="255" required value="<?= admin_e($_POST['name'] ?? $editing['name'] ?? '') ?>"></div>
                <div class="field"><label for="category">Danh mục</label><input class="input" id="category" name="category" required value="<?= admin_e($_POST['category'] ?? $editing['category'] ?? '') ?>"></div>
                <div class="field"><label for="price">Giá bán (VNĐ)</label><input class="input" id="price" type="number" min="1" step="1000" name="price" required value="<?= admin_e($_POST['price'] ?? $editing['price'] ?? '') ?>"></div>
                <div class="field"><label for="image_url">URL ảnh (nếu không tải ảnh)</label><input class="input" id="image_url" name="image_url" value="<?= admin_e($_POST['image_url'] ?? $editing['image'] ?? '') ?>"></div>
                <div class="field"><label for="image_file">Tải ảnh JPG, PNG hoặc WebP (tối đa 5 MB)</label><input class="input" id="image_file" type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>
                <div class="field"><label for="is_hot">Sản phẩm nổi bật</label><select class="select" id="is_hot" name="is_hot"><option value="">Không</option><option value="1" <?= !empty($_POST['is_hot']) || !empty($editing['is_hot']) ? 'selected' : '' ?>>Có</option></select></div>
                <div class="field field-full"><label for="description">Mô tả</label><textarea class="textarea" id="description" name="description"><?= admin_e($_POST['description'] ?? $editing['description'] ?? '') ?></textarea></div>
                <?php if ($editing && !$editVariants && empty($_POST['variants']['size'])): ?>
                    <div class="field"><label for="stock">Tồn kho hiện tại</label><input class="input" id="stock" type="number" min="0" name="stock" required value="<?= admin_e($_POST['stock'] ?? $editing['stock']) ?>"></div>
                    <div class="field"><label for="sizes">Danh sách size (phân cách bằng dấu phẩy)</label><input class="input" id="sizes" name="sizes" required value="<?= admin_e($_POST['sizes'] ?? $editing['sizes']) ?>"></div>
                    <div class="field field-full"><label for="colors">Danh sách màu sắc (phân cách bằng dấu phẩy)</label><input class="input" id="colors" name="colors" required value="<?= admin_e($_POST['colors'] ?? $editing['colors']) ?>"></div>
                <?php endif; ?>
            </div>
            <div class="card-heading" style="margin-top:22px"><h2>Biến thể và tồn kho</h2><button class="btn btn-sm" type="button" id="addVariant">Thêm biến thể</button></div>
            <div id="variantRows">
                <?php
                $formVariants = $_POST['variants'] ?? null;
                if ($formVariants) {
                    $rowCount = count($formVariants['size'] ?? []);
                    for ($i = 0; $i < $rowCount; $i++):
                ?>
                    <div class="variant-row">
                        <input type="hidden" name="variants[id][]" value="<?= admin_e($formVariants['id'][$i] ?? 0) ?>">
                        <div class="field"><label>Size</label><input class="input" name="variants[size][]" required value="<?= admin_e($formVariants['size'][$i] ?? '') ?>"></div>
                        <div class="field"><label>Màu sắc</label><input class="input" name="variants[color][]" required value="<?= admin_e($formVariants['color'][$i] ?? '') ?>"></div>
                        <div class="field"><label>Tồn kho</label><input class="input" type="number" min="0" name="variants[stock][]" required value="<?= admin_e($formVariants['stock'][$i] ?? 0) ?>"></div>
                        <button class="btn btn-sm remove-variant" type="button">Xóa dòng</button>
                    </div>
                <?php endfor; } elseif ($editVariants) { foreach ($editVariants as $variant): ?>
                    <div class="variant-row">
                        <input type="hidden" name="variants[id][]" value="<?= (int)$variant['id'] ?>">
                        <div class="field"><label>Size</label><input class="input" name="variants[size][]" required value="<?= admin_e($variant['size']) ?>"></div>
                        <div class="field"><label>Màu sắc</label><input class="input" name="variants[color][]" required value="<?= admin_e($variant['color']) ?>"></div>
                        <div class="field"><label>Tồn kho</label><input class="input" type="number" min="0" name="variants[stock][]" required value="<?= (int)$variant['stock'] ?>"></div>
                        <button class="btn btn-sm remove-variant" type="button">Xóa dòng</button>
                    </div>
                <?php endforeach; } elseif (!$editing) { ?>
                    <div class="variant-row">
                        <input type="hidden" name="variants[id][]" value="0">
                        <div class="field"><label>Size</label><input class="input" name="variants[size][]" required value="M"></div>
                        <div class="field"><label>Màu sắc</label><input class="input" name="variants[color][]" required value="Đen"></div>
                        <div class="field"><label>Tồn kho</label><input class="input" type="number" min="0" name="variants[stock][]" required value="0"></div>
                        <button class="btn btn-sm remove-variant" type="button">Xóa dòng</button>
                    </div>
                <?php } ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Lưu sản phẩm</button></div>
        </form>
    </section>
    <section class="card" style="margin-top:20px">
        <div class="card-heading"><h2>Danh sách sản phẩm</h2></div>
        <form class="filter-row no-print" method="get"><div class="field"><label for="q">Tìm theo tên hoặc danh mục</label><input class="input" id="q" name="q" value="<?= admin_e($search) ?>"></div><button class="btn btn-primary" type="submit">Tìm kiếm</button></form>
        <div class="table-wrap"><table><thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Giá bán</th><th>Tồn kho</th><th>Biến thể</th><th></th></tr></thead><tbody>
        <?php if ($products->num_rows): while ($product = $products->fetch_assoc()):
            $variantListStmt = $conn->prepare('SELECT size, color, stock FROM product_variants WHERE product_id = ? ORDER BY size, color');
            $variantListStmt->bind_param('i', $product['id']);
            $variantListStmt->execute();
            $variantList = $variantListStmt->get_result();
        ?>
            <tr><td><div class="product-cell"><img src="<?= admin_e(admin_product_image_src($product['image'])) ?>" alt=""><strong><?= admin_e($product['name']) ?></strong></div></td><td><?= admin_e($product['category']) ?></td><td class="money"><?= admin_money($product['price']) ?></td><td class="numeric"><?= number_format((int)$product['stock']) ?></td><td><div class="variant-list"><?php if ($variantList->num_rows): while ($variant = $variantList->fetch_assoc()): ?><span class="<?= (int)$variant['stock'] < 5 ? 'stock-low' : 'status status-neutral' ?>"><?= admin_e($variant['size'] . ' / ' . $variant['color']) ?>: <?= (int)$variant['stock'] ?></span><?php endwhile; else: ?><span class="text-muted">Chưa khai báo</span><?php endif; ?></div></td><td><div class="toolbar"><a class="btn btn-sm" href="products.php?edit=<?= (int)$product['id'] ?>#productForm">Sửa</a><form method="post" onsubmit="return confirm('Xóa sản phẩm này?')"><input type="hidden" name="csrf_token" value="<?= admin_e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Xóa</button></form></div></td></tr>
        <?php endwhile; else: ?><tr><td class="empty" colspan="6">Chưa có sản phẩm phù hợp.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</main>
<template id="variantTemplate"><div class="variant-row"><input type="hidden" name="variants[id][]" value="0"><div class="field"><label>Size</label><input class="input" name="variants[size][]" required></div><div class="field"><label>Màu sắc</label><input class="input" name="variants[color][]" required></div><div class="field"><label>Tồn kho</label><input class="input" type="number" min="0" name="variants[stock][]" required value="0"></div><button class="btn btn-sm remove-variant" type="button">Xóa dòng</button></div></template>
<script>
document.getElementById('addVariant').addEventListener('click', () => document.getElementById('variantRows').append(document.getElementById('variantTemplate').content.cloneNode(true)));
document.getElementById('variantRows').addEventListener('click', event => {
    if (event.target.classList.contains('remove-variant')) {
        const rows = document.querySelectorAll('#variantRows .variant-row');
        if (rows.length > 1) event.target.closest('.variant-row').remove();
    }
});
if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.75}});
</script>
</body></html>
