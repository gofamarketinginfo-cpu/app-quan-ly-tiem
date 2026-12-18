<?php
/**
 * Cron Job sao lưu tự động. Cài trong hPanel > Advanced > Cron Jobs, chạy MỖI GIỜ:
 *   /usr/bin/php /đường/dẫn/tới/public_html/app/cron/backup.php
 * Script tự chỉ sao lưu 1 lần/ngày lúc khoảng 3 giờ sáng (giờ VN), lỡ giờ thì chạy bù.
 * Thêm tham số "now" để sao lưu ngay: php cron/backup.php now
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/inc/bootstrap.php';
require APP_ROOT . '/inc/backup.php';

if (($argv[1] ?? '') !== 'now' && !backup_due()) {
    exit(0);
}
$r = run_backup('cron');
echo date('Y-m-d H:i:s') . ' ' . $r['msg'] . "\n";
exit($r['ok'] ? 0 : 1);
