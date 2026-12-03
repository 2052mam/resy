<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'exams';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$examId = (int)($_GET['id'] ?? 0);
$e = $pdo->prepare("SELECT * FROM exams WHERE id=? AND is_active=1");
$e->execute([$examId]);
$exam = $e->fetch();
if (!$exam) { header("Location: exams.php"); exit; }

$qcount = (int)$pdo->prepare("SELECT COUNT(*) FROM exam_questions WHERE exam_id=?")->execute([$examId]) || 0;
$qc = $pdo->prepare("SELECT COUNT(*) FROM exam_questions WHERE exam_id=?");
$qc->execute([$examId]);
$qcount = (int)$qc->fetchColumn();

// top 10
$top = $pdo->prepare("SELECT er.score, er.correct_count, er.total_questions, u.full_name
  FROM exam_results er JOIN users u ON u.id=er.user_id
  WHERE er.exam_id=? AND er.finished_at IS NOT NULL
  ORDER BY er.score DESC, er.finished_at ASC LIMIT 10");
$top->execute([$examId]);
$topList = $top->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($exam['title']) ?></title>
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
        <div class="page-title">📝 <?= htmlspecialchars($exam['title']) ?></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <div class="card-soft">
        <h2 style="margin-top:0"><?= htmlspecialchars($exam['title']) ?></h2>
        <div style="display:flex;gap:16px;flex-wrap:wrap;margin:12px 0;font-size:.95rem">
          <span>⏱ مدت: <b><?= (int)$exam['duration_minutes'] ?> دقیقه</b></span>
          <span>❓ تعداد سؤالات: <b><?= $qcount ?></b></span>
        </div>
        <div style="line-height:1.8;white-space:pre-wrap"><?= nl2br(htmlspecialchars($exam['description'] ?? '')) ?></div>
        <?php if ($qcount > 0): ?>
          <a href="exam_take.php?id=<?= $examId ?>" class="btn" style="margin-top:20px">شروع آزمون</a>
        <?php else: ?>
          <p class="msg error">سؤالی برای این آزمون تعریف نشده.</p>
        <?php endif; ?>
        <a href="exams.php" class="btn" style="background:#6b7280;margin-top:10px">بازگشت</a>
      </div>

      <div class="card-soft" style="margin-top:20px">
        <h3>🏆 نفرات برتر (۱ تا ۱۰)</h3>
        <?php if (empty($topList)): ?>
          <p style="color:#888">هنوز کسی این آزمون را تمام نکرده.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>رتبه</th><th>نام</th><th>نمره</th><th>صحیح</th></tr></thead>
              <tbody>
              <?php foreach ($topList as $i => $t): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td><?= htmlspecialchars($t['full_name']) ?></td>
                  <td><?= number_format((float)$t['score'], 1) ?>%</td>
                  <td><?= (int)$t['correct_count'] ?>/<?= (int)$t['total_questions'] ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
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
