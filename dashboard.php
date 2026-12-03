<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = $_GET['tab'] ?? 'stats';
$msg = '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$announcements = $pdo->query("SELECT id, message, created_at FROM announcements WHERE is_active = 1 ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$is_blocked = ($user['status'] == 'blocked');

// دریافت اقساط کاربر
$instStmt = $pdo->prepare("SELECT * FROM user_installments WHERE user_id = ? ORDER BY installment_no ASC");
$instStmt->execute([$user_id]);
$userInstallments = $instStmt->fetchAll(PDO::FETCH_ASSOC);

$todayG = date('Y-m-d');
$overdueInstallments = [];
$nextPending = null;
foreach ($userInstallments as $ui) {
    if ($ui['status'] === 'pending') {
        $g = jalali_string_to_gregorian($ui['due_date_jalali']);
        if ($g !== null && $g <= $todayG) {
            $overdueInstallments[] = $ui;
        } elseif ($nextPending === null) {
            $nextPending = $ui;
        }
    }
}
$hasOverdue = !empty($overdueInstallments);

if (isset($_POST['cancel_booking'])) {
    $res_id = $_POST['res_id'];
    $stmt = $pdo->prepare("SELECT res_date FROM reservations WHERE id = ? AND user_id = ? AND status = 'active'");
    $stmt->execute([$res_id, $user_id]);
    $booking = $stmt->fetch();
    if ($booking) {
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $now = new DateTime('now', new DateTimeZone('Asia/Tehran'));
        $cutoff = new DateTime($today . ' 23:00:00', new DateTimeZone('Asia/Tehran'));
        if ($booking['res_date'] === $today) {
            $pdo->prepare("UPDATE reservations SET status = 'absent' WHERE id = ?")->execute([$res_id]);
            $msg = "<div class='msg error'>لغو در روز کلاس انجام شد و وضعیت شما غایب ثبت شد.</div>";
        } elseif ($booking['res_date'] === $tomorrow && $now >= $cutoff) {
            $msg = "<div class='msg error'>امکان لغو کلاس فردا بعد از ساعت 23:00 وجود ندارد.</div>";
        } elseif ($booking['res_date'] < $today) {
            $msg = "<div class='msg error'>امکان لغو کلاس‌های گذشته وجود ندارد.</div>";
        } else {
            $pdo->prepare("UPDATE reservations SET status = 'canceled_by_user' WHERE id = ?")->execute([$res_id]);
            $msg = "<div class='msg success'>رزرو با موفقیت لغو شد.</div>";
        }
    }
}

if (isset($_POST['clear_history'])) {
    $pdo->prepare("UPDATE reservations SET deleted_by_user = 1 WHERE user_id = ? AND status != 'active'")->execute([$user_id]);
    $msg = "<div class='msg success'>تاریخچه از لیست شما پنهان شد (آمار حفظ گردید).</div>";
}

