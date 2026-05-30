<?php
session_start();

require_once __DIR__ . '/auth.php';

if ($auth->check()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($auth->login($username, $password)) {
        header('Location: index.php');
        exit;
    } else {
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ورود مدیر — ربات بله</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>
    <div class="login-container">
        <div class="login-box">
            <h2>ورود به پنل مدیریت</h2>
            <p style="text-align: center; color: var(--text-muted); font-size: 0.875rem; margin: -12px 0 24px;">
                ربات پیام‌رسان بله
            </p>
            <?php if (!empty($error)): ?>
                <div class="error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <div class="form-group">
                    <input type="text" name="username" placeholder="نام کاربری" required autocomplete="username">
                </div>
                <div class="form-group">
                    <input type="password" name="password" placeholder="رمز عبور" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary">ورود</button>
            </form>
        </div>
    </div>
</body>

</html>
