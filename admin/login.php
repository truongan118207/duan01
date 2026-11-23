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
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-card { background: #fff; width: 100%; max-width: 400px; padding: 35px 30px; border-radius: 12px; box-shadow: 0 15px 35px rgba(0,0,0,0.2); }
        .login-header { text-align: center; margin-bottom: 25px; }
        .login-header h2 { font-size: 24px; color: #1e3c72; margin-bottom: 6px; }
        .login-header p { font-size: 13px; color: #666; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; color: #333; }
        .form-group input { width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 14px; transition: border-color .2s; }
        .form-group input:focus { outline: none; border-color: #1e3c72; }
        .btn-submit { width: 100%; padding: 12px; background: #1e3c72; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: 600; cursor: pointer; transition: background .2s; }
        .btn-submit:hover { background: #2a5298; }
        .alert-error { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 6px; font-size: 13px; margin-bottom: 18px; text-align: center; }
        .demo-box { margin-top: 20px; padding: 12px; background: #e8f4fd; border-radius: 6px; font-size: 12px; color: #0c5460; line-height: 1.5; }
        .back-link { text-align: center; margin-top: 18px; }
        .back-link a { color: #1e3c72; text-decoration: none; font-size: 13px; font-weight: 500; }
        .back-link a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <h2>🔐 Quản Trị Hệ Thống</h2>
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
        💡 <b>Tài khoản mẫu:</b> <code>admin</code> | <b>Mật khẩu:</b> <code>123456</code>
    </div>

    <div class="back-link">
        <a href="../index.php">← Quay lại cửa hàng</a>
    </div>
</div>

</body>
</html>