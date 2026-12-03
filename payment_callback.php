<?php
require 'config.php';
require 'payment_sender.php';

$trans_id = $_GET['trans_id'] ?? '';
$id_get   = $_GET['id_get'] ?? '';

if ($trans_id === '' || $id_get === '') {
    header('Location: dashboard.php?tab=stats&pay_status=fail');
    exit;
}

$url = 'https://bitpay.ir/payment/gateway-result-second';
$api = BITPAY_API;
$result = bitpay_get($url, $api, $trans_id, $id_get);
$parseDecode = json_decode($result);

if (!$parseDecode || !isset($parseDecode->status)) {
    header('Location: dashboard.php?tab=stats&pay_status=fail');
    exit;
}

if ((int)$parseDecode->status === 1) {
    // پرداخت موفق
    $factorId   = (int)($parseDecode->factorId ?? 0);
    $amountRial = (int)($parseDecode->amount ?? 0);   // مبلغ برگشتی از بیت‌پی (ریال)
    $amount     = (int)($amountRial / 10);             // تبدیل به تومان برای مقایسه با دیتابیس
    $cardNum    = $parseDecode->cardNum ?? '';

    if ($factorId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM user_installments WHERE id = ? AND status = 'pending'");
        $stmt->execute([$factorId]);
        $inst = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($inst && (int)$inst['amount'] === $amount) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE user_installments SET status = 'paid', paid_at = NOW(), trans_id = ?, id_get = ?, card_num = ? WHERE id = ?")
                    ->execute([$trans_id, $id_get, $cardNum, $factorId]);

                $userId = (int)$inst['user_id'];

                // به‌روزرسانی فیلدهای خلاصه در users
                // مبلغ پرداختی این قسط به شهریه پرداخت‌شده فعلی اضافه می‌شود (تا پرداخت نقدی/کارت‌به‌کارت قبلی حفظ شود)
                $uStmt = $pdo->prepare("SELECT total_tuition, paid_tuition FROM users WHERE id = ?");
                $uStmt->execute([$userId]);
                $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
                $totalTuition = 0;
                $tt = $uRow['total_tuition'] ?? '';
                if (is_numeric(str_replace([',', '،', ' '], '', (string)$tt))) {
                    $totalTuition = (int)str_replace([',', '،', ' '], '', (string)$tt);
                }
                $currentPaid = (int)preg_replace('/[^0-9]/', '', (string)($uRow['paid_tuition'] ?? '0'));
                $sumPaidInst = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM user_installments WHERE user_id = ? AND status = 'paid'");
                $sumPaidInst->execute([$userId]);
                $paidFromInst = (int)$sumPaidInst->fetchColumn();
                // حداکثر بین (پرداخت قبلی + این قسط) و جمع اقساط پرداخت‌شده
                $paidTotal = max($currentPaid + $amount, $paidFromInst);

                $rem = max(0, $totalTuition - $paidTotal);
                $pdo->prepare("UPDATE users SET paid_tuition = ?, rem_tuition = ? WHERE id = ?")
                    ->execute([(string)$paidTotal, (string)$rem, $userId]);

                // اگر دیگر قسط سررسید‌شده‌ی پرداخت‌نشده‌ای ندارد، از مسدودی خارج شود
                $today = date('Y-m-d');
                $hasOverdue = false;
                $chk = $pdo->prepare("SELECT due_date_jalali FROM user_installments WHERE user_id = ? AND status = 'pending'");
                $chk->execute([$userId]);
                while ($r = $chk->fetch(PDO::FETCH_ASSOC)) {
                    $g = jalali_string_to_gregorian($r['due_date_jalali']);
                    if ($g !== null && $g <= $today) {
                        $hasOverdue = true;
                        break;
                    }
                }
                if (!$hasOverdue) {
                    $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                header('Location: dashboard.php?tab=stats&pay_status=fail');
                exit;
            }
        }
    }
    header('Location: dashboard.php?tab=stats&pay_status=ok');
    exit;
}

header('Location: dashboard.php?tab=stats&pay_status=fail');
exit;