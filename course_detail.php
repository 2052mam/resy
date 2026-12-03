<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'courses';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$is_blocked = ($user['status'] == 'blocked');

$courseId = (int)($_GET['id'] ?? 0);
$c = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND is_active = 1");
$c->execute([$courseId]);
$course = $c->fetch();
if (!$course) { header("Location: courses.php"); exit; }

$msg = '';
if (isset($_POST['enroll_course']) && !$is_blocked) {
    if ($course['course_type'] === 'locked') {
        $msg = "<div class='msg error'>این دوره قفل است.</div>";
    } elseif ($course['course_type'] === 'paid' && (int)$course['price'] > 0) {
        $chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id=? AND course_id=?");
        $chk->execute([$user_id, $courseId]);
        if ($chk->rowCount() > 0) {
            header("Location: my_courses.php"); exit;
        }
        $msg = "<div class='msg error'>برای خرید این دوره با پشتیبانی تماس بگیرید یا از بخش مالی اقدام کنید. پس از تأیید ادمین دسترسی باز می‌شود.</div>";
    } else {
        $chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id=? AND course_id=?");
        $chk->execute([$user_id, $courseId]);
        if ($chk->rowCount() == 0) {
            $pdo->prepare("INSERT INTO user_courses (user_id, course_id) VALUES (?,?)")->execute([$user_id, $courseId]);
        }
        header("Location: my_courses.php"); exit;
    }
}

$isEnrolled = false;
$chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id=? AND course_id=?");
$chk->execute([$user_id, $courseId]);
$isEnrolled = $chk->rowCount() > 0;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($course['title']) ?></title>
<link rel="stylesheet" href="style.css?v=3">
</head>
<body>
<div class="app-shell">
  <?php include 'includes/user_sidebar.php'; ?>
  <div class="sidebar-overlay" id="overlay"></div>
  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" id="menuToggle">☰</button>
        <div class="page-title">📖 جزئیات دوره</div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <?= $msg ?>
      <div class="card-soft" style="padding:0;overflow:hidden">
        <div style="height:220px;background:linear-gradient(135deg,#667eea,#764ba2);background-size:cover;background-position:center;<?= $course['banner'] ? "background-image:url('".htmlspecialchars($course['banner'])."')" : '' ?>"></div>
        <div style="padding:24px">
          <h2 style="margin:0 0 12px"><?= htmlspecialchars($course['title']) ?></h2>
          <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px;font-size:.9rem">
            <span style="background:#f0f2f5;padding:6px 12px;border-radius:20px">📚 <?= (int)$course['sessions_count'] ?> جلسه</span>
            <span style="background:#f0f2f5;padding:6px 12px;border-radius:20px">⏱ <?= htmlspecialchars($course['total_duration']?:'-') ?></span>
            <?php if ($course['course_type']==='free'): ?>
              <span style="background:#d1fae5;color:#065f46;padding:6px 12px;border-radius:20px;font-weight:600">رایگان</span>
            <?php elseif ($course['course_type']==='paid'): ?>
              <span style="background:#fef3c7;color:#92400e;padding:6px 12px;border-radius:20px;font-weight:600"><?= number_format((int)$course['price']) ?> تومان</span>
            <?php else: ?>
              <span style="background:#fee2e2;color:#991b1b;padding:6px 12px;border-radius:20px;font-weight:600">قفل</span>
            <?php endif; ?>
          </div>
          <div style="line-height:1.8;color:#333;white-space:pre-wrap"><?= nl2br(htmlspecialchars($course['full_desc'] ?: $course['short_desc'] ?: '')) ?></div>
          <div style="margin-top:24px">
            <?php if ($isEnrolled): ?>
              <a href="course_player.php?id=<?= (int)$courseId ?>" class="btn btn-success">رفتن به جلسات دوره</a>
            <?php elseif ($course['course_type'] !== 'locked' && !$is_blocked): ?>
              <form method="POST" style="display:inline">
                <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
                <button type="submit" name="enroll_course" class="btn">اضافه کردن به دوره‌های من</button>
              </form>
            <?php elseif ($course['course_type'] === 'locked'): ?>
              <button class="btn" disabled style="opacity:.6">این دوره قفل است</button>
            <?php endif; ?>
            <a href="courses.php" class="btn" style="background:#6b7280;margin-right:8px">بازگشت</a>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>
<script>
const menuToggle=document.getElementById('menuToggle'),sidebar=document.getElementById('sidebar'),overlay=document.getElementById('overlay');
menuToggle?.addEventListener('click',()=>{sidebar.classList.toggle('open');overlay.classList.toggle('show')});
overlay?.addEventListener('click',()=>{sidebar.classList.remove('open');overlay.classList.remove('show')});
</script>
</body>
</html>
