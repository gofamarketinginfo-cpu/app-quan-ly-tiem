<?php
require_owner();
$shop = current_shop();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('name');
    $bin = post('bank_bin');
    $acc = preg_replace('/\s+/', '', (string)post('bank_account'));
    $open = post('open_time');
    $close = post('close_time');
    $slot = (int)post('slot_minutes', 30);
    $industry = post('industry');
    if (!isset(INDUSTRIES[$industry])) {
        $industry = $shop['industry'];
    }
    if ($name === '' || !preg_match('/^\d{2}:\d{2}$/', $open) || !preg_match('/^\d{2}:\d{2}$/', $close) || $open >= $close) {
        flash('Kiểm tra lại tên quán và giờ mở/đóng cửa.', 'err');
    } elseif ($bin !== '' && !isset(BANKS[$bin])) {
        flash('Ngân hàng không hợp lệ.', 'err');
    } else {
        q(
            'UPDATE shops SET name=?, phone=?, address=?, bank_bin=?, bank_account=?, bank_holder=?, open_time=?, close_time=?, slot_minutes=?, booking_enabled=?, industry=?, type=?, table_count=? WHERE id=?',
            [
                $name, normalize_phone(post('phone')) ?: null, post('address') ?: null,
                $bin ?: null, $acc ?: null, mb_strtoupper(post('bank_holder')) ?: null,
                $open . ':00', $close . ':00', in_array($slot, [15, 20, 30, 45, 60], true) ? $slot : 30,
                post('booking_enabled', $shop['booking_enabled'] ? '1' : '0') === '1' ? 1 : 0,
                $industry, industry_type($industry), max(0, min(200, (int)post('table_count', $shop['table_count']))), $shop['id'],
            ]
        );
        flash('Đã lưu cài đặt.');
    }
    redirect(url('settings'));
}
$ind = industry($shop);
layout_start('Cài đặt');
?>
<h1>Cài đặt quán</h1>
<form method="post" class="card grid">
  <?= csrf_field() ?>
  <label>Tên quán<input name="name" required value="<?= h($shop['name']) ?>"></label>
  <label>Số điện thoại quán<input name="phone" value="<?= h($shop['phone']) ?>"></label>
  <label class="wide">Địa chỉ<input name="address" value="<?= h($shop['address']) ?>"></label>
  <label>Ngành nghề
    <select name="industry"><?php foreach (INDUSTRIES as $k => $it): ?><option value="<?= $k ?>" <?= $shop['industry'] === $k ? 'selected' : '' ?>><?= $it['icon'] ?> <?= h($it['name']) ?></option><?php endforeach; ?></select>
  </label>
  <?php if (uses_seats($shop)): ?>
  <label>Số <?= h(mb_strtolower(seat_word($shop))) ?> (để in mã QR)<input type="number" name="table_count" min="0" max="200" value="<?= (int)$shop['table_count'] ?>"></label>
  <?php endif; ?>

  <h3 class="wide">Tài khoản nhận chuyển khoản (hiện mã QR trên hóa đơn)</h3>
  <label>Ngân hàng
    <select name="bank_bin"><option value="">-- Chọn --</option>
      <?php foreach (BANKS as $bin => $bn): ?><option value="<?= $bin ?>" <?= $shop['bank_bin'] === (string)$bin ? 'selected' : '' ?>><?= h($bn) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Số tài khoản<input name="bank_account" inputmode="numeric" value="<?= h($shop['bank_account']) ?>"></label>
  <label>Tên chủ tài khoản<input name="bank_holder" value="<?= h($shop['bank_holder']) ?>" placeholder="NGUYEN VAN A"></label>

  <?php if ($ind['booking']): ?>
  <h3 class="wide">Đặt lịch online</h3>
  <label>Giờ mở cửa<input type="time" name="open_time" value="<?= h(substr($shop['open_time'], 0, 5)) ?>"></label>
  <label>Giờ đóng cửa<input type="time" name="close_time" value="<?= h(substr($shop['close_time'], 0, 5)) ?>"></label>
  <label>Khoảng cách khung giờ
    <select name="slot_minutes"><?php foreach ([15, 20, 30, 45, 60] as $m): ?><option <?= (int)$shop['slot_minutes'] === $m ? 'selected' : '' ?> value="<?= $m ?>"><?= $m ?> phút</option><?php endforeach; ?></select>
  </label>
  <label>Cho khách đặt lịch online
    <select name="booking_enabled"><option value="1" <?= $shop['booking_enabled'] ? 'selected' : '' ?>>Bật</option><option value="0" <?= !$shop['booking_enabled'] ? 'selected' : '' ?>>Tắt</option></select>
  </label>
  <?php else: ?>
  <input type="hidden" name="open_time" value="<?= h(substr($shop['open_time'], 0, 5)) ?>">
  <input type="hidden" name="close_time" value="<?= h(substr($shop['close_time'], 0, 5)) ?>">
  <input type="hidden" name="slot_minutes" value="<?= (int)$shop['slot_minutes'] ?>">
  <?php endif; ?>
  <div class="wide"><button class="btn">Lưu cài đặt</button></div>
</form>
<?php layout_end();
