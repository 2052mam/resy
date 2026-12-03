<?php
date_default_timezone_set('Asia/Tehran');

// مدت زمان ماندگاری نشست و کوکی «مرا به خاطر بسپار» (روز)
define('REMEMBER_DAYS', 30);

// کلید API درگاه بیت‌پی — حتماً با کلید واقعی خودتان جایگزین کنید
define('BITPAY_API', '1584c-90eda-850e8-c012e-6cfc197de9a00780574be7fa0991');
// آدرس پایه سایت (بدون اسلش انتهایی) برای ریدایرکت پرداخت
// اگر روی دامنه واقعی هستید این را به آدرس کامل سایت تغییر دهید
define('SITE_BASE_URL', 'https://v.viratvto.com'); // مثال: https://yoursite.com

define('MAIN_DOMAIN_URL', 'https://viratvto.com');

define('PAYMENT_SECRET', 'arminaalii');

ini_set('session.gc_maxlifetime', 60 * 60 * 24 * REMEMBER_DAYS);
session_set_cookie_params(86400 * REMEMBER_DAYS);
session_start();

$host = 'localhost'; $user = 'lwqynycw_v'; $pass = 'Armin@2001';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS lwqynycw_v CHARACTER SET utf8 COLLATE utf8_general_ci");
    $pdo->exec("USE lwqynycw_v");
    // هماهنگ‌سازی تایم‌زون MySQL با تهران تا created_at و تاریخ‌ها درست ثبت/نمایش داده شوند
    try { $pdo->exec("SET time_zone = '+03:30'"); } catch (PDOException $e) {}

    // تغییر نوع فیلدهای مالی به VARCHAR برای ذخیره متن و اضافه شدن rem_tuition
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY, 
        full_name VARCHAR(100) NOT NULL,
        mobile VARCHAR(11) NOT NULL UNIQUE, 
        national_id VARCHAR(10) NOT NULL UNIQUE,
        status ENUM('active', 'blocked') DEFAULT 'active',
        total_tuition VARCHAR(255) DEFAULT '', 
        paid_tuition VARCHAR(255) DEFAULT '',
        rem_tuition VARCHAR(255) DEFAULT '',
        monthly_installment VARCHAR(255) DEFAULT '',
        next_due_date VARCHAR(255) DEFAULT ''
    )");

    // آپدیت دیتابیس در صورت وجود از قبل
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN rem_tuition VARCHAR(255) DEFAULT '' AFTER paid_tuition");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN total_tuition VARCHAR(255) DEFAULT ''");
        $pdo->exec("ALTER TABLE users MODIFY COLUMN paid_tuition VARCHAR(255) DEFAULT ''");
        $pdo->exec("ALTER TABLE users MODIFY COLUMN monthly_installment VARCHAR(255) DEFAULT ''");
        $pdo->exec("ALTER TABLE users MODIFY COLUMN next_due_date VARCHAR(255) DEFAULT ''");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN attendance_count INT DEFAULT 0 AFTER next_due_date");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN tuition_reminder TINYINT(1) DEFAULT 0 AFTER next_due_date");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN weekly_res_limit INT DEFAULT 3 AFTER tuition_reminder");
    } catch (PDOException $e) {}

    // جدول اقساط کارآموزان برای درگاه پرداخت
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_installments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        installment_no INT NOT NULL DEFAULT 1,
        amount BIGINT NOT NULL DEFAULT 0,
        due_date_jalali VARCHAR(20) NOT NULL DEFAULT '',
        status ENUM('pending','paid') DEFAULT 'pending',
        paid_at DATETIME NULL,
        trans_id VARCHAR(100) NULL,
        id_get VARCHAR(100) NULL,
        card_num VARCHAR(50) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        INDEX (status),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reservations (
        id INT AUTO_INCREMENT PRIMARY KEY, 
        user_id INT,
        res_date DATE NOT NULL, 
        res_time VARCHAR(20) NOT NULL, 
        set_name VARCHAR(20) NOT NULL,
        status ENUM('active', 'attended', 'absent', 'canceled_by_user', 'canceled_by_admin') DEFAULT 'active',
        deleted_by_user TINYINT(1) DEFAULT 0,
        deleted_by_admin TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    try {
        $pdo->exec("ALTER TABLE reservations ADD COLUMN deleted_by_user TINYINT(1) DEFAULT 0");
        $pdo->exec("ALTER TABLE reservations ADD COLUMN deleted_by_admin TINYINT(1) DEFAULT 0");
    } catch (PDOException $e) {}

    $pdo->exec("CREATE TABLE IF NOT EXISTS announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        message MEDIUMTEXT NOT NULL,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    // اطمینان از پشتیبانی متن بلند برای اطلاعیه‌های قبلی
    try { $pdo->exec("ALTER TABLE announcements MODIFY COLUMN message MEDIUMTEXT NOT NULL"); } catch (PDOException $e) {}

    $pdo->exec("CREATE TABLE IF NOT EXISTS blocked_slots (
        id INT AUTO_INCREMENT PRIMARY KEY, 
        b_date DATE NOT NULL, 
        b_time VARCHAR(20) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(50) PRIMARY KEY, 
        setting_value TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS files (
        id INT AUTO_INCREMENT PRIMARY KEY, 
        file_name VARCHAR(255),
        file_path VARCHAR(255), 
        uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // ---------- جدول جدید: توکن‌های ورود ماندگار (مورد ۱) ----------
    // ---------- جدول جدید: یادداشت‌های آموزشی ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS training_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        note_text TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_type ENUM('user','admin') NOT NULL,
        user_id INT NOT NULL DEFAULT 0,
        selector VARCHAR(64) NOT NULL UNIQUE,
        token_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // ========== جداول جدید: ویدیوهای آموزشی ==========
    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        short_desc TEXT,
        full_desc TEXT,
        banner VARCHAR(500) DEFAULT '',
        price BIGINT DEFAULT 0,
        course_type ENUM('free','paid','locked') DEFAULT 'free',
        sessions_count INT DEFAULT 0,
        total_duration VARCHAR(50) DEFAULT '',
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS course_lessons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        course_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        video_url VARCHAR(1000) NOT NULL,
        duration VARCHAR(30) DEFAULT '',
        sort_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        course_id INT NOT NULL,
        enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY (user_id, course_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS lesson_progress (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        lesson_id INT NOT NULL,
        is_watched TINYINT(1) DEFAULT 0,
        watched_at DATETIME NULL,
        UNIQUE KEY (user_id, lesson_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (lesson_id) REFERENCES course_lessons(id) ON DELETE CASCADE
    )");

    // ========== پشتیبانی (چت) ==========
    $pdo->exec("CREATE TABLE IF NOT EXISTS support_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        message TEXT NOT NULL,
        is_from_admin TINYINT(1) DEFAULT 0,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        INDEX (is_read),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // ========== آزمون آنلاین ==========
    $pdo->exec("CREATE TABLE IF NOT EXISTS exams (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        duration_minutes INT DEFAULT 30,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS exam_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        exam_id INT NOT NULL,
        question_text TEXT NOT NULL,
        option_a VARCHAR(500) NOT NULL,
        option_b VARCHAR(500) NOT NULL,
        option_c VARCHAR(500) NOT NULL,
        option_d VARCHAR(500) NOT NULL,
        correct_option ENUM('a','b','c','d') NOT NULL,
        sort_order INT DEFAULT 0,
        FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS exam_results (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        exam_id INT NOT NULL,
        score DECIMAL(5,2) DEFAULT 0,
        correct_count INT DEFAULT 0,
        wrong_count INT DEFAULT 0,
        total_questions INT DEFAULT 0,
        started_at DATETIME NULL,
        finished_at DATETIME NULL,
        answers_json TEXT,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
    )");

    // ========== حسابداری و امور مالی ==========
    $pdo->exec("CREATE TABLE IF NOT EXISTS financial_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        type ENUM('income','expense','installment','course_purchase','refund','other') DEFAULT 'other',
        amount BIGINT NOT NULL DEFAULT 0,
        description TEXT,
        reference_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        INDEX (type),
        INDEX (created_at)
    )");

    // ========== چک‌های دریافتی (فقط ادمین) ==========
    $pdo->exec("CREATE TABLE IF NOT EXISTS trainee_checks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        check_number VARCHAR(50) NOT NULL DEFAULT '',
        amount BIGINT NOT NULL DEFAULT 0,
        check_date_jalali VARCHAR(20) NOT NULL DEFAULT '',
        bank_name VARCHAR(100) DEFAULT '',
        status ENUM('pending','cleared','bounced') DEFAULT 'pending',
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        INDEX (status),
        INDEX (check_date_jalali),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

} catch (PDOException $e) { die("Database Error: " . $e->getMessage()); }

// تلاش برای ورود خودکار از طریق کوکی ماندگار (اگر نشست منقضی شده باشد)
try_auto_login($pdo);

// بررسی خودکار اقساط سررسید شده و مسدودسازی
// روی صفحات ورود/ثبت‌نام اجرا نمی‌شود تا سرعت لود بهتر شود
$__script = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (!in_array($__script, ['login.php', 'register.php', 'admin_login.php', 'index.php'], true)) {
    try {
        check_and_update_overdue_installments($pdo);
    } catch (Throwable $e) {
        // در صورت خطا ادامه می‌دهیم تا سایت از کار نیفتد
    }
}

function get_setting($pdo, $key) {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $res = $stmt->fetchColumn();
    return $res ? json_decode($res, true) : [];
}

function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $jy = ($gy <= 1600) ? 0 : 979; $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) + ((int)(($gy2 + 399) / 400)) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * ((int)($days / 12053)); $days %= 12053;
    $jy += 4 * ((int)($days / 1461)); $days %= 1461;
    $jy += (int)(($days - 1) / 365);
    if ($days > 365) $days = ($days - 1) % 365;
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    return [$jy, $jm, $jd];
}

function jalali_to_gregorian($jy, $jm, $jd) {
    $jy = (int)$jy; $jm = (int)$jm; $jd = (int)$jd;
    $gy = ($jy <= 979) ? 621 : 1600;
    $jy -= ($jy <= 979) ? 0 : 979;
    $days = (365 * $jy) + ((int)($jy / 33) * 8) + ((int)((($jy % 33) + 3) / 4)) + 78 + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30 + 186));
    $gy += 400 * ((int)($days / 146097)); $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * ((int)(--$days / 36524)); $days %= 36524;
        if ($days >= 365) $days++;
    }
    $gy += 4 * ((int)($days / 1461)); $days %= 1461;
    $gy += (int)(($days - 1) / 365);
    if ($days > 365) $days = ($days - 1) % 365;
    $g_d_m = [0, 31, (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $gm = 0;
    while ($gm < 13 && $days >= $g_d_m[$gm]) {
        $days -= $g_d_m[$gm];
        $gm++;
    }
    return [$gy, $gm, $days + 1];
}

/** تبدیل تاریخ جلالی رشته‌ای (1403/06/15 یا 1403-06-15) به Y-m-d میلادی. در صورت نامعتبر null برمی‌گرداند. */
function jalali_string_to_gregorian($jalaliStr) {
    $jalaliStr = trim(str_replace(['-', '.', ' '], '/', $jalaliStr));
    if (!preg_match('#^(\d{3,4})/(\d{1,2})/(\d{1,2})$#', $jalaliStr, $m)) {
        return null;
    }
    list($gy, $gm, $gd) = jalali_to_gregorian((int)$m[1], (int)$m[2], (int)$m[3]);
    if ($gy < 1300 || $gm < 1 || $gm > 12 || $gd < 1 || $gd > 31) return null;
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

/**
 * بررسی اقساط سررسید شده و مسدود کردن خودکار کاربران.
 * همچنین اگر همه اقساط پرداخت شده باشند و کاربر فقط به خاطر شهریه مسدود بوده، فعال می‌کند.
 */
function check_and_update_overdue_installments(PDO $pdo) {
    $today = date('Y-m-d');
    // اقساط pending که تاریخ سررسیدشان گذشته یا امروز است
    $stmt = $pdo->query("SELECT id, user_id, due_date_jalali FROM user_installments WHERE status = 'pending'");
    $overdueUserIds = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $gDate = jalali_string_to_gregorian($row['due_date_jalali']);
        if ($gDate !== null && $gDate <= $today) {
            $overdueUserIds[(int)$row['user_id']] = true;
        }
    }
    if (!empty($overdueUserIds)) {
        $ids = array_keys($overdueUserIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id IN ($placeholders) AND status = 'active'")
            ->execute($ids);
    }
}

function get_day_name($date_string) {
    $days = ['Saturday'=>'شنبه', 'Sunday'=>'یکشنبه', 'Monday'=>'دوشنبه', 'Tuesday'=>'سه‌شنبه', 'Wednesday'=>'چهارشنبه', 'Thursday'=>'پنجشنبه', 'Friday'=>'جمعه'];
    return $days[date('l', strtotime($date_string))];
}

function get_week_bounds($date_string) {
    $ts = strtotime($date_string);
    $dayOfWeek = (int)date('w', $ts);
    $daysToSaturday = ($dayOfWeek === 6) ? 0 : -(($dayOfWeek + 1) % 7);
    $start = date('Y-m-d', strtotime("$daysToSaturday days", $ts));
    $end = date('Y-m-d', strtotime('+6 days', strtotime($start)));
    return [$start, $end];
}

/* ==================================================
   توابع ورود ماندگار (Remember Me) — مورد ۱
   ================================================== */
function issue_remember_token($pdo, $type, $userId, $days = null) {
    if ($days === null) { $days = REMEMBER_DAYS; }
    $selector  = bin2hex(random_bytes(8));
    $validator = bin2hex(random_bytes(32));
    $hash = hash('sha256', $validator);
    $expires = date('Y-m-d H:i:s', time() + $days * 86400);

    $pdo->prepare("INSERT INTO auth_tokens (user_type, user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?, ?)")
        ->execute([$type, $userId, $selector, $hash, $expires]);

    $cookieName = ($type === 'admin') ? 'admin_remember' : 'user_remember';
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie($cookieName, $selector . ':' . $validator, time() + $days * 86400, '/', '', $secure, true);
}

function clear_remember_token($pdo, $type) {
    $cookieName = ($type === 'admin') ? 'admin_remember' : 'user_remember';
    if (!empty($_COOKIE[$cookieName])) {
        $parts = explode(':', $_COOKIE[$cookieName]);
        $selector = $parts[0] ?? '';
        if ($selector !== '') {
            $pdo->prepare("DELETE FROM auth_tokens WHERE selector = ? AND user_type = ?")->execute([$selector, $type]);
        }
    }
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie($cookieName, '', time() - 3600, '/', '', $secure, true);
    unset($_COOKIE[$cookieName]);
}

function try_auto_login($pdo) {
    // کاربر عادی
    if (empty($_SESSION['user_id']) && !empty($_COOKIE['user_remember'])) {
        $parts = explode(':', $_COOKIE['user_remember']);
        if (count($parts) === 2) {
            [$selector, $validator] = $parts;
            $stmt = $pdo->prepare("SELECT * FROM auth_tokens WHERE selector = ? AND user_type = 'user' AND expires_at > NOW()");
            $stmt->execute([$selector]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && hash_equals($row['token_hash'], hash('sha256', $validator))) {
                $u = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $u->execute([$row['user_id']]);
                $user = $u->fetch(PDO::FETCH_ASSOC);
                if ($user) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $pdo->prepare("DELETE FROM auth_tokens WHERE id = ?")->execute([$row['id']]);
                    issue_remember_token($pdo, 'user', $user['id']);
                }
            } else {
                setcookie('user_remember', '', time() - 3600, '/', '', false, true);
            }
        }
    }

    // ادمین
    if (empty($_SESSION['admin_logged_in']) && !empty($_COOKIE['admin_remember'])) {
        $parts = explode(':', $_COOKIE['admin_remember']);
        if (count($parts) === 2) {
            [$selector, $validator] = $parts;
            $stmt = $pdo->prepare("SELECT * FROM auth_tokens WHERE selector = ? AND user_type = 'admin' AND expires_at > NOW()");
            $stmt->execute([$selector]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && hash_equals($row['token_hash'], hash('sha256', $validator))) {
                $_SESSION['admin_logged_in'] = true;
                $pdo->prepare("DELETE FROM auth_tokens WHERE id = ?")->execute([$row['id']]);
                issue_remember_token($pdo, 'admin', 0);
            } else {
                setcookie('admin_remember', '', time() - 3600, '/', '', false, true);
            }
        }
    }
}

/* ==================================================
   توابع زمان‌بندی رزرو ۲۴ ساعته و بازه‌های ساعتی (به وقت تهران)
   ================================================== */
function get_tehran_now() {
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran'));
}

function get_tehran_seconds_of_day(?DateTimeInterface $iranNow = null) {
    if ($iranNow === null) {
        $iranNow = get_tehran_now();
    }
    return ((int)$iranNow->format('G')) * 3600
         + ((int)$iranNow->format('i')) * 60
         + ((int)$iranNow->format('s'));
}

function is_booking_window_open(?DateTimeInterface $iranNow = null) {
    if ($iranNow === null) {
        $iranNow = get_tehran_now();
    }
    $hour = (int)$iranNow->format('G');
    return ($hour >= 10 && $hour < 22);
}

/**
 * ست‌های مجاز بر اساس بازه ساعتی روز جاری (به وقت تهران) با انتقال ظرفیت‌های خالی مانده:
 * - 10:00 تا 13:00 -> Set 1, Set 2
 * - 13:00 تا 16:00 -> Set 1..4 (ست‌های 3 و 4 + ظرفیت‌های خالی از 1 و 2)
 * - 16:00 تا 19:00 -> Set 1..6 (ست‌های 5 و 6 + ظرفیت‌های خالی از 1 تا 4)
 * - 19:00 تا 22:00 -> Set 1..8 (ست‌های 7 و 8 + ظرفیت‌های خالی از 1 تا 6)
 * - 22:00 تا 10:00 -> [] (عدم نمایش و عدم امکان رزرو)
 */
function get_window_allowed_sets(?DateTimeInterface $iranNow = null) {
    if ($iranNow === null) {
        $iranNow = get_tehran_now();
    }
    $hour = (int)$iranNow->format('G');
    if ($hour < 10 || $hour >= 22) {
        return [];
    }
    if ($hour < 13) {
        return ['Set 1', 'Set 2'];
    }
    if ($hour < 16) {
        return ['Set 1', 'Set 2', 'Set 3', 'Set 4'];
    }
    if ($hour < 19) {
        return ['Set 1', 'Set 2', 'Set 3', 'Set 4', 'Set 5', 'Set 6'];
    }
    return ['Set 1', 'Set 2', 'Set 3', 'Set 4', 'Set 5', 'Set 6', 'Set 7', 'Set 8'];
}

function get_booking_closed_warning_text() {
    return "در حال حاضر امکان ثبت رزرو جدید وجود ندارد.\nسامانه رزرو هر روز فقط از ساعت ۱۰:۰۰ صبح الی ۲۲:۰۰ شب فعال است و بین ساعت ۲۲:۰۰ شب تا ۱۰:۰۰ صبح امکان رزرو وجود ندارد.";
}
?>