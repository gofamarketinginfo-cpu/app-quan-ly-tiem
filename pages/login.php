<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    $pass = (string)($_POST['password'] ?? '');
    $wait = login_locked_minutes('login', $phone);
    if ($wait) {
        $err = 'Bạn đã nhập sai mật khẩu quá nhiều lần. Để bảo vệ tài khoản, vui lòng thử lại sau ' . $wait . ' phút, hoặc bấm "Quên mật khẩu".';
    } else {
        $u = q('SELECT * FROM users WHERE phone = ? AND active = 1', [$phone])->fetch();
        $ok = $u && password_verify($pass, $u['password_hash']);
        $st = $ok ? q('SELECT status FROM shops WHERE id = ?', [$u['shop_id']])->fetchColumn() : null;
        if ($ok && $st !== 'active') {
            $err = 'Tài khoản tiệm đang bị khóa. Vui lòng liên hệ ' . setting('hotline', 'quản trị viên') . '.';
        } elseif ($ok) {
            attempts_clear('login', $phone);
            session_regenerate_id(true);
            q('UPDATE shops SET last_active_at = NOW() WHERE id = ?', [$u['shop_id']]);
            $_SESSION['uid'] = (int)$u['id'];
            $_SESSION['pv'] = (int)$u['pass_ver'];
            log_activity('login', 'Đăng nhập từ ' . (preg_match('/Mobile|Android|iPhone/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'điện thoại' : 'máy tính'), null, (int)$u['shop_id'], $u);
            redirect(url('dashboard'));
        } else {
            login_failed('login', $phone);
            $left = LOGIN_MAX_FAILS - attempts_count('login', $phone, 15);
            $err = 'Số điện thoại hoặc mật khẩu không đúng.' . ($left > 0 && $left <= 2 ? ' Còn ' . $left . ' lần thử trước khi bị khóa tạm 15 phút.' : '');
            if ($left <= 0) {
                $err = 'Bạn đã nhập sai mật khẩu quá nhiều lần. Để bảo vệ tài khoản, vui lòng thử lại sau 15 phút, hoặc bấm "Quên mật khẩu".';
            }
        }
    }
}
layout_start('Đăng nhập', false);
?>
<div class="narrow">
  <p><a href="index.php">← Trang chủ</a></p>
  <h1>Đăng nhập <?= h(brand()) ?></h1>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <form method="post" class="card">
    <?= csrf_field() ?>
    <label>Số điện thoại<input name="phone" inputmode="tel" autocomplete="username" required value="<?= h(post('phone')) ?>"></label>
    <label>Mật khẩu<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn full">Đăng nhập</button>
    <p class="c small" style="margin:12px 0 0"><a href="<?= url('forgot') ?>">Quên mật khẩu?</a></p>
  </form>
  <p>Chưa có tài khoản? <a href="<?= url('register') ?>">Đăng ký quán miễn phí</a></p>
</div>
<?php layout_end();
