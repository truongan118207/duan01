<?php
function admin_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_without_emoji($value): string
{
    $cleaned = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', (string)$value);
    return $cleaned === null ? (string)$value : trim($cleaned);
}

function admin_money($amount): string
{
    return number_format((float)$amount, 0, ',', '.') . ' ₫';
}

function admin_product_image_src(string $image): string
{
    if (filter_var($image, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($image, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        return $image;
    }
    return str_starts_with($image, '/') ? $image : '../' . ltrim($image, '/');
}

function admin_statuses(): array
{
    return ['Chờ xác nhận', 'Đang xử lý', 'Đang đóng gói', 'Đang giao hàng', 'Hoàn thành', 'Đã hủy'];
}

function admin_status_class(string $status): string
{
    $classes = [
        'Chờ xác nhận' => 'status-waiting',
        'Đang xử lý' => 'status-progress',
        'Đang đóng gói' => 'status-progress',
        'Đang giao hàng' => 'status-progress',
        'Hoàn thành' => 'status-complete',
        'Đã giao thành công' => 'status-complete',
        'Đã hủy' => 'status-cancelled',
        'Đã xử lý' => 'status-complete',
        'Chờ tư vấn' => 'status-waiting',
    ];
    return $classes[$status] ?? 'status-neutral';
}

function admin_csrf_token(): string
{
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf_token'];
}

function admin_verify_csrf(?string $token): bool
{
    return isset($_SESSION['admin_csrf_token']) && is_string($token)
        && hash_equals($_SESSION['admin_csrf_token'], $token);
}

function admin_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

function admin_take_flash(): ?array
{
    if (empty($_SESSION['admin_flash'])) {
        return null;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    return $flash;
}