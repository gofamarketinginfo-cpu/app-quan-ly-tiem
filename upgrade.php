<?php
declare(strict_types=1);
/**
 * Nâng cấp hệ thống: cập nhật database (giữ nguyên dữ liệu) và tạo tài khoản quản trị đầu tiên.
 * Để bảo vệ, cần nhập lại MẬT KHẨU DATABASE (có trong config.php) mới chạy được.
 */
$root = __DIR__;
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
define('APP_ROOT', $root);
require $root . '/inc/paths.php';
$cfgFile = config_path();
if ($cfgFile === null) {
    header('Location: install.php');
    exit;
}
require $cfgFile;
require $root . '/inc/migrate.php';

$msgs = [];
$error = '';
$ok = false;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $ex) {
    exit('Không kết nối được database. Kiểm tra lại file config.php.');
}
$ver = mig_current_version($pdo);
$hasAdmin = $ver >= 2 && mig_admin_count($pdo) > 0;

// Chống dò mật khẩu: sai 5 lần trong 1 giờ (theo mạng) thì khóa 1 giờ
$ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$fails = function () use ($pdo, $ip): int {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM attempts WHERE kind = 'upgrade_ip' AND k = ? AND created_at >= NOW() - INTERVAL 60 MINUTE");
        $st->execute([$ip]);
        return (int)$st->fetchColumn();
    } catch (Throwable $ex) {
        return 0; // database bản rất cũ chưa có bảng attempts
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($fails() >= 5) {
        $error = 'Nhập sai quá nhiều lần. Vui lòng thử lại sau 1 giờ.';
    } elseif (!hash_equals((string)DB_PASS, (string)($_POST['dbpass'] ?? ''))) {
        $error = 'Mật khẩu database không đúng.';
        try {
            $pdo->prepare("INSERT INTO attempts (kind, k) VALUES ('upgrade_ip', ?)")->execute([$ip]);
        } catch (Throwable $ex) {
        }
        usleep(800000);
    } else {
        try {
            $msgs = run_migrations($pdo);
            relocate_old_uploads();
            if (mig_admin_count($pdo) === 0) {
                $u = strtolower(trim((string)($_POST['username'] ?? '')));
                $p = (string)($_POST['password'] ?? '');
                $n = trim((string)($_POST['name'] ?? ''));
                if (!preg_match('/^[a-z0-9_.]{3,60}$/', $u) || strlen($p) < 8 || $n === '') {
                    throw new RuntimeException('Database đã nâng cấp, nhưng chưa tạo được tài khoản quản trị: tên đăng nhập 3-60 ký tự (chữ thường, số), mật khẩu từ 8 ký tự.');
                }
                $pdo->prepare('INSERT INTO admins (name, username, password_hash) VALUES (?,?,?)')->execute([$n, $u, password_hash($p, PASSWORD_DEFAULT)]);
                $msgs[] = 'Đã tạo tài khoản quản trị "' . $u . '".';
            }
            $ok = true;
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
        $ver = mig_current_version($pdo);
        $hasAdmin = mig_admin_count($pdo) > 0;
    }
}
?><!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-180.png"><title>Nâng cấp GOFAViet</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"></head>
<body><main class="wrap narrow">
<h1><img src="assets/logo.svg" alt="" width="36" height="36" style="vertical-align:middle"> Nâng cấp GOFAViet</h1>
<p class="muted">Phiên bản database hiện tại: <b><?= $ver ?></b> · Mới nhất: <b><?= SCHEMA_VERSION ?></b></p>
<?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
<?php if ($ok): ?>
  <div class="flash ok">Nâng cấp thành công! Dữ liệu các tiệm được giữ nguyên.<?php foreach ($msgs as $m): ?><br>· <?= e($m) ?><?php endforeach; ?></div>
  <p><a class="btn" href="admin.php">Vào trang quản trị</a> <a class="btn alt" href="index.php">Xem trang chủ</a></p>
  <p class="muted">Để an toàn, hãy xóa file <b>upgrade.php</b> và <b>install.php</b> trong File Manager.</p>
<?php elseif ($ver >= SCHEMA_VERSION && $hasAdmin): ?>
  <div class="flash ok">Hệ thống đã ở phiên bản mới nhất. <a href="admin.php">Vào trang quản trị</a>.</div>
<?php else: ?>
  <form method="post" class="card">
    <label>Mật khẩu database (giống lúc cài đặt)<input name="dbpass" type="password" required></label>
    <?php if (!$hasAdmin): ?>
      <h3>Tạo tài khoản quản trị (dành cho bạn)</h3>
      <label>Tên của bạn<input name="name" required value="<?= e($_POST['name'] ?? '') ?>"></label>
      <label>Tên đăng nhập<input name="username" required value="<?= e($_POST['username'] ?? '') ?>" placeholder="vd: admin"></label>
      <label>Mật khẩu quản trị (ít nhất 8 ký tự)<input name="password" type="password" minlength="8" required></label>
    <?php endif; ?>
    <button class="btn full">Nâng cấp ngay</button>
  </form>
<?php endif; ?>
</main></body></html>
