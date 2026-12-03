<?php
/**
 * توکن‌دار کردن پخش ویدیو — لینک اصلی در سورس صفحه دیده نمی‌شود.
 * توجه: حفاظت کامل سمت کلاینت غیرممکن است؛ این لایه مانع کاربران عادی می‌شود.
 */
require 'config.php';
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
}

$token = $_GET['t'] ?? '';
if (!$token || empty($_SESSION['play_tokens'][$token])) {
    http_response_code(403);
    exit('Invalid token');
}

$data = $_SESSION['play_tokens'][$token];
if ($data['exp'] < time()) {
    unset($_SESSION['play_tokens'][$token]);
    http_response_code(403);
    exit('Token expired');
}

$url = $data['url'];
if (!$url) {
    http_response_code(404);
    exit('No video');
}

// ریدایرکت موقت به لینک پخش (یا می‌توان با curl پراکسی کرد؛ برای حجم بالا ریدایرکت مناسب‌تر است)
// برای پنهان‌سازی بیشتر می‌توان از range request + proxy استفاده کرد.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
header('Location: ' . $url);
exit;
?>
