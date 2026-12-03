<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'courses';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$is_blocked = ($user['status'] == 'blocked');

$msg = '';
if (isset($_POST['enroll_course']) && !$is_blocked) {
    $courseId = (int)$_POST['course_id'];
    $c = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND is_active = 1");
    $c->execute([$courseId]);
    $course = $c->fetch();
    if ($course) {
        if ($course['course_type'] === 'locked') {
            $msg = "<div class='msg error'>این دوره قفل است و فعلاً قابل ثبت‌نام نیست.</div>";
        } elseif ($course['course_type'] === 'paid' && (int)$course['price'] > 0) {
            // برای سادگی: اگر قیمت دارد، ادمین باید دستی ثبت کند یا از طریق مالی؛ اینجا فقط رایگان و پرداخت‌شده توسط ادمین
            $chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id = ? AND course_id = ?");
            $chk->execute([$user_id, $courseId]);
            if ($chk->rowCount() > 0) {
                header("Location: my_courses.php");
                exit;
            }
            $msg = "<div class='msg error'>این دوره هزینه‌دار است. لطفاً از طریق پشتیبانی یا بخش مالی اقدام به خرید کنید.</div>";
        } else {
            $chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id = ? AND course_id = ?");
            $chk->execute([$user_id, $courseId]);
            if ($chk->rowCount() == 0) {
                $pdo->prepare("INSERT INTO user_courses (user_id, course_id) VALUES (?, ?)")->execute([$user_id, $courseId]);
            }
            header("Location: my_courses.php");
            exit;
        }
    }
}

