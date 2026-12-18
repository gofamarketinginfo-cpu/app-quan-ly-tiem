<?php
/**
 * Trả ảnh tải lên từ thư mục dữ liệu (nằm ngoài thư mục code).
 * Ảnh món / dịch vụ: ai cũng xem được (menu, trang đặt lịch).
 * Ảnh trong hồ sơ khách (bệnh án, liệu trình, phiếu sửa xe): chỉ người đăng nhập đúng tiệm và có quyền xem hồ sơ.
 */
require __DIR__ . '/inc/bootstrap.php';
session_write_close(); // không giữ khóa phiên: trang nhiều ảnh vẫn tải song song
$f = (string)($_GET['f'] ?? '');
if (!preg_match('#^(\d+)/([a-f0-9]{20})$#', $f, $m)) {
    http_response_code(404);
    exit;
}
$rel = 'uploads/' . $m[1] . '/' . $m[2] . '.jpg';
$path = is_file(DATA_DIR . '/' . $rel) ? DATA_DIR . '/' . $rel : (is_file(APP_ROOT . '/' . $rel) ? APP_ROOT . '/' . $rel : null);
if (!$path) {
    http_response_code(404);
    exit;
}
$private = false;
try {
    $private = (bool)q('SELECT 1 FROM visit_records WHERE shop_id = ? AND photos LIKE ? LIMIT 1', [(int)$m[1], '%' . $m[2] . '%'])->fetch();
} catch (Throwable $e) {
}
if ($private) {
    $u = current_user();
    if (!$u || (int)$u['shop_id'] !== (int)$m[1] || is_support_mode() || !can_view_records($u)) {
        http_response_code(404);
        exit;
    }
}
$etag = '"' . md5($rel . filemtime($path)) . '"';
header('Content-Type: image/jpeg');
header($private ? 'Cache-Control: private, no-store' : 'Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if (!$private && ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($path));
readfile($path);
