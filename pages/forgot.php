<?php
/** Quên mật khẩu: chủ tiệm gửi yêu cầu, quản trị xác minh qua Zalo/điện thoại rồi cấp mật khẩu mới. */
if (current_user()) {
    redirect(url('dashboard'));
}
$sent = false;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    if (!valid_phone($phone)) {
        $err = 'Vui lòng nhập đúng số điện thoại dùng để đăng nhập.';
    } elseif (attempts_count('forgot_ip', client_ip(), 60) >= 5) {
        $err = 'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau 1 giờ hoặc liên hệ hỗ trợ.';
    } else {
        attempt_add('forgot_ip', client_ip());
        $u = q("SELECT id, shop_id, role FROM users WHERE phone = ? AND active = 1", [$phone])->fetch();
        if ($u && $u['role'] === 'owner'
            && !q("SELECT 1 FROM password_requests WHERE user_id = ? AND status = 'pending'", [$u['id']])->fetch()) {
            q('INSERT INTO password_requests (shop_id, user_id) VALUES (?, ?)', [$u['shop_id'], $u['id']]);
        }
        $sent = true;
    }
}
$zalo = setting('zalo');
$hotline = setting('hotline');
layout_start('Quên mật khẩu', false);
?>
<div class="narrow">
  <p><a href="<?= url('login') ?>">← Đăng nhập</a></p>
  <h1>Quên mật khẩu</h1>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <?php if ($sent): ?>
    <div class="card">
      <p><b>✅ Đã ghi nhận yêu cầu.</b></p>
      <p><b>Nếu bạn là chủ tiệm:</b> bộ phận hỗ trợ sẽ gọi hoặc nhắn Zalo đúng số điện thoại này để xác minh, rồi gửi bạn mật khẩu mới (thường trong ngày).
        Đăng nhập xong, bạn vào <b>Tài khoản của tôi</b> để đổi lại mật khẩu riêng.</p>
      <p><b>Nếu bạn là nhân viên:</b> hãy nhờ chủ tiệm đặt lại mật khẩu cho bạn trong mục <b>Nhân viên</b>.</p>
      <?php if ($zalo || $hotline): ?>
      <p class="actions">
        <?php if ($zalo): ?><a class="btn" target="_blank" href="<?= h(zalo_link($zalo)) ?>">Nhắn Zalo hỗ trợ</a><?php endif; ?>
        <?php if ($hotline): ?><a class="btn alt" href="tel:<?= h($hotline) ?>">Gọi <?= h($hotline) ?></a><?php endif; ?>
      </p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <form method="post" class="card">
      <?= csrf_field() ?>
      <p class="muted" style="margin-top:0">Nhập số điện thoại bạn dùng để đăng nhập. Vì lý do bảo mật, mật khẩu mới chỉ được gửi sau khi xác minh đúng chủ số điện thoại.</p>
      <label>Số điện thoại<input name="phone" inputmode="tel" required value="<?= h(post('phone')) ?>"></label>
      <button class="btn full">Gửi yêu cầu lấy lại mật khẩu</button>
    </form>
    <p class="muted small">Nhân viên quên mật khẩu: chủ tiệm đặt lại được ngay trong mục <b>Nhân viên</b>, không cần gửi yêu cầu.</p>
  <?php endif; ?>
</div>
<?php layout_end();
