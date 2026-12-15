<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

check_schema();
csrf_check();

$pages = [
    'home', 'login', 'register', 'setup', 'logout', 'dashboard', 'pos', 'orders', 'order',
    'bookings', 'customers', 'customer', 'products', 'report', 'staff', 'settings', 'qr', 'live',
];
$p = $_GET['p'] ?? (current_user() ? 'dashboard' : 'home');
if (!in_array($p, $pages, true)) {
    http_response_code(404);
    $p = current_user() ? 'dashboard' : 'home';
}
// Ngành không có lịch hẹn thì không vào được trang lịch hẹn
if ($p === 'bookings' && current_user() && !feature('booking')) {
    $p = 'dashboard';
}
require __DIR__ . '/pages/' . $p . '.php';
