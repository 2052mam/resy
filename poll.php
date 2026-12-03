<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

$response = ['ok' => true, 'announcements' => [], 'tehran_sec' => get_tehran_seconds_of_day()];

if (!empty($_SESSION['user_id'])) {
    if (!isset($_SESSION['shown_announcement_ids']) || !is_array($_SESSION['shown_announcement_ids'])) {
        $_SESSION['shown_announcement_ids'] = [];
    }
    $lastId = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;
    $stmt = $pdo->prepare("SELECT id, message, created_at FROM announcements WHERE is_active = 1 AND id > ? ORDER BY id DESC");
    $stmt->execute([$lastId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        if (!in_array((int)$r['id'], $_SESSION['shown_announcement_ids'], true)) {
            $_SESSION['shown_announcement_ids'][] = (int)$r['id'];
        }
    }
    $response['announcements'] = $rows;

} elseif (!empty($_SESSION['admin_logged_in'])) {
    // فقط برای زنده نگه‌داشتن نشست ادمین است؛ فعلاً داده اضافه‌ای لازم ندارد

} else {
    $response['ok'] = false;
    http_response_code(401);
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;