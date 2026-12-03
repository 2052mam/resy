<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_logged_in'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data) || empty($data['users']) || !is_array($data['users'])) {
    echo json_encode(['ok' => false, 'error' => 'no_data']);
    exit;
}

$updated = 0;
$stmt = $pdo->prepare("UPDATE users SET total_tuition=?, paid_tuition=?, rem_tuition=?, attendance_count=?, weekly_res_limit=?, status=? WHERE id=?");

$pdo->beginTransaction();
try {
    foreach ($data['users'] as $u) {
        $uId = (int)($u['u_id'] ?? 0);
        if ($uId <= 0) { continue; }

        $attendanceCount = max(0, (int)($u['attendance_count'] ?? 0));
        $weeklyResLimit  = max(0, (int)($u['weekly_res_limit'] ?? 3));
        $status = in_array(($u['status'] ?? 'active'), ['active', 'blocked'], true) ? $u['status'] : 'active';
        $total = trim((string)($u['total'] ?? ''));
        $paid  = trim((string)($u['paid'] ?? ''));

        $totalNum = is_numeric(str_replace([',', '،', ' '], '', $total)) ? (int)str_replace([',', '،', ' '], '', $total) : 0;
        $paidClean = preg_replace('/[^0-9]/', '', $paid);
        $paidNum = ($paidClean !== '' && is_numeric($paidClean)) ? (int)$paidClean : 0;
        $rem = max(0, $totalNum - $paidNum);

        $stmt->execute([
            $total,
            (string)$paidNum,
            (string)$rem,
            $attendanceCount,
            $weeklyResLimit,
            $status,
            $uId
        ]);
        $updated++;
    }
    $pdo->commit();
    echo json_encode(['ok' => true, 'updated' => $updated]);
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'db_error']);
}
exit;
