<?php
$u = require_login();
if ($u['role'] !== 'owner') {
    redirect(url('dashboard'));
}
$shop = current_shop();
$ind = industry($shop);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('name');
    $open = post('open_time', '08:00');
    $close = post('close_time', '20:00');
    $bin = post('bank_bin');
    $acc = preg_replace('/\s+/', '', (string)post('bank_account'));
    $holder = mb_strtoupper(post('bank_holder'));
    if (is_support_mode()) {
        // Quản trị hỗ trợ không được nhập / đổi tài khoản nhận tiền của tiệm
        [$bin, $acc, $holder] = [(string)$shop['bank_bin'], (string)$shop['bank_account'], (string)$shop['bank_holder']];
    }
    if (mb_strlen($name) < 2) $errors['name'] = 'Vui lòng nhập tên tiệm.';
    if ($ind['booking'] && (!preg_match('/^\d{2}:\d{2}$/', $open) || !preg_match('/^\d{2}:\d{2}$/', $close) || $open >= $close)) {
        $errors['open_time'] = 'Giờ mở cửa phải trước giờ đóng cửa.';
    }
    if ($bin !== '' && !isset(BANKS[$bin])) $errors['bank_bin'] = 'Ngân hàng không hợp lệ.';
    if ($errors) {
        form_error(reset($errors), $errors);
    }
    if (!$errors) {
        q(
            'UPDATE shops SET name=?, phone=?, address=?, open_time=?, close_time=?, table_count=?, bank_bin=?, bank_account=?, bank_holder=?, onboarded=1 WHERE id=?',
            [
                $name, normalize_phone(post('phone')) ?: null, post('address') ?: null,
                ($ind['booking'] ? $open : '08:00') . ':00', ($ind['booking'] ? $close : '22:00') . ':00',
                uses_seats($shop) ? max(0, min(200, (int)post('table_count'))) : 0,
                $bin ?: null, $acc ?: null, $holder ?: null, $shop['id'],
            ]
        );
        $n = post('samples') === '1' ? seed_samples((int)$shop['id'], $shop['industry']) : 0;
        flash('Setup xong! ' . ($n ? "Đã thêm $n " . mb_strtolower($ind['item']) . ' mẫu, bạn sửa giá cho đúng nhé.' : ''));
        redirect(url('dashboard'));
    }
}
layout_start('Setup tiệm', false);
?>
<div class="narrow">
  <h1><?= $ind['icon'] ?> Setup tiệm của bạn</h1>
  <p class="muted">Ngành: <b><?= h($ind['name']) ?></b>. Chỉ mất 1 phút, bạn có thể sửa lại sau trong mục Cài đặt.</p>
  <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
  <form method="post" class="card">
    <?= csrf_field() ?>
    <label>Tên tiệm<input name="name" required value="<?= h(post('name') ?: $shop['name']) ?>"></label>
    <label>Số điện thoại tiệm<input name="phone" inputmode="tel" value="<?= h(post('phone') ?: $shop['phone']) ?>"></label>
    <label>Địa chỉ<input name="address" value="<?= h(post('address') ?: $shop['address']) ?>" placeholder="Số nhà, đường, quận, tỉnh"></label>
    <?php if ($ind['booking']): ?>
      <div class="two">
        <label>Giờ mở cửa<input type="time" name="open_time" value="<?= h(post('open_time') ?: substr($shop['open_time'], 0, 5)) ?>"></label>
        <label>Giờ đóng cửa<input type="time" name="close_time" value="<?= h(post('close_time') ?: substr($shop['close_time'], 0, 5)) ?>"></label>
      </div>
    <?php endif; ?>
    <?php if (uses_seats($shop)): ?>
      <label>Số <?= h(mb_strtolower(seat_word($shop))) ?> trong tiệm (mỗi <?= h(mb_strtolower(seat_word($shop))) ?> có mã QR riêng để khách tự <?= $ind['group'] === 'food' ? 'gọi món' : 'chọn dịch vụ' ?>)<input type="number" name="table_count" min="0" max="200" value="<?= (int)(post('table_count') ?: $shop['table_count']) ?>"></label>
    <?php endif; ?>
    <?php if (is_support_mode()): ?>
    <p class="muted small">🔒 Tài khoản nhận chuyển khoản: chỉ chủ tiệm tự nhập (quản trị hỗ trợ không được nhập).</p>
    <?php else: ?>
    <div class="label">Tài khoản nhận chuyển khoản (để hóa đơn có mã QR, có thể bỏ qua)</div>
    <label>Ngân hàng<select name="bank_bin"><option value="">-- Chọn --</option>
      <?php foreach (BANKS as $bin => $bn): ?><option value="<?= $bin ?>"><?= h($bn) ?></option><?php endforeach; ?></select></label>
    <label>Số tài khoản<input name="bank_account" inputmode="numeric"></label>
    <label>Tên chủ tài khoản<input name="bank_holder" placeholder="NGUYEN VAN A"></label>
    <?php endif; ?>
    <?php if ($ind['samples']): ?>
      <label class="check"><input type="checkbox" name="samples" value="1" checked> Thêm sẵn <?= count($ind['samples']) ?> <?= mb_strtolower($ind['item']) ?> mẫu của ngành <?= h($ind['name']) ?> (sửa giá sau)</label>
    <?php endif; ?>
    <button class="btn full">Hoàn tất và vào trang quản lý</button>
  </form>
</div>
<?php layout_end();