if (isset($_POST['book_class']) && !$is_blocked) {
    list($date, $day_name) = explode('|', $_POST['res_date_data']);
    $time = $_POST['res_time']; $set = $_POST['set_name'];

    $blocked_days = get_setting($pdo, 'blocked_days');
    $blocked_sets = get_setting($pdo, 'blocked_sets');
    $chk_slot = $pdo->prepare("SELECT id FROM blocked_slots WHERE b_date = ? AND b_time = ?");
    $chk_slot->execute([$date, $time]);
    $is_time_blocked = $chk_slot->rowCount() > 0;

    $now = new DateTime('now', new DateTimeZone('Asia/Tehran'));
    $today_str = $now->format('Y-m-d');
    $tomorrow_str = $now->modify('+1 day')->format('Y-m-d');
    $cutoff = new DateTime(date('Y-m-d') . ' 23:00:00', new DateTimeZone('Asia/Tehran'));

    if (empty($set)) {
        $msg = "<div class='msg error'>لطفاً یک ست تجهیزات را انتخاب کنید. اگر ستی نمایش داده نمی‌شود یعنی ظرفیت در این ساعت تکمیل است.</div>";
    } elseif ($date <= $today_str) {
        $msg = "<div class='msg error'>امکان رزرو برای امروز یا روزهای گذشته وجود ندارد. لطفاً تاریخ دیگری را انتخاب کنید.</div>";
    } elseif ($date == $tomorrow_str && (new DateTime('now', new DateTimeZone('Asia/Tehran'))) >= $cutoff) {
        $msg = "<div class='msg error'>امکان رزرو برای فردا، بعد از ساعت 23:00 امشب وجود ندارد.</div>";
    } elseif (in_array($day_name, $blocked_days) || in_array($set, $blocked_sets) || $is_time_blocked) {
        $msg = "<div class='msg error'>این روز، ساعت یا تجهیزات توسط مدیریت بسته شده است.</div>";
    } else {
        list($weekStart, $weekEnd) = get_week_bounds($date);
        $weeklyLimit = isset($user['weekly_res_limit']) ? max(0, (int)$user['weekly_res_limit']) : 3;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND res_date BETWEEN ? AND ? AND status = 'active'");
        $stmt->execute([$user_id, $weekStart, $weekEnd]);
        $weekCount = (int)$stmt->fetchColumn();

        if ($weeklyLimit <= 0) {
            $msg = "<div class='msg error'>امکان رزرو برای شما در حال حاضر وجود ندارد.</div>";
        } elseif ($weekCount >= $weeklyLimit) {
            $msg = "<div class='msg error'>سقف رزرو هفتگی شما در این هفته تکمیل شده است. حداکثر {$weeklyLimit} رزرو در هفته مجاز است.</div>";
        } else {
            $stmt = $pdo->prepare("SELECT id FROM reservations WHERE user_id = ? AND res_date = ? AND res_time = ? AND status='active'");
            $stmt->execute([$user_id, $date, $time]);
            if ($stmt->rowCount() > 0) {
                $msg = "<div class='msg error'>شما قبلاً در این ساعت یک رزرو دارید!</div>";
            } else {
                $stmt = $pdo->prepare("SELECT id FROM reservations WHERE res_date = ? AND res_time = ? AND set_name = ? AND status='active'");
                $stmt->execute([$date, $time, $set]);
                if ($stmt->rowCount() > 0) {
                    $msg = "<div class='msg error'>این ست در زمان انتخاب شده رزرو شده است.</div>";
                } else {
                    $pdo->prepare("INSERT INTO reservations (user_id, res_date, res_time, set_name) VALUES (?, ?, ?, ?)")->execute([$user_id, $date, $time, $set]);
                    $msg = "<div class='msg success'>رزرو با موفقیت انجام شد.</div>";
                }
            }
        }
    }
}

// ---------- (مورد ۳) تشخیص پیام رزرو/لغو برای نمایش پاپ‌آپ ----------
$popupType = '';
$popupText = '';
if ((isset($_POST['book_class']) || isset($_POST['cancel_booking'])) && $msg !== '') {
    $popupType = (strpos($msg, 'msg success') !== false) ? 'success' : 'error';
    $popupText = trim(strip_tags($msg));
}

// ---------- (مورد ۲) اطلاعیه‌هایی که باید پاپ‌آپ شوند ----------
// هر اطلاعیه فقط یک‌بار در طول یک نشست ورود نمایش داده می‌شود
// (با خروج از حساب و ورود مجدد، دوباره نمایش داده خواهد شد)
if (!isset($_SESSION['shown_announcement_ids']) || !is_array($_SESSION['shown_announcement_ids'])) {
    $_SESSION['shown_announcement_ids'] = [];
}
$announcementsForPopup = [];
foreach ($announcements as $a) {
    if (!in_array((int)$a['id'], $_SESSION['shown_announcement_ids'], true)) {
        $announcementsForPopup[] = $a;
        $_SESSION['shown_announcement_ids'][] = (int)$a['id'];
    }
}

