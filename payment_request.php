<?php
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$installment_id = (int)($_GET['installment_id'] ?? $_POST['installment_id'] ?? 0);

if ($installment_id <= 0) {
    header('Location: dashboard.php?tab=stats&pay_error=1');
    exit;
}

$stmt = $pdo->prepare("SELECT i.*, u.full_name, u.mobile FROM user_installments i JOIN users u ON u.id = i.user_id WHERE i.id = ? AND i.user_id = ? AND i.status = 'pending'");
$stmt->execute([$installment_id, $user_id]);
$inst = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$inst) {
    header('Location: dashboard.php?tab=stats&pay_error=2');
    exit;
}

// مبلغ به تومان (همان چیزی که در دیتابیس و پنل ادمین ذخیره شده)
$amountToman = (int)$inst['amount'];

if ($amountToman < 100) {   // حداقل ۱۰۰ تومان
    header('Location: dashboard.php?tab=stats&pay_error=3');
    exit;
}

// ساخت توکن امن یک‌بارمصرف (مبلغ را به تومان می‌فرستیم)
$payload = [
    'installment_id' => $installment_id,
    'user_id'        => $user_id,
    'amount'         => $amountToman,   // تومان
    'name'           => $inst['full_name'] ?? '',
    'installment_no' => $inst['installment_no'],
    'exp'            => time() + 600     // ۱۰ دقیقه اعتبار
];

$json = json_encode($payload);
$signature = hash_hmac('sha256', $json, PAYMENT_SECRET);
$token = base64_encode($json) . '.' . $signature;

// هدایت به فایل پل روی دامنه اصلی
$bridgeUrl = rtrim(MAIN_DOMAIN_URL, '/') . '/pay_bridge.php?token=' . urlencode($token);
header('Location: ' . $bridgeUrl);
exit;