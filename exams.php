<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'exams';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$exams = $pdo->query("SELECT e.*, (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id=e.id) as qcount
  FROM exams e WHERE e.is_active=1 ORDER BY e.id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>آزمون آنلاین</title>
<link rel="stylesheet" href="style.css?v=3">
<style>
.exam-card{background:#fff;border-radius:14px;padding:20px;margin-bottom:14px;box-shadow:0 2px 12px rgba(0,0,0,.06);border:1px solid #e5e7eb;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
.exam-card h3{margin:0 0 6px}
.exam-meta{font-size:.85rem;color:#666;display:flex;gap:12px;flex-wrap:wrap}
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
        <div class="page-title">📝 آزمون آنلاین<small>لیست آزمون‌های فعال</small></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <?php if (empty($exams)): ?>
        <div class="card-soft"><p>در حال حاضر آزمونی فعال نیست.</p></div>
      <?php else: foreach ($exams as $e): ?>
        <div class="exam-card">
          <div>
            <h3><?= htmlspecialchars($e['title']) ?></h3>
            <div class="exam-meta">
              <span>⏱ <?= (int)$e['duration_minutes'] ?> دقیقه</span>
              <span>❓ <?= (int)$e['qcount'] ?> سؤال</span>
            </div>
          </div>
          <a href="exam_detail.php?id=<?= (int)$e['id'] ?>" class="btn">مشاهده و شروع</a>
        </div>
      <?php endforeach; endif; ?>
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
