<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

function consultation_chat_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function consultation_chat_error(string $message, int $statusCode): void
{
    consultation_chat_json(['success' => false, 'message' => $message], $statusCode);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    consultation_chat_error('Phương thức không được hỗ trợ.', 405);
}
if (!admin_verify_csrf($_POST['csrf_token'] ?? null)) {
    consultation_chat_error('Phiên làm việc hết hạn. Tải lại trang và thử lại.', 403);
}

$action = trim($_POST['action'] ?? '');

if ($action === 'list_tickets') {
    $status = trim($_POST['status'] ?? '');
    $search = trim($_POST['q'] ?? '');
    if ($status !== '' && !in_array($status, ['pending', 'active', 'closed'], true)) {
        consultation_chat_error('Bộ lọc trạng thái không hợp lệ.', 400);
    }
    if (mb_strlen($search) > 100) {
        consultation_chat_error('Từ khóa tìm kiếm quá dài.', 400);
    }

    $conditions = [];
    $params = [];
    $types = '';
    if ($status !== '') {
        $conditions[] = 'c.status = ?';
        $params[] = $status;
        $types .= 's';
    }
    if ($search !== '') {
        $conditions[] = '(c.code LIKE ? OR c.customer_name LIKE ? OR c.guest_contact LIKE ? OR c.style_tag LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
        $types .= 'ssss';
    }
    $sql = "SELECT c.id, c.code, c.customer_name, c.guest_contact, c.height, c.weight,
                   c.style_tag, c.budget_range, c.status, c.last_customer_ping,
                   c.last_admin_ping, c.created_at, c.updated_at, c.admin_note,
                   (SELECT COUNT(*) FROM consultation_messages m
                    WHERE m.consultation_id = c.id AND m.sender_type = 'customer' AND m.is_read = 0) AS unread_count,
                   (SELECT m.message_text FROM consultation_messages m
                    WHERE m.consultation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message
            FROM consultations c"
        . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '')
        . " ORDER BY FIELD(c.status, 'pending', 'active', 'closed'), c.updated_at DESC, c.id DESC
            LIMIT 100";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('Admin consultation ticket list prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể tải danh sách phiếu tư vấn.', 500);
    }
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        error_log('Admin consultation ticket list failed: ' . $stmt->error);
        $stmt->close();
        consultation_chat_error('Không thể tải danh sách phiếu tư vấn.', 500);
    }
    $result = $stmt->get_result();
    $tickets = [];
    while ($row = $result->fetch_assoc()) {
        $ping = !empty($row['last_customer_ping']) ? strtotime($row['last_customer_ping']) : false;
        $row['id'] = (int)$row['id'];
        $row['unread_count'] = (int)$row['unread_count'];
        $row['customer_online'] = $ping !== false && $ping >= time() - 90;
        $tickets[] = $row;
    }
    $stmt->close();
    consultation_chat_json(['success' => true, 'tickets' => $tickets]);
}

if ($action === 'search_products') {
    $query = trim($_POST['q'] ?? '');
    if (mb_strlen($query) > 100) {
        consultation_chat_error('Từ khóa tìm kiếm quá dài.', 400);
    }
    if ($query === '') {
        consultation_chat_json(['success' => true, 'products' => []]);
    }
    $like = '%' . $query . '%';
    $productId = ctype_digit($query) ? (int)$query : 0;
    $stmt = $conn->prepare(
        'SELECT id, name, image, price, stock, sizes, colors
         FROM products
         WHERE name LIKE ? OR id = ?
         ORDER BY is_hot DESC, id DESC
         LIMIT 12'
    );
    if (!$stmt) {
        error_log('Admin consultation product search prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể tìm sản phẩm lúc này.', 500);
    }
    $stmt->bind_param('si', $like, $productId);
    if (!$stmt->execute()) {
        error_log('Admin consultation product search failed: ' . $stmt->error);
        $stmt->close();
        consultation_chat_error('Không thể tìm sản phẩm lúc này.', 500);
    }
    $products = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['price'] = (float)$row['price'];
        $row['stock'] = (int)$row['stock'];
        $products[] = $row;
    }
    $stmt->close();
    consultation_chat_json(['success' => true, 'products' => $products]);
}

