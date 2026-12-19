<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

check_schema();
csrf_check();

$pages = [
    'home', 'login', 'register', 'setup', 'logout', 'dashboard', 'pos', 'orders', 'order',
    'bookings', 'customers', 'customer', 'products', 'report', 'staff', 'settings', 'qr', 'live',
    'privacy', 'terms', 'forgot', 'account', 'log', 'export', 'stock', 'cashbook', 'shift', 'packages', 'debts', 'deliveries', 'records', 'kitchen', 'equipment', 'support', 'guide',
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
// Chủ tiệm đã tắt mục Chốt ca
if ($p === 'shift' && current_user() && !shift_enabled()) {
    flash('Mục Chốt ca đang tắt. Chủ tiệm có thể bật lại trong Cài đặt tiệm.', 'err');
    redirect(url('dashboard'));
}
// Quản trị hệ thống vào hỗ trợ: không xem được doanh thu, hóa đơn, khách hàng của tiệm
if (current_user() && is_support_mode() && in_array($p, SUPPORT_BLOCKED_PAGES, true)) {
    flash('Chế độ hỗ trợ: quản trị viên không được xem doanh thu, hóa đơn và thông tin khách hàng của tiệm.', 'err');
    redirect(url('dashboard'));
}
require __DIR__ . '/pages/' . $p . '.php';
