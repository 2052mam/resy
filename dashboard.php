<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$tab = $_GET['tab'] ?? 'stats';
if (!in_array($tab, ['stats', 'bookings', 'new_book', 'files', 'notes'], true)) {
    $tab = 'stats';
}
$msg = '';

// جلوگیری از دسترسی به بخش «رزرو جدید» در ساعات غیرمجاز (۲۲:۰۰ شب تا ۱۰:۰۰ صبح به وقت تهران)
if ($tab === 'new_book' && !is_booking_window_open()) {
    $_SESSION['booking_closed_popup'] = true;
    header("Location: dashboard.php?tab=stats");
    exit;
}

$showBookingClosedPopup = false;
if (!empty($_SESSION['booking_closed_popup'])) {
    $showBookingClosedPopup = true;
    unset($_SESSION['booking_closed_popup']);
}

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
    $rawDateData = $_POST['res_date_data'] ?? '';
    $dateParts = explode('|', $rawDateData);
    $date = trim($dateParts[0] ?? '');
    $time = trim($_POST['res_time'] ?? '');
    $set  = trim($_POST['set_name'] ?? '');

    $iranNow = get_tehran_now();
    $today_str = $iranNow->format('Y-m-d');
    $tomorrow_str = $iranNow->modify('+1 day')->format('Y-m-d');
    $window_allowed_sets = get_window_allowed_sets($iranNow);
    $valid_times = ['10:00-11:30', '11:30-13:00', '13:00-14:30', '16:30-18:00', '18:00-19:30', '19:30-21:00'];

    $blocked_days = get_setting($pdo, 'blocked_days') ?: [];
    $blocked_sets = get_setting($pdo, 'blocked_sets') ?: [];

    if (!is_booking_window_open($iranNow)) {
        $msg = "<div class='msg error'>" . nl2br(htmlspecialchars(get_booking_closed_warning_text())) . "</div>";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
        $msg = "<div class='msg error'>تاریخ انتخاب شده معتبر نیست.</div>";
    } elseif ($date <= $today_str) {
        $msg = "<div class='msg error'>امکان رزرو برای امروز یا روزهای گذشته وجود ندارد. لطفاً تاریخ دیگری را انتخاب کنید.</div>";
    } elseif ($date !== $tomorrow_str) {
        $msg = "<div class='msg error'>امکان رزرو فقط برای روز فردا وجود دارد و رزرو چند روز جلوتر مجاز نیست.</div>";
    } elseif (!in_array($time, $valid_times, true)) {
        $msg = "<div class='msg error'>ساعت انتخاب شده معتبر نیست.</div>";
    } elseif (empty($set)) {
        $msg = "<div class='msg error'>لطفاً یک ست تجهیزات را انتخاب کنید. اگر ستی نمایش داده نمی‌شود یعنی ظرفیت در این ساعت تکمیل است.</div>";
    } else {
        $day_name = get_day_name($date);
        $chk_slot = $pdo->prepare("SELECT id FROM blocked_slots WHERE b_date = ? AND b_time = ?");
        $chk_slot->execute([$date, $time]);
        $is_time_blocked = $chk_slot->rowCount() > 0;

        if (in_array($day_name, $blocked_days, true) || in_array($set, $blocked_sets, true) || $is_time_blocked) {
            $msg = "<div class='msg error'>این روز، ساعت یا تجهیزات توسط مدیریت بسته شده است.</div>";
        } elseif (!in_array($set, $window_allowed_sets, true)) {
            $msg = "<div class='msg error'>رزرو این ست در بازه زمانی فعلی مجاز نیست.</div>";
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
        <?php elseif (!is_booking_window_open()): ?>
          <div class="msg error"><?= nl2br(htmlspecialchars(get_booking_closed_warning_text())) ?></div>
        <?php else: ?>
          <?php
          $iranNowBooking    = get_tehran_now();
          $tomorrowDt        = $iranNowBooking->modify('+1 day');
          $tomorrow_g_date   = $tomorrowDt->format('Y-m-d');
          $tomorrow_day_name = get_day_name($tomorrow_g_date);
          $jTomorrow         = gregorian_to_jalali((int)$tomorrowDt->format('Y'), (int)$tomorrowDt->format('m'), (int)$tomorrowDt->format('d'));
          $tomorrow_j_str    = $jTomorrow[0] . '/' . sprintf('%02d', $jTomorrow[1]) . '/' . sprintf('%02d', $jTomorrow[2]);

          $blocked_days_arr  = get_setting($pdo, 'blocked_days') ?: [];
          $blocked_sets_arr  = get_setting($pdo, 'blocked_sets') ?: [];
          $windowAllowedNow  = get_window_allowed_sets($iranNowBooking);

          $activeResStmt = $pdo->prepare("SELECT res_date, res_time, set_name FROM reservations WHERE status = 'active' AND res_date = ?");
          $activeResStmt->execute([$tomorrow_g_date]);
          $active_res = $activeResStmt->fetchAll(PDO::FETCH_ASSOC);

          $bSlotsStmt = $pdo->prepare("SELECT b_date, b_time FROM blocked_slots WHERE b_date = ?");
          $bSlotsStmt->execute([$tomorrow_g_date]);
          $b_slots = $bSlotsStmt->fetchAll(PDO::FETCH_ASSOC);

          $blockedTimesMap = [];
          foreach ($b_slots as $bs) {
              $blockedTimesMap[$bs['b_time']] = true;
          }

          $allTimeOptions = [
              '10:00-11:30' => '10:00 تا 11:30',
              '11:30-13:00' => '11:30 تا 13:00',
              '13:00-14:30' => '13:00 تا 14:30',
              '16:30-18:00' => '16:30 تا 18:00',
              '18:00-19:30' => '18:00 تا 19:30',
              '19:30-21:00' => '19:30 تا 21:00',
          ];
          $allSetOptions = [
              'Set 1' => 'ست 1', 'Set 2' => 'ست 2',
              'Set 3' => 'ست 3', 'Set 4' => 'ست 4',
              'Set 5' => 'ست 5', 'Set 6' => 'ست 6',
              'Set 7' => 'ست 7', 'Set 8' => 'ست 8',
          ];
          $is_tomorrow_day_blocked = in_array($tomorrow_day_name, $blocked_days_arr, true);
          ?>
          <div class="panel booking-card" id="bookingPanelCard">
            <div class="panel-head"><h3>➕ ثبت رزرو جدید</h3></div>
            <?php if ($is_tomorrow_day_blocked): ?>
              <div class="msg error" style="margin-bottom:0;">امکان رزرو فقط برای روز فردا وجود دارد و روز فردا (<?= htmlspecialchars($tomorrow_day_name . ' - ' . $tomorrow_j_str) ?>) توسط مدیریت بسته شده است.</div>
            <?php else: ?>
              <form method="POST" class="booking-steps" id="bookingWizardForm">
                <div class="input-group">
                  <label>۱. انتخاب تاریخ (فقط روزهای آینده)</label>
                  <select name="res_date_data" required>
                    <option value="<?= htmlspecialchars($tomorrow_g_date . '|' . $tomorrow_day_name) ?>"><?= htmlspecialchars($tomorrow_day_name . ' - ' . $tomorrow_j_str) ?></option>
                  </select>
                </div>
                <div class="input-group">
                  <label>۲. انتخاب ساعت</label>
                  <select name="res_time" required>
                    <?php foreach ($allTimeOptions as $tVal => $tLabel): ?>
                      <?php if (!isset($blockedTimesMap[$tVal])): ?>
                        <option value="<?= htmlspecialchars($tVal) ?>"><?= htmlspecialchars($tLabel) ?></option>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="input-group">
                  <label>۳. انتخاب ست تجهیزات</label>
                  <select name="set_name" required>
                    <option value="" disabled selected id="set_placeholder">لطفاً یک ست انتخاب کنید...</option>
                    <?php foreach ($allSetOptions as $sVal => $sLabel): ?>
                      <?php if (in_array($sVal, $windowAllowedNow, true) && !in_array($sVal, $blocked_sets_arr, true)): ?>
                        <option value="<?= htmlspecialchars($sVal) ?>"><?= htmlspecialchars($sLabel) ?></option>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" name="book_class" id="submit_booking" class="btn btn-success btn-block">ثبت رزرو</button>
              </form>
            <?php endif; ?>
          </div>
          <script>
          document.addEventListener('DOMContentLoaded', function() {
            const activeRes = <?= json_encode($active_res, JSON_UNESCAPED_UNICODE) ?>;
            const blockedSlots = <?= json_encode($b_slots, JSON_UNESCAPED_UNICODE) ?>;
            const globallyBlockedSets = <?= json_encode(array_values($blocked_sets_arr), JSON_UNESCAPED_UNICODE) ?>;
            const closedWarningMsg = <?= json_encode(get_booking_closed_warning_text(), JSON_UNESCAPED_UNICODE) ?>;

            const allTimes = [
              { value: '10:00-11:30', label: '10:00 تا 11:30' },
              { value: '11:30-13:00', label: '11:30 تا 13:00' },
              { value: '13:00-14:30', label: '13:00 تا 14:30' },
              { value: '16:30-18:00', label: '16:30 تا 18:00' },
              { value: '18:00-19:30', label: '18:00 تا 19:30' },
              { value: '19:30-21:00', label: '19:30 تا 21:00' }
            ];
            const allSets = [
              { value: 'Set 1', label: 'ست 1' },
              { value: 'Set 2', label: 'ست 2' },
              { value: 'Set 3', label: 'ست 3' },
              { value: 'Set 4', label: 'ست 4' },
              { value: 'Set 5', label: 'ست 5' },
              { value: 'Set 6', label: 'ست 6' },
              { value: 'Set 7', label: 'ست 7' },
              { value: 'Set 8', label: 'ست 8' }
            ];

            const panelCard  = document.getElementById('bookingPanelCard');
            const dateSelect = document.querySelector('select[name="res_date_data"]');
            const timeSelect = document.querySelector('select[name="res_time"]');
            const setSelect  = document.querySelector('select[name="set_name"]');
            const submitBtn  = document.getElementById('submit_booking');
            let closedHandled = false;

            function getCurrentTehranHour() {
              const sec = typeof window.getTehranSecondsOfDay === 'function'
                ? window.getTehranSecondsOfDay()
                : <?= (int)get_tehran_seconds_of_day($iranNowBooking) ?>;
              return Math.floor(sec / 3600);
            }

            function getWindowBucket(hour) {
              if (hour < 10 || hour >= 22) return 0;
              if (hour < 13) return 1;
              if (hour < 16) return 2;
              if (hour < 19) return 3;
              return 4;
            }

            function getWindowAllowedSetsByHour(hour) {
              if (hour < 10 || hour >= 22) return [];
              if (hour < 13) return ['Set 1', 'Set 2'];
              if (hour < 16) return ['Set 1', 'Set 2', 'Set 3', 'Set 4'];
              if (hour < 19) return ['Set 1', 'Set 2', 'Set 3', 'Set 4', 'Set 5', 'Set 6'];
              return ['Set 1', 'Set 2', 'Set 3', 'Set 4', 'Set 5', 'Set 6', 'Set 7', 'Set 8'];
            }

            function handleClosedWindowLive() {
              if (closedHandled) return;
              closedHandled = true;
              if (panelCard) {
                const errDiv = document.createElement('div');
                errDiv.className = 'msg error';
                errDiv.style.marginBottom = '0';
                errDiv.style.whiteSpace = 'pre-line';
                errDiv.textContent = closedWarningMsg;
                const formEl = document.getElementById('bookingWizardForm');
                if (formEl) {
                  formEl.remove();
                  panelCard.appendChild(errDiv);
                }
              }
              if (typeof window.showBookingClosedPopup === 'function') {
                window.showBookingClosedPopup(function() {
                  window.location.href = 'dashboard.php?tab=stats';
                });
              }
            }

            function updateDynamicDropdowns(preserveSetSelection) {
              const hour = getCurrentTehranHour();
              if (hour < 10 || hour >= 22) {
                handleClosedWindowLive();
                return;
              }
              if (!dateSelect || !timeSelect || !setSelect || !submitBtn) return;

              const selectedDateRaw = (dateSelect.value || '').split('|')[0];
              const prevTime = timeSelect.value;
              const prevSet  = preserveSetSelection ? setSelect.value : '';

              // بازسازی لیست ساعات مجاز (حذف کامل ساعات بسته شده توسط مدیریت)
              timeSelect.innerHTML = '';
              let validTimes = [];
              allTimes.forEach(function(t) {
                const isBlocked = blockedSlots.some(function(b) {
                  return b.b_date === selectedDateRaw && b.b_time === t.value;
                });
                if (!isBlocked) {
                  validTimes.push(t);
                  const opt = document.createElement('option');
                  opt.value = t.value;
                  opt.textContent = t.label;
                  timeSelect.appendChild(opt);
                }
              });

              if (validTimes.length === 0) {
                const emptyTimeOpt = document.createElement('option');
                emptyTimeOpt.value = '';
                emptyTimeOpt.disabled = true;
                emptyTimeOpt.selected = true;
                emptyTimeOpt.textContent = 'همه ساعات این روز بسته شده است!';
                timeSelect.appendChild(emptyTimeOpt);

                setSelect.innerHTML = '';
                const ph = document.createElement('option');
                ph.value = '';
                ph.disabled = true;
                ph.selected = true;
                ph.id = 'set_placeholder';
                ph.textContent = 'در این تایم هیچ ستی آزاد نیست!';
                setSelect.appendChild(ph);
                submitBtn.disabled = true;
                return;
              }

              if (validTimes.some(function(t) { return t.value === prevTime; })) {
                timeSelect.value = prevTime;
              } else {
                timeSelect.value = validTimes[0].value;
              }
              const currentSelectedTime = timeSelect.value;

              // بازسازی لیست ست‌ها (فقط ست‌های مجاز در بازه ساعتی فعلی + باز در تنظیمات مدیریت + رزرو نشده)
              const windowAllowedSets = getWindowAllowedSetsByHour(hour);
              setSelect.innerHTML = '';
              const placeholderOpt = document.createElement('option');
              placeholderOpt.value = '';
              placeholderOpt.disabled = true;
              placeholderOpt.selected = true;
              placeholderOpt.id = 'set_placeholder';
              setSelect.appendChild(placeholderOpt);

              let availableSets = [];
              allSets.forEach(function(s) {
                if (!windowAllowedSets.includes(s.value)) return;
                if (globallyBlockedSets.includes(s.value)) return;
                const isBooked = activeRes.some(function(r) {
                  return r.res_date === selectedDateRaw && r.res_time === currentSelectedTime && r.set_name === s.value;
                });
                if (isBooked) return;
                availableSets.push(s);
                const opt = document.createElement('option');
                opt.value = s.value;
                opt.textContent = s.label;
                setSelect.appendChild(opt);
              });

              if (availableSets.length === 0) {
                placeholderOpt.textContent = 'در این تایم هیچ ستی آزاد نیست!';
                submitBtn.disabled = true;
              } else {
                placeholderOpt.textContent = 'لطفاً یک ست انتخاب کنید...';
                if (prevSet && availableSets.some(function(s) { return s.value === prevSet; })) {
                  placeholderOpt.selected = false;
                  setSelect.value = prevSet;
                }
                submitBtn.disabled = false;
              }
            }

            if (dateSelect) dateSelect.addEventListener('change', function() { updateDynamicDropdowns(false); });
            if (timeSelect) timeSelect.addEventListener('change', function() { updateDynamicDropdowns(false); });
            updateDynamicDropdowns(false);

            let lastBucket = getWindowBucket(getCurrentTehranHour());
            setInterval(function() {
              const curHour = getCurrentTehranHour();
              const curBucket = getWindowBucket(curHour);
              if (curBucket !== lastBucket) {
                lastBucket = curBucket;
                if (curBucket === 0) {
                  handleClosedWindowLive();
                } else {
                  updateDynamicDropdowns(true);
                }
              }
            }, 1000);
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
  let currentOnClose = null;

  function showNext(){
    if (queue.length === 0) { showing = false; overlay.classList.remove('show'); return; }
    showing = true;
    const item = queue.shift();
    currentOnClose = typeof item.onClose === 'function' ? item.onClose : null;
    box.className = 'modal-box ' + (item.type || '');
    titleEl.textContent = item.title || '';
    textEl.textContent = item.text || '';
    counterEl.textContent = queue.length > 0 ? ('(' + queue.length + ' اعلان دیگر در صف)') : '';
    overlay.classList.add('show');
  }
  function closeModal(){
    overlay.classList.remove('show');
    const cb = currentOnClose;
    currentOnClose = null;
    if (cb) { cb(); }
    setTimeout(showNext, 200);
  }

  closeBtn.addEventListener('click', closeModal);
  overlay.addEventListener('click', function(e){ if (e.target === overlay) closeModal(); });

  window.showAppPopup = function(item){
    queue.push(item);
    if (!showing) showNext();
  };
})();

/* ================= (مورد ۳) پاپ‌آپ نتیجه رزرو/لغو ================= */
document.addEventListener('DOMContentLoaded', function(){
  <?php if (!empty($showBookingClosedPopup)): ?>
  if (typeof window.showBookingClosedPopup === 'function') {
    window.showBookingClosedPopup();
  } else {
    showAppPopup({
      type: 'error',
      title: 'عدم امکان ثبت رزرو',
      text: <?= json_encode(get_booking_closed_warning_text(), JSON_UNESCAPED_UNICODE) ?>
    });
  }
  <?php endif; ?>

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
        if (data && typeof data.tehran_sec === 'number' && typeof window.reSyncTehranClock === 'function') {
          window.reSyncTehranClock(data.tehran_sec);
        }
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