$consultationId = filter_var($_POST['consultation_id'] ?? null, FILTER_VALIDATE_INT);
if (!$consultationId || $consultationId < 1) {
    consultation_chat_error('Phiếu tư vấn không hợp lệ.', 400);
}

$consultationStmt = $conn->prepare(
    'SELECT id, code, status FROM consultations WHERE id = ? LIMIT 1'
);
if (!$consultationStmt) {
    error_log('Admin consultation lookup prepare failed: ' . $conn->error);
    consultation_chat_error('Không thể tải phiếu tư vấn.', 500);
}
$consultationStmt->bind_param('i', $consultationId);
if (!$consultationStmt->execute()) {
    error_log('Admin consultation lookup failed: ' . $consultationStmt->error);
    $consultationStmt->close();
    consultation_chat_error('Không thể tải phiếu tư vấn.', 500);
}
$consultation = $consultationStmt->get_result()->fetch_assoc();
$consultationStmt->close();
if (!$consultation) {
    consultation_chat_error('Không tìm thấy phiếu tư vấn.', 404);
}

if ($action === 'get_messages') {
    $afterId = filter_var($_POST['after_id'] ?? '0', FILTER_VALIDATE_INT);
    if ($afterId === false || $afterId < 0) {
        consultation_chat_error('Mốc tin nhắn không hợp lệ.', 400);
    }

    $pingStmt = $conn->prepare('UPDATE consultations SET last_admin_ping = NOW() WHERE id = ?');
    if (!$pingStmt) {
        error_log('Admin consultation ping prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể cập nhật trạng thái trực tuyến.', 500);
    }
    $pingStmt->bind_param('i', $consultationId);
    if (!$pingStmt->execute()) {
        error_log('Admin consultation ping failed: ' . $pingStmt->error);
        $pingStmt->close();
        consultation_chat_error('Không thể cập nhật trạng thái trực tuyến.', 500);
    }
    $pingStmt->close();

    $messagesStmt = $conn->prepare(
        'SELECT m.id, m.sender_type, m.message_text, m.is_auto, m.is_read, m.created_at,
                cp.product_id, cp.suggested_size, p.name AS product_name, p.price, p.image, p.stock
         FROM consultation_messages m
         LEFT JOIN consultation_products cp ON cp.message_id = m.id
         LEFT JOIN products p ON p.id = cp.product_id
         WHERE m.consultation_id = ? AND m.id > ?
         ORDER BY m.id ASC
         LIMIT 300'
    );
    if (!$messagesStmt) {
        error_log('Admin consultation messages prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể tải lịch sử chat.', 500);
    }
    $messagesStmt->bind_param('ii', $consultationId, $afterId);
    if (!$messagesStmt->execute()) {
        error_log('Admin consultation messages query failed: ' . $messagesStmt->error);
        $messagesStmt->close();
        consultation_chat_error('Không thể tải lịch sử chat.', 500);
    }
    $messages = [];
    $messageIndexes = [];
    $result = $messagesStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $messageId = (int)$row['id'];
        if (!isset($messageIndexes[$messageId])) {
            $messageIndexes[$messageId] = count($messages);
            $messages[] = [
                'id' => $messageId,
                'sender_type' => $row['sender_type'],
                'message_text' => $row['message_text'],
                'is_auto' => (bool)$row['is_auto'],
                'is_read' => (bool)$row['is_read'],
                'created_at' => $row['created_at'],
                'products' => [],
            ];
        }
        if ($row['product_id'] !== null) {
            $messages[$messageIndexes[$messageId]]['products'][] = [
                'id' => (int)$row['product_id'],
                'name' => $row['product_name'],
                'price' => (float)$row['price'],
                'image' => $row['image'],
                'stock' => (int)$row['stock'],
                'suggested_size' => $row['suggested_size'],
            ];
        }
    }
    $messagesStmt->close();

    $readStmt = $conn->prepare(
        "UPDATE consultation_messages SET is_read = 1
         WHERE consultation_id = ? AND sender_type = 'customer' AND is_read = 0"
    );
    if (!$readStmt) {
        error_log('Admin consultation read state prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể cập nhật trạng thái tin nhắn.', 500);
    }
    $readStmt->bind_param('i', $consultationId);
    if (!$readStmt->execute()) {
        error_log('Admin consultation read state update failed: ' . $readStmt->error);
        $readStmt->close();
        consultation_chat_error('Không thể cập nhật trạng thái tin nhắn.', 500);
    }
    $readStmt->close();

    consultation_chat_json([
        'success' => true,
        'code' => $consultation['code'],
        'status' => $consultation['status'],
        'messages' => $messages,
    ]);
}

