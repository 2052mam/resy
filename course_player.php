<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'my_courses';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$nationalId = $user['national_id'] ?? '';
$watermarkText = $nationalId . ' | ' . ($user['full_name'] ?? '');

$courseId = (int)($_GET['id'] ?? 0);
$chk = $pdo->prepare("SELECT c.* FROM courses c JOIN user_courses uc ON uc.course_id=c.id WHERE c.id=? AND uc.user_id=? AND c.is_active=1");
$chk->execute([$courseId, $user_id]);
$course = $chk->fetch();
if (!$course) { header("Location: my_courses.php"); exit; }

// mark watched
if (isset($_POST['mark_watched'])) {
    $lid = (int)$_POST['lesson_id'];
    $pdo->prepare("INSERT INTO lesson_progress (user_id, lesson_id, is_watched, watched_at) VALUES (?,?,1,NOW())
      ON DUPLICATE KEY UPDATE is_watched=1, watched_at=NOW()")->execute([$user_id, $lid]);
    header("Location: course_player.php?id=$courseId&lesson=$lid");
    exit;
}

$lessons = $pdo->prepare("SELECT cl.*, COALESCE(lp.is_watched,0) as is_watched
  FROM course_lessons cl
  LEFT JOIN lesson_progress lp ON lp.lesson_id=cl.id AND lp.user_id=?
  WHERE cl.course_id=? ORDER BY cl.sort_order ASC, cl.id ASC");
$lessons->execute([$user_id, $courseId]);
$lessonList = $lessons->fetchAll(PDO::FETCH_ASSOC);

$activeLessonId = (int)($_GET['lesson'] ?? ($lessonList[0]['id'] ?? 0));
$activeLesson = null;
foreach ($lessonList as $l) {
    if ((int)$l['id'] === $activeLessonId) { $activeLesson = $l; break; }
}
if (!$activeLesson && !empty($lessonList)) $activeLesson = $lessonList[0];

// Proxy-like: we never expose raw URL in obvious places; player uses blob or protected fetch
// For simplicity & compatibility with external host, we pass tokenized short-lived session key
$playToken = bin2hex(random_bytes(16));
$_SESSION['play_tokens'][$playToken] = [
    'lesson_id' => $activeLesson ? (int)$activeLesson['id'] : 0,
    'url' => $activeLesson['video_url'] ?? '',
    'exp' => time() + 3600
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= htmlspecialchars($course['title']) ?> - پخش</title>
<link rel="stylesheet" href="style.css?v=3">
<style>
*{ -webkit-user-select:none; user-select:none; -webkit-touch-callout:none; }
.player-wrap{max-width:960px;margin:0 auto}
.video-box{position:relative;background:#000;border-radius:12px;overflow:hidden;aspect-ratio:16/9}
.video-box video{width:100%;height:100%;object-fit:contain;display:block}
.wm{position:absolute;pointer-events:none;color:rgba(255,255,255,.35);font-size:14px;font-weight:600;
  text-shadow:0 1px 2px rgba(0,0,0,.5);z-index:10;animation:wmMove 12s linear infinite;white-space:nowrap}
@keyframes wmMove{
  0%{top:10%;left:5%} 25%{top:70%;left:40%} 50%{top:20%;left:60%} 75%{top:60%;left:15%} 100%{top:10%;left:5%}
}
.controls{display:flex;align-items:center;gap:12px;padding:12px;background:#111;color:#fff;flex-wrap:wrap}
.controls button{background:#333;border:none;color:#fff;padding:8px 14px;border-radius:8px;cursor:pointer;font-size:14px}
.controls button:hover{background:#555}
.controls .time{font-size:13px;opacity:.8}
.lesson-list{margin-top:20px}
.accordion-item{background:#fff;border-radius:10px;margin-bottom:8px;border:1px solid #e5e7eb;overflow:hidden}
.accordion-head{padding:14px 16px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;font-weight:500}
.accordion-head.active{background:#f0f9ff;color:#0369a1}
.accordion-head .check{color:#10b981}
.accordion-body{display:none;padding:0 16px 14px}
.accordion-body.open{display:block}
.no-download video::-webkit-media-controls-download-button{display:none!important}
.no-download video::-webkit-media-controls-enclosure{overflow:hidden}
.no-download video::-internal-media-controls-download-button{display:none!important}
</style>
</head>
<body oncontextmenu="return false;">
<div class="app-shell">
  <?php include 'includes/user_sidebar.php'; ?>
  <div class="sidebar-overlay" id="overlay"></div>
  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" id="menuToggle">☰</button>
        <div class="page-title">▶️ <?= htmlspecialchars($course['title']) ?></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <?php if (!$activeLesson): ?>
        <div class="card-soft"><p>هنوز جلسه‌ای برای این دوره تعریف نشده.</p><a href="my_courses.php" class="btn">بازگشت</a></div>
      <?php else: ?>
        <div class="player-wrap">
          <div class="video-box no-download" id="videoBox">
            <video id="mainVideo" playsinline webkit-playsinline controlsList="nodownload noplaybackrate noremoteplayback"
              disablePictureInPicture oncontextmenu="return false;">
              <source src="video_stream.php?t=<?= urlencode($playToken) ?>" type="video/mp4">
            </video>
            <div class="wm" id="wm"><?= htmlspecialchars($watermarkText) ?></div>
          </div>
          <div class="controls">
            <button type="button" id="btnPlay">▶️ پخش / توقف</button>
            <button type="button" id="btnBack">⏪ ۱۰ث</button>
            <button type="button" id="btnFwd">۱۰ث ⏩</button>
            <button type="button" id="btnFs">⛶ تمام‌صفحه</button>
            <span class="time" id="timeDisplay">00:00 / 00:00</span>
          </div>
          <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap">
            <form method="POST" style="display:inline">
              <input type="hidden" name="lesson_id" value="<?= (int)$activeLesson['id'] ?>">
              <button type="submit" name="mark_watched" class="btn btn-success btn-sm">✓ علامت‌گذاری به عنوان دیده‌شده</button>
            </form>
            <a href="my_courses.php" class="btn btn-sm" style="background:#6b7280">بازگشت به دوره‌ها</a>
          </div>
          <p style="margin-top:8px;font-weight:600"><?= htmlspecialchars($activeLesson['title']) ?>
            <?php if ($activeLesson['is_watched']): ?><span style="color:#10b981"> (دیده‌شده)</span><?php endif; ?>
          </p>
        </div>

        <div class="lesson-list">
          <h3>لیست جلسات</h3>
          <?php foreach ($lessonList as $i => $l): ?>
            <div class="accordion-item">
              <div class="accordion-head <?= (int)$l['id']===(int)$activeLesson['id']?'active':'' ?>"
                   onclick="location.href='course_player.php?id=<?= $courseId ?>&lesson=<?= (int)$l['id'] ?>'">
                <span><?= ($i+1) ?>. <?= htmlspecialchars($l['title']) ?>
                  <?php if ($l['duration']): ?><small style="opacity:.7"> (<?= htmlspecialchars($l['duration']) ?>)</small><?php endif; ?>
                </span>
                <?php if ($l['is_watched']): ?><span class="check">✓</span><?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<script>
(function(){
  // Disable common inspect / download shortcuts
  document.addEventListener('keydown', function(e){
    if (e.key === 'F12' || e.keyCode === 123) { e.preventDefault(); return false; }
    if (e.ctrlKey && e.shiftKey && (e.key==='I'||e.key==='J'||e.key==='C'||e.key==='K')) { e.preventDefault(); return false; }
    if (e.ctrlKey && (e.key==='u'||e.key==='U'||e.key==='s'||e.key==='S')) { e.preventDefault(); return false; }
    if (e.key === 'PrintScreen') { e.preventDefault(); return false; }
  });
  document.addEventListener('contextmenu', e => e.preventDefault());
  document.addEventListener('selectstart', e => e.preventDefault());
  document.addEventListener('dragstart', e => e.preventDefault());

  // Long-press block on mobile
  let touchTimer;
  document.addEventListener('touchstart', function(e){
    if (e.target.closest('#videoBox')) {
      touchTimer = setTimeout(()=>{}, 500);
    }
  }, {passive:true});
  document.addEventListener('touchend', ()=> clearTimeout(touchTimer));
  document.addEventListener('touchmove', ()=> clearTimeout(touchTimer));

  const video = document.getElementById('mainVideo');
  if (!video) return;

  // Prevent download attribute & PiP
  video.setAttribute('controlsList', 'nodownload noplaybackrate noremoteplayback');
  video.disablePictureInPicture = true;

  // Double-tap seek
  let lastTap = 0;
  video.addEventListener('click', function(e){
    const now = Date.now();
    if (now - lastTap < 300) {
      const rect = video.getBoundingClientRect();
      const x = e.clientX - rect.left;
      if (x < rect.width / 2) video.currentTime = Math.max(0, video.currentTime - 10);
      else video.currentTime = Math.min(video.duration||0, video.currentTime + 10);
    }
    lastTap = now;
  });

  document.getElementById('btnPlay')?.addEventListener('click', ()=>{
    if (video.paused) video.play(); else video.pause();
  });
  document.getElementById('btnBack')?.addEventListener('click', ()=>{ video.currentTime = Math.max(0, video.currentTime-10); });
  document.getElementById('btnFwd')?.addEventListener('click', ()=>{ video.currentTime = Math.min(video.duration||0, video.currentTime+10); });
  document.getElementById('btnFs')?.addEventListener('click', ()=>{
    const box = document.getElementById('videoBox');
    if (!document.fullscreenElement) {
      (box.requestFullscreen || box.webkitRequestFullscreen || box.msRequestFullscreen)?.call(box);
    } else {
      (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
    }
  });

  function fmt(s){ s=Math.floor(s||0); return String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0'); }
  video.addEventListener('timeupdate', ()=>{
    document.getElementById('timeDisplay').textContent = fmt(video.currentTime)+' / '+fmt(video.duration);
  });

  // Keep watermark visible in fullscreen
  document.addEventListener('fullscreenchange', ()=>{
    const wm = document.getElementById('wm');
    if (wm) wm.style.display = 'block';
  });

  // Attempt to block common extension downloaders (limited effectiveness)
  Object.defineProperty(video, 'src', { configurable: false });
})();
const menuToggle=document.getElementById('menuToggle'),sidebar=document.getElementById('sidebar'),overlay=document.getElementById('overlay');
menuToggle?.addEventListener('click',()=>{sidebar.classList.toggle('open');overlay.classList.toggle('show')});
overlay?.addEventListener('click',()=>{sidebar.classList.remove('open');overlay.classList.remove('show')});
</script>
</body>
</html>
