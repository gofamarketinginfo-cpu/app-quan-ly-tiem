<?php
declare(strict_types=1);
// Trình cài đặt: chạy 1 lần, tạo bảng và ghi config.php

$root = __DIR__;
define('APP_ROOT', $root);
require $root . '/inc/paths.php';
$locked = config_path() !== null;
$error = '';
$done = false;

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = trim($_POST['host'] ?? 'localhost');
    $name = trim($_POST['name'] ?? '');
    $user = trim($_POST['user'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $aName = trim($_POST['admin_name'] ?? '');
        $aUser = strtolower(trim($_POST['admin_user'] ?? ''));
        $aPass = (string)($_POST['admin_pass'] ?? '');
        if ($aName === '' || !preg_match('/^[a-z0-9_.]{3,60}$/', $aUser) || strlen($aPass) < 8) {
            throw new RuntimeException('Tài khoản quản trị: tên đăng nhập 3-60 ký tự (chữ thường, số), mật khẩu từ 8 ký tự.');
        }
        require $root . '/inc/migrate.php';
        run_migrations($pdo);
        if (mig_admin_count($pdo) === 0) {
            $pdo->prepare('INSERT INTO admins (name, username, password_hash) VALUES (?,?,?)')->execute([$aName, $aUser, password_hash($aPass, PASSWORD_DEFAULT)]);
        }
        $cfg = "<?php\n// Tạo tự động bởi install.php\n"
            . "define('DB_HOST', " . var_export($host, true) . ");\n"
            . "define('DB_NAME', " . var_export($name, true) . ");\n"
            . "define('DB_USER', " . var_export($user, true) . ");\n"
            . "define('DB_PASS', " . var_export($pass, true) . ");\n"
            . "define('APP_DEBUG', false);\n";
        $target = ensure_data_dir() ? DATA_DIR . '/config.php' : $root . '/config.php';
        if (file_put_contents($target, $cfg) === false) {
            throw new RuntimeException('Không ghi được file config.php. Kiểm tra quyền ghi thư mục.');
        }
        $done = true;
    } catch (Throwable $ex) {
        $error = $ex instanceof PDOException
            ? 'Không kết nối được database: ' . $ex->getMessage()
            : $ex->getMessage();
    }
}
?><!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-180.png"><title>Cài đặt GOFAViet</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"></head>
<body><main class="wrap narrow">
<h1><img src="assets/logo.svg" alt="" width="36" height="36" style="vertical-align:middle"> Cài đặt GOFAViet</h1>
<?php if ($locked && !$done): ?>
  <div class="flash ok">Hệ thống đã được cài đặt. Nếu bạn đang nâng cấp từ bản cũ, hãy mở <a href="upgrade.php">upgrade.php</a>.</div>
<?php elseif ($done): ?>
  <div class="flash ok">Cài đặt thành công! Trang quản trị: <a href="admin.php">admin.php</a> · Trang chủ: <a href="index.php">index.php</a></div>
  <p class="muted">Để an toàn, hãy xóa file <b>install.php</b> và <b>upgrade.php</b> trên hosting sau khi cài xong.</p>
<?php else: ?>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <p class="muted">Nhập thông tin database MySQL bạn đã tạo trong hPanel (mục Databases).</p>
  <form method="post" class="card">
    <label>Máy chủ database<input name="host" value="<?= e($_POST['host'] ?? 'localhost') ?>" required></label>
    <label>Tên database<input name="name" value="<?= e($_POST['name'] ?? '') ?>" required placeholder="u123456789_quanly"></label>
    <label>Tên người dùng<input name="user" value="<?= e($_POST['user'] ?? '') ?>" required placeholder="u123456789_admin"></label>
    <label>Mật khẩu<input name="pass" type="password" required></label>
    <h3>Tài khoản quản trị (dành cho bạn)</h3>
    <label>Tên của bạn<input name="admin_name" value="<?= e($_POST['admin_name'] ?? '') ?>" required></label>
    <label>Tên đăng nhập<input name="admin_user" value="<?= e($_POST['admin_user'] ?? 'admin') ?>" required></label>
    <label>Mật khẩu quản trị (ít nhất 8 ký tự)<input name="admin_pass" type="password" minlength="8" required></label>
    <button class="btn full">Cài đặt</button>
  </form>
<?php endif; ?>
</main></body></html>
