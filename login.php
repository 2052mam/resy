<?php
require 'config.php';
if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit; }
$msg = '';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $mobile = trim($_POST['mobile']);
    $national_id = trim($_POST['national_id']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE mobile = ? AND national_id = ?");
    $stmt->execute([$mobile, $national_id]);
    $user = $stmt->fetch();
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        issue_remember_token($pdo, 'user', $user['id']);
        header("Location: dashboard.php");
        exit;
    } else {
        $msg = "<div class='msg error'>شماره همراه یا کد ملی اشتباه است!</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ورود کاربر</title>
<link rel="stylesheet" href="style.css?v=2">
</head>
<body class="auth-body">
  <div class="bg-decor"><span></span><span></span><span></span></div>
  <div class="auth-wrapper">
    <div class="auth-visual">
      <div class="auth-visual-content">
        <div class="auth-logo">🎓</div>
        <h2>به آموزشگاه خوش آمدید</h2>
        <p>رزرو کلاس، پیگیری حضور و غیاب و وضعیت مالی خودتان را به سادگی از طریق داشبورد شخصی مدیریت کنید.</p>
      </div>
    </div>
    <div class="auth-form-side">
      <div class="auth-card">
        <h1 class="auth-title">ورود به حساب کاربری</h1>
        <p class="auth-subtitle">اطلاعات خود را وارد کنید تا به داشبورد بروید</p>
        <?= $msg ?>
        <form method="POST" class="auth-form">
          <div class="input-group">
            <label>شماره همراه</label>
            <input type="text" name="mobile" inputmode="numeric" placeholder="09xxxxxxxxx" required>
          </div>
          <div class="input-group">
            <label>کد ملی (به عنوان رمز عبور)</label>
            <input type="password" name="national_id" placeholder="کد ملی خود را وارد کنید" required>
          </div>
          <button type="submit" class="btn btn-block">ورود به داشبورد</button>
        </form>
        <div class="auth-links">
          <a href="register.php">ثبت‌نام کاربر جدید</a>
          <a href="admin_login.php" class="link-muted">ورود مدیریت</a>
        </div>
      </div>
    </div>
  </div>
</body>
</html>