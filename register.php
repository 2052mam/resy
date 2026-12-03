<?php
require 'config.php';
$msg = '';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = trim($_POST['full_name']);
    $mobile = trim($_POST['mobile']);
    $national_id = trim($_POST['national_id']);
    if (!empty($full_name) && !empty($mobile) && !empty($national_id)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO users (full_name, mobile, national_id) VALUES (?, ?, ?)");
            $stmt->execute([$full_name, $mobile, $national_id]);
            $msg = "<div class='msg success'>ثبت‌نام با موفقیت انجام شد. <a href='login.php'>ورود</a></div>";
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $msg = "<div class='msg error'>این شماره همراه یا کد ملی قبلاً ثبت شده است!</div>";
            } else {
                $msg = "<div class='msg error'>خطایی رخ داد: " . $e->getMessage() . "</div>";
            }
        }
    } else {
        $msg = "<div class='msg error'>لطفاً تمام فیلدها را پر کنید.</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ثبت نام کاربر</title>
<link rel="stylesheet" href="style.css?v=2">
</head>
<body class="auth-body">
  <div class="bg-decor"><span></span><span></span><span></span></div>
  <div class="auth-wrapper">
    <div class="auth-visual">
      <div class="auth-visual-content">
        <div class="auth-logo">📝</div>
        <h2>عضویت در سیستم</h2>
        <p>با تکمیل فرم روبرو، حساب کاربری خود را بسازید و از امکانات رزرو آنلاین کلاس استفاده کنید.</p>
      </div>
    </div>
    <div class="auth-form-side">
      <div class="auth-card">
        <h1 class="auth-title">ایجاد حساب کاربری</h1>
        <p class="auth-subtitle">اطلاعات زیر را با دقت وارد کنید</p>
        <?= $msg ?>
        <form method="POST" class="auth-form">
          <div class="input-group">
            <label>نام و نام خانوادگی</label>
            <input type="text" name="full_name" placeholder="مثال: علی محمدی" required>
          </div>
          <div class="input-group">
            <label>شماره همراه</label>
            <input type="text" name="mobile" placeholder="مثال: 09123456789" maxlength="11" inputmode="numeric" required>
          </div>
          <div class="input-group">
            <label>کد ملی</label>
            <input type="text" name="national_id" placeholder="کد ملی 10 رقمی" maxlength="10" inputmode="numeric" required>
          </div>
          <button type="submit" class="btn btn-block">ثبت‌نام</button>
        </form>
        <div class="auth-links">
          <a href="login.php">قبلاً ثبت‌نام کرده‌اید؟ وارد شوید</a>
        </div>
      </div>
    </div>
  </div>
</body>
</html>