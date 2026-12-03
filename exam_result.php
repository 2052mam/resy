<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'exams';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$rid = (int)($_GET['id'] ?? 0);
$r = $pdo->prepare("SELECT er.*, e.title FROM exam_results er JOIN exams e ON e.id=er.exam_id WHERE er.id=? AND er.user_id=?");
$r->execute([$rid, $user_id]);
$result = $r->fetch();
if (!$result) { header("Location: exams.php"); exit; }
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>نتیجه آزمون</title>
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
        <div class="page-title">📊 نتیجه آزمون</div>
      </div>
    </header>
    <div class="content">
      <div class="card-soft" style="text-align:center;max-width:480px;margin:0 auto">
        <h2><?= htmlspecialchars($result['title']) ?></h2>
        <div style="font-size:3rem;font-weight:800;color:#3b82f6;margin:20px 0"><?= number_format((float)$result['score'], 1) ?>%</div>
        <p>تعداد پاسخ صحیح: <b style="color:#10b981"><?= (int)$result['correct_count'] ?></b></p>
        <p>تعداد پاسخ غلط: <b style="color:#ef4444"><?= (int)$result['wrong_count'] ?></b></p>
        <p>کل سؤالات: <b><?= (int)$result['total_questions'] ?></b></p>
        <p style="font-size:.85rem;color:#888;margin-top:16px">جزئیات پاسخ‌های اشتباه نمایش داده نمی‌شود.</p>
        <a href="exams.php" class="btn" style="margin-top:20px">بازگشت به لیست آزمون‌ها</a>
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
