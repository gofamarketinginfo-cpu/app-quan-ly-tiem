<?php
/** Trả ảnh tải lên từ thư mục dữ liệu (nằm ngoài thư mục code). */
define('APP_ROOT', __DIR__);
require __DIR__ . '/inc/paths.php';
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
$etag = '"' . md5($rel . filemtime($path)) . '"';
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($path));
readfile($path);
