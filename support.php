<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = 'support';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (isset($_POST['send_msg'])) {
    $msgText = trim($_POST['message'] ?? '');
    if ($msgText !== '') {
        $pdo->prepare("INSERT INTO support_messages (user_id, message, is_from_admin) VALUES (?, ?, 0)")
            ->execute([$user_id, $msgText]);
    }
    header("Location: support.php");
    exit;
}

// mark admin messages as read
$pdo->prepare("UPDATE support_messages SET is_read=1 WHERE user_id=? AND is_from_admin=1 AND is_read=0")->execute([$user_id]);

$messages = $pdo->prepare("SELECT * FROM support_messages WHERE user_id=? ORDER BY created_at ASC");
$messages->execute([$user_id]);
$msgs = $messages->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>پشتیبانی</title>
<link rel="stylesheet" href="style.css?v=3">
<style>
.chat-box{max-width:720px;margin:0 auto;background:#fff;border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.08);overflow:hidden;display:flex;flex-direction:column;height:calc(100vh - 180px);min-height:400px}
.chat-messages{flex:1;overflow-y:auto;padding:20px;display:flex;flex-direction:column;gap:12px}
.bubble{max-width:80%;padding:12px 16px;border-radius:16px;line-height:1.6;font-size:.95rem;position:relative}
.bubble.user{align-self:flex-start;background:#e0f2fe;border-bottom-right-radius:4px}
.bubble.admin{align-self:flex-end;background:#d1fae5;border-bottom-left-radius:4px}
.bubble .time{font-size:.7rem;opacity:.6;margin-top:4px}
.chat-input{display:flex;gap:8px;padding:14px;border-top:1px solid #e5e7eb;background:#f9fafb}
.chat-input textarea{flex:1;border:1px solid #d1d5db;border-radius:12px;padding:10px 14px;resize:none;font-family:inherit;font-size:.95rem;min-height:44px}
.chat-input button{background:#3b82f6;color:#fff;border:none;border-radius:12px;padding:0 20px;cursor:pointer;font-weight:600}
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
        <div class="page-title">💬 پشتیبانی<small>پیام‌های شما با مدیریت</small></div>
      </div>
      <div class="user-chip"><div class="avatar">👤</div><span class="uname"><?= htmlspecialchars($user['full_name']) ?></span></div>
    </header>
    <div class="content">
      <div class="chat-box">
        <div class="chat-messages" id="chatMessages">
          <?php if (empty($msgs)): ?>
            <p style="text-align:center;color:#888;margin:auto">هنوز پیامی ارسال نشده. سؤال خود را بنویسید.</p>
          <?php else: foreach ($msgs as $m): ?>
            <div class="bubble <?= $m['is_from_admin'] ? 'admin' : 'user' ?>" data-id="<?= (int)$m['id'] ?>">
              <?= nl2br(htmlspecialchars($m['message'])) ?>
              <div class="time"><?= htmlspecialchars($m['created_at']) ?><?= $m['is_from_admin'] ? ' — پشتیبانی' : '' ?></div>
            </div>
          <?php endforeach; endif; ?>
        </div>
        <form method="POST" class="chat-input" id="chatForm">
          <textarea name="message" id="msgInput" placeholder="پیام خود را بنویسید..." required rows="1"></textarea>
          <button type="submit" name="send_msg">ارسال</button>
        </form>
      </div>
    </div>
  </main>
</div>
<script>
const menuToggle=document.getElementById('menuToggle'),sidebar=document.getElementById('sidebar'),overlay=document.getElementById('overlay');
menuToggle?.addEventListener('click',()=>{sidebar.classList.toggle('open');overlay.classList.toggle('show')});
overlay?.addEventListener('click',()=>{sidebar.classList.remove('open');overlay.classList.remove('show')});

const box = document.getElementById('chatMessages');
box.scrollTop = box.scrollHeight;

let lastId = <?= empty($msgs) ? 0 : (int)end($msgs)['id'] ?>;

function poll() {
  fetch('support_poll.php?last_id=' + lastId)
    .then(r => r.json())
    .then(data => {
      if (data.messages && data.messages.length) {
        data.messages.forEach(m => {
          const div = document.createElement('div');
          div.className = 'bubble ' + (m.is_from_admin == 1 ? 'admin' : 'user');
          div.dataset.id = m.id;
          div.innerHTML = m.message.replace(/\n/g,'<br>') + '<div class="time">' + m.created_at + (m.is_from_admin==1?' — پشتیبانی':'') + '</div>';
          box.appendChild(div);
          lastId = Math.max(lastId, parseInt(m.id));
        });
        box.scrollTop = box.scrollHeight;
      }
    }).catch(()=>{});
}
setInterval(poll, 4000);
</script>
</body>
</html>
