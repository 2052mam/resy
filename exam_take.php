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

$qs = $pdo->prepare("SELECT id, question_text, option_a, option_b, option_c, option_d, sort_order FROM exam_questions WHERE exam_id=? ORDER BY sort_order ASC, id ASC");
$qs->execute([$examId]);
$questions = $qs->fetchAll(PDO::FETCH_ASSOC);
if (empty($questions)) { header("Location: exam_detail.php?id=$examId"); exit; }

// start session result
if (!isset($_SESSION['exam_run'][$examId])) {
    $pdo->prepare("INSERT INTO exam_results (user_id, exam_id, total_questions, started_at) VALUES (?,?,?,NOW())")
        ->execute([$user_id, $examId, count($questions)]);
    $_SESSION['exam_run'][$examId] = [
        'result_id' => (int)$pdo->lastInsertId(),
        'answers' => [],
        'start' => time(),
        'duration' => (int)$exam['duration_minutes'] * 60
    ];
}
$run = &$_SESSION['exam_run'][$examId];

// submit
if (isset($_POST['finish_exam'])) {
    $answers = $_POST['answers'] ?? [];
    $correctMap = [];
    $cq = $pdo->prepare("SELECT id, correct_option FROM exam_questions WHERE exam_id=?");
    $cq->execute([$examId]);
    while ($r = $cq->fetch()) $correctMap[(int)$r['id']] = $r['correct_option'];

    $correct = 0; $wrong = 0;
    foreach ($questions as $q) {
        $qid = (int)$q['id'];
        $ans = $answers[$qid] ?? '';
        if ($ans !== '' && isset($correctMap[$qid]) && $ans === $correctMap[$qid]) $correct++;
        else $wrong++;
    }
    $total = count($questions);
    $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;
    $pdo->prepare("UPDATE exam_results SET score=?, correct_count=?, wrong_count=?, finished_at=NOW(), answers_json=? WHERE id=?")
        ->execute([$score, $correct, $wrong, json_encode($answers, JSON_UNESCAPED_UNICODE), $run['result_id']]);
    unset($_SESSION['exam_run'][$examId]);
    header("Location: exam_result.php?id=" . $run['result_id']);
    exit;
}

$durationSec = $run['duration'];
$elapsed = time() - $run['start'];
$remain = max(0, $durationSec - $elapsed);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>آزمون - <?= htmlspecialchars($exam['title']) ?></title>
<link rel="stylesheet" href="style.css?v=3">
<style>
.exam-timer{position:sticky;top:0;z-index:20;background:#1e293b;color:#fff;padding:12px 20px;border-radius:12px;text-align:center;font-size:1.2rem;font-weight:700;margin-bottom:16px}
.q-card{background:#fff;border-radius:14px;padding:24px;box-shadow:0 2px 16px rgba(0,0,0,.06);display:none}
.q-card.active{display:block}
.opt{display:block;padding:14px 16px;margin:8px 0;border:2px solid #e5e7eb;border-radius:12px;cursor:pointer;transition:.15s}
.opt:hover{border-color:#93c5fd;background:#f0f9ff}
.opt input{margin-left:10px}
.opt.selected{border-color:#3b82f6;background:#eff6ff}
.nav-btns{display:flex;justify-content:space-between;margin-top:20px;gap:10px;flex-wrap:wrap}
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
        <div class="page-title">📝 <?= htmlspecialchars($exam['title']) ?></div>
      </div>
    </header>
    <div class="content">
      <div class="exam-timer" id="timer">زمان باقی‌مانده: <span id="timeLeft">--:--</span></div>
      <form method="POST" id="examForm">
        <?php foreach ($questions as $i => $q): ?>
          <div class="q-card <?= $i===0?'active':'' ?>" data-idx="<?= $i ?>">
            <p style="font-weight:600;margin-bottom:16px">سؤال <?= $i+1 ?> از <?= count($questions) ?></p>
            <p style="line-height:1.7;margin-bottom:16px"><?= nl2br(htmlspecialchars($q['question_text'])) ?></p>
            <?php foreach (['a','b','c','d'] as $opt): ?>
              <label class="opt">
                <input type="radio" name="answers[<?= (int)$q['id'] ?>]" value="<?= $opt ?>" onchange="selectOpt(this)">
                <?= htmlspecialchars($q['option_'.$opt]) ?>
              </label>
            <?php endforeach; ?>
            <div class="nav-btns">
              <button type="button" class="btn" style="background:#6b7280" onclick="prevQ()" <?= $i===0?'disabled':'' ?>>← سؤال قبلی</button>
              <?php if ($i < count($questions)-1): ?>
                <button type="button" class="btn" onclick="nextQ()">سؤال بعدی →</button>
              <?php else: ?>
                <button type="submit" name="finish_exam" class="btn btn-success" onclick="return confirm('آیا از اتمام آزمون مطمئن هستید؟')">اتمام آزمون</button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </form>
    </div>
  </main>
</div>
<script>
let current = 0;
const total = <?= count($questions) ?>;
const cards = document.querySelectorAll('.q-card');
let remain = <?= (int)$remain ?>;

function show(i) {
  cards.forEach(c => c.classList.remove('active'));
  cards[i].classList.add('active');
  current = i;
}
function nextQ() {
  // auto advance after select is handled by onchange optionally
  if (current < total-1) show(current+1);
}
function prevQ() { if (current > 0) show(current-1); }
function selectOpt(el) {
  el.closest('.q-card').querySelectorAll('.opt').forEach(o => o.classList.remove('selected'));
  el.closest('.opt').classList.add('selected');
  // auto next after short delay
  setTimeout(() => { if (current < total-1) nextQ(); }, 400);
}

function tick() {
  if (remain <= 0) {
    document.getElementById('examForm').insertAdjacentHTML('beforeend','<input type="hidden" name="finish_exam" value="1">');
    document.getElementById('examForm').submit();
    return;
  }
  remain--;
  const m = Math.floor(remain/60), s = remain%60;
  document.getElementById('timeLeft').textContent = String(m).padStart(2,'0')+':'+String(s).padStart(2,'0');
}
tick();
setInterval(tick, 1000);

const menuToggle=document.getElementById('menuToggle'),sidebar=document.getElementById('sidebar'),overlay=document.getElementById('overlay');
menuToggle?.addEventListener('click',()=>{sidebar.classList.toggle('open');overlay.classList.toggle('show')});
overlay?.addEventListener('click',()=>{sidebar.classList.remove('open');overlay.classList.remove('show')});
</script>
</body>
</html>