if ($action === 'send_reply') {
    if ($consultation['status'] === 'closed') {
        consultation_chat_error('Phiếu đã đóng. Hãy đổi trạng thái trước khi gửi tin nhắn.', 409);
    }
    $messageText = trim($_POST['message'] ?? '');
    $productsRaw = $_POST['products'] ?? '[]';
    $productSelections = json_decode($productsRaw, true);
    if (!is_array($productSelections) || count($productSelections) > 5) {
        consultation_chat_error('Danh sách sản phẩm đính kèm không hợp lệ.', 400);
    }
    if (mb_strlen($messageText) > 2000 || ($messageText === '' && !$productSelections)) {
        consultation_chat_error('Nhập tin nhắn hoặc đính kèm ít nhất một sản phẩm.', 422);
    }

    $products = [];
    $seenProductIds = [];
    foreach ($productSelections as $selection) {
        if (!is_array($selection)) {
            consultation_chat_error('Sản phẩm đính kèm không hợp lệ.', 400);
        }
        $productId = filter_var($selection['product_id'] ?? null, FILTER_VALIDATE_INT);
        $suggestedSize = trim((string)($selection['suggested_size'] ?? ''));
        if (!$productId || $productId < 1 || mb_strlen($suggestedSize) > 50 || isset($seenProductIds[$productId])) {
            consultation_chat_error('Thông tin sản phẩm hoặc size gợi ý không hợp lệ.', 400);
        }
        $productStmt = $conn->prepare(
            'SELECT id, name, image, price, stock, sizes FROM products WHERE id = ? LIMIT 1'
        );
        if (!$productStmt) {
            error_log('Admin consultation product validation prepare failed: ' . $conn->error);
            consultation_chat_error('Không thể kiểm tra sản phẩm.', 500);
        }
        $productStmt->bind_param('i', $productId);
        if (!$productStmt->execute()) {
            error_log('Admin consultation product validation failed: ' . $productStmt->error);
            $productStmt->close();
            consultation_chat_error('Không thể kiểm tra sản phẩm.', 500);
        }
        $product = $productStmt->get_result()->fetch_assoc();
        $productStmt->close();
        if (!$product) {
            consultation_chat_error('Một sản phẩm đính kèm không còn tồn tại.', 404);
        }
        $availableSizes = array_filter(array_map('trim', explode(',', (string)$product['sizes'])));
        if ($suggestedSize !== '' && $availableSizes && !in_array($suggestedSize, $availableSizes, true)) {
            consultation_chat_error('Size gợi ý không khớp với sản phẩm.', 422);
        }
        $product['id'] = (int)$product['id'];
        $product['price'] = (float)$product['price'];
        $product['stock'] = (int)$product['stock'];
        $product['suggested_size'] = $suggestedSize;
        $products[] = $product;
        $seenProductIds[$productId] = true;
    }

    if (!$conn->begin_transaction()) {
        error_log('Admin consultation reply transaction failed: ' . $conn->error);
        consultation_chat_error('Chưa thể gửi phản hồi. Vui lòng thử lại.', 500);
    }
    $sender = 'shop';
    $messageStmt = $conn->prepare(
        'INSERT INTO consultation_messages (consultation_id, sender_type, message_text, is_auto) VALUES (?, ?, ?, 0)'
    );
    if (!$messageStmt) {
        $conn->rollback();
        error_log('Admin consultation reply prepare failed: ' . $conn->error);
        consultation_chat_error('Chưa thể gửi phản hồi. Vui lòng thử lại.', 500);
    }
    $messageStmt->bind_param('iss', $consultationId, $sender, $messageText);
    if (!$messageStmt->execute()) {
        $error = $messageStmt->error;
        $messageStmt->close();
        $conn->rollback();
        error_log('Admin consultation reply insert failed: ' . $error);
        consultation_chat_error('Chưa thể gửi phản hồi. Vui lòng thử lại.', 500);
    }
    $messageId = (int)$messageStmt->insert_id;
    $messageStmt->close();

    if ($products) {
        $linkStmt = $conn->prepare(
            'INSERT INTO consultation_products (message_id, product_id, suggested_size) VALUES (?, ?, ?)'
        );
        if (!$linkStmt) {
            $conn->rollback();
            error_log('Admin consultation product link prepare failed: ' . $conn->error);
            consultation_chat_error('Chưa thể gắn sản phẩm vào tin nhắn.', 500);
        }
        foreach ($products as $product) {
            $productId = $product['id'];
            $suggestedSize = $product['suggested_size'];
            $linkStmt->bind_param('iis', $messageId, $productId, $suggestedSize);
            if (!$linkStmt->execute()) {
                $error = $linkStmt->error;
                $linkStmt->close();
                $conn->rollback();
                error_log('Admin consultation product link failed: ' . $error);
                consultation_chat_error('Chưa thể gắn sản phẩm vào tin nhắn.', 500);
            }
        }
        $linkStmt->close();
    }

    $updateStmt = $conn->prepare(
        "UPDATE consultations
         SET status = 'active', last_admin_ping = NOW(), updated_at = NOW(),
             reply_message = ?, reply_updated_at = NOW()
         WHERE id = ?"
    );
    if (!$updateStmt) {
        $conn->rollback();
        error_log('Admin consultation status update prepare failed: ' . $conn->error);
        consultation_chat_error('Chưa thể cập nhật phiếu tư vấn.', 500);
    }
    $updateStmt->bind_param('si', $messageText, $consultationId);
    if (!$updateStmt->execute()) {
        $error = $updateStmt->error;
        $updateStmt->close();
        $conn->rollback();
        error_log('Admin consultation status update failed: ' . $error);
        consultation_chat_error('Chưa thể cập nhật phiếu tư vấn.', 500);
    }
    $updateStmt->close();
    if (!$conn->commit()) {
        $conn->rollback();
        error_log('Admin consultation reply commit failed: ' . $conn->error);
        consultation_chat_error('Chưa thể hoàn tất gửi phản hồi.', 500);
    }

    consultation_chat_json([
        'success' => true,
        'message' => [
            'id' => $messageId,
            'sender_type' => 'shop',
            'message_text' => $messageText,
            'is_auto' => false,
            'is_read' => false,
            'created_at' => date('Y-m-d H:i:s'),
            'products' => $products,
        ],
        'status' => 'active',
    ], 201);
}

