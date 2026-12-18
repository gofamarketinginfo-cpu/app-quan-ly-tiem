<?php
require __DIR__ . '/inc/bootstrap.php';
check_schema();
$t = (string)($_GET['t'] ?? '');
$o = preg_match('/^[a-f0-9]{32}$/', $t) ? q('SELECT * FROM orders WHERE token = ?', [$t])->fetch() : false;
if (!$o) {
    http_response_code(404);
    exit('Không tìm thấy hóa đơn.');
}
?><!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><link rel="icon" href="assets/logo.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-180.png"><title>Hóa đơn <?= h($o['code']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>"></head>
<body><main class="wrap narrow"><?php require __DIR__ . '/inc/invoice_body.php'; ?></main></body></html>
