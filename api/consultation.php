<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

function consultation_api_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function consultation_api_error(string $message, int $statusCode): void
{
    consultation_api_response(['success' => false, 'message' => $message], $statusCode);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    consultation_api_error('Phương thức không được hỗ trợ.', 405);
}

$action = trim($_POST['action'] ?? '');

if ($action === 'submit') {
    $name = trim($_POST['fullname'] ?? '');
    $phone = preg_replace('/\s+/', '', trim($_POST['phone'] ?? ''));
    $height = trim($_POST['height'] ?? '');
    $weight = trim($_POST['weight'] ?? '');
    $style = trim($_POST['style_tag'] ?? '');
    $budget = trim($_POST['budget_range'] ?? '');
    $color = trim($_POST['color'] ?? '');
    $productName = trim($_POST['product_name'] ?? '');
    $notes = trim($_POST['message'] ?? '');

    $lengths = [
        'name' => mb_strlen($name),
        'phone' => mb_strlen($phone),
        'height' => mb_strlen($height),
        'weight' => mb_strlen($weight),
        'style' => mb_strlen($style),
        'budget' => mb_strlen($budget),
        'color' => mb_strlen($color),
        'product' => mb_strlen($productName),
        'notes' => mb_strlen($notes),
    ];
    if ($name === '' || $phone === '' || $lengths['name'] > 100 || $lengths['phone'] > 20
        || $lengths['height'] > 50 || $lengths['weight'] > 50 || $lengths['style'] > 100
        || $lengths['budget'] > 100 || $lengths['color'] > 100 || $lengths['product'] > 255
        || $lengths['notes'] > 2000) {
        consultation_api_error('Vui lòng kiểm tra các trường bắt buộc và giới hạn độ dài nội dung.', 422);
    }

    $code = 'TV-' . strtoupper(bin2hex(random_bytes(5)));
    $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    $userId = $userId && $userId > 0 ? $userId : null;
    $status = 'pending';
    $summary = [
        'Yêu cầu tư vấn mới',
        'Họ tên: ' . $name,
        'SĐT/Zalo: ' . $phone,
        'Chiều cao: ' . ($height !== '' ? $height : 'Chưa cung cấp'),
        'Cân nặng: ' . ($weight !== '' ? $weight : 'Chưa cung cấp'),
        'Phong cách: ' . ($style !== '' ? $style : 'Chưa chọn'),
        'Ngân sách: ' . ($budget !== '' ? $budget : 'Chưa chọn'),
    ];
    if ($color !== '') {
        $summary[] = 'Màu sắc quan tâm: ' . $color;
    }
    if ($productName !== '') {
        $summary[] = 'Sản phẩm quan tâm: ' . $productName;
    }
    if ($notes !== '') {
        $summary[] = 'Ghi chú: ' . $notes;
    }
    $customerMessage = implode("\n", $summary);
    $autoReply = 'Shop đã nhận được yêu cầu tư vấn của bạn. Bạn có thể tiếp tục xem mẫu trên website; chủ shop sẽ kiểm tra size và phản hồi trực tiếp tại khung chat này trong ít phút.';

    if (!$conn->begin_transaction()) {
        error_log('Consultation submit transaction failed: ' . $conn->error);
        consultation_api_error('Chưa thể tạo yêu cầu tư vấn. Vui lòng thử lại.', 500);
    }

    $consultationStmt = $conn->prepare(
        "INSERT INTO consultations
            (code, user_id, fullname, phone, customer_name, guest_contact, height, weight, color, product_name, message, style_tag, budget_range, status, last_customer_ping)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
    );
    if (!$consultationStmt) {
        $conn->rollback();
        error_log('Consultation submit prepare failed: ' . $conn->error);
        consultation_api_error('Chưa thể tạo yêu cầu tư vấn. Vui lòng thử lại.', 500);
    }
    $consultationStmt->bind_param(
        'sissssssssssss',
        $code,
        $userId,
        $name,
        $phone,
        $name,
        $phone,
        $height,
        $weight,
        $color,
        $productName,
        $notes,
        $style,
        $budget,
        $status
    );
    if (!$consultationStmt->execute()) {
        $error = $consultationStmt->error;
        $consultationStmt->close();
        $conn->rollback();
        error_log('Consultation insert failed: ' . $error);
        consultation_api_error('Chưa thể lưu yêu cầu tư vấn. Vui lòng thử lại.', 500);
    }
    $consultationId = (int)$consultationStmt->insert_id;
    $consultationStmt->close();

    $messageStmt = $conn->prepare(
        'INSERT INTO consultation_messages (consultation_id, sender_type, message_text, is_auto) VALUES (?, ?, ?, ?)'
    );
    if (!$messageStmt) {
        $conn->rollback();
        error_log('Consultation initial messages prepare failed: ' . $conn->error);
        consultation_api_error('Chưa thể khởi tạo khung chat. Vui lòng thử lại.', 500);
    }
    $sender = 'customer';
    $isAuto = 0;
    $messageStmt->bind_param('issi', $consultationId, $sender, $customerMessage, $isAuto);
    if (!$messageStmt->execute()) {
        $error = $messageStmt->error;
        $messageStmt->close();
        $conn->rollback();
        error_log('Consultation initial customer message failed: ' . $error);
        consultation_api_error('Chưa thể khởi tạo khung chat. Vui lòng thử lại.', 500);
    }

    $sender = 'shop';
    $isAuto = 1;
    $messageStmt->bind_param('issi', $consultationId, $sender, $autoReply, $isAuto);
    if (!$messageStmt->execute()) {
        $error = $messageStmt->error;
        $messageStmt->close();
        $conn->rollback();
        error_log('Consultation auto-reply insert failed: ' . $error);
        consultation_api_error('Chưa thể gửi xác nhận tự động. Vui lòng thử lại.', 500);
    }
    $lastMessageId = (int)$messageStmt->insert_id;
    $messageStmt->close();

    if (!$conn->commit()) {
        $conn->rollback();
        error_log('Consultation submit commit failed: ' . $conn->error);
        consultation_api_error('Chưa thể hoàn tất yêu cầu tư vấn. Vui lòng thử lại.', 500);
    }

    $_SESSION['consultation_code'] = $code;
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') === false) {
        header('Location: ../consult.php?tu-van=' . rawurlencode($code), true, 303);
        exit;
    }
    consultation_api_response([
        'success' => true,
        'code' => $code,
        'status' => $status,
        'last_message_id' => $lastMessageId,
        'message' => 'Đã gửi yêu cầu tư vấn và mở phiên chat với shop.',
    ], 201);
}

