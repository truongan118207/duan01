<?php
require_once '../config.php';

if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: index.php');
    exit;
}

$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === 'admin' && $password === '123456') {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $username;
        header('Location: index.php');
        exit;
    } else {
        $error = "Tài khoản hoặc mật khẩu không chính xác!";
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng Nhập Quản Trị - Shop Thời Trang</title>
    <style>
        :root { --page:#F8FAFC; --surface:#FFFFFF; --border:#E2E8F0; --text:#0F172A; --muted:#64748B; --accent:#4F46E5; }
        * { box-sizing: border-box; font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        body { margin:0; background:var(--page); color:var(--text); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .login-card { background:var(--surface); width:100%; max-width:400px; padding:32px; border:1px solid var(--border); border-radius:8px; }
        .login-header { text-align: center; margin-bottom: 25px; }
        .login-header h2 { font-size:22px; color:var(--text); margin-bottom:6px; }
        .login-header p { font-size:13px; color:var(--muted); }
        .form-group { margin-bottom: 18px; }
        .form-group label { display:block; font-weight:600; font-size:13px; margin-bottom:6px; color:#334155; }
        .form-group input { width:100%; padding:11px; border:1px solid var(--border); border-radius:6px; font-size:14px; }
        .form-group input:focus { outline:none; border-color:var(--accent); }
        .btn-submit { width:100%; padding:12px; background:var(--accent); color:#fff; border:1px solid var(--accent); border-radius:6px; font-size:14px; font-weight:600; cursor:pointer; }
        .btn-submit:hover { background:#4338CA; }
        .alert-error { background:#FEF2F2; color:#DC2626; padding:10px; border-radius:6px; font-size:13px; margin-bottom:18px; text-align:center; }
        .demo-box { margin-top:20px; padding:12px; background:#F8FAFC; border:1px solid var(--border); border-radius:6px; font-size:12px; color:#475569; line-height:1.5; }
        .back-link { text-align: center; margin-top: 18px; }
        .back-link a { color:var(--accent); text-decoration:none; font-size:13px; font-weight:500; }
        .back-link a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <h2>Quản trị hệ thống</h2>
        <p>Đăng nhập để quản lý đơn hàng & sản phẩm</p>
    </div>

    <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label>Tên đăng nhập:</label>
            <input type="text" name="username" value="admin" required placeholder="Nhập tài khoản admin">
        </div>
        <div class="form-group">
            <label>Mật khẩu:</label>
            <input type="password" name="password" value="123456" required placeholder="Nhập mật khẩu">
        </div>
        <button type="submit" class="btn-submit">Đăng Nhập</button>
    </form>

    <div class="demo-box">
        <b>Tài khoản thử nghiệm:</b> <code>admin</code> | <b>Mật khẩu:</b> <code>123456</code>
    </div>

    <div class="back-link">
        <a href="../index.php">← Quay lại cửa hàng</a>
    </div>
</div>

</body>
</html>