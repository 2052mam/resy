<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id']) && empty($_SESSION['admin_logged_in'])) {
    http_response_code(401);
    echo json_encode(['ok'=>false]);
    exit;
}

$lastId = (int)($_GET['last_id'] ?? 0);

if (!empty($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT id, message, is_from_admin, created_at FROM support_messages WHERE user_id=? AND id>? ORDER BY id ASC");
    $stmt->execute([$uid, $lastId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // mark admin msgs read
    $pdo->prepare("UPDATE support_messages SET is_read=1 WHERE user_id=? AND is_from_admin=1 AND is_read=0")->execute([$uid]);
    echo json_encode(['ok'=>true, 'messages'=>$rows], JSON_UNESCAPED_UNICODE);
    exit;
}

// Admin: poll for a specific user
if (!empty($_SESSION['admin_logged_in'])) {
    $uid = (int)($_GET['user_id'] ?? 0);
    if ($uid <= 0) { echo json_encode(['ok'=>true,'messages'=>[]]); exit; }
    $stmt = $pdo->prepare("SELECT id, message, is_from_admin, created_at FROM support_messages WHERE user_id=? AND id>? ORDER BY id ASC");
    $stmt->execute([$uid, $lastId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['ok'=>true, 'messages'=>$rows], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
