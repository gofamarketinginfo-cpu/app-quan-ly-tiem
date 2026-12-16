<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    $pass = (string)($_POST['password'] ?? '');
    $u = q('SELECT * FROM users WHERE phone = ? AND active = 1', [$phone])->fetch();
    $st = $u ? q('SELECT status FROM shops WHERE id = ?', [$u['shop_id']])->fetchColumn() : null;
    if ($u && password_verify($pass, $u['password_hash']) && $st !== 'active') {
        $err = 'Tài khoản tiệm đang bị khóa. Vui lòng liên hệ ' . setting('hotline', 'quản trị viên') . '.';
    } elseif ($u && password_verify($pass, $u['password_hash'])) {
        session_regenerate_id(true);
        q('UPDATE shops SET last_active_at = NOW() WHERE id = ?', [$u['shop_id']]);
        $_SESSION['uid'] = (int)$u['id'];
        redirect(url('dashboard'));
    }
    if (!$err) {
        $err = 'Số điện thoại hoặc mật khẩu không đúng.';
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
    <label>Số điện thoại<input name="phone" inputmode="tel" required value="<?= h(post('phone')) ?>"></label>
    <label>Mật khẩu<input name="password" type="password" required></label>
    <button class="btn full">Đăng nhập</button>
  </form>
  <p>Chưa có tài khoản? <a href="<?= url('register') ?>">Đăng ký quán miễn phí</a></p>
</div>
<?php layout_end();
