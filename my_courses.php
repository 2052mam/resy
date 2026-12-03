<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'my_courses';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$courses = $pdo->prepare("
  SELECT c.*, uc.enrolled_at,
    (SELECT COUNT(*) FROM course_lessons cl WHERE cl.course_id = c.id) as total_lessons,
    (SELECT COUNT(*) FROM lesson_progress lp 
      JOIN course_lessons cl2 ON cl2.id = lp.lesson_id 
      WHERE cl2.course_id = c.id AND lp.user_id = ? AND lp.is_watched = 1) as watched_lessons
  FROM user_courses uc
  JOIN courses c ON c.id = uc.course_id
  WHERE uc.user_id = ?
  ORDER BY uc.enrolled_at DESC
");
$courses->execute([$user_id, $user_id]);
$myCourses = $courses->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>دوره‌های من</title>
<link rel="stylesheet" href="style.css?v=3">
<style>
.course-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px}
.course-card{background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.06)}
.course-banner{height:140px;background:linear-gradient(135deg,#667eea,#764ba2);background-size:cover;background-position:center}
.progress-bar{height:8px;background:#e5e7eb;border-radius:4px;overflow:hidden;margin-top:10px}
.progress-fill{height:100%;background:linear-gradient(90deg,#10b981,#34d399);border-radius:4px}
</style>
</head>
<body>
<div class="app-shell">
  <?php include 'includes/user_sidebar.php'; ?>
  <div class="sidebar-overlay" id="overlay"></div>
  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" id="menuToggle">☰</button>
        <div class="page-title">📚 دوره‌های من<small>دوره‌هایی که ثبت‌نام کرده‌اید</small></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <?php if (empty($myCourses)): ?>
        <div class="card-soft"><p>هنوز در هیچ دوره‌ای ثبت‌نام نکرده‌اید.</p><a href="courses.php" class="btn">مشاهده دوره‌ها</a></div>
      <?php else: ?>
        <div class="course-grid">
          <?php foreach ($myCourses as $c):
            $total = max(1, (int)$c['total_lessons']);
            $watched = (int)$c['watched_lessons'];
            $pct = round(($watched / $total) * 100);
          ?>
          <div class="course-card">
            <div class="course-banner" style="<?= $c['banner'] ? "background-image:url('".htmlspecialchars($c['banner'])."')" : '' ?>"></div>
            <div style="padding:16px">
              <h3 style="margin:0 0 8px"><?= htmlspecialchars($c['title']) ?></h3>
              <p style="font-size:.85rem;color:#666"><?= $watched ?> از <?= $total ?> جلسه دیده شده</p>
              <div class="progress-bar"><div class="progress-fill" style="width:<?= $pct ?>%"></div></div>
              <a href="course_player.php?id=<?= (int)$c['id'] ?>" class="btn btn-block" style="margin-top:14px">ورود به جلسات</a>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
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