$freeCourses = $pdo->query("SELECT * FROM courses WHERE is_active=1 AND course_type='free' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$paidCourses = $pdo->query("SELECT * FROM courses WHERE is_active=1 AND course_type='paid' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$lockedCourses = $pdo->query("SELECT * FROM courses WHERE is_active=1 AND course_type='locked' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$enrolledIds = [];
$enStmt = $pdo->prepare("SELECT course_id FROM user_courses WHERE user_id = ?");
$enStmt->execute([$user_id]);
while ($r = $enStmt->fetch()) $enrolledIds[] = (int)$r['course_id'];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ویدیوهای آموزشی</title>
<link rel="stylesheet" href="style.css?v=3">
<style>
.course-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;margin-top:16px}
.course-card{background:var(--card-bg,#fff);border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,.08);transition:.25s;border:1px solid rgba(0,0,0,.06)}
.course-card:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,.12)}
.course-banner{height:160px;background:linear-gradient(135deg,#667eea,#764ba2);background-size:cover;background-position:center;position:relative}
.course-banner img{width:100%;height:100%;object-fit:cover}
.course-body{padding:16px}
.course-body h3{margin:0 0 8px;font-size:1.05rem}
.course-meta{display:flex;flex-wrap:wrap;gap:8px;font-size:.8rem;color:#666;margin:10px 0}
.course-meta span{background:#f0f2f5;padding:4px 10px;border-radius:20px}
.price-tag{font-weight:700;color:#10b981}
.price-tag.paid{color:#f59e0b}
.price-tag.locked{color:#ef4444}
.section-title{margin:28px 0 12px;font-size:1.2rem;display:flex;align-items:center;gap:8px}
.section-title::after{content:'';flex:1;height:1px;background:rgba(0,0,0,.08)}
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
        <div class="page-title">🎬 ویدیوهای آموزشی<small>دوره‌های رایگان، هزینه‌دار و قفل</small></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <?= $msg ?>
      <?php if ($is_blocked): ?>
        <div class="msg error">اکانت شما مسدود است. دسترسی به دوره‌ها محدود شده.</div>
      <?php endif; ?>

      <div class="section-title">🆓 دوره‌های رایگان</div>
      <?php if (empty($freeCourses)): ?><p class="text-muted">هنوز دوره رایگانی ثبت نشده.</p>
      <?php else: ?><div class="course-grid"><?php foreach ($freeCourses as $c): ?>
        <div class="course-card">
          <div class="course-banner"><?php if ($c['banner']): ?><img src="<?= htmlspecialchars($c['banner']) ?>" alt=""><?php endif; ?></div>
          <div class="course-body">
            <h3><?= htmlspecialchars($c['title']) ?></h3>
            <p style="font-size:.9rem;color:#555;line-height:1.5"><?= htmlspecialchars(mb_substr($c['short_desc']??'',0,120)) ?>...</p>
            <div class="course-meta">
              <span>📚 <?= (int)$c['sessions_count'] ?> جلسه</span>
              <span>⏱ <?= htmlspecialchars($c['total_duration']?:'-') ?></span>
              <span class="price-tag">رایگان</span>
            </div>
            <a href="course_detail.php?id=<?= (int)$c['id'] ?>" class="btn btn-block" style="margin-top:10px">ورود به دوره</a>
          </div>
        </div>
      <?php endforeach; ?></div><?php endif; ?>

      <div class="section-title">💰 دوره‌های هزینه‌دار</div>
      <?php if (empty($paidCourses)): ?><p class="text-muted">دوره هزینه‌داری ثبت نشده.</p>
      <?php else: ?><div class="course-grid"><?php foreach ($paidCourses as $c): ?>
        <div class="course-card">
          <div class="course-banner"><?php if ($c['banner']): ?><img src="<?= htmlspecialchars($c['banner']) ?>" alt=""><?php endif; ?></div>
          <div class="course-body">
            <h3><?= htmlspecialchars($c['title']) ?></h3>
            <p style="font-size:.9rem;color:#555"><?= htmlspecialchars(mb_substr($c['short_desc']??'',0,120)) ?>...</p>
            <div class="course-meta">
              <span>📚 <?= (int)$c['sessions_count'] ?> جلسه</span>
              <span>⏱ <?= htmlspecialchars($c['total_duration']?:'-') ?></span>
              <span class="price-tag paid"><?= number_format((int)$c['price']) ?> تومان</span>
            </div>
            <?php if (in_array((int)$c['id'], $enrolledIds)): ?>
              <a href="my_courses.php" class="btn btn-success btn-block" style="margin-top:10px">دوره‌های من</a>
            <?php else: ?>
              <a href="course_detail.php?id=<?= (int)$c['id'] ?>" class="btn btn-block" style="margin-top:10px">مشاهده جزئیات</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?></div><?php endif; ?>

      <div class="section-title">🔒 دوره‌های قفل</div>
      <?php if (empty($lockedCourses)): ?><p class="text-muted">دوره قفلی وجود ندارد.</p>
      <?php else: ?><div class="course-grid"><?php foreach ($lockedCourses as $c): ?>
        <div class="course-card" style="opacity:.85">
          <div class="course-banner"><?php if ($c['banner']): ?><img src="<?= htmlspecialchars($c['banner']) ?>" alt=""><?php endif; ?>
            <div style="position:absolute;inset:0;background:rgba(0,0,0,.4);display:flex;align-items:center;justify-content:center;font-size:2.5rem">🔒</div>
          </div>
          <div class="course-body">
            <h3><?= htmlspecialchars($c['title']) ?></h3>
            <p style="font-size:.9rem;color:#555"><?= htmlspecialchars(mb_substr($c['short_desc']??'',0,100)) ?>...</p>
            <div class="course-meta">
              <span>📚 <?= (int)$c['sessions_count'] ?> جلسه</span>
              <span class="price-tag locked">قفل</span>
            </div>
            <button class="btn btn-block" style="margin-top:10px;opacity:.6" disabled>قفل شده</button>
          </div>
        </div>
      <?php endforeach; ?></div><?php endif; ?>
    </div>
  </main>
</div>
<script>
const menuToggle=document.getElementById('menuToggle'),sidebar=document.getElementById('sidebar'),overlay=document.getElementById('overlay');
function closeSidebar(){sidebar.classList.remove('open');overlay.classList.remove('show')}
menuToggle?.addEventListener('click',()=>{sidebar.classList.toggle('open');overlay.classList.toggle('show')});
overlay?.addEventListener('click',closeSidebar);
</script>
</body>
</html>