$tabTitles = [
    'stats' => ['آمار و مالی', '📊'],
    'bookings' => ['رزروهای من', '📅'],
    'new_book' => ['رزرو جدید', '➕'],
    'files' => ['جزوات آموزشی', '📁'],
    'notes' => ['یادداشت‌های آموزشی', '📝'],
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>داشبورد کارآموز</title>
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
        <div class="page-title"><?= $tabTitles[$tab][1] ?> <?= $tabTitles[$tab][0] ?><small>خوش آمدید، <?= htmlspecialchars($user['full_name']) ?></small></div>
      </div>
      <div class="user-chip">
        <div class="avatar">👤</div>
        <span class="uname"><?= htmlspecialchars($user['full_name']) ?></span>
      </div>
    </header>

    <div class="content">
      <?= $msg ?>

      <?php if (!empty($announcements)): ?>
        <div class="card-soft accent-amber">
          <h4>📢 اطلاعیه‌های عمومی</h4>
          <?php foreach ($announcements as $a): ?>
            <div class="announcement-item">
              <p><?= nl2br(htmlspecialchars($a['message'])) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($is_blocked || $hasOverdue): ?>
        <div class="msg error">
          <?php if ($hasOverdue): ?>
            اکانت شما به دلیل رسیدن موعد پرداخت قسط مسدود شده است.
            <?php foreach ($overdueInstallments as $oi): ?>
              <div style="margin-top:10px; padding:10px; background:rgba(0,0,0,0.05); border-radius:8px;">
                قسط شماره <?= (int)$oi['installment_no'] ?> — مبلغ: <b><?= number_format((int)$oi['amount']) ?> تومان</b> — تاریخ سررسید: <?= htmlspecialchars($oi['due_date_jalali']) ?>
                <br>
                <a href="payment_request.php?installment_id=<?= (int)$oi['id'] ?>" class="btn btn-success btn-sm" style="margin-top:8px; display:inline-block;">پرداخت آنلاین این قسط</a>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            اکانت شما مسدود شده است. لطفاً جهت پیگیری اقدام نمایید. امکان رزرو کلاس و مشاهده جزوات تا زمان رفع مسدودی وجود ندارد.
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php
      if (isset($_GET['pay_status'])) {
          if ($_GET['pay_status'] === 'ok') {
              echo "<div class='msg success'>پرداخت با موفقیت انجام شد. حساب شما در صورت عدم وجود قسط معوق فعال گردید.</div>";
          } else {
              echo "<div class='msg error'>پرداخت ناموفق بود یا لغو شد. در صورت کسر وجه، با پشتیبانی تماس بگیرید.</div>";
          }
      }
      if (isset($_GET['pay_error'])) {
          echo "<div class='msg error'>خطا در شروع پرداخت. لطفاً دوباره تلاش کنید.</div>";
      }
      ?>

      <?php if ($tab == 'stats'):
        $stats = $pdo->prepare("SELECT status, COUNT(*) as count FROM reservations WHERE user_id = ? GROUP BY status");
        $stats->execute([$user_id]);
        $s_data = ['active'=>0,'attended'=>0,'absent'=>0,'canceled_by_user'=>0,'canceled_by_admin'=>0];
        while($row = $stats->fetch()) { $s_data[$row['status']] = $row['count']; }
        $displayAttendance = isset($user['attendance_count']) ? (int)$user['attendance_count'] : (int)$s_data['attended'];
      ?>
        <?php if ($hasOverdue): ?>
          <div class="blink-reminder">⏰ موعد پرداخت قسط فرا رسیده است. لطفاً از طریق دکمه پرداخت در بالای صفحه اقدام کنید.</div>
        <?php endif; ?>

        <div class="panel">
          <div class="panel-head"><h3>📈 وضعیت کلاس‌ها</h3></div>
          <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon">📅</div><h4>رزروهای فعال</h4><div class="stat-value"><?= $s_data['active'] ?></div></div>
            <div class="stat-card c-green"><div class="stat-icon">✅</div><h4>حضور در کلاس</h4><div class="stat-value"><?= $displayAttendance ?></div></div>
            <div class="stat-card c-red"><div class="stat-icon">❌</div><h4>غیبت</h4><div class="stat-value"><?= $s_data['absent'] ?></div></div>
            <div class="stat-card c-amber"><div class="stat-icon">↩️</div><h4>لغو توسط شما</h4><div class="stat-value"><?= $s_data['canceled_by_user'] ?></div></div>
            <div class="stat-card c-red"><div class="stat-icon">🚫</div><h4>لغو توسط مدیریت</h4><div class="stat-value"><?= $s_data['canceled_by_admin'] ?></div></div>
          </div>
        </div>

        <div class="panel">
          <div class="panel-head"><h3>💰 وضعیت مالی</h3></div>
          <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon">💵</div><h4>شهریه کل</h4><div class="stat-value"><?= htmlspecialchars($user['total_tuition'] ?? '-') ?></div></div>
            <div class="stat-card c-green"><div class="stat-icon">✔️</div><h4>پرداخت شده</h4><div class="stat-value"><?= htmlspecialchars($user['paid_tuition'] ?? '-') ?></div></div>
            <div class="stat-card c-red"><div class="stat-icon">⏳</div><h4>باقی‌مانده</h4><div class="stat-value"><?= htmlspecialchars($user['rem_tuition'] ?? '-') ?></div></div>
            <?php if ($nextPending): ?>
              <div class="stat-card c-blue"><div class="stat-icon">📆</div><h4>قسط بعدی</h4><div class="stat-value"><?= number_format((int)$nextPending['amount']) ?></div></div>
              <div class="stat-card c-amber"><div class="stat-icon">⚠️</div><h4>تاریخ سررسید</h4><div class="stat-value"><?= htmlspecialchars($nextPending['due_date_jalali']) ?></div></div>
            <?php elseif ($hasOverdue): ?>
              <div class="stat-card c-blue"><div class="stat-icon">📆</div><h4>قسط معوق</h4><div class="stat-value"><?= number_format((int)$overdueInstallments[0]['amount']) ?></div></div>
              <div class="stat-card c-amber"><div class="stat-icon">⚠️</div><h4>تاریخ سررسید</h4><div class="stat-value"><?= htmlspecialchars($overdueInstallments[0]['due_date_jalali']) ?></div></div>
            <?php else: ?>
              <div class="stat-card c-blue"><div class="stat-icon">📆</div><h4>قسط بعدی</h4><div class="stat-value">—</div></div>
              <div class="stat-card c-amber"><div class="stat-icon">⚠️</div><h4>تاریخ سررسید</h4><div class="stat-value">—</div></div>
            <?php endif; ?>
          </div>

          <?php if (!empty($userInstallments)): ?>
            <div style="margin-top:16px; overflow-x:auto;">
              <table class="data-table" style="font-size:13px;">
                <thead>
                  <tr>
                    <th>شماره قسط</th>
                    <th>مبلغ</th>
                    <th>تاریخ سررسید</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($userInstallments as $ui):
                    $gDate = jalali_string_to_gregorian($ui['due_date_jalali']);
                    $isDue = ($ui['status'] === 'pending' && $gDate !== null && $gDate <= $todayG);
                  ?>
                    <tr>
                      <td><?= (int)$ui['installment_no'] ?></td>
                      <td><?= number_format((int)$ui['amount']) ?> تومان</td>
                      <td><?= htmlspecialchars($ui['due_date_jalali']) ?></td>
                      <td>
                        <?php if ($ui['status'] === 'paid'): ?>
                          <span class="badge badge-green">پرداخت شده</span>
                        <?php elseif ($isDue): ?>
                          <span class="badge badge-red">سررسید شده</span>
                        <?php else: ?>
                          <span class="badge badge-yellow">در انتظار</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($ui['status'] === 'pending'): ?>
                          <a href="payment_request.php?installment_id=<?= (int)$ui['id'] ?>" class="btn btn-sm btn-success">پرداخت</a>
                        <?php else: ?>
                          —
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

      <?php elseif ($tab == 'bookings'): ?>
        <div class="panel">
          <div class="panel-head">
            <h3>📅 رزروهای من</h3>
            <div class="panel-actions">
              <form method="POST" onsubmit="return confirm('آیا از پنهان کردن تاریخچه اطمینان دارید؟');">
                <button type="submit" name="clear_history" class="btn btn-sm btn-outline">پاک‌سازی تاریخچه</button>
              </form>
            </div>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>تاریخ (شمسی)</th><th>ساعت</th><th>تجهیزات</th><th>وضعیت</th><th>عملیات</th></tr></thead>
              <tbody>
              <?php
              $stm = $pdo->prepare("SELECT * FROM reservations WHERE user_id = ? AND deleted_by_user = 0 AND deleted_by_admin = 0 ORDER BY res_date DESC, res_time DESC LIMIT 30");
              $stm->execute([$user_id]);
              while ($row = $stm->fetch()):
                  $d = explode('-', $row['res_date']);
                  $jdate = gregorian_to_jalali($d[0], $d[1], $d[2]);
                  $jdateStr = $jdate[0].'/'.sprintf('%02d',$jdate[1]).'/'.sprintf('%02d',$jdate[2]);
              ?>
                <tr>
                  <td data-label="تاریخ" dir="ltr"><?= $jdateStr ?></td>
                  <td data-label="ساعت"><?= $row['res_time'] ?></td>
                  <td data-label="تجهیزات"><?= $row['set_name'] ?></td>
                  <td data-label="وضعیت">
                    <?php
                    if($row['status'] == 'active') echo "<span class='badge badge-green'>فعال</span>";
                    elseif($row['status'] == 'canceled_by_admin') echo "<span class='badge badge-red'>لغو (مدیریت)</span>";
                    elseif($row['status'] == 'canceled_by_user') echo "<span class='badge badge-yellow'>لغو (شما)</span>";
                    elseif($row['status'] == 'attended') echo "<span class='badge badge-blue'>حاضر</span>";
                    elseif($row['status'] == 'absent') echo "<span class='badge badge-red'>غایب</span>";
                    ?>
                  </td>
                  <td data-label="عملیات">
                    <?php if($row['status'] == 'active'): ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="res_id" value="<?= $row['id'] ?>">
                        <button type="submit" name="cancel_booking" class="btn btn-sm btn-danger">لغو</button>
                      </form>
                    <?php else: echo "—"; endif; ?>
                  </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </div>

      <?php elseif ($tab == 'new_book'): ?>
        <?php if ($is_blocked): ?>
          <div class="msg error">دسترسی به بخش رزرو تا زمان رفع مسدودی امکان‌پذیر نیست.</div>
        <?php else: ?>
          <div class="panel booking-card">
            <div class="panel-head"><h3>➕ ثبت رزرو جدید</h3></div>
            <form method="POST" class="booking-steps">
              <div class="input-group">
                <label>۱. انتخاب تاریخ (فقط روزهای آینده)</label>
                <select name="res_date_data" required>
                  <?php
                  $blocked_days_arr = get_setting($pdo, 'blocked_days') ?: [];
                  $iranNow = new DateTime('now', new DateTimeZone('Asia/Tehran'));
                  $today = strtotime($iranNow->format('Y-m-d'));
                  $isAfterCutoff = ((int)$iranNow->format('H')) >= 23;
                  $dayOfWeek = date('w', $today);
                  $daysToSaturday = ($dayOfWeek == 6) ? 0 : -(($dayOfWeek + 1) % 7);
                  $startOfWeek = strtotime("$daysToSaturday day", $today);
                  $endOfWeek = strtotime("+6 day", $startOfWeek);
                  if ($today >= $endOfWeek) { $startOfWeek = strtotime("+7 day", $startOfWeek); }
                  for($i = 0; $i < 7; $i++) {
                      $time_unix = strtotime("+$i day", $startOfWeek);
                      $g_date = date('Y-m-d', $time_unix);
                      if($g_date <= date('Y-m-d')) continue;
                      if($isAfterCutoff && $g_date === date('Y-m-d', strtotime('+1 day'))) continue;
                      $day_name = get_day_name($g_date);
                      if(in_array($day_name, $blocked_days_arr)) continue;
                      $j = gregorian_to_jalali(date('Y', $time_unix), date('m', $time_unix), date('d', $time_unix));
                      echo "<option value='{$g_date}|{$day_name}'>$day_name - {$j[0]}/".sprintf('%02d',$j[1])."/".sprintf('%02d',$j[2])."</option>";
                  }
                  ?>
                </select>
              </div>
              <div class="input-group">
                <label>۲. انتخاب ساعت</label>
                <select name="res_time" required>
                  <option value="10:00-11:30">10:00 تا 11:30</option>
                  <option value="11:30-13:00">11:30 تا 13:00</option>
                  <option value="13:00-14:30">13:00 تا 14:30</option>
                  <option value="16:30-18:00">16:30 تا 18:00</option>
                  <option value="18:00-19:30">18:00 تا 19:30</option>
                  <option value="19:30-21:00">19:30 تا 21:00</option>
                </select>
              </div>
              <div class="input-group">
                <label>۳. انتخاب ست تجهیزات</label>
                <select name="set_name" required>
                  <option value="" disabled selected id="set_placeholder">لطفاً یک ست انتخاب کنید...</option>
                  <option value="Set 1">ست 1</option><option value="Set 2">ست 2</option>
                  <option value="Set 3">ست 3</option><option value="Set 4">ست 4</option>
                  <option value="Set 5">ست 5</option><option value="Set 6">ست 6</option>
                  <option value="Set 7">ست 7</option><option value="Set 8">ست 8</option>
                </select>
              </div>
              <button type="submit" name="book_class" id="submit_booking" class="btn btn-success btn-block">ثبت رزرو</button>
            </form>
          </div>
          <?php
          $active_res = $pdo->query("SELECT res_date, res_time, set_name FROM reservations WHERE status='active' AND res_date >= CURDATE()")->fetchAll(PDO::FETCH_ASSOC);
          $b_slots = $pdo->query("SELECT b_date, b_time FROM blocked_slots WHERE b_date >= CURDATE()")->fetchAll(PDO::FETCH_ASSOC);
          $blocked_sets_arr = get_setting($pdo, 'blocked_sets') ?: [];
          ?>
          <script>
          document.addEventListener('DOMContentLoaded', function() {
            const activeRes = <?= json_encode($active_res) ?>;
            const blockedSlots = <?= json_encode($b_slots) ?>;
            const globallyBlockedSets = <?= json_encode($blocked_sets_arr) ?>;

            const dateSelect = document.querySelector('select[name="res_date_data"]');
            const timeSelect = document.querySelector('select[name="res_time"]');
            const setSelect = document.querySelector('select[name="set_name"]');
            const submitBtn = document.getElementById('submit_booking');
            const setPlaceholder = document.getElementById('set_placeholder');

            function updateDynamicDropdowns() {
              if(!dateSelect || !timeSelect || !setSelect) return;
              const selectedDateRaw = dateSelect.value.split('|')[0];

              let timeHasValidOpt = false;
              Array.from(timeSelect.options).forEach(opt => {
                const isBlocked = blockedSlots.some(b => b.b_date === selectedDateRaw && b.b_time === opt.value);
                opt.style.display = isBlocked ? 'none' : '';
                opt.disabled = isBlocked;
                if(!isBlocked && timeSelect.value === opt.value) timeHasValidOpt = true;
              });
              if(!timeHasValidOpt) {
                const firstValidTime = Array.from(timeSelect.options).find(o => !o.disabled);
                if(firstValidTime) timeSelect.value = firstValidTime.value;
              }
              const currentSelectedTime = timeSelect.value;

              let availableSetsCount = 0;
              setSelect.value = "";
              Array.from(setSelect.options).forEach(opt => {
                if(opt.value === "") return;
                const isBooked = activeRes.some(r => r.res_date === selectedDateRaw && r.res_time === currentSelectedTime && r.set_name === opt.value);
                const isGloballyBlocked = globallyBlockedSets.includes(opt.value);
                const shouldHide = isBooked || isGloballyBlocked;
                opt.style.display = shouldHide ? 'none' : '';
                opt.disabled = shouldHide;
                if(!shouldHide) availableSetsCount++;
              });

              if (availableSetsCount === 0) {
                setPlaceholder.textContent = "در این تایم هیچ ستی آزاد نیست!";
                submitBtn.disabled = true;
              } else {
                setPlaceholder.textContent = "لطفاً یک ست انتخاب کنید...";
                submitBtn.disabled = false;
              }
            }
            if(dateSelect) dateSelect.addEventListener('change', updateDynamicDropdowns);
            if(timeSelect) timeSelect.addEventListener('change', updateDynamicDropdowns);
            updateDynamicDropdowns();
          });
          </script>
        <?php endif; ?>

      <?php elseif ($tab == 'files'): ?>
        <?php if ($is_blocked): ?>
          <div class="msg error">دسترسی به فایل‌ها تا زمان رفع مسدودی امکان‌پذیر نیست.</div>
        <?php else: ?>
          <div class="panel">
            <div class="panel-head"><h3>📁 جزوات آموزشی</h3></div>
            <div class="table-wrap">
              <table class="data-table">
                <thead><tr><th>نام جزوه</th><th>عملیات</th></tr></thead>
                <tbody>
                <?php
                $stm = $pdo->query("SELECT * FROM files ORDER BY uploaded_at DESC");
                while ($row = $stm->fetch()): ?>
                  <tr>
                    <td data-label="نام جزوه"><?= htmlspecialchars($row['file_name']) ?></td>
                    <td data-label="عملیات"><a href="<?= htmlspecialchars($row['file_path']) ?>" class="btn btn-sm inline-view-file">مشاهده فوری</a></td>
                  </tr>
                <?php endwhile; ?>
                </tbody>
              </table>
            </div>
            <div class="file-preview" id="filePreviewWrap">
              <div class="file-preview-head">
                <strong>نمایش جزوه</strong>
                <a id="openInNewTab" href="#" target="_blank" class="btn btn-sm btn-success">باز کردن در تب جدید</a>
              </div>
              <iframe id="filePreviewFrame" src=""></iframe>
            </div>
          </div>
          <script>
          document.addEventListener('DOMContentLoaded', function () {
            const fileLinks = document.querySelectorAll('.inline-view-file');
            const frame = document.getElementById('filePreviewFrame');
            const wrap = document.getElementById('filePreviewWrap');
            const openInNewTab = document.getElementById('openInNewTab');
            fileLinks.forEach(function (link) {
              link.addEventListener('click', function (e) {
                e.preventDefault();
                const fileUrl = this.getAttribute('href');
                frame.src = fileUrl;
                openInNewTab.href = fileUrl;
                wrap.classList.add('show');
                wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
              });
            });
          });
          </script>
        <?php endif; ?>
     <?php elseif ($tab == 'notes'): ?>
  <div class="panel">
    <div class="panel-head"><h3>📝 یادداشت‌های آموزشی من</h3></div>
    <?php
    $myNotesStm = $pdo->prepare("SELECT * FROM training_notes WHERE user_id = ? ORDER BY created_at DESC");
    $myNotesStm->execute([$user_id]);
    $myNotes = $myNotesStm->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <?php if (!$myNotes): ?>
      <div class="msg error">تاکنون یادداشتی از سوی مربی/مدیریت برای شما ثبت نشده است.</div>
    <?php else: foreach ($myNotes as $note): ?>
      <div class="announcement-item">
        <p><?= nl2br(htmlspecialchars($note['note_text'])) ?></p>
        <div class="a-meta">
          <span class="a-date" dir="ltr"><?= htmlspecialchars($note['created_at']) ?></span>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
<?php endif; ?>
</div>
</main>
</div>

<script>
/* ================= موتور پاپ‌آپ عمومی (اطلاعیه + نتیجه رزرو) ================= */
(function(){
  const overlay = document.createElement('div');
  overlay.className = 'modal-overlay';
  overlay.innerHTML =
    '<div class="modal-box">' +
      '<div class="modal-icon">🔔</div>' +
      '<div class="modal-title"></div>' +
      '<div class="modal-text"></div>' +
      '<div class="modal-counter"></div>' +
      '<button type="button" class="btn btn-success modal-close-btn">متوجه شدم</button>' +
    '</div>';
  document.body.appendChild(overlay);

  const box       = overlay.querySelector('.modal-box');
  const titleEl   = overlay.querySelector('.modal-title');
  const textEl    = overlay.querySelector('.modal-text');
  const counterEl = overlay.querySelector('.modal-counter');
  const closeBtn  = overlay.querySelector('.modal-close-btn');

  const queue = [];
  let showing = false;

  function showNext(){
    if (queue.length === 0) { showing = false; overlay.classList.remove('show'); return; }
    showing = true;
    const item = queue.shift();
    box.className = 'modal-box ' + (item.type || '');
    titleEl.textContent = item.title || '';
    textEl.textContent = item.text || '';
    counterEl.textContent = queue.length > 0 ? ('(' + queue.length + ' اعلان دیگر در صف)') : '';
    overlay.classList.add('show');
  }
  function closeModal(){ overlay.classList.remove('show'); setTimeout(showNext, 200); }

  closeBtn.addEventListener('click', closeModal);
  overlay.addEventListener('click', function(e){ if (e.target === overlay) closeModal(); });

  window.showAppPopup = function(item){
    queue.push(item);
    if (!showing) showNext();
  };
})();

/* ================= (مورد ۳) پاپ‌آپ نتیجه رزرو/لغو ================= */
document.addEventListener('DOMContentLoaded', function(){
  <?php if ($popupType && $popupText): ?>
  showAppPopup({
    type: '<?= $popupType ?>',
    title: '<?= $popupType === "success" ? "عملیات موفق" : "خطا در عملیات" ?>',
    text: <?= json_encode($popupText, JSON_UNESCAPED_UNICODE) ?>
  });
  <?php endif; ?>

  const announcementsToPopup = <?= json_encode(array_values($announcementsForPopup), JSON_UNESCAPED_UNICODE) ?>;
  announcementsToPopup.forEach(function(a){
    showAppPopup({ type: 'announce', title: '📢 اطلاعیه عمومی', text: a.message });
  });
});

/* ================= (موارد ۱ و ۲) Ajax Polling برای اطلاعیه جدید و زنده نگه‌داشتن نشست ================= */
(function(){
  let lastKnownId = <?= (int)(!empty($announcements) ? max(array_column($announcements, 'id')) : 0) ?>;
  setInterval(function(){
    fetch('poll.php?last_id=' + lastKnownId, { credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data && data.announcements && data.announcements.length){
          data.announcements.slice().reverse().forEach(function(a){
            showAppPopup({ type: 'announce', title: '📢 اطلاعیه جدید', text: a.message });
            if (parseInt(a.id) > lastKnownId) lastKnownId = parseInt(a.id);
          });
        }
      })
      .catch(function(){});
  }, 12000);
})();
</script>

<script>
  const menuToggle = document.getElementById('menuToggle');
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('overlay');
  function closeSidebar(){ sidebar.classList.remove('open'); overlay.classList.remove('show'); }
  menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('open'); overlay.classList.toggle('show'); });
  overlay?.addEventListener('click', closeSidebar);
</script>
</body>
</html>