$code = strtoupper(trim($_POST['code'] ?? ''));
if (!preg_match('/^TV-[A-Z0-9]{4,16}$/', $code)) {
    consultation_api_error('Mã tư vấn không hợp lệ.', 400);
}

$consultationStmt = $conn->prepare(
    'SELECT id, code, status, last_admin_ping FROM consultations WHERE code = ? LIMIT 1'
);
if (!$consultationStmt) {
    error_log('Consultation lookup prepare failed: ' . $conn->error);
    consultation_api_error('Không thể tải phiên tư vấn lúc này.', 500);
}
$consultationStmt->bind_param('s', $code);
if (!$consultationStmt->execute()) {
    error_log('Consultation lookup failed: ' . $consultationStmt->error);
    $consultationStmt->close();
    consultation_api_error('Không thể tải phiên tư vấn lúc này.', 500);
}
$consultation = $consultationStmt->get_result()->fetch_assoc();
$consultationStmt->close();
if (!$consultation) {
    consultation_api_error('Không tìm thấy phiên tư vấn này.', 404);
}
$consultationId = (int)$consultation['id'];

if ($action === 'poll') {
    $afterId = filter_var($_POST['after_id'] ?? '0', FILTER_VALIDATE_INT);
    if ($afterId === false || $afterId < 0) {
        consultation_api_error('Mốc tin nhắn không hợp lệ.', 400);
    }
    $isOpen = ($_POST['is_open'] ?? '0') === '1';

    $pingStmt = $conn->prepare('UPDATE consultations SET last_customer_ping = NOW() WHERE id = ?');
    if (!$pingStmt) {
        error_log('Consultation ping prepare failed: ' . $conn->error);
        consultation_api_error('Không thể cập nhật trạng thái trực tuyến.', 500);
    }
    $pingStmt->bind_param('i', $consultationId);
    if (!$pingStmt->execute()) {
        error_log('Consultation customer ping failed: ' . $pingStmt->error);
        $pingStmt->close();
        consultation_api_error('Không thể cập nhật trạng thái trực tuyến.', 500);
    }
    $pingStmt->close();

    $messagesStmt = $conn->prepare(
        'SELECT m.id, m.sender_type, m.message_text, m.is_auto, m.is_read, m.created_at,
                cp.product_id, cp.suggested_size, p.name AS product_name, p.price, p.image, p.stock, p.sizes, p.colors
         FROM consultation_messages m
         LEFT JOIN consultation_products cp ON cp.message_id = m.id
         LEFT JOIN products p ON p.id = cp.product_id
         WHERE m.consultation_id = ? AND m.id > ?
         ORDER BY m.id ASC
         LIMIT 300'
    );
    if (!$messagesStmt) {
        error_log('Consultation messages prepare failed: ' . $conn->error);
        consultation_api_error('Không thể tải tin nhắn lúc này.', 500);
    }
    $messagesStmt->bind_param('ii', $consultationId, $afterId);
    if (!$messagesStmt->execute()) {
        error_log('Consultation messages query failed: ' . $messagesStmt->error);
        $messagesStmt->close();
        consultation_api_error('Không thể tải tin nhắn lúc này.', 500);
    }
    $messagesResult = $messagesStmt->get_result();
    $messages = [];
    $messageIndexes = [];
    while ($row = $messagesResult->fetch_assoc()) {
        $messageId = (int)$row['id'];
        if (!isset($messageIndexes[$messageId])) {
            $messageIndexes[$messageId] = count($messages);
            $messages[] = [
                'id' => $messageId,
                'sender_type' => $row['sender_type'],
                'message_text' => $row['message_text'],
                'is_auto' => (bool)$row['is_auto'],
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
                'sizes' => $row['sizes'],
                'colors' => $row['colors'],
                'suggested_size' => $row['suggested_size'],
            ];
        }
    }
    $messagesStmt->close();

    if ($isOpen) {
        $readStmt = $conn->prepare(
            "UPDATE consultation_messages SET is_read = 1
             WHERE consultation_id = ? AND sender_type = 'shop' AND is_read = 0"
        );
        if (!$readStmt) {
            error_log('Consultation read state prepare failed: ' . $conn->error);
            consultation_api_error('Không thể cập nhật trạng thái tin nhắn.', 500);
        }
        $readStmt->bind_param('i', $consultationId);
        if (!$readStmt->execute()) {
            error_log('Consultation read state update failed: ' . $readStmt->error);
            $readStmt->close();
            consultation_api_error('Không thể cập nhật trạng thái tin nhắn.', 500);
        }
        $readStmt->close();
    }

    $unreadStmt = $conn->prepare(
        "SELECT COUNT(*) AS unread_count FROM consultation_messages
         WHERE consultation_id = ? AND sender_type = 'shop' AND is_read = 0"
    );
    if (!$unreadStmt) {
        error_log('Consultation unread count prepare failed: ' . $conn->error);
        consultation_api_error('Không thể đọc số tin nhắn mới.', 500);
    }
    $unreadStmt->bind_param('i', $consultationId);
    if (!$unreadStmt->execute()) {
        error_log('Consultation unread count query failed: ' . $unreadStmt->error);
        $unreadStmt->close();
        consultation_api_error('Không thể đọc số tin nhắn mới.', 500);
    }
    $unreadCount = (int)$unreadStmt->get_result()->fetch_assoc()['unread_count'];
    $unreadStmt->close();

    $lastAdminPing = $consultation['last_admin_ping'];
    $adminTimestamp = $lastAdminPing ? strtotime($lastAdminPing) : false;
    consultation_api_response([
        'success' => true,
        'code' => $consultation['code'],
        'status' => $consultation['status'],
        'shop_online' => $adminTimestamp !== false && $adminTimestamp >= time() - 90,
        'last_admin_ping' => $lastAdminPing,
        'unread_count' => $unreadCount,
        'messages' => $messages,
    ]);
}

