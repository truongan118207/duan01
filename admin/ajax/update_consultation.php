<?php
require_once '../../config/db.php';
require_once '../auth.php';
require_once '../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

function consultation_json_error(string $message, int $statusCode): void
{
    http_response_code($statusCode);
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    consultation_json_error('Phương thức không được hỗ trợ.', 405);
}
if (!admin_verify_csrf($_POST['csrf_token'] ?? null)) {
    consultation_json_error('Phiên làm việc hết hạn. Tải lại trang và thử lại.', 403);
}
$id = filter_input(INPUT_POST, 'consultation_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? 'update';
$reply = trim($_POST['reply_message'] ?? '');
$stmt = null;
if (!$id || $id < 1) {
    consultation_json_error('Thông tin cập nhật không hợp lệ.', 400);
}

if ($action === 'save_reply') {
    if ($reply === '' || mb_strlen($reply) > 5000) {
        consultation_json_error('Nội dung trả lời không hợp lệ hoặc vượt quá 5.000 ký tự.', 400);
    }
    $stmt = $conn->prepare('UPDATE consultations SET reply_message = ?, reply_updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    if (!$stmt) {
        consultation_json_error('Không thể chuẩn bị lưu câu trả lời.', 500);
    }
    $stmt->bind_param('si', $reply, $id);
} elseif ($action === 'update') {
    $status = trim($_POST['status'] ?? '');
    $note = trim($_POST['admin_note'] ?? '');
    $statusMap = [
        'Chờ tư vấn' => 'pending',
        'Đã xử lý' => 'closed',
    ];
    $status = $statusMap[$status] ?? $status;
    if (!in_array($status, ['pending', 'active', 'closed'], true) || mb_strlen($note) > 5000) {
        consultation_json_error('Thông tin cập nhật không hợp lệ.', 400);
    }
    $stmt = $conn->prepare('UPDATE consultations SET status = ?, admin_note = ? WHERE id = ?');
    if (!$stmt) {
        consultation_json_error('Không thể chuẩn bị cập nhật yêu cầu tư vấn.', 500);
    }
    $stmt->bind_param('ssi', $status, $note, $id);
} else {
    consultation_json_error('Thao tác không hợp lệ.', 400);
}

if (!$stmt->execute()) {
    consultation_json_error('Không thể lưu thay đổi yêu cầu tư vấn.', 500);
}
if ($stmt->affected_rows === 0) {
    $exists = $conn->prepare('SELECT id FROM consultations WHERE id = ?');
    $exists->bind_param('i', $id);
    $exists->execute();
    if (!$exists->get_result()->num_rows) {
        consultation_json_error('Không tìm thấy yêu cầu tư vấn.', 404);
    }
}
echo json_encode(['success' => true, 'consultation_id' => $id, 'action' => $action], JSON_UNESCAPED_UNICODE);
