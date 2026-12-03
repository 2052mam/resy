<?php
require 'config.php';
if (!isset($_SESSION['admin_logged_in'])) { header("Location: admin_login.php"); exit; }
$tab = $_GET['tab'] ?? 'bookings';
$msg = '';
$dayFilter = $_GET['day_filter'] ?? '';

// اگر ادمین هیچ فیلتری اعمال نکرده باشد (اولین ورود به تب)، پیش‌فرض روی «امروز» تنظیم می‌شود
$hasAnyFilter = isset($_GET['day_filter']) || isset($_GET['sort_date']) || isset($_GET['sort_time']) || isset($_GET['q']) || isset($_GET['date_filter']) || isset($_GET['show_all']);
$dateFilter = $_GET['date_filter'] ?? (!$hasAnyFilter ? date('Y-m-d') : '');

$sortDate = $_GET['sort_date'] ?? 'DESC';
$sortTime = $_GET['sort_time'] ?? 'ASC';
$userSearch = trim($_GET['q'] ?? '');
if (!in_array($sortDate, ['ASC', 'DESC'], true)) { $sortDate = 'DESC'; }
if (!in_array($sortTime, ['ASC', 'DESC'], true)) { $sortTime = 'ASC'; }

if (isset($_POST['add_announcement'])) {
    $announcement = trim($_POST['announcement_message'] ?? '');
    if ($announcement !== '') {
        // ثبت صریح زمان تهران تا تأخیر/جابه‌جایی تاریخ در نیمه‌شب رخ ندهد
        $nowTehran = (new DateTime('now', new DateTimeZone('Asia/Tehran')))->format('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO announcements (message, is_active, created_at) VALUES (?, 1, ?)")->execute([$announcement, $nowTehran]);
        $msg = "<div class='msg success'>اطلاعیه عمومی منتشر شد و بلافاصله برای کارآموزان فعال می‌شود.</div>";
    } else {
        $msg = "<div class='msg error'>متن اطلاعیه نمی‌تواند خالی باشد.</div>";
    }
}
/* ---------- مدیریت یادداشت‌های آموزشی ---------- */
if (isset($_POST['add_note'])) {
    $noteUserId = (int)($_POST['note_user_id'] ?? 0);
    $noteText = trim($_POST['note_text'] ?? '');
    if ($noteUserId > 0 && $noteText !== '') {
        $pdo->prepare("INSERT INTO training_notes (user_id, note_text) VALUES (?, ?)")
            ->execute([$noteUserId, $noteText]);
        $msg = "<div class='msg success'>یادداشت آموزشی با موفقیت ثبت شد.</div>";
    } else {
        $msg = "<div class='msg error'>متن یادداشت نمی‌تواند خالی باشد.</div>";
    }
}

if (isset($_POST['delete_note'])) {
    $pdo->prepare("DELETE FROM training_notes WHERE id = ?")->execute([(int)$_POST['note_id']]);
    $msg = "<div class='msg success'>یادداشت حذف شد.</div>";
}
if (isset($_POST['delete_announcement'])) {
    $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([$_POST['announcement_id']]);
    $msg = "<div class='msg success'>اطلاعیه حذف شد.</div>";
}
if (isset($_POST['delete_file'])) {
    $stmt = $pdo->prepare("SELECT file_path FROM files WHERE id = ?");
    $stmt->execute([$_POST['file_id']]);
    $file = $stmt->fetch();
    if ($file) {
        if (file_exists($file['file_path'])) { unlink($file['file_path']); }
        $pdo->prepare("DELETE FROM files WHERE id = ?")->execute([$_POST['file_id']]);
        $msg = "<div class='msg success'>فایل جزوه با موفقیت حذف شد.</div>";
    }
}
if (isset($_POST['change_res_status'])) {
    $newStatus = $_POST['change_res_status'];
    $allowedStatuses = ['active', 'attended', 'absent', 'canceled_by_admin'];
    if (!in_array($newStatus, $allowedStatuses, true)) {
        $newStatus = 'active';
    }
    $resId = (int)$_POST['res_id'];
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $stm = $pdo->prepare("SELECT user_id, status FROM reservations WHERE id = ?");
    $stm->execute([$resId]);
    $reservation = $stm->fetch(PDO::FETCH_ASSOC);
    $resultOk = false;
    $resultMsg = '';
    $finalStatus = $newStatus;
    if ($reservation) {
        $oldStatus = $reservation['status'];
        $userId = (int)$reservation['user_id'];
        // اگر همان وضعیت فعلی کلیک شد، به active برمی‌گرداند (امکان لغو اشتباه)
        if ($oldStatus === $newStatus && $newStatus !== 'active') {
            $newStatus = 'active';
        }
        $finalStatus = $newStatus;
        $deltaAttendance = 0;
        if ($oldStatus !== 'attended' && $newStatus === 'attended') { $deltaAttendance = 1; }
        elseif ($oldStatus === 'attended' && $newStatus !== 'attended') { $deltaAttendance = -1; }
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?")->execute([$newStatus, $resId]);
            if ($deltaAttendance !== 0) {
                $pdo->prepare("UPDATE users SET attendance_count = GREATEST(0, COALESCE(attendance_count, 0) + ?) WHERE id = ?")->execute([$deltaAttendance, $userId]);
            }
            $pdo->commit();
            $resultOk = true;
            $resultMsg = 'وضعیت رزرو بروزرسانی شد.';
            $msg = "<div class='msg success'>وضعیت رزرو بروزرسانی شد.</div>";
        } catch (Throwable $e) {
            $pdo->rollBack();
            $resultMsg = 'بروزرسانی وضعیت انجام نشد. دوباره تلاش کنید.';
            $msg = "<div class='msg error'>بروزرسانی وضعیت انجام نشد. دوباره تلاش کنید.</div>";
        }
    } else {
        $resultMsg = 'رزرو یافت نشد.';
        $msg = "<div class='msg error'>رزرو یافت نشد.</div>";
    }
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => $resultOk,
            'status' => $finalStatus,
            'message' => $resultMsg
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
if (isset($_POST['hide_reservation'])) {
    $pdo->prepare("UPDATE reservations SET deleted_by_admin = 1 WHERE id = ?")->execute([$_POST['res_id']]);
    $msg = "<div class='msg success'>رزرو از لیست مدیریت حذف شد.</div>";
}
if (isset($_POST['clear_all_history'])) {
    $pdo->exec("UPDATE reservations SET deleted_by_admin = 1 WHERE status != 'active'");
    $msg = "<div class='msg success'>همه رزروهای غیرفعال از لیست پنهان شدند.</div>";
}
if (isset($_POST['update_user'])) {
    $uId = (int)($_POST['u_id'] ?? 0);
    $attendanceCount = max(0, (int)($_POST['attendance_count'] ?? 0));
    $weeklyResLimit = max(0, (int)($_POST['weekly_res_limit'] ?? 3));
    $status = in_array(($_POST['status'] ?? 'active'), ['active', 'blocked'], true) ? $_POST['status'] : 'active';
    $totalTuition = trim($_POST['total'] ?? '');
    $paidTuition  = trim($_POST['paid'] ?? '');

    $pdo->prepare("UPDATE users SET total_tuition=?, paid_tuition=?, attendance_count=?, weekly_res_limit=?, status=? WHERE id=?")
        ->execute([$totalTuition, $paidTuition, $attendanceCount, $weeklyResLimit, $status, $uId]);

    // پردازش اقساط پویا
    $amounts = $_POST['inst_amount'] ?? [];
    $dates   = $_POST['inst_date'] ?? [];

    if (is_array($amounts) && is_array($dates) && $uId > 0) {
        $pdo->beginTransaction();
        try {
            // فقط اقساط پرداخت‌نشده را پاک می‌کنیم تا سابقه پرداخت حفظ شود
            $pdo->prepare("DELETE FROM user_installments WHERE user_id = ? AND status = 'pending'")->execute([$uId]);

            $no = 1;
            // شماره بعدی را از اقساط پرداخت‌شده ادامه می‌دهیم
            $maxNo = $pdo->prepare("SELECT COALESCE(MAX(installment_no),0) FROM user_installments WHERE user_id = ?");
            $maxNo->execute([$uId]);
            $no = (int)$maxNo->fetchColumn() + 1;

            $count = max(count($amounts), count($dates));
            for ($i = 0; $i < $count; $i++) {
                $amtRaw = isset($amounts[$i]) ? (string)$amounts[$i] : '0';
                $amt = (int)preg_replace('/[^0-9]/', '', $amtRaw);
                $dt  = isset($dates[$i]) ? trim($dates[$i]) : '';
                if ($amt <= 0 && $dt === '') continue;
                $pdo->prepare("INSERT INTO user_installments (user_id, installment_no, amount, due_date_jalali, status) VALUES (?, ?, ?, ?, 'pending')")
                    ->execute([$uId, $no, $amt, $dt]);
                $no++;
            }

            // به‌روزرسانی باقیمانده: شهریه پرداخت‌شده قابل ویرایش توسط ادمین است
            // حداقل برابر جمع اقساط پرداخت‌شده از درگاه نگه داشته می‌شود
            $sumPaidInst = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM user_installments WHERE user_id = ? AND status = 'paid'");
            $sumPaidInst->execute([$uId]);
            $paidFromInst = (int)$sumPaidInst->fetchColumn();

            $paidClean = preg_replace('/[^0-9]/', '', (string)$paidTuition);
            $paidNum = ($paidClean !== '' && is_numeric($paidClean)) ? (int)$paidClean : $paidFromInst;
            if ($paidNum < $paidFromInst) {
                $paidNum = $paidFromInst;
            }

            $totalNum = is_numeric(str_replace([',', '،', ' '], '', $totalTuition)) ? (int)str_replace([',', '،', ' '], '', $totalTuition) : 0;
            $rem = max(0, $totalNum - $paidNum);
            $pdo->prepare("UPDATE users SET paid_tuition = ?, rem_tuition = ? WHERE id = ?")
                ->execute([(string)$paidNum, (string)$rem, $uId]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
        }
    } else if ($uId > 0) {
        // بدون تغییر اقساط هم باقیمانده را بر اساس فیلدهای واردشده به‌روز کن
        $totalNum = is_numeric(str_replace([',', '،', ' '], '', $totalTuition)) ? (int)str_replace([',', '،', ' '], '', $totalTuition) : 0;
        $paidClean = preg_replace('/[^0-9]/', '', (string)$paidTuition);
        $paidNum = ($paidClean !== '' && is_numeric($paidClean)) ? (int)$paidClean : 0;
        $rem = max(0, $totalNum - $paidNum);
        $pdo->prepare("UPDATE users SET paid_tuition = ?, rem_tuition = ? WHERE id = ?")
            ->execute([(string)$paidNum, (string)$rem, $uId]);
    }

    try { check_and_update_overdue_installments($pdo); } catch (Throwable $e) {}

    $msg = "<div class='msg success'>اطلاعات کارآموز و اقساط بروز شد.</div>";
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => 'اطلاعات کارآموز و اقساط بروز شد.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
if (isset($_POST['delete_user'])) {
    $uId = (int)$_POST['u_id'];
    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM reservations WHERE user_id = ?")->execute([$uId]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uId]);
        $pdo->commit();
        $msg = "<div class='msg success'>کارآموز و سوابق رزرو او کاملاً حذف شد.</div>";
    } catch (Throwable $e) {
        $pdo->rollBack();
        $msg = "<div class='msg error'>حذف کارآموز انجام نشد. دوباره تلاش کنید.</div>";
    }
}
if (isset($_POST['add_blocked_slot'])) {
    $pdo->prepare("INSERT INTO blocked_slots (b_date, b_time) VALUES (?, ?)")->execute([$_POST['b_date'], $_POST['b_time']]);
    $msg = "<div class='msg success'>ساعت مورد نظر در تاریخ انتخاب شده مسدود شد.</div>";
}
if (isset($_POST['del_blocked_slot'])) {
    $pdo->prepare("DELETE FROM blocked_slots WHERE id = ?")->execute([$_POST['slot_id']]);
    $msg = "<div class='msg success'>مسدودی حذف شد.</div>";
}
if (isset($_POST['save_settings'])) {
    $all_days = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
    $all_sets = ['Set 1', 'Set 2', 'Set 3', 'Set 4', 'Set 5', 'Set 6', 'Set 7', 'Set 8'];
    $allowed_days = isset($_POST['allowed_days']) ? array_keys($_POST['allowed_days']) : [];
    $allowed_sets = isset($_POST['allowed_sets']) ? array_keys($_POST['allowed_sets']) : [];
    $blocked_days_array = array_diff($all_days, $allowed_days);
    $blocked_sets_array = array_diff($all_sets, $allowed_sets);
    $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('blocked_days', ?)")->execute([json_encode(array_values($blocked_days_array), JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES ('blocked_sets', ?)")->execute([json_encode(array_values($blocked_sets_array), JSON_UNESCAPED_UNICODE)]);
    $msg = "<div class='msg success'>تنظیمات کلی مسدودی ذخیره شد.</div>";
}
if (isset($_POST['upload_file'])) {
    $name = trim($_POST['file_name'] ?? '');
    $upload_dir = __DIR__ . "/uploads";
    if (!file_exists($upload_dir)) { mkdir($upload_dir, 0777, true); }
    if ($name !== '' && isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES["file"]["tmp_name"];
        $file_name_original = basename($_FILES["file"]["name"]);
        $newFileName = time() . "_" . $file_name_original;
        $target_file = $upload_dir . "/" . $newFileName;
        $db_path = "uploads/" . $newFileName;
        if (move_uploaded_file($file_tmp, $target_file)) {
            $pdo->prepare("INSERT INTO files (file_name, file_path) VALUES (?, ?)")->execute([$name, $db_path]);
            $msg = "<div class='msg success'>فایل آپلود شد.</div>";
        }
    }
}

/* ========== مدیریت دوره‌های ویدیویی ========== */
if (isset($_POST['add_course'])) {
    $banner = trim($_POST['banner'] ?? '');
    // آپلود فایل بنر (اولویت بالاتر از لینک)
    if (!empty($_FILES['banner_file']['tmp_name']) && $_FILES['banner_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads';
        if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
        $ext = strtolower(pathinfo($_FILES['banner_file']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif','webp'];
        if (in_array($ext, $allowed, true)) {
            $newName = 'banner_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES['banner_file']['tmp_name'], $upload_dir . '/' . $newName)) {
                $banner = 'uploads/' . $newName;
            }
        }
    }
    $pdo->prepare("INSERT INTO courses (title, short_desc, full_desc, banner, price, course_type, sessions_count, total_duration, is_active) VALUES (?,?,?,?,?,?,?,?,1)")
        ->execute([
            trim($_POST['title'] ?? ''),
            trim($_POST['short_desc'] ?? ''),
            trim($_POST['full_desc'] ?? ''),
            $banner,
            (int)preg_replace('/\D/', '', $_POST['price'] ?? '0'),
            in_array($_POST['course_type'] ?? '', ['free','paid','locked']) ? $_POST['course_type'] : 'free',
            (int)($_POST['sessions_count'] ?? 0),
            trim($_POST['total_duration'] ?? '')
        ]);
    $msg = "<div class='msg success'>دوره با موفقیت اضافه شد.</div>";
}
if (isset($_POST['delete_course'])) {
    $pdo->prepare("DELETE FROM courses WHERE id=?")->execute([(int)$_POST['course_id']]);
    $msg = "<div class='msg success'>دوره حذف شد.</div>";
}
if (isset($_POST['add_lesson'])) {
    $pdo->prepare("INSERT INTO course_lessons (course_id, title, video_url, duration, sort_order) VALUES (?,?,?,?,?)")
        ->execute([(int)$_POST['course_id'], trim($_POST['lesson_title']??''), trim($_POST['video_url']??''), trim($_POST['duration']??''), (int)($_POST['sort_order']??0)]);
    $msg = "<div class='msg success'>جلسه اضافه شد.</div>";
}
if (isset($_POST['delete_lesson'])) {
    $pdo->prepare("DELETE FROM course_lessons WHERE id=?")->execute([(int)$_POST['lesson_id']]);
    $msg = "<div class='msg success'>جلسه حذف شد.</div>";
}
if (isset($_POST['enroll_user_course'])) {
    $cid = (int)$_POST['course_id'];
    $uid = (int)($_POST['enroll_user_id'] ?? 0);
    if ($uid <= 0) {
        $searchKey = trim($_POST['user_search'] ?? '');
        if ($searchKey !== '') {
            $uSt = $pdo->prepare("SELECT id FROM users WHERE mobile = ? OR national_id = ? LIMIT 1");
            $uSt->execute([$searchKey, $searchKey]);
            $uid = (int)$uSt->fetchColumn();
        }
    }
    if ($uid <= 0) {
        $msg = "<div class='msg error'>کارآموز انتخاب نشده یا پیدا نشد.</div>";
    } else {
        $chk = $pdo->prepare("SELECT id FROM user_courses WHERE user_id=? AND course_id=?");
        $chk->execute([$uid, $cid]);
        if ($chk->rowCount()==0) {
            $pdo->prepare("INSERT INTO user_courses (user_id, course_id) VALUES (?,?)")->execute([$uid, $cid]);
            $pricePaid = (int)preg_replace('/\D/', '', $_POST['price_paid'] ?? '0');
            if ($pricePaid > 0) {
                $pdo->prepare("INSERT INTO financial_transactions (user_id, type, amount, description, reference_id) VALUES (?,?,?,?,?)")
                    ->execute([$uid, 'course_purchase', $pricePaid, 'خرید دوره #'.$cid, $cid]);
            }
            $msg = "<div class='msg success'>دسترسی دوره برای کارآموز باز شد / ثبت‌نام انجام شد.</div>";
        } else {
            $msg = "<div class='msg error'>این کارآموز از قبل به این دوره دسترسی دارد.</div>";
        }
    }
}

/* ========== پشتیبانی ========== */
if (isset($_POST['admin_reply'])) {
    $uid = (int)$_POST['support_user_id'];
    $txt = trim($_POST['reply_text'] ?? '');
    if ($uid > 0 && $txt !== '') {
        $pdo->prepare("INSERT INTO support_messages (user_id, message, is_from_admin) VALUES (?,?,1)")->execute([$uid, $txt]);
        // بدون پرش صفحه: ریدایرکت به همان گفتگو
        header("Location: admin_dashboard.php?tab=support&uid=" . $uid . "#chatBottom");
        exit;
    }
}
// شروع گفتگو با انتخاب کارآموز از لیست
if (isset($_POST['start_support_chat'])) {
    $uid = (int)($_POST['support_user_id'] ?? 0);
    $txt = trim($_POST['first_message'] ?? '');
    if ($uid <= 0 || $txt === '') {
        $msg = "<div class='msg error'>کارآموز و متن پیام الزامی است.</div>";
    } else {
        $pdo->prepare("INSERT INTO support_messages (user_id, message, is_from_admin) VALUES (?,?,1)")->execute([$uid, $txt]);
        header("Location: admin_dashboard.php?tab=support&uid=" . $uid . "#chatBottom");
        exit;
    }
}

/* ========== آزمون ========== */
if (isset($_POST['add_exam'])) {
    $pdo->prepare("INSERT INTO exams (title, description, duration_minutes, is_active) VALUES (?,?,?,1)")
        ->execute([trim($_POST['exam_title']??''), trim($_POST['exam_desc']??''), (int)($_POST['duration']??30)]);
    $msg = "<div class='msg success'>آزمون ایجاد شد.</div>";
}
if (isset($_POST['delete_exam'])) {
    $pdo->prepare("DELETE FROM exams WHERE id=?")->execute([(int)$_POST['exam_id']]);
    $msg = "<div class='msg success'>آزمون حذف شد.</div>";
}
if (isset($_POST['add_question'])) {
    $pdo->prepare("INSERT INTO exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_option, sort_order) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([
            (int)$_POST['exam_id'],
            trim($_POST['q_text']??''),
            trim($_POST['opt_a']??''), trim($_POST['opt_b']??''), trim($_POST['opt_c']??''), trim($_POST['opt_d']??''),
            in_array($_POST['correct']??'', ['a','b','c','d'], true) ? $_POST['correct'] : 'a',
            (int)($_POST['q_sort']??0)
        ]);
    $msg = "<div class='msg success'>سؤال اضافه شد.</div>";
}
if (isset($_POST['delete_question'])) {
    $pdo->prepare("DELETE FROM exam_questions WHERE id=?")->execute([(int)$_POST['question_id']]);
    $msg = "<div class='msg success'>سؤال حذف شد.</div>";
}

/* ========== حسابداری ========== */
if (isset($_POST['add_transaction'])) {
    $uid = (int)($_POST['tx_user_id'] ?? 0);
    if ($uid <= 0) $uid = null;
    $pdo->prepare("INSERT INTO financial_transactions (user_id, type, amount, description) VALUES (?,?,?,?)")
        ->execute([
            $uid,
            in_array($_POST['tx_type']??'', ['income','expense','installment','course_purchase','refund','other']) ? $_POST['tx_type'] : 'other',
            (int)preg_replace('/\D/','', $_POST['tx_amount']??'0'),
            trim($_POST['tx_desc']??'')
        ]);
    $msg = "<div class='msg success'>تراکنش ثبت شد.</div>";
}
if (isset($_POST['delete_transaction'])) {
    $pdo->prepare("DELETE FROM financial_transactions WHERE id=?")->execute([(int)$_POST['tx_id']]);
    $msg = "<div class='msg success'>تراکنش حذف شد.</div>";
}

/* ========== چک‌های دریافتی ========== */
if (isset($_POST['add_check'])) {
    $uid = (int)($_POST['check_user_id'] ?? 0);
    $cnum = trim($_POST['check_number'] ?? '');
    $camt = (int)preg_replace('/\D/', '', $_POST['check_amount'] ?? '0');
    $cdate = trim($_POST['check_date'] ?? '');
    $cbank = trim($_POST['check_bank'] ?? '');
    $cnotes = trim($_POST['check_notes'] ?? '');
    if ($uid > 0 && $camt > 0 && $cdate !== '') {
        $pdo->prepare("INSERT INTO trainee_checks (user_id, check_number, amount, check_date_jalali, bank_name, notes) VALUES (?,?,?,?,?,?)")
            ->execute([$uid, $cnum, $camt, $cdate, $cbank, $cnotes]);
        $msg = "<div class='msg success'>چک با موفقیت ثبت شد.</div>";
    } else {
        $msg = "<div class='msg error'>کارآموز، مبلغ و تاریخ چک الزامی است.</div>";
    }
}
if (isset($_POST['delete_check'])) {
    $pdo->prepare("DELETE FROM trainee_checks WHERE id=?")->execute([(int)$_POST['check_id']]);
    $msg = "<div class='msg success'>چک حذف شد.</div>";
}
if (isset($_POST['update_check_status'])) {
    $st = $_POST['check_status'] ?? 'pending';
    if (!in_array($st, ['pending','cleared','bounced'], true)) $st = 'pending';
    $pdo->prepare("UPDATE trainee_checks SET status=? WHERE id=?")->execute([$st, (int)$_POST['check_id']]);
    $msg = "<div class='msg success'>وضعیت چک به‌روز شد.</div>";
}


$tabTitles = [
    'bookings' => ['مدیریت رزروها', '📅'],
    'users' => ['کارآموزان / مالی', '👥'],
    'announcements' => ['اطلاعیه عمومی', '📢'],
    'settings' => ['تنظیمات مسدودی', '⚙️'],
    'files' => ['مدیریت جزوات', '📁'],
    'notes' => ['یادداشت‌های آموزشی', '📝'],
    'courses' => ['ویدیوهای آموزشی', '🎬'],
    'support' => ['پشتیبانی', '💬'],
    'exams' => ['آزمون آنلاین', '📝'],
    'accounting' => ['حسابداری و مالی', '💰'],
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>پنل ادمین</title>
<link rel="stylesheet" href="style.css?v=5">
</head>
<body>
<div class="app-shell">

  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <div class="brand-icon">🛡️</div>
      <div class="brand-text"><b>پنل مدیریت</b><span>آموزشگاه</span></div>
    </div>
    <nav class="sidebar-nav">
      <a href="?tab=bookings" class="nav-item <?= $tab=='bookings'?'active':'' ?>"><span class="nav-icon">📅</span> مدیریت رزروها</a>
      <a href="?tab=users" class="nav-item <?= $tab=='users'?'active':'' ?>"><span class="nav-icon">👥</span> کارآموزان / مالی</a>
      <a href="?tab=announcements" class="nav-item <?= $tab=='announcements'?'active':'' ?>"><span class="nav-icon">📢</span> اطلاعیه عمومی</a>
      <a href="?tab=settings" class="nav-item <?= $tab=='settings'?'active':'' ?>"><span class="nav-icon">⚙️</span> تنظیمات مسدودی</a>
      <a href="?tab=files" class="nav-item <?= $tab=='files'?'active':'' ?>"><span class="nav-icon">📁</span> مدیریت جزوات</a>
      <a href="?tab=notes" class="nav-item <?= $tab=='notes'?'active':'' ?>"><span class="nav-icon">📝</span> یادداشت‌های آموزشی</a>
      <a href="?tab=courses" class="nav-item <?= $tab=='courses'?'active':'' ?>"><span class="nav-icon">🎬</span> ویدیوهای آموزشی</a>
      <a href="?tab=support" class="nav-item <?= $tab=='support'?'active':'' ?>"><span class="nav-icon">💬</span> پشتیبانی</a>
      <a href="?tab=exams" class="nav-item <?= $tab=='exams'?'active':'' ?>"><span class="nav-icon">📝</span> آزمون آنلاین</a>
      <a href="?tab=accounting" class="nav-item <?= $tab=='accounting'?'active':'' ?>"><span class="nav-icon">💰</span> حسابداری</a>
    </nav>
    <div class="sidebar-footer">
      <a href="logout.php" class="nav-item logout"><span class="nav-icon">🚪</span> خروج</a>
    </div>
  </aside>
  <div class="sidebar-overlay" id="overlay"></div>

  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" id="menuToggle">☰</button>
        <div class="page-title"><?= $tabTitles[$tab][1] ?> <?= $tabTitles[$tab][0] ?><small>پنل مدیریت آموزشگاه</small></div>
      </div>
      <div class="user-chip"><div class="avatar">A</div><span class="uname">مدیر سیستم</span></div>
    </header>

    <div class="content">
      <?= $msg ?>

      <?php if ($tab === 'users'): ?>
<div id="adminToast" class="floating-save-toast"></div>
<?php endif; ?>

      <?php if ($tab == 'bookings'): ?>
        <div class="panel">
          <div class="panel-head">
            <h3>📅 مدیریت رزروها</h3>
            <div class="panel-actions">
              <form method="POST" onsubmit="return confirm('همه رزروهای غیرفعال پنهان خواهند شد. ادامه؟');">
                <button type="submit" name="clear_all_history" class="btn btn-sm btn-danger">پنهان‌سازی تاریخچه کل</button>
              </form>
            </div>
          </div>

          <div class="filter-bar">
            <form method="GET">
              <input type="hidden" name="tab" value="bookings">
              <div class="filter-field">
                <label>تاریخ مشخص</label>
                <input type="date" name="date_filter" value="<?= htmlspecialchars($dateFilter) ?>">
              </div>
              <div class="filter-field">
                <label>فیلتر روز</label>
                <select name="day_filter">
                  <option value="">همه روزها</option>
                  <?php foreach (['شنبه','یکشنبه','دوشنبه','سه شنبه','چهارشنبه','پنجشنبه','جمعه'] as $d): ?>
                    <option value="<?= $d ?>" <?= $dayFilter===$d?'selected':'' ?>><?= $d ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="filter-field">
                <label>مرتب‌سازی تاریخ</label>
                <select name="sort_date">
                  <option value="DESC" <?= $sortDate==='DESC'?'selected':'' ?>>جدید به قدیم</option>
                  <option value="ASC" <?= $sortDate==='ASC'?'selected':'' ?>>قدیم به جدید</option>
                </select>
              </div>
              <div class="filter-field">
                <label>مرتب‌سازی ساعت</label>
                <select name="sort_time">
                  <option value="ASC" <?= $sortTime==='ASC'?'selected':'' ?>>صعودی</option>
                  <option value="DESC" <?= $sortTime==='DESC'?'selected':'' ?>>نزولی</option>
                </select>
              </div>
              <button type="submit" class="btn btn-sm btn-success">اعمال فیلتر</button>
              <?php if ($dateFilter !== ''): ?>
                <a href="?tab=bookings&show_all=1" class="btn btn-sm btn-outline">نمایش همه رزروها</a>
              <?php endif; ?>
              </form>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>کارآموز</th><th>تاریخ / ساعت</th><th>ست</th><th>وضعیت</th><th>عملیات</th></tr></thead>
              <tbody>
              <?php
              $bookingsWhere = "WHERE r.deleted_by_admin = 0";
              $bookingsParams = [];
              if ($dateFilter !== '') {
                  $bookingsWhere .= " AND r.res_date = ?";
                  $bookingsParams[] = $dateFilter;
              }
              $sql = "SELECT r.*, u.full_name FROM reservations r JOIN users u ON r.user_id = u.id 
              {$bookingsWhere} ORDER BY r.res_date {$sortDate}, r.res_time {$sortTime} LIMIT 400";
              $stm = $pdo->prepare($sql);
              $stm->execute($bookingsParams);
              while ($row = $stm->fetch()):
                  $d = explode('-', $row['res_date']);
                  $jdate = gregorian_to_jalali($d[0], $d[1], $d[2]);
                  $day_name_str = get_day_name($row['res_date']);
                  if ($dayFilter !== '' && $day_name_str !== $dayFilter) { continue; }
              ?>
                <tr>
                  <td data-label="کارآموز"><?= htmlspecialchars($row['full_name']) ?></td>
                  <td data-label="تاریخ/ساعت" dir="ltr"><?= $day_name_str ?> - <?= $jdate[0].'/'.sprintf('%02d',$jdate[1]).'/'.sprintf('%02d',$jdate[2]) ?><br><?= $row['res_time'] ?></td>
                  <td data-label="ست"><?= $row['set_name'] ?></td>
                  <td data-label="وضعیت" class="res-status-cell">
                    <?php
                    if($row['status'] == 'canceled_by_user') echo "<span class='badge badge-yellow'>لغو کاربر</span>";
                    elseif($row['status'] == 'canceled_by_admin') echo "<span class='badge badge-red'>لغو شما</span>";
                    elseif($row['status'] == 'active') echo "<span class='badge badge-green'>فعال</span>";
                    elseif($row['status'] == 'attended') echo "<span class='badge badge-blue'>حاضر</span>";
                    elseif($row['status'] == 'absent') echo "<span class='badge badge-red'>غایب</span>";
                    else echo "<span class='badge'>".htmlspecialchars($row['status'])."</span>";
                    ?>
                  </td>
                  <td data-label="عملیات">
                    <div class="cell-actions" data-res-id="<?= (int)$row['id'] ?>" data-current-status="<?= htmlspecialchars($row['status']) ?>">
                      <a href="https://reserver.viratvto.com/admin_dashboard.php?tab=notes&q=<?= urlencode($row['full_name']) ?>" class="btn btn-sm btn-info">یادداشت</a>
                      <button type="button" class="btn btn-sm btn-success res-status-btn <?= $row['status']==='attended'?'is-active':'' ?>" data-status="attended">حاضر</button>
                      <button type="button" class="btn btn-sm btn-warning res-status-btn <?= $row['status']==='absent'?'is-active':'' ?>" data-status="absent">غایب</button>
                      <button type="button" class="btn btn-sm btn-danger res-status-btn <?= $row['status']==='canceled_by_admin'?'is-active':'' ?>" data-status="canceled_by_admin">لغو</button>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </div>

      <?php elseif ($tab == 'users'): ?>
        <div class="panel">
          <div class="panel-head"><h3>👥 کارآموزان و وضعیت مالی</h3></div>

          <div class="filter-bar">
            <form method="GET">
              <input type="hidden" name="tab" value="users">
              <div class="filter-field">
                <label>جستجو بر اساس نام</label>
                <input type="text" name="q" value="<?= htmlspecialchars($userSearch) ?>" placeholder="نام کارآموز را وارد کنید...">
              </div>
              <button type="submit" class="btn btn-sm btn-success">جستجو</button>
              <?php if ($userSearch !== ''): ?>
                <a href="?tab=users" class="btn btn-sm btn-outline">پاک کردن</a>
              <?php endif; ?>
            </form>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>نام / موبایل</th><th>وضعیت</th><th>شهریه و اقساط + حضور</th><th>عملیات</th></tr></thead>
              <tbody>
              <?php
              if ($userSearch !== '') {
                  $stm = $pdo->prepare("SELECT * FROM users WHERE full_name LIKE ? ORDER BY id DESC");
                  $stm->execute(['%' . $userSearch . '%']);
              } else {
                  $stm = $pdo->query("SELECT * FROM users ORDER BY id DESC");
              }
              while ($row = $stm->fetch()):
                  $instStmt = $pdo->prepare("SELECT * FROM user_installments WHERE user_id = ? ORDER BY installment_no ASC");
                  $instStmt->execute([$row['id']]);
                  $installments = $instStmt->fetchAll(PDO::FETCH_ASSOC);
                  $pendingInst = array_filter($installments, function($i){ return $i['status'] === 'pending'; });
                  $paidInst = array_filter($installments, function($i){ return $i['status'] === 'paid'; });
                  $pendingCount = count($pendingInst);
              ?>
                <tr>
                  <form id="form_<?= $row['id'] ?>" method="POST"></form>
                  <input type="hidden" form="form_<?= $row['id'] ?>" name="u_id" value="<?= $row['id'] ?>">
                  <td data-label="نام / موبایل"><?= htmlspecialchars($row['full_name']) ?><br><small style="color:var(--text-secondary)"><?= htmlspecialchars($row['mobile']) ?></small></td>
                  <td data-label="وضعیت">
                    <select name="status" form="form_<?= $row['id'] ?>">
                      <option value="active" <?= $row['status']=='active'?'selected':'' ?>>فعال</option>
                      <option value="blocked" <?= $row['status']=='blocked'?'selected':'' ?>>مسدود</option>
                    </select>
                  </td>
                  <td data-label="شهریه و اقساط">
                    <div class="user-edit-grid" style="grid-template-columns: 1fr 1fr; gap:8px;">
                      <input type="text" class="mini-input" name="total" form="form_<?= $row['id'] ?>" value="<?= htmlspecialchars($row['total_tuition'] ?? '') ?>" placeholder="شهریه کل (تومان)">
                      <input type="text" class="mini-input" name="paid" form="form_<?= $row['id'] ?>" value="<?= htmlspecialchars($row['paid_tuition'] ?? '') ?>" placeholder="شهریه پرداخت‌شده (تومان)">
                      <input type="number" min="0" class="mini-input" name="attendance_count" form="form_<?= $row['id'] ?>" value="<?= (int)($row['attendance_count'] ?? 0) ?>" placeholder="تعداد جلسات حضور">
                      <input type="number" min="0" class="mini-input" name="weekly_res_limit" form="form_<?= $row['id'] ?>" value="<?= (int)($row['weekly_res_limit'] ?? 3) ?>" placeholder="محدودیت تعداد جلسه (هفتگی)">
                      <div style="grid-column:1/-1; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <label style="font-size:12px; white-space:nowrap;">تعداد قسط:</label>
                        <select class="mini-input inst-count-select" data-uid="<?= $row['id'] ?>" style="width:80px;" form="form_<?= $row['id'] ?>">
                          <?php for ($c = 0; $c <= 12; $c++): ?>
                            <option value="<?= $c ?>" <?= $c === $pendingCount ? 'selected' : '' ?>><?= $c ?: '—' ?></option>
                          <?php endfor; ?>
                        </select>
                        <small style="color:var(--text-secondary)">اقساط پرداخت‌شده حفظ می‌شوند</small>
                      </div>
                      <?php if (!empty($paidInst)): ?>
                        <div style="grid-column:1/-1; background:var(--success-soft); padding:6px 8px; border-radius:8px; font-size:12px;">
                          <b>پرداخت‌شده:</b>
                          <?php foreach ($paidInst as $pi): ?>
                            <span style="margin-left:6px;">قسط <?= (int)$pi['installment_no'] ?>: <?= number_format((int)$pi['amount']) ?> تومان (<?= htmlspecialchars($pi['due_date_jalali']) ?>)</span>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                      <div id="inst_container_<?= $row['id'] ?>" class="inst-container" style="grid-column:1/-1; display:flex; flex-direction:column; gap:6px;">
                        <?php
                        $idx = 0;
                        foreach ($pendingInst as $pi):
                        ?>
                          <div class="inst-row" style="display:flex; gap:6px; flex-wrap:wrap;">
                            <input type="text" class="mini-input" name="inst_amount[]" form="form_<?= $row['id'] ?>" value="<?= (int)$pi['amount'] ?>" placeholder="مبلغ قسط <?= $idx+1 ?>">
                            <input type="text" class="mini-input" name="inst_date[]" form="form_<?= $row['id'] ?>" value="<?= htmlspecialchars($pi['due_date_jalali']) ?>" placeholder="تاریخ قسط (مثال 1404/06/15)">
                          </div>
                        <?php $idx++; endforeach; ?>
                      </div>
                    </div>
                  </td>
                  <td data-label="عملیات">
                    <div class="cell-actions">
                      <button type="submit" name="update_user" form="form_<?= $row['id'] ?>" class="btn btn-sm btn-success">ذخیره</button>
                      <button type="submit" name="delete_user" form="form_<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('کارآموز به صورت کامل حذف می‌شود. ادامه؟');">حذف کامل</button>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </div>

        <script>
        (function(){
          document.querySelectorAll('.inst-count-select').forEach(function(sel){
            sel.addEventListener('change', function(){
              var uid = this.getAttribute('data-uid');
              var count = parseInt(this.value, 10) || 0;
              var container = document.getElementById('inst_container_' + uid);
              if (!container) return;
              var formId = 'form_' + uid;
              container.innerHTML = '';
              for (var i = 1; i <= count; i++) {
                var row = document.createElement('div');
                row.className = 'inst-row';
                row.style.cssText = 'display:flex; gap:6px; flex-wrap:wrap;';
                row.innerHTML = '<input type="text" class="mini-input" name="inst_amount[]" form="'+formId+'" placeholder="مبلغ قسط '+i+'">' +
                                '<input type="text" class="mini-input" name="inst_date[]" form="'+formId+'" placeholder="تاریخ قسط (مثال 1404/06/15)">';
                container.appendChild(row);
              }
            });
          });
        })();
        </script>

      <?php elseif ($tab == 'announcements'): ?>
        <div class="panel">
          <div class="panel-head"><h3>📢 ارسال اطلاعیه عمومی</h3></div>
          <form method="POST" class="booking-card">
            <div class="input-group">
              <label>متن اطلاعیه عمومی</label>
              <textarea name="announcement_message" rows="10" required placeholder="متن کامل اطلاعیه را اینجا بنویسید. محدودیت طول متن برداشته شده است..." style="min-height:220px;resize:vertical;line-height:1.8;"></textarea>
              <small style="display:block;margin-top:6px;color:var(--text-secondary);font-size:12px;">اطلاعیه بلافاصله پس از انتشار برای کارآموزان نمایش داده می‌شود (حتی در ساعات شب).</small>
            </div>
            <button type="submit" name="add_announcement" class="btn btn-success btn-block">انتشار اطلاعیه</button>
          </form>
        </div>

        <div class="panel">
          <div class="panel-head"><h3>لیست اطلاعیه‌های فعال</h3></div>
          <?php
          $aStm = $pdo->query("SELECT * FROM announcements WHERE is_active = 1 ORDER BY id DESC");
          while ($row = $aStm->fetch()): ?>
            <div class="announcement-item">
              <p><?= nl2br(htmlspecialchars($row['message'])) ?></p>
              <div class="a-meta">
                <span class="a-date" dir="ltr"><?= htmlspecialchars($row['created_at']) ?></span>
                <form method="POST" onsubmit="return confirm('اطلاعیه حذف شود؟');">
                  <input type="hidden" name="announcement_id" value="<?= $row['id'] ?>">
                  <button type="submit" name="delete_announcement" class="btn btn-sm btn-danger">حذف</button>
                </form>
              </div>
            </div>
          <?php endwhile; ?>
        </div>

      <?php elseif ($tab == 'settings'):
        $b_days = get_setting($pdo, 'blocked_days');
        $b_sets = get_setting($pdo, 'blocked_sets');
      ?>
        <div class="panel">
          <div class="card-soft accent-red">
            <h4>⛔ مسدودسازی ساعت فقط در تاریخ خاص</h4>
            <form method="POST" style="display:flex; flex-wrap:wrap; gap:12px; align-items:end;">
              <div class="filter-field">
                <label>تاریخ</label>
                <select name="b_date" required>
                  <?php
                  for($i = 0; $i < 30; $i++) {
                      $time_unix = strtotime("+$i days"); $g_date = date('Y-m-d', $time_unix); $day_name = get_day_name($g_date);
                      $j = gregorian_to_jalali(date('Y', $time_unix), date('m', $time_unix), date('d', $time_unix));
                      echo "<option value='{$g_date}'>$day_name - {$j[0]}/".sprintf('%02d',$j[1])."/".sprintf('%02d',$j[2])."</option>";
                  }
                  ?>
                </select>
              </div>
              <div class="filter-field">
                <label>بازه ساعت</label>
                <select name="b_time" required>
                  <option value="10:00-11:30">10:00 تا 11:30</option><option value="11:30-13:00">11:30 تا 13:00</option>
                  <option value="13:00-14:30">13:00 تا 14:30</option><option value="16:30-18:00">16:30 تا 18:00</option>
                  <option value="18:00-19:30">18:00 تا 19:30</option><option value="19:30-21:00">19:30 تا 21:00</option>
                </select>
              </div>
              <button type="submit" name="add_blocked_slot" class="btn btn-sm btn-danger">مسدود کن</button>
            </form>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>تاریخ (شمسی)</th><th>ساعت مسدود شده</th><th>عملیات</th></tr></thead>
              <tbody>
              <?php
              $stm = $pdo->query("SELECT * FROM blocked_slots WHERE b_date >= CURDATE() ORDER BY b_date ASC");
              while ($row = $stm->fetch()):
                  $d = explode('-', $row['b_date']); $jdate = gregorian_to_jalali($d[0], $d[1], $d[2]);
              ?>
                <tr>
                  <td data-label="تاریخ" dir="ltr"><?= $jdate[0].'/'.sprintf('%02d',$jdate[1]).'/'.sprintf('%02d',$jdate[2]) ?></td>
                  <td data-label="ساعت"><?= $row['b_time'] ?></td>
                  <td data-label="عملیات">
                    <form method="POST"><input type="hidden" name="slot_id" value="<?= $row['id'] ?>"><button type="submit" name="del_blocked_slot" class="btn btn-sm btn-outline">حذف</button></form>
                  </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </div>

        <form method="POST" class="panel">
          <div class="panel-head"><h3>روزهای هفته (سبز = آزاد، قرمز = بسته)</h3></div>
          <div class="toggle-grid">
            <?php foreach(['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'] as $d):
                $is_blocked = in_array($d, $b_days); ?>
              <div class="toggle-item">
                <span><?= $d ?></span>
                <label class="switch">
                  <input type="checkbox" name="allowed_days[<?= $d ?>]" value="1" <?= !$is_blocked ? 'checked' : '' ?>>
                  <span class="slider"></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="panel-head" style="margin-top:22px;"><h3>تجهیزات (سبز = آزاد، قرمز = بسته)</h3></div>
          <div class="toggle-grid">
            <?php foreach(['Set 1','Set 2','Set 3','Set 4','Set 5','Set 6','Set 7','Set 8'] as $s):
                $is_blocked = in_array($s, $b_sets); ?>
              <div class="toggle-item">
                <span><?= $s ?></span>
                <label class="switch">
                  <input type="checkbox" name="allowed_sets[<?= $s ?>]" value="1" <?= !$is_blocked ? 'checked' : '' ?>>
                  <span class="slider"></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>

          <button type="submit" name="save_settings" class="btn btn-danger" style="margin-top:20px;">ذخیره تنظیمات روزها و ست‌ها</button>
        </form>

      <?php elseif ($tab == 'files'): ?>
        <div class="panel">
          <div class="panel-head"><h3>📁 آپلود جزوه جدید</h3></div>
          <form method="POST" enctype="multipart/form-data" class="booking-card" style="display:flex; flex-direction:column; gap:16px;">
            <div class="input-group"><label>نام جزوه</label><input type="text" name="file_name" required></div>
            <div class="input-group"><label>انتخاب فایل</label><input type="file" name="file" required></div>
            <button type="submit" name="upload_file" class="btn btn-block">آپلود جزوه</button>
          </form>
        </div>

        <div class="panel">
          <div class="panel-head"><h3>لیست جزوات</h3></div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>نام جزوه</th><th>عملیات</th></tr></thead>
              <tbody>
              <?php
              $stm = $pdo->query("SELECT * FROM files ORDER BY uploaded_at DESC");
              while ($row = $stm->fetch()): ?>
                <tr>
                  <td data-label="نام جزوه"><?= htmlspecialchars($row['file_name']) ?></td>
                  <td data-label="عملیات">
                    <div class="cell-actions">
                      <a href="<?= $row['file_path'] ?>" target="_blank" class="btn btn-sm btn-success">مشاهده</a>
                      <form method="POST" onsubmit="return confirm('آیا از حذف این جزوه مطمئن هستید؟');">
                        <input type="hidden" name="file_id" value="<?= $row['id'] ?>">
                        <button type="submit" name="delete_file" class="btn btn-sm btn-danger">حذف</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
              </table>
    </div>
    </div>
<?php elseif ($tab == 'notes'): ?>
  <div class="panel">
    <div class="panel-head"><h3>📝 یادداشت‌های آموزشی کارآموزان</h3></div>
    <div class="filter-bar">
      <form method="GET">
        <input type="hidden" name="tab" value="notes">
        <div class="filter-field">
          <label>جستجو بر اساس نام</label>
          <input type="text" name="q" value="<?= htmlspecialchars($userSearch) ?>" placeholder="نام کارآموز را وارد کنید...">
        </div>
        <button type="submit" class="btn btn-sm btn-success">جستجو</button>
        <?php if ($userSearch !== ''): ?>
          <a href="?tab=notes" class="btn btn-sm btn-outline">پاک کردن</a>
        <?php endif; ?>
      </form>
    </div>

    <?php if ($userSearch === ''): ?>
      <div class="msg error">برای مشاهده و ثبت یادداشت آموزشی، ابتدا نام کارآموز را جستجو کنید.</div>
    <?php else:
      $noteUsersStm = $pdo->prepare("SELECT * FROM users WHERE full_name LIKE ? ORDER BY full_name ASC");
      $noteUsersStm->execute(['%' . $userSearch . '%']);
      $noteUsersResult = $noteUsersStm->fetchAll(PDO::FETCH_ASSOC);
      if (!$noteUsersResult): ?>
        <div class="msg error">کارآموزی با این نام پیدا نشد.</div>
      <?php else:
        foreach ($noteUsersResult as $nUser):
          $notesStm = $pdo->prepare("SELECT * FROM training_notes WHERE user_id = ? ORDER BY created_at DESC");
          $notesStm->execute([$nUser['id']]);
          $userNotes = $notesStm->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <div class="card-soft" style="margin-bottom:26px;">
          <h4>👤 <?= htmlspecialchars($nUser['full_name']) ?> <small style="color:var(--text-secondary); font-weight:500;">(<?= htmlspecialchars($nUser['mobile']) ?>)</small></h4>

          <form method="POST" style="margin-bottom:16px; display:flex; flex-direction:column; gap:10px;">
            <input type="hidden" name="note_user_id" value="<?= $nUser['id'] ?>">
            <textarea name="note_text" placeholder="متن یادداشت آموزشی (مثلاً: امروز چه چیزی تدریس شد یا چه فعالیتی انجام شد)..." required></textarea>
            <button type="submit" name="add_note" class="btn btn-sm btn-success" style="align-self:flex-start;">افزودن یادداشت جدید</button>
          </form>

          <?php if (!$userNotes): ?>
            <p style="color:var(--text-secondary); font-size:13.5px;">هنوز یادداشتی برای این کارآموز ثبت نشده است.</p>
          <?php else: foreach ($userNotes as $note): ?>
            <div class="announcement-item">
              <p><?= nl2br(htmlspecialchars($note['note_text'])) ?></p>
              <div class="a-meta">
                <span class="a-date" dir="ltr"><?= htmlspecialchars($note['created_at']) ?></span>
                <form method="POST" onsubmit="return confirm('آیا از حذف این یادداشت مطمئن هستید؟');">
                  <input type="hidden" name="note_id" value="<?= $note['id'] ?>">
                  <button type="submit" name="delete_note" class="btn btn-sm btn-danger">حذف</button>
                </form>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
        <?php endforeach;
      endif;
    endif; ?>
  </div>

<?php elseif ($tab == 'courses'):
  $allUsersList = $pdo->query("SELECT id, full_name, mobile, national_id FROM users ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
  $allCourses = $pdo->query("SELECT * FROM courses ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
  $editCourseId = (int)($_GET['edit_course'] ?? 0);
?>
  <div class="panel">
    <div class="panel-head"><h3>🎬 مدیریت دوره‌های ویدیویی</h3></div>

    <style>
      .adm-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
      @media(max-width:900px){.adm-grid{grid-template-columns:1fr}}
      .adm-acc{border:1px solid #e5e7eb;border-radius:12px;margin-bottom:12px;overflow:hidden;background:#fff}
      .adm-acc-h{padding:14px 16px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;background:#f8fafc;font-weight:600;gap:10px;flex-wrap:wrap}
      .adm-acc-h:hover{background:#f1f5f9}
      .adm-acc-b{display:none;padding:16px;border-top:1px solid #e5e7eb}
      .adm-acc.open .adm-acc-b{display:block}
      .badge-t{font-size:.75rem;padding:3px 10px;border-radius:20px;font-weight:600}
      .badge-free{background:#d1fae5;color:#065f46}
      .badge-paid{background:#fef3c7;color:#92400e}
      .badge-locked{background:#fee2e2;color:#991b1b}
      .form-row{display:grid;gap:8px;margin-bottom:12px}
      .form-row label{font-size:.82rem;color:#555;font-weight:500}
      .form-row input,.form-row textarea,.form-row select{width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-family:inherit}
      .two-col{display:grid;grid-template-columns:1fr 1fr;gap:12px}
      @media(max-width:600px){.two-col{grid-template-columns:1fr}}
    </style>

    <!-- فرم افزودن دوره -->
    <div class="card-soft" style="margin-bottom:20px">
      <h4 style="margin-top:0">➕ افزودن دوره جدید</h4>
      <form method="POST" enctype="multipart/form-data">
        <div class="two-col">
          <div class="form-row"><label>عنوان دوره *</label><input type="text" name="title" required placeholder="مثلاً دوره مقدماتی برنامه‌نویسی"></div>
          <div class="form-row"><label>نوع دوره</label>
            <select name="course_type">
              <option value="free">رایگان — همه می‌توانند ثبت‌نام کنند</option>
              <option value="paid">هزینه‌دار — نیاز به خرید / ثبت توسط ادمین</option>
              <option value="locked">قفل — فقط ادمین برای هر کاربر باز می‌کند</option>
            </select>
          </div>
        </div>
        <div class="form-row"><label>توضیح کوتاه (نمایش روی کارت)</label><textarea name="short_desc" rows="2" placeholder="خلاصه یک خطی دوره"></textarea></div>
        <div class="form-row"><label>توضیحات کامل</label><textarea name="full_desc" rows="4" placeholder="جزئیات کامل دوره"></textarea></div>
        <div class="two-col">
          <div class="form-row">
            <label>بنر دوره — آپلود تصویر از دستگاه</label>
            <input type="file" name="banner_file" accept="image/*">
          </div>
          <div class="form-row">
            <label>یا لینک بنر (اگر آپلود نکنید)</label>
            <input type="text" name="banner" placeholder="https://...">
          </div>
        </div>
        <div class="two-col">
          <div class="form-row"><label>قیمت (تومان) — برای رایگان/قفل عدد ۰</label><input type="text" name="price" placeholder="مثلاً ۵۰۰۰۰۰" value="0"></div>
          <div class="form-row"><label>تعداد جلسات (عدد)</label><input type="number" name="sessions_count" value="0" min="0"></div>
        </div>
        <div class="form-row"><label>مدت کل دوره (متن آزاد)</label><input type="text" name="total_duration" placeholder="مثلاً ۴ ساعت و ۳۰ دقیقه"></div>
        <button type="submit" name="add_course" class="btn btn-success">ذخیره دوره</button>
      </form>
    </div>

    <h4 style="margin:8px 0 12px">📋 لیست دوره‌ها (<?= count($allCourses) ?>)</h4>
    <?php if (empty($allCourses)): ?>
      <p style="color:#888">هنوز دوره‌ای ثبت نشده.</p>
    <?php else: foreach ($allCourses as $c):
      $lessons = $pdo->prepare("SELECT * FROM course_lessons WHERE course_id=? ORDER BY sort_order,id");
      $lessons->execute([$c['id']]);
      $ls = $lessons->fetchAll(PDO::FETCH_ASSOC);
      $enrolled = $pdo->prepare("SELECT COUNT(*) FROM user_courses WHERE course_id=?");
      $enrolled->execute([$c['id']]);
      $enCount = (int)$enrolled->fetchColumn();
      $typeLabel = ['free'=>'رایگان','paid'=>'هزینه‌دار','locked'=>'قفل'][$c['course_type']] ?? $c['course_type'];
      $badgeClass = 'badge-'.$c['course_type'];
      $isOpen = ($editCourseId === (int)$c['id']);
    ?>
    <div class="adm-acc <?= $isOpen ? 'open' : '' ?>" id="course-<?= (int)$c['id'] ?>">
      <div class="adm-acc-h" onclick="this.parentElement.classList.toggle('open')">
        <span>
          <?php if ($c['banner']): ?><img src="<?= htmlspecialchars($c['banner']) ?>" style="width:40px;height:28px;object-fit:cover;border-radius:4px;vertical-align:middle;margin-left:8px"><?php endif; ?>
          <?= htmlspecialchars($c['title']) ?>
          <span class="badge-t <?= $badgeClass ?>"><?= $typeLabel ?></span>
        </span>
        <span style="font-size:.85rem;font-weight:400;color:#666">
          <?= count($ls) ?> جلسه · <?= $enCount ?> نفر ثبت‌نام · <?= number_format((int)$c['price']) ?> ت
        </span>
      </div>
      <div class="adm-acc-b">
        <div class="two-col" style="margin-bottom:16px">
          <div>
            <p style="margin:0 0 8px;font-size:.9rem;color:#555"><?= htmlspecialchars(mb_substr($c['short_desc']??'',0,150)) ?></p>
            <form method="POST" style="display:inline" onsubmit="return confirm('حذف کامل این دوره و جلساتش؟')">
              <input type="hidden" name="course_id" value="<?= $c['id'] ?>">
              <button type="submit" name="delete_course" class="btn btn-sm btn-danger">حذف دوره</button>
            </form>
          </div>
        </div>

        <!-- جلسات -->
        <h5 style="margin:12px 0 8px;border-bottom:1px solid #eee;padding-bottom:6px">🎬 جلسات دوره</h5>
        <?php if (empty($ls)): ?><p style="color:#888;font-size:.9rem">جلسه‌ای تعریف نشده.</p>
        <?php else: ?>
        <div class="table-wrap" style="margin-bottom:12px">
          <table class="data-table" style="font-size:.9rem">
            <thead><tr><th>ترتیب</th><th>عنوان</th><th>مدت</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ls as $l): ?>
              <tr>
                <td><?= (int)$l['sort_order'] ?></td>
                <td><?= htmlspecialchars($l['title']) ?></td>
                <td><?= htmlspecialchars($l['duration']?:'-') ?></td>
                <td>
                  <form method="POST" onsubmit="return confirm('حذف جلسه؟')" style="display:inline">
                    <input type="hidden" name="lesson_id" value="<?= $l['id'] ?>">
                    <button type="submit" name="delete_lesson" class="btn btn-sm btn-danger">حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>

        <details style="margin-bottom:16px;background:#f8fafc;padding:12px;border-radius:8px">
          <summary style="cursor:pointer;font-weight:600">➕ افزودن جلسه جدید</summary>
          <form method="POST" style="margin-top:12px;display:grid;gap:8px;max-width:520px">
            <input type="hidden" name="course_id" value="<?= $c['id'] ?>">
            <div class="form-row"><label>عنوان جلسه</label><input type="text" name="lesson_title" required placeholder="جلسه ۱: معرفی"></div>
            <div class="form-row"><label>لینک پخش ویدیو (?play از uupload)</label><input type="text" name="video_url" required placeholder="https://s31.uupload.ir/files/...mp4?play"></div>
            <div class="two-col">
              <div class="form-row"><label>مدت جلسه (متن)</label><input type="text" name="duration" placeholder="۱۵ دقیقه"></div>
              <div class="form-row"><label>ترتیب نمایش (۱ = اول)</label><input type="number" name="sort_order" value="<?= count($ls)+1 ?>" min="0"></div>
            </div>
            <button type="submit" name="add_lesson" class="btn btn-sm btn-success">افزودن جلسه</button>
          </form>
        </details>

        <!-- دسترسی / ثبت‌نام -->
        <h5 style="margin:12px 0 8px;border-bottom:1px solid #eee;padding-bottom:6px">
          🔓 دادن دسترسی به کارآموز
          <?php if ($c['course_type']==='locked'): ?>
            <small style="font-weight:400;color:#991b1b">(دوره قفل است — فقط از اینجا برای هر نفر باز می‌شود)</small>
          <?php elseif ($c['course_type']==='paid'): ?>
            <small style="font-weight:400;color:#92400e">(دوره هزینه‌دار — پس از پرداخت اینجا ثبت کنید)</small>
          <?php endif; ?>
        </h5>
        <form method="POST" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;background:#f0fdf4;padding:12px;border-radius:8px">
          <input type="hidden" name="course_id" value="<?= $c['id'] ?>">
          <div style="flex:1;min-width:200px">
            <label style="font-size:.8rem;display:block;margin-bottom:4px">انتخاب کارآموز</label>
            <select name="enroll_user_id" required style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db">
              <option value="">— انتخاب کنید —</option>
              <?php foreach ($allUsersList as $uu): ?>
                <option value="<?= (int)$uu['id'] ?>"><?= htmlspecialchars($uu['full_name']) ?> — <?= htmlspecialchars($uu['mobile']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label style="font-size:.8rem;display:block;margin-bottom:4px">مبلغ دریافتی (اختیاری)</label>
            <input type="text" name="price_paid" placeholder="تومان" style="width:120px;padding:8px;border-radius:8px;border:1px solid #d1d5db">
          </div>
          <button type="submit" name="enroll_user_course" class="btn btn-sm btn-success">باز کردن دسترسی</button>
        </form>
      </div>
    </div>
    <?php endforeach; endif; ?>
  </div>

<?php elseif ($tab == 'support'):
  $allUsersList = $pdo->query("SELECT id, full_name, mobile FROM users ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
  $threads = $pdo->query("SELECT u.id, u.full_name, u.mobile,
    (SELECT message FROM support_messages sm WHERE sm.user_id=u.id ORDER BY sm.id DESC LIMIT 1) as last_msg,
    (SELECT created_at FROM support_messages sm WHERE sm.user_id=u.id ORDER BY sm.id DESC LIMIT 1) as last_at,
    (SELECT COUNT(*) FROM support_messages sm2 WHERE sm2.user_id=u.id AND sm2.is_from_admin=0 AND sm2.is_read=0) as unread
    FROM users u
    WHERE EXISTS (SELECT 1 FROM support_messages sm3 WHERE sm3.user_id=u.id)
    ORDER BY last_at DESC")->fetchAll(PDO::FETCH_ASSOC);
  $activeUid = (int)($_GET['uid'] ?? 0);
?>
  <div class="panel">
    <div class="panel-head"><h3>💬 پشتیبانی کاربران</h3></div>

    <div class="card-soft" style="margin-bottom:16px">
      <h4 style="margin-top:0">شروع گفتگوی جدید</h4>
      <form method="POST" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        <div style="flex:1;min-width:220px">
          <label style="font-size:.85rem;display:block;margin-bottom:4px">انتخاب کارآموز از لیست</label>
          <select name="support_user_id" required style="width:100%;padding:8px 12px;border-radius:8px;border:1px solid #d1d5db">
            <option value="">— نام کارآموز را انتخاب کنید —</option>
            <?php foreach ($allUsersList as $uu): ?>
              <option value="<?= (int)$uu['id'] ?>"><?= htmlspecialchars($uu['full_name']) ?> — <?= htmlspecialchars($uu['mobile']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="flex:2;min-width:200px">
          <label style="font-size:.85rem;display:block;margin-bottom:4px">پیام اول</label>
          <input type="text" name="first_message" required placeholder="متن پیام..." style="width:100%;padding:8px 12px;border-radius:8px;border:1px solid #d1d5db">
        </div>
        <button type="submit" name="start_support_chat" class="btn btn-success">شروع گفتگو</button>
      </form>
    </div>

    <div style="display:grid;grid-template-columns:300px 1fr;gap:16px;min-height:420px">
      <div style="background:#f9fafb;border-radius:12px;padding:10px;overflow-y:auto;max-height:520px;border:1px solid #e5e7eb">
        <div style="font-size:.8rem;color:#888;padding:4px 8px 10px">گفتگوهای فعال</div>
        <?php if (empty($threads)): ?><p style="color:#888;padding:8px">هنوز گفتگویی نیست</p>
        <?php else: foreach ($threads as $t): ?>
          <a href="?tab=support&uid=<?= $t['id'] ?>#chatBottom" style="display:block;padding:10px;border-radius:8px;margin-bottom:4px;text-decoration:none;color:inherit;background:<?= $activeUid==$t['id']?'#dbeafe':'#fff' ?>;border:1px solid <?= $activeUid==$t['id']?'#93c5fd':'#eee' ?>">
            <div style="display:flex;justify-content:space-between;align-items:center">
              <b style="font-size:.92rem"><?= htmlspecialchars($t['full_name']) ?></b>
              <?php if ((int)$t['unread']>0): ?><span style="background:#ef4444;color:#fff;border-radius:10px;padding:1px 7px;font-size:.72rem"><?= (int)$t['unread'] ?></span><?php endif; ?>
            </div>
            <div style="font-size:.78rem;color:#666;margin-top:2px"><?= htmlspecialchars($t['mobile']) ?></div>
            <div style="font-size:.78rem;color:#999;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px"><?= htmlspecialchars(mb_substr($t['last_msg']??'',0,45)) ?></div>
          </a>
        <?php endforeach; endif; ?>
      </div>
      <div style="display:flex;flex-direction:column;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;background:#fff;min-height:420px">
        <?php if ($activeUid <= 0): ?>
          <div style="margin:auto;color:#888;text-align:center;padding:40px">یک گفتگو را از لیست سمت راست انتخاب کنید<br>یا گفتگوی جدید شروع کنید</div>
        <?php else:
          $pdo->prepare("UPDATE support_messages SET is_read=1 WHERE user_id=? AND is_from_admin=0")->execute([$activeUid]);
          $msgs = $pdo->prepare("SELECT * FROM support_messages WHERE user_id=? ORDER BY created_at ASC");
          $msgs->execute([$activeUid]);
          $mlist = $msgs->fetchAll(PDO::FETCH_ASSOC);
          $uinfo = $pdo->prepare("SELECT full_name, mobile FROM users WHERE id=?"); $uinfo->execute([$activeUid]); $urow=$uinfo->fetch(PDO::FETCH_ASSOC);
        ?>
          <div style="padding:12px 16px;background:#f8fafc;border-bottom:1px solid #e5e7eb;font-weight:600">
            <?= htmlspecialchars($urow['full_name']??'') ?> <small style="font-weight:400;color:#666">(<?= htmlspecialchars($urow['mobile']??'') ?>)</small>
          </div>
          <div id="adminChatBox" style="flex:1;overflow-y:auto;padding:16px;max-height:380px">
            <?php foreach ($mlist as $m): ?>
              <div style="margin:8px 0;padding:10px 14px;border-radius:12px;max-width:85%;line-height:1.6;<?= $m['is_from_admin']?'background:#d1fae5;margin-right:auto':'background:#e0f2fe;margin-left:auto' ?>">
                <?= nl2br(htmlspecialchars($m['message'])) ?>
                <div style="font-size:.7rem;opacity:.55;margin-top:4px"><?= $m['created_at'] ?><?= $m['is_from_admin']?' — شما':'' ?></div>
              </div>
            <?php endforeach; ?>
            <div id="chatBottom"></div>
          </div>
          <form method="POST" id="adminReplyForm" style="display:flex;gap:8px;padding:12px;border-top:1px solid #e5e7eb;background:#f9fafb">
            <input type="hidden" name="support_user_id" value="<?= $activeUid ?>">
            <textarea name="reply_text" id="replyText" required placeholder="پاسخ خود را بنویسید..." style="flex:1;border-radius:10px;padding:10px;border:1px solid #d1d5db;resize:none;font-family:inherit" rows="2"></textarea>
            <button type="submit" name="admin_reply" class="btn btn-success">ارسال</button>
          </form>
          <script>
            (function(){
              var box=document.getElementById('adminChatBox');
              if(box) box.scrollTop=box.scrollHeight;
              // جلوگیری از پرش به بالای صفحه بعد از ارسال
              if(window.location.hash==='#chatBottom' && box){
                setTimeout(function(){ box.scrollTop=box.scrollHeight; document.getElementById('chatBottom')?.scrollIntoView({block:'nearest'}); }, 50);
              }
            })();
          </script>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php elseif ($tab == 'exams'):
  $allExams = $pdo->query("SELECT e.*, (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id=e.id) as qcount FROM exams e ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
  <div class="panel">
    <div class="panel-head"><h3>📝 مدیریت آزمون آنلاین</h3></div>
    <style>
      .adm-acc{border:1px solid #e5e7eb;border-radius:12px;margin-bottom:12px;overflow:hidden;background:#fff}
      .adm-acc-h{padding:14px 16px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;background:#f8fafc;font-weight:600;gap:10px;flex-wrap:wrap}
      .adm-acc-h:hover{background:#f1f5f9}
      .adm-acc-b{display:none;padding:16px;border-top:1px solid #e5e7eb}
      .adm-acc.open .adm-acc-b{display:block}
      .form-row{display:grid;gap:6px;margin-bottom:10px}
      .form-row label{font-size:.82rem;color:#555}
      .form-row input,.form-row textarea,.form-row select{width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-family:inherit}
      .two-col{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    </style>

    <div class="card-soft" style="margin-bottom:20px">
      <h4 style="margin-top:0">➕ ایجاد آزمون جدید</h4>
      <form method="POST" style="max-width:560px">
        <div class="form-row"><label>عنوان آزمون</label><input type="text" name="exam_title" required placeholder="مثلاً آزمون میان‌ترم"></div>
        <div class="form-row"><label>توضیحات</label><textarea name="exam_desc" rows="2" placeholder="توضیح برای شرکت‌کنندگان"></textarea></div>
        <div class="form-row"><label>مدت زمان (دقیقه)</label><input type="number" name="duration" value="30" min="1"></div>
        <button type="submit" name="add_exam" class="btn btn-success">ایجاد آزمون</button>
      </form>
    </div>

    <h4 style="margin:8px 0 12px">📋 لیست آزمون‌ها (<?= count($allExams) ?>)</h4>
    <?php if (empty($allExams)): ?><p style="color:#888">آزمونی ثبت نشده.</p>
    <?php else: foreach ($allExams as $ex):
      $qs = $pdo->prepare("SELECT * FROM exam_questions WHERE exam_id=? ORDER BY sort_order,id");
      $qs->execute([$ex['id']]);
      $qlist = $qs->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <div class="adm-acc">
      <div class="adm-acc-h" onclick="this.parentElement.classList.toggle('open')">
        <span><?= htmlspecialchars($ex['title']) ?></span>
        <span style="font-size:.85rem;font-weight:400;color:#666"><?= (int)$ex['qcount'] ?> سؤال · <?= (int)$ex['duration_minutes'] ?> دقیقه</span>
      </div>
      <div class="adm-acc-b">
        <form method="POST" style="display:inline" onsubmit="return confirm('حذف آزمون و همه سؤالات؟')">
          <input type="hidden" name="exam_id" value="<?= $ex['id'] ?>">
          <button type="submit" name="delete_exam" class="btn btn-sm btn-danger">حذف آزمون</button>
        </form>

        <h5 style="margin:16px 0 8px">سؤالات</h5>
        <?php if (empty($qlist)): ?><p style="color:#888;font-size:.9rem">سؤالی نیست.</p>
        <?php else: ?>
        <div class="table-wrap" style="margin-bottom:12px">
          <table class="data-table" style="font-size:.88rem">
            <thead><tr><th>#</th><th>سؤال</th><th>صحیح</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($qlist as $qi => $q): ?>
              <tr>
                <td><?= $qi+1 ?></td>
                <td><?= htmlspecialchars(mb_substr($q['question_text'],0,80)) ?><?= mb_strlen($q['question_text'])>80?'...':'' ?></td>
                <td><?= strtoupper($q['correct_option']) ?></td>
                <td>
                  <form method="POST" onsubmit="return confirm('حذف؟')" style="display:inline">
                    <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
                    <button type="submit" name="delete_question" class="btn btn-sm btn-danger">حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>

        <details style="background:#f8fafc;padding:12px;border-radius:8px">
          <summary style="cursor:pointer;font-weight:600">➕ افزودن سؤال جدید</summary>
          <form method="POST" style="margin-top:12px;max-width:560px">
            <input type="hidden" name="exam_id" value="<?= $ex['id'] ?>">
            <div class="form-row"><label>متن سؤال</label><textarea name="q_text" required rows="2"></textarea></div>
            <div class="two-col">
              <div class="form-row"><label>گزینه الف</label><input type="text" name="opt_a" required></div>
              <div class="form-row"><label>گزینه ب</label><input type="text" name="opt_b" required></div>
              <div class="form-row"><label>گزینه ج</label><input type="text" name="opt_c" required></div>
              <div class="form-row"><label>گزینه د</label><input type="text" name="opt_d" required></div>
            </div>
            <div class="two-col">
              <div class="form-row"><label>گزینه صحیح</label>
                <select name="correct"><option value="a">الف</option><option value="b">ب</option><option value="c">ج</option><option value="d">د</option></select>
              </div>
              <div class="form-row"><label>ترتیب نمایش (۱ = اول)</label><input type="number" name="q_sort" value="<?= count($qlist)+1 ?>" min="0"></div>
            </div>
            <button type="submit" name="add_question" class="btn btn-sm btn-success">افزودن سؤال</button>
          </form>
        </details>
      </div>
    </div>
    <?php endforeach; endif; ?>
  </div>

<?php elseif ($tab == 'accounting'):
  $allUsersList = $pdo->query("SELECT id, full_name, mobile, total_tuition, paid_tuition, rem_tuition FROM users ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);

  // آمار واقعی از جداول موجود
  $sumPaidInst = (int)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM user_installments WHERE status='paid'")->fetchColumn();
  $sumPendingInst = (int)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM user_installments WHERE status='pending'")->fetchColumn();
  $sumManualIncome = (int)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM financial_transactions WHERE type IN ('income','course_purchase','installment')")->fetchColumn();
  $sumExpense = (int)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM financial_transactions WHERE type IN ('expense','refund')")->fetchColumn();

  // جمع شهریه کل تعریف‌شده (از فیلد متنی کاربران - فقط اعداد)
  $sumTotalTuition = 0;
  foreach ($allUsersList as $uu) {
    $sumTotalTuition += (int)preg_replace('/\D/', '', (string)($uu['total_tuition'] ?? '0'));
  }
?>
  <div class="panel">
    <div class="panel-head"><h3>💰 حسابداری و گردش مالی</h3></div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px">
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">شهریه کل تعریف‌شده</div>
        <div style="font-size:1.25rem;font-weight:700"><?= number_format($sumTotalTuition) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">اقساط پرداخت‌شده</div>
        <div style="font-size:1.25rem;font-weight:700;color:#10b981"><?= number_format($sumPaidInst) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">اقساط در انتظار</div>
        <div style="font-size:1.25rem;font-weight:700;color:#f59e0b"><?= number_format($sumPendingInst) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">درآمد دستی / دوره</div>
        <div style="font-size:1.25rem;font-weight:700;color:#3b82f6"><?= number_format($sumManualIncome) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">هزینه / بازگشت</div>
        <div style="font-size:1.25rem;font-weight:700;color:#ef4444"><?= number_format($sumExpense) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
      <div class="card-soft" style="text-align:center;padding:16px">
        <div style="font-size:.8rem;color:#666">مانده تقریبی دریافتی</div>
        <div style="font-size:1.25rem;font-weight:700"><?= number_format($sumPaidInst + $sumManualIncome - $sumExpense) ?> <small style="font-size:.75rem;font-weight:500">تومان</small></div>
      </div>
    </div>

    <div class="card-soft" style="margin-bottom:20px">
      <h4 style="margin-top:0">وضعیت مالی کارآموزان</h4>
      <div class="table-wrap">
        <table class="data-table" style="font-size:.88rem">
          <thead><tr><th>نام</th><th>موبایل</th><th>شهریه کل</th><th>پرداخت‌شده</th><th>باقیمانده</th><th>اقساط pending</th></tr></thead>
          <tbody>
          <?php foreach ($allUsersList as $uu):
            $pendSt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM user_installments WHERE user_id=? AND status='pending'");
            $pendSt->execute([$uu['id']]);
            $pendAmt = (int)$pendSt->fetchColumn();
          ?>
            <tr>
              <td><?= htmlspecialchars($uu['full_name']) ?></td>
              <td dir="ltr"><?= htmlspecialchars($uu['mobile']) ?></td>
              <td><?= htmlspecialchars($uu['total_tuition'] ?: '-') ?></td>
              <td><?= htmlspecialchars($uu['paid_tuition'] ?: '-') ?></td>
              <td><?= htmlspecialchars($uu['rem_tuition'] ?: '-') ?></td>
              <td><?= $pendAmt > 0 ? number_format($pendAmt).' ت' : '-' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card-soft" style="margin-bottom:20px">
      <h4 style="margin-top:0">ثبت تراکنش دستی</h4>
      <form method="POST" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        <div style="min-width:220px;flex:1">
          <label style="font-size:.8rem;display:block;margin-bottom:4px">کارآموز (اختیاری)</label>
          <select name="tx_user_id" style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db">
            <option value="">— بدون اتصال به کاربر —</option>
            <?php foreach ($allUsersList as $uu): ?>
              <option value="<?= (int)$uu['id'] ?>"><?= htmlspecialchars($uu['full_name']) ?> — <?= htmlspecialchars($uu['mobile']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">نوع</label>
          <select name="tx_type" style="padding:8px;border-radius:8px;border:1px solid #d1d5db">
            <option value="income">درآمد</option>
            <option value="expense">هزینه</option>
            <option value="installment">قسط</option>
            <option value="course_purchase">خرید دوره</option>
            <option value="refund">بازگشت وجه</option>
            <option value="other">سایر</option>
          </select>
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">مبلغ (تومان)</label>
          <input type="text" name="tx_amount" required placeholder="مبلغ" style="padding:8px;border-radius:8px;border:1px solid #d1d5db;width:120px">
        </div>
        <div style="flex:1;min-width:160px">
          <label style="font-size:.8rem;display:block;margin-bottom:4px">توضیح</label>
          <input type="text" name="tx_desc" placeholder="توضیح تراکنش" style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db">
        </div>
        <button type="submit" name="add_transaction" class="btn btn-success">ثبت</button>
      </form>
    </div>

    <h4>تراکنش‌های ثبت‌شده</h4>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>#</th><th>کاربر</th><th>نوع</th><th>مبلغ</th><th>توضیح</th><th>تاریخ</th><th></th></tr></thead>
        <tbody>
        <?php
        $txs = $pdo->query("SELECT ft.*, u.full_name, u.mobile FROM financial_transactions ft LEFT JOIN users u ON u.id=ft.user_id ORDER BY ft.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
        $typeFa = ['income'=>'درآمد','expense'=>'هزینه','installment'=>'قسط','course_purchase'=>'خرید دوره','refund'=>'بازگشت','other'=>'سایر'];
        foreach ($txs as $tx): ?>
          <tr>
            <td><?= $tx['id'] ?></td>
            <td><?= $tx['full_name'] ? htmlspecialchars($tx['full_name'].' ('.$tx['mobile'].')') : '—' ?></td>
            <td><?= $typeFa[$tx['type']] ?? $tx['type'] ?></td>
            <td><?= number_format((int)$tx['amount']) ?> تومان</td>
            <td><?= htmlspecialchars($tx['description'] ?? '') ?></td>
            <td dir="ltr"><?= $tx['created_at'] ?></td>
            <td>
              <form method="POST" onsubmit="return confirm('حذف؟')">
                <input type="hidden" name="tx_id" value="<?= $tx['id'] ?>">
                <button type="submit" name="delete_transaction" class="btn btn-sm btn-danger">حذف</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>

        <?php if (empty($txs)): ?><tr><td colspan="7" style="text-align:center;color:#888">تراکنشی ثبت نشده</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- ========== بخش چک‌های دریافتی (فقط مدیر) ========== -->
    <?php
      $allChecks = $pdo->query("SELECT c.*, u.full_name, u.mobile FROM trainee_checks c LEFT JOIN users u ON u.id=c.user_id ORDER BY c.check_date_jalali ASC, c.id DESC")->fetchAll(PDO::FETCH_ASSOC);
      $pendingChecks = array_filter($allChecks, function($c){ return $c['status'] === 'pending'; });
      $nearestCheck = null;
      foreach ($pendingChecks as $pc) {
        $nearestCheck = $pc;
        break; // already sorted by date ASC
      }
    ?>
    <div class="card-soft" style="margin-top:28px;margin-bottom:16px;border:1px solid #e0e7ff;">
      <h4 style="margin-top:0;display:flex;align-items:center;gap:8px;">🧾 مدیریت چک‌های دریافتی <small style="font-weight:400;color:#666;font-size:.8rem">(فقط مدیر)</small></h4>
      <?php if ($nearestCheck): ?>
        <div style="background:#fef3c7;border:1px solid #fbbf24;border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:.9rem;">
          <b>⏰ نزدیک‌ترین چک در انتظار:</b>
          <?= htmlspecialchars($nearestCheck['full_name'] ?? '—') ?> —
          مبلغ <b><?= number_format((int)$nearestCheck['amount']) ?> تومان</b> —
          تاریخ <b dir="ltr"><?= htmlspecialchars($nearestCheck['check_date_jalali']) ?></b>
          <?php if ($nearestCheck['check_number']): ?> — شماره <?= htmlspecialchars($nearestCheck['check_number']) ?><?php endif; ?>
        </div>
      <?php endif; ?>

      <form method="POST" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:18px;">
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">کارآموز</label>
          <select name="check_user_id" required style="padding:8px;border-radius:8px;border:1px solid #d1d5db;min-width:180px">
            <option value="">— انتخاب کارآموز —</option>
            <?php foreach ($allUsersList as $uu): ?>
              <option value="<?= (int)$uu['id'] ?>"><?= htmlspecialchars($uu['full_name']) ?> (<?= htmlspecialchars($uu['mobile']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">شماره چک</label>
          <input type="text" name="check_number" placeholder="شماره چک" style="padding:8px;border-radius:8px;border:1px solid #d1d5db;width:120px">
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">مبلغ (تومان)</label>
          <input type="text" name="check_amount" required placeholder="مبلغ" style="padding:8px;border-radius:8px;border:1px solid #d1d5db;width:120px">
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">تاریخ چک (شمسی)</label>
          <input type="text" name="check_date" required placeholder="مثال 1404/07/15" style="padding:8px;border-radius:8px;border:1px solid #d1d5db;width:130px">
        </div>
        <div>
          <label style="font-size:.8rem;display:block;margin-bottom:4px">بانک</label>
          <input type="text" name="check_bank" placeholder="نام بانک" style="padding:8px;border-radius:8px;border:1px solid #d1d5db;width:110px">
        </div>
        <div style="flex:1;min-width:140px">
          <label style="font-size:.8rem;display:block;margin-bottom:4px">یادداشت</label>
          <input type="text" name="check_notes" placeholder="اختیاری" style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db">
        </div>
        <button type="submit" name="add_check" class="btn btn-success">ثبت چک</button>
      </form>

      <div class="table-wrap">
        <table class="data-table" style="font-size:.88rem">
          <thead>
            <tr>
              <th>#</th>
              <th>کارآموز</th>
              <th>شماره چک</th>
              <th>مبلغ</th>
              <th>تاریخ چک</th>
              <th>بانک</th>
              <th>وضعیت</th>
              <th>یادداشت</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
          <?php
          $statusFa = ['pending'=>'در انتظار','cleared'=>'وصول شده','bounced'=>'برگشتی'];
          $statusColor = ['pending'=>'#f59e0b','cleared'=>'#10b981','bounced'=>'#ef4444'];
          foreach ($allChecks as $ck):
          ?>
            <tr>
              <td><?= (int)$ck['id'] ?></td>
              <td><?= htmlspecialchars(($ck['full_name'] ?? '—') . ($ck['mobile'] ? ' ('.$ck['mobile'].')' : '')) ?></td>
              <td><?= htmlspecialchars($ck['check_number'] ?: '—') ?></td>
              <td><?= number_format((int)$ck['amount']) ?> تومان</td>
              <td dir="ltr"><?= htmlspecialchars($ck['check_date_jalali']) ?></td>
              <td><?= htmlspecialchars($ck['bank_name'] ?: '—') ?></td>
              <td>
                <form method="POST" style="display:inline-flex;gap:4px;align-items:center;">
                  <input type="hidden" name="check_id" value="<?= (int)$ck['id'] ?>">
                  <select name="check_status" style="padding:4px 6px;border-radius:6px;border:1px solid #d1d5db;font-size:.8rem;color:<?= $statusColor[$ck['status']] ?? '#333' ?>">
                    <?php foreach (['pending','cleared','bounced'] as $st): ?>
                      <option value="<?= $st ?>" <?= $ck['status']===$st?'selected':'' ?>><?= $statusFa[$st] ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" name="update_check_status" class="btn btn-sm btn-outline" title="ذخیره وضعیت">✓</button>
                </form>
              </td>
              <td><?= htmlspecialchars($ck['notes'] ?? '') ?></td>
              <td>
                <form method="POST" onsubmit="return confirm('چک حذف شود؟');">
                  <input type="hidden" name="check_id" value="<?= (int)$ck['id'] ?>">
                  <button type="submit" name="delete_check" class="btn btn-sm btn-danger">حذف</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($allChecks)): ?>
            <tr><td colspan="9" style="text-align:center;color:#888">چکی ثبت نشده است</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php endif; ?>
</div>
</main>
</div>

<script>
setInterval(function(){
  fetch('poll.php', { credentials: 'same-origin' }).catch(function(){});
}, 25000);
</script>

<script>
(function(){
  function showAdminToast(text, type) {
    var toast = document.getElementById('adminToast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'adminToast';
      toast.className = 'floating-save-toast';
      document.body.appendChild(toast);
    }
    toast.textContent = text;
    toast.className = 'floating-save-toast show ' + (type || 'success');
    setTimeout(function(){ toast.classList.remove('show'); }, 3200);
  }

  function statusBadgeHtml(status) {
    if (status === 'canceled_by_user') return "<span class='badge badge-yellow'>لغو کاربر</span>";
    if (status === 'canceled_by_admin') return "<span class='badge badge-red'>لغو شما</span>";
    if (status === 'active') return "<span class='badge badge-green'>فعال</span>";
    if (status === 'attended') return "<span class='badge badge-blue'>حاضر</span>";
    if (status === 'absent') return "<span class='badge badge-red'>غایب</span>";
    return "<span class='badge'>" + (status || '') + "</span>";
  }

  document.querySelectorAll('.cell-actions[data-res-id]').forEach(function(wrap){
    wrap.addEventListener('click', function(e){
      var btn = e.target.closest('.res-status-btn');
      if (!btn || btn.disabled) return;
      var resId = wrap.getAttribute('data-res-id');
      var newStatus = btn.getAttribute('data-status');
      var current = wrap.getAttribute('data-current-status') || '';
      // اگر همان وضعیت کلیک شد، سرور به active برمی‌گرداند
      var buttons = wrap.querySelectorAll('.res-status-btn');
      buttons.forEach(function(b){ b.disabled = true; });
      var fd = new FormData();
      fd.append('change_res_status', newStatus);
      fd.append('res_id', resId);
      fetch(window.location.pathname + (window.location.search || ''), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function(r){ return r.json(); })
      .then(function(data){
        buttons.forEach(function(b){ b.disabled = false; });
        if (data && data.ok) {
          var finalStatus = data.status || newStatus;
          wrap.setAttribute('data-current-status', finalStatus);
          var row = wrap.closest('tr');
          if (row) {
            var cell = row.querySelector('.res-status-cell');
            if (cell) cell.innerHTML = statusBadgeHtml(finalStatus);
          }
          buttons.forEach(function(b){
            b.classList.toggle('is-active', b.getAttribute('data-status') === finalStatus);
          });
          showAdminToast(data.message || 'وضعیت بروزرسانی شد.', 'success');
        } else {
          showAdminToast((data && data.message) || 'خطا در بروزرسانی وضعیت.', 'error');
        }
      })
      .catch(function(){
        buttons.forEach(function(b){ b.disabled = false; });
        showAdminToast('ارتباط با سرور برقرار نشد.', 'error');
      });
    });
  });

  // ذخیره کارآموز بدون رفرش صفحه
  document.querySelectorAll('button[name="update_user"]').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.preventDefault();
      var formId = btn.getAttribute('form');
      if (!formId) return;
      var formEl = document.getElementById(formId);
      // فرم واقعی وجود ندارد چون از attribute form استفاده شده؛ فیلدها را جمع می‌کنیم
      var fields = document.querySelectorAll('[form="' + formId + '"]');
      var fd = new FormData();
      fd.append('update_user', '1');
      fields.forEach(function(field){
        var name = field.getAttribute('name');
        if (!name) return;
        if (field.type === 'checkbox') {
          if (field.checked) fd.append(name, field.value || '1');
        } else {
          fd.append(name, field.value);
        }
      });
      // برای اقساط آرایه‌ای
      var instAmounts = document.querySelectorAll('[form="' + formId + '"][name="inst_amount[]"]');
      var instDates = document.querySelectorAll('[form="' + formId + '"][name="inst_date[]"]');
      // FormData از querySelectorAll با [] درست کار می‌کند چون name همان است
      btn.disabled = true;
      var oldText = btn.textContent;
      btn.textContent = 'در حال ذخیره...';
      fetch(window.location.pathname + (window.location.search || ''), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function(r){
        var ct = r.headers.get('content-type') || '';
        if (ct.indexOf('application/json') !== -1) return r.json();
        return r.text().then(function(){ return { ok: true, message: 'اطلاعات کارآموز و اقساط بروز شد.' }; });
      })
      .then(function(data){
        btn.disabled = false;
        btn.textContent = oldText;
        if (data && data.ok !== false) {
          showAdminToast((data && data.message) || 'اطلاعات کارآموز با موفقیت ذخیره شد.', 'success');
        } else {
          showAdminToast((data && data.message) || 'خطا در ذخیره.', 'error');
        }
      })
      .catch(function(){
        btn.disabled = false;
        btn.textContent = oldText;
        showAdminToast('ارتباط با سرور برقرار نشد.', 'error');
      });
    });
  });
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