if ($action === 'send') {
    $messageText = trim($_POST['message'] ?? '');
    if ($messageText === '' || mb_strlen($messageText) > 2000) {
        consultation_api_error('Tin nhắn phải có từ 1 đến 2.000 ký tự.', 422);
    }
    if ($consultation['status'] === 'closed') {
        consultation_api_error('Phiên tư vấn đã đóng. Hãy gửi yêu cầu mới để tiếp tục.', 409);
    }
    if (!$conn->begin_transaction()) {
        error_log('Consultation message transaction failed: ' . $conn->error);
        consultation_api_error('Chưa thể gửi tin nhắn. Vui lòng thử lại.', 500);
    }
    $sender = 'customer';
    $messageStmt = $conn->prepare(
        'INSERT INTO consultation_messages (consultation_id, sender_type, message_text) VALUES (?, ?, ?)'
    );
    if (!$messageStmt) {
        $conn->rollback();
        error_log('Consultation customer message prepare failed: ' . $conn->error);
        consultation_api_error('Chưa thể gửi tin nhắn. Vui lòng thử lại.', 500);
    }
    $messageStmt->bind_param('iss', $consultationId, $sender, $messageText);
    if (!$messageStmt->execute()) {
        $error = $messageStmt->error;
        $messageStmt->close();
        $conn->rollback();
        error_log('Consultation customer message insert failed: ' . $error);
        consultation_api_error('Chưa thể gửi tin nhắn. Vui lòng thử lại.', 500);
    }
    $messageId = (int)$messageStmt->insert_id;
    $messageStmt->close();

    $updateStmt = $conn->prepare(
        "UPDATE consultations SET status = 'active', last_customer_ping = NOW(), updated_at = NOW() WHERE id = ?"
    );
    if (!$updateStmt) {
        $conn->rollback();
        error_log('Consultation customer ping prepare failed: ' . $conn->error);
        consultation_api_error('Chưa thể cập nhật phiên tư vấn. Vui lòng thử lại.', 500);
    }
    $updateStmt->bind_param('i', $consultationId);
    if (!$updateStmt->execute()) {
        $error = $updateStmt->error;
        $updateStmt->close();
        $conn->rollback();
        error_log('Consultation customer ping update failed: ' . $error);
        consultation_api_error('Chưa thể cập nhật phiên tư vấn. Vui lòng thử lại.', 500);
    }
    $updateStmt->close();

    if (!$conn->commit()) {
        $conn->rollback();
        error_log('Consultation message commit failed: ' . $conn->error);
        consultation_api_error('Chưa thể hoàn tất gửi tin nhắn. Vui lòng thử lại.', 500);
    }
    consultation_api_response([
        'success' => true,
        'message' => [
            'id' => $messageId,
            'sender_type' => 'customer',
            'message_text' => $messageText,
            'is_auto' => false,
            'created_at' => date('Y-m-d H:i:s'),
            'products' => [],
        ],
    ], 201);
}

consultation_api_error('Thao tác không hợp lệ.', 400);
