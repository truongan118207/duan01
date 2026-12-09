<?php
mysqli_report(MYSQLI_REPORT_OFF);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$chatSyncInitialBufferLevel = ob_get_level();
ob_start();

function chat_sync_respond(array $payload, int $statusCode = 200): void
{
    global $chatSyncInitialBufferLevel;
    while (ob_get_level() > $chatSyncInitialBufferLevel) {
        ob_end_clean();
    }

    $response = array_merge([
        'success' => false,
        'messages' => [],
        'ticket_status' => null,
        'server_time' => date('Y-m-d H:i:s'),
    ], $payload);

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function chat_sync_fail(string $message, int $statusCode): void
{
    chat_sync_respond(['message' => $message], $statusCode);
}

function chat_sync_bind(mysqli_stmt $statement, string $types, array &$values): void
{
    if ($types !== '') {
        $statement->bind_param($types, ...$values);
    }
}

function chat_sync_message_products(mysqli $conn, array $messageIds): array
{
    if (!$messageIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
    $types = str_repeat('i', count($messageIds));
    $ids = array_values($messageIds);
    $stmt = $conn->prepare(
        "SELECT cp.message_id, p.id, p.name, p.price, p.image, p.stock, p.sizes, p.colors, cp.suggested_size
         FROM consultation_products cp
         INNER JOIN products p ON p.id = cp.product_id
         WHERE cp.message_id IN ($placeholders)
         ORDER BY cp.id ASC"
    );
    if (!$stmt) {
        throw new RuntimeException('Không thể tải sản phẩm đính kèm.');
    }
    chat_sync_bind($stmt, $types, $ids);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Không thể tải sản phẩm đính kèm.');
    }

    $productsByMessage = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $productsByMessage[(int)$row['message_id']][] = [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'price' => (float)$row['price'],
            'image' => $row['image'],
            'stock' => (int)$row['stock'],
            'sizes' => $row['sizes'],
            'colors' => $row['colors'],
            'suggested_size' => $row['suggested_size'],
        ];
    }
    $stmt->close();
    return $productsByMessage;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    require_once __DIR__ . '/../config.php';

    if (!isset($conn) || !($conn instanceof mysqli) || !$conn->ping()) {
        chat_sync_fail('Không thể kết nối cơ sở dữ liệu.', 503);
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = $method === 'GET'
        ? trim((string)($_GET['action'] ?? 'fetch'))
        : trim((string)($_POST['action'] ?? ''));
    $client = $method === 'GET'
        ? trim((string)($_GET['client'] ?? 'customer'))
        : trim((string)($_POST['client'] ?? 'customer'));
    if (!in_array($client, ['customer', 'admin'], true)) {
        chat_sync_fail('Loại kết nối không hợp lệ.', 400);
    }
    if (!in_array($method, ['GET', 'POST'], true) || !in_array($action, ['fetch', 'send'], true)) {
        header('Allow: GET, POST');
        chat_sync_fail('Thao tác không hợp lệ.', 405);
    }

    $isAdmin = $client === 'admin';
    if ($isAdmin && (($_SESSION['admin_logged_in'] ?? false) !== true)) {
        chat_sync_fail('Phiên quản trị không hợp lệ.', 401);
    }
    if ($method === 'GET' && $action !== 'fetch') {
        chat_sync_fail('Thao tác không hợp lệ.', 405);
    }
    if ($method === 'POST' && $action !== 'send') {
        chat_sync_fail('Thao tác không hợp lệ.', 405);
    }
    if ($method === 'POST' && $isAdmin) {
        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!isset($_SESSION['admin_csrf_token']) || !is_string($csrfToken)
            || !hash_equals((string)$_SESSION['admin_csrf_token'], $csrfToken)) {
            chat_sync_fail('Phiên quản trị hết hạn. Vui lòng tải lại trang.', 403);
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $input = $method === 'GET' ? $_GET : $_POST;
    $code = strtoupper(trim((string)($input['code'] ?? '')));
    if (!preg_match('/^TV-[A-Z0-9]{4,16}$/', $code)) {
        chat_sync_fail('Mã tư vấn không hợp lệ.', 400);
    }

    if ($action === 'fetch') {
        $lastMessageId = filter_var($input['last_message_id'] ?? '0', FILTER_VALIDATE_INT);
        if ($lastMessageId === false || $lastMessageId < 0) {
            chat_sync_fail('Mốc tin nhắn không hợp lệ.', 400);
        }

        $ticketStmt = $conn->prepare(
            'SELECT id, code, status, last_admin_ping
             FROM consultations WHERE code = ? LIMIT 1'
        );
        if (!$ticketStmt) {
            throw new RuntimeException('Không thể tìm phiếu tư vấn.');
        }
        $ticketStmt->bind_param('s', $code);
        if (!$ticketStmt->execute()) {
            $ticketStmt->close();
            throw new RuntimeException('Không thể tìm phiếu tư vấn.');
        }
        $ticket = $ticketStmt->get_result()->fetch_assoc();
        $ticketStmt->close();
        if (!$ticket) {
            chat_sync_fail('Không tìm thấy phiếu tư vấn.', 404);
        }

        $ticketId = (int)$ticket['id'];
        $pingColumn = $isAdmin ? 'last_admin_ping' : 'last_customer_ping';
        $pingStmt = $conn->prepare("UPDATE consultations SET `$pingColumn` = NOW() WHERE id = ?");
        if (!$pingStmt) {
            throw new RuntimeException('Không thể cập nhật trạng thái trực tuyến.');
        }
        $pingStmt->bind_param('i', $ticketId);
        if (!$pingStmt->execute()) {
            $pingStmt->close();
            throw new RuntimeException('Không thể cập nhật trạng thái trực tuyến.');
        }
        $pingStmt->close();

        $messagesStmt = $conn->prepare(
            "SELECT id, sender_type, message_text, is_auto, is_read, created_at,
                    DATE_FORMAT(created_at, '%H:%i') AS time
             FROM consultation_messages
             WHERE consultation_id = ? AND id > ?
             ORDER BY id ASC
             LIMIT 200"
        );
        if (!$messagesStmt) {
            throw new RuntimeException('Không thể tải tin nhắn.');
        }
        $messagesStmt->bind_param('ii', $ticketId, $lastMessageId);
        if (!$messagesStmt->execute()) {
            $messagesStmt->close();
            throw new RuntimeException('Không thể tải tin nhắn.');
        }
        $messages = [];
        $messageIds = [];
        $result = $messagesStmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $id = (int)$row['id'];
            $messageIds[] = $id;
            $messages[] = [
                'id' => $id,
                'sender_type' => $row['sender_type'],
                'message_text' => $row['message_text'],
                'is_auto' => (bool)$row['is_auto'],
                'is_read' => (bool)$row['is_read'],
                'created_at' => $row['created_at'],
                'time' => $row['time'],
                'products' => [],
            ];
        }
        $messagesStmt->close();

        $productsByMessage = chat_sync_message_products($conn, $messageIds);
        foreach ($messages as &$message) {
            $message['products'] = $productsByMessage[$message['id']] ?? [];
        }
        unset($message);

        $readSender = $isAdmin ? 'customer' : 'shop';
        $markRead = $isAdmin || (($_GET['is_open'] ?? '0') === '1');
        if ($markRead) {
            $readStmt = $conn->prepare(
                'UPDATE consultation_messages
                 SET is_read = 1
                 WHERE consultation_id = ? AND sender_type = ? AND is_read = 0'
            );
            if (!$readStmt) {
                throw new RuntimeException('Không thể cập nhật trạng thái tin nhắn.');
            }
            $readStmt->bind_param('is', $ticketId, $readSender);
            if (!$readStmt->execute()) {
                $readStmt->close();
                throw new RuntimeException('Không thể cập nhật trạng thái tin nhắn.');
            }
            $readStmt->close();
        }

        $unreadCount = 0;
        if (!$isAdmin) {
            $unreadStmt = $conn->prepare(
                "SELECT COUNT(*) AS unread_count FROM consultation_messages
                 WHERE consultation_id = ? AND sender_type = 'shop' AND is_read = 0"
            );
            if (!$unreadStmt) {
                throw new RuntimeException('Không thể đọc số tin nhắn mới.');
            }
            $unreadStmt->bind_param('i', $ticketId);
            if (!$unreadStmt->execute()) {
                $unreadStmt->close();
                throw new RuntimeException('Không thể đọc số tin nhắn mới.');
            }
            $unreadCount = (int)$unreadStmt->get_result()->fetch_assoc()['unread_count'];
            $unreadStmt->close();
        }

        $adminPing = $ticket['last_admin_ping'] ? strtotime($ticket['last_admin_ping']) : false;
        chat_sync_respond([
            'success' => true,
            'code' => $ticket['code'],
            'messages' => $messages,
            'ticket_status' => $ticket['status'],
            'shop_online' => $adminPing !== false && $adminPing >= time() - 90,
            'unread_count' => $unreadCount,
        ]);
    }

    $messageText = trim((string)($_POST['message'] ?? ''));
    if (mb_strlen($messageText) > 2000 || (!$isAdmin && $messageText === '')) {
        chat_sync_fail('Tin nhắn phải có nội dung và tối đa 2.000 ký tự.', 422);
    }
    $productsInput = json_decode((string)($_POST['products'] ?? '[]'), true);
    if (!is_array($productsInput) || count($productsInput) > 5 || (!$isAdmin && $productsInput)) {
        chat_sync_fail('Danh sách sản phẩm đính kèm không hợp lệ.', 400);
    }
    if ($isAdmin && $messageText === '' && !$productsInput) {
        chat_sync_fail('Nhập nội dung hoặc đính kèm ít nhất một sản phẩm.', 422);
    }

    $products = [];
    $seenProductIds = [];
    foreach ($productsInput as $selection) {
        if (!is_array($selection)) {
            chat_sync_fail('Sản phẩm đính kèm không hợp lệ.', 400);
        }
        $productId = filter_var($selection['product_id'] ?? null, FILTER_VALIDATE_INT);
        $suggestedSize = trim((string)($selection['suggested_size'] ?? ''));
        if (!$productId || $productId < 1 || mb_strlen($suggestedSize) > 50
            || isset($seenProductIds[$productId])) {
            chat_sync_fail('Thông tin sản phẩm hoặc size gợi ý không hợp lệ.', 400);
        }

        $productStmt = $conn->prepare(
            'SELECT id, name, price, image, stock, sizes, colors FROM products WHERE id = ? LIMIT 1'
        );
        if (!$productStmt) {
            throw new RuntimeException('Không thể kiểm tra sản phẩm.');
        }
        $productStmt->bind_param('i', $productId);
        if (!$productStmt->execute()) {
            $productStmt->close();
            throw new RuntimeException('Không thể kiểm tra sản phẩm.');
        }
        $product = $productStmt->get_result()->fetch_assoc();
        $productStmt->close();
        if (!$product) {
            chat_sync_fail('Một sản phẩm đính kèm không còn tồn tại.', 404);
        }
        $availableSizes = array_filter(array_map('trim', explode(',', (string)$product['sizes'])));
        if ($suggestedSize !== '' && $availableSizes && !in_array($suggestedSize, $availableSizes, true)) {
            chat_sync_fail('Size gợi ý không khớp với sản phẩm.', 422);
        }

        $product['id'] = (int)$product['id'];
        $product['price'] = (float)$product['price'];
        $product['stock'] = (int)$product['stock'];
        $product['suggested_size'] = $suggestedSize;
        $products[] = $product;
        $seenProductIds[$productId] = true;
    }

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Chưa thể bắt đầu gửi tin nhắn.');
    }
    $ticketStmt = $conn->prepare(
        'SELECT id, status FROM consultations WHERE code = ? LIMIT 1 FOR UPDATE'
    );
    if (!$ticketStmt) {
        $conn->rollback();
        throw new RuntimeException('Không thể khóa phiếu tư vấn để gửi tin.');
    }
    $ticketStmt->bind_param('s', $code);
    if (!$ticketStmt->execute()) {
        $ticketStmt->close();
        $conn->rollback();
        throw new RuntimeException('Không thể tải phiếu tư vấn để gửi tin.');
    }
    $ticket = $ticketStmt->get_result()->fetch_assoc();
    $ticketStmt->close();
    if (!$ticket) {
        $conn->rollback();
        chat_sync_fail('Không tìm thấy phiếu tư vấn.', 404);
    }
    if ($ticket['status'] === 'closed') {
        $conn->rollback();
        chat_sync_fail('Phiếu tư vấn đã đóng. Hãy mở lại trước khi gửi tin.', 409);
    }

    $ticketId = (int)$ticket['id'];
    $sender = $isAdmin ? 'shop' : 'customer';
    $messageStmt = $conn->prepare(
        'INSERT INTO consultation_messages (consultation_id, sender_type, message_text, is_auto)
         VALUES (?, ?, ?, 0)'
    );
    if (!$messageStmt) {
        $conn->rollback();
        throw new RuntimeException('Không thể chuẩn bị lưu tin nhắn.');
    }
    $messageStmt->bind_param('iss', $ticketId, $sender, $messageText);
    if (!$messageStmt->execute()) {
        $messageStmt->close();
        $conn->rollback();
        throw new RuntimeException('Không thể lưu tin nhắn.');
    }
    $messageId = (int)$messageStmt->insert_id;
    $messageStmt->close();

    if ($products) {
        $productLinkStmt = $conn->prepare(
            'INSERT INTO consultation_products (message_id, product_id, suggested_size)
             VALUES (?, ?, ?)'
        );
        if (!$productLinkStmt) {
            $conn->rollback();
            throw new RuntimeException('Không thể lưu sản phẩm đính kèm.');
        }
        foreach ($products as $product) {
            $productId = $product['id'];
            $suggestedSize = $product['suggested_size'];
            $productLinkStmt->bind_param('iis', $messageId, $productId, $suggestedSize);
            if (!$productLinkStmt->execute()) {
                $productLinkStmt->close();
                $conn->rollback();
                throw new RuntimeException('Không thể lưu sản phẩm đính kèm.');
            }
        }
        $productLinkStmt->close();
    }

    $status = $isAdmin ? 'active' : 'pending';
    $pingColumn = $isAdmin ? 'last_admin_ping' : 'last_customer_ping';
    $updateStmt = $conn->prepare(
        "UPDATE consultations
         SET status = ?, `$pingColumn` = NOW(), updated_at = NOW()
         WHERE id = ?"
    );
    if (!$updateStmt) {
        $conn->rollback();
        throw new RuntimeException('Không thể cập nhật phiếu tư vấn.');
    }
    $updateStmt->bind_param('si', $status, $ticketId);
    if (!$updateStmt->execute()) {
        $updateStmt->close();
        $conn->rollback();
        throw new RuntimeException('Không thể cập nhật phiếu tư vấn.');
    }
    $updateStmt->close();

    if (!$conn->commit()) {
        $conn->rollback();
        throw new RuntimeException('Không thể hoàn tất gửi tin nhắn.');
    }

    $messageQuery = $conn->prepare(
        "SELECT id, sender_type, message_text, is_auto, is_read, created_at,
                DATE_FORMAT(created_at, '%H:%i') AS time
         FROM consultation_messages
         WHERE id = ? AND consultation_id = ?"
    );
    if (!$messageQuery) {
        throw new RuntimeException('Tin nhắn đã lưu nhưng không thể tải lại.');
    }
    $messageQuery->bind_param('ii', $messageId, $ticketId);
    if (!$messageQuery->execute()) {
        $messageQuery->close();
        throw new RuntimeException('Tin nhắn đã lưu nhưng không thể tải lại.');
    }
    $message = $messageQuery->get_result()->fetch_assoc();
    $messageQuery->close();
    if (!$message) {
        throw new RuntimeException('Tin nhắn đã lưu nhưng không thể tải lại.');
    }
    $message['id'] = (int)$message['id'];
    $message['is_auto'] = (bool)$message['is_auto'];
    $message['is_read'] = (bool)$message['is_read'];
    $message['products'] = $products;

    chat_sync_respond([
        'success' => true,
        'message' => $message,
        'messages' => [$message],
        'ticket_status' => $status,
    ], 201);
} catch (Throwable $error) {
    error_log('Chat sync API failure: ' . $error->getMessage());
    chat_sync_fail('Không thể đồng bộ tin nhắn lúc này. Vui lòng thử lại.', 500);
}
