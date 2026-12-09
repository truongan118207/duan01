<?php
require_once __DIR__ . '/functions.php';
$page_title = $page_title ?? 'Quản trị';
$flashMessage = admin_take_flash();
$adminCssPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'admin.css';
$adminCssVersion = filemtime($adminCssPath);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= admin_e($page_title) ?> | Shop Admin</title>
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $adminCssVersion ?>">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body class="<?= admin_e($adminBodyClass ?? '') ?>">
<header class="admin-topbar">
    <div class="topbar-title"><?= admin_e($page_title) ?></div>
    <div class="topbar-user"><span class="user-avatar"><?= admin_e(strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1))) ?></span><span><?= admin_e($_SESSION['admin_username'] ?? 'Quản trị viên') ?></span></div>
</header>
<?php if ($flashMessage): ?>
    <div class="flash-message <?= admin_e($flashMessage['type']) ?>" role="status"><?= admin_e($flashMessage['message']) ?></div>
<?php endif; ?>