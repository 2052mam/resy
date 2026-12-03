<?php
require 'config.php';
if (isset($_SESSION['admin_logged_in'])) { header("Location: admin_dashboard.php"); exit; }
$msg = '';
$admin_user = 'mm';
$admin_pass = '00';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];
    if ($username === $admin_user && $password === $admin_pass) {
        $_SESSION['admin_logged_in'] = true;
        header("Location: admin_dashboard.php");
        exit;
    } else {
        $msg = "<div class='msg error'>اطلاعات ورود مدیریت اشتباه است!</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ورود مدیریت</title>
<link rel="stylesheet" href="style.css?v=2">
</head>
<body class="auth-body">
  <div class="bg-decor"><span></span><span></span><span></span></div>
  <div class="auth-wrapper">
    <div class="auth-visual auth-visual-admin">
      <div class="auth-visual-content">
        <div class="auth-logo">🛡️</div>
        <h2>پورتال مدیریت</h2>
        <p>مدیریت رزروها، کارآموزان، اطلاعیه‌ها و تنظیمات کلی سیستم آموزشگاه از همین‌جا.</p>
      </div>
    </div>
    <div class="auth-form-side">
      <div class="auth-card">
        <h1 class="auth-title">ورود مدیریت</h1>
        <p class="auth-subtitle">لطفاً اطلاعات ادمین را وارد کنید</p>
        <?= $msg ?>
        <form method="POST" class="auth-form">
          <div class="input-group">
            <label>نام کاربری ادمین</label>
            <input type="text" name="username" required>
          </div>
          <div class="input-group">
            <label>رمز عبور ادمین</label>
            <input type="password" name="password" required>
          </div>
          <button type="submit" class="btn btn-danger btn-block">ورود به پنل</button>
        </form>
        <div class="auth-links">
          <a href="login.php">بازگشت به بخش کاربران</a>
        </div>
      </div>
    </div>
  </div>
</body>
</html>