if ($action === 'set_status') {
    $status = trim($_POST['status'] ?? '');
    if (!in_array($status, ['pending', 'active', 'closed'], true)) {
        consultation_chat_error('Trạng thái phiếu không hợp lệ.', 400);
    }
    $stmt = $conn->prepare(
        'UPDATE consultations SET status = ?, updated_at = NOW() WHERE id = ?'
    );
    if (!$stmt) {
        error_log('Admin consultation status prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể cập nhật trạng thái phiếu.', 500);
    }
    $stmt->bind_param('si', $status, $consultationId);
    if (!$stmt->execute()) {
        error_log('Admin consultation status update failed: ' . $stmt->error);
        $stmt->close();
        consultation_chat_error('Không thể cập nhật trạng thái phiếu.', 500);
    }
    $stmt->close();
    consultation_chat_json(['success' => true, 'status' => $status]);
}

if ($action === 'update_note') {
    $note = trim($_POST['admin_note'] ?? '');
    if (mb_strlen($note) > 5000) {
        consultation_chat_error('Ghi chú vượt quá 5.000 ký tự.', 422);
    }
    $stmt = $conn->prepare('UPDATE consultations SET admin_note = ?, updated_at = NOW() WHERE id = ?');
    if (!$stmt) {
        error_log('Admin consultation note prepare failed: ' . $conn->error);
        consultation_chat_error('Không thể lưu ghi chú.', 500);
    }
    $stmt->bind_param('si', $note, $consultationId);
    if (!$stmt->execute()) {
        error_log('Admin consultation note update failed: ' . $stmt->error);
        $stmt->close();
        consultation_chat_error('Không thể lưu ghi chú.', 500);
    }
    $stmt->close();
    consultation_chat_json(['success' => true]);
}

consultation_chat_error('Thao tác không hợp lệ.', 400);
