<?php
/** Tài khoản của tôi: tự đổi mật khẩu. */
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['password'] ?? '');
    $again = (string)($_POST['password2'] ?? '');
    if (!password_verify($cur, $u['password_hash'])) {
        login_failed('login', $u['phone']);
        flash('Mật khẩu hiện tại không đúng.', 'err', 'current');
    } elseif (strlen($new) < 6) {
        flash('Mật khẩu mới cần ít nhất 6 ký tự.', 'err', 'password');
    } elseif ($new !== $again) {
        flash('Hai lần nhập mật khẩu mới không giống nhau.', 'err', 'password2');
    } else {
        q('UPDATE users SET password_hash = ?, pass_ver = pass_ver + 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        $_SESSION['pv'] = (int)$u['pass_ver'] + 1; // máy này vẫn đăng nhập, các máy khác tự đăng xuất
        log_activity('password', $u['name'] . ' tự đổi mật khẩu');
        flash('Đã đổi mật khẩu. Các máy khác đang đăng nhập tài khoản này đã được đăng xuất.');
    }
    redirect(url('account'));
}
layout_start('Tài khoản của tôi');
?>
<h1>Tài khoản của tôi</h1>
<div class="grid2">
  <div class="card">
    <h3 style="margin-top:0"><?= h($u['name']) ?></h3>
    <p>Số điện thoại đăng nhập: <b><?= h($u['phone']) ?></b></p>
    <p>Vai trò: <b><?= $u['role'] === 'owner' ? 'Chủ tiệm' : 'Nhân viên' ?></b></p>
    <p class="muted small">Muốn đổi số điện thoại đăng nhập, vui lòng liên hệ <?= $u['role'] === 'owner' ? 'bộ phận hỗ trợ' : 'chủ tiệm' ?>.</p>
  </div>
  <form method="post" class="card"><?= csrf_field() ?>
    <h3 style="margin-top:0">Đổi mật khẩu</h3>
    <label>Mật khẩu hiện tại<input name="current" type="password" autocomplete="current-password" required></label>
    <label>Mật khẩu mới (ít nhất 6 ký tự)<input name="password" type="password" minlength="6" autocomplete="new-password" required></label>
    <label>Nhập lại mật khẩu mới<input name="password2" type="password" minlength="6" autocomplete="new-password" required></label>
    <button class="btn">Đổi mật khẩu</button>
  </form>
</div>
<?php layout_end();
