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
    // Ngành nghề bị khóa sau khi đăng ký: chỉ quản trị hệ thống được đổi (trong trang quản trị hoặc chế độ hỗ trợ).
    $industry = is_support_mode() ? post('industry') : $shop['industry'];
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
$payQr = vietqr_payload($shop);
layout_start('Cài đặt');
?>
<h1>Cài đặt quán</h1>
<form method="post" class="card grid">
  <?= csrf_field() ?>
  <label>Tên quán<input name="name" required value="<?= h($shop['name']) ?>"></label>
  <label>Số điện thoại quán<input name="phone" value="<?= h($shop['phone']) ?>"></label>
  <label class="wide">Địa chỉ<input name="address" value="<?= h($shop['address']) ?>"></label>
  <?php if (is_support_mode()): ?>
  <label>Ngành nghề (chỉ quản trị được đổi)
    <select name="industry"><?= industry_options($shop['industry']) ?></select>
  </label>
  <?php else: ?>
  <label>Ngành nghề
    <div class="locked-field"><?= $ind['icon'] ?? '' ?> <?= h($ind['name']) ?> <span class="lock" title="Đã khóa">🔒</span></div>
    <small class="muted">Ngành nghề đã được khóa sau khi đăng ký. Muốn đổi ngành, vui lòng liên hệ quản trị hệ thống.</small>
  </label>
  <?php endif; ?>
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
  <?php if ($payQr): ?>
  <div class="wide bankqr-box">
    <div class="bankqr" id="bankqr">
      <div class="bq-shop"><?= h($shop['name']) ?></div>
      <div class="bq-title">QUÉT MÃ ĐỂ CHUYỂN KHOẢN</div>
      <div class="bq-img" data-payload="<?= h($payQr) ?>"></div>
      <div class="bq-bank"><?= h(BANKS[$shop['bank_bin']] ?? '') ?></div>
      <div class="bq-acc"><?= h($shop['bank_account']) ?></div>
      <div class="bq-name"><?= h($shop['bank_holder']) ?></div>
    </div>
    <div class="bankqr-side noprint">
      <p><b>Mã QR chuyển khoản của tiệm</b><br><span class="muted">Mã gồm ngân hàng, số tài khoản và tên chủ tài khoản. Khách mở app ngân hàng bất kỳ, quét mã rồi nhập số tiền để chuyển. Bạn có thể tải ảnh về để gửi Zalo, hoặc in ra dán ở quầy.</span></p>
      <div class="actions">
        <a class="btn" href="#" id="bq-download">Tải ảnh QR</a>
        <a class="btn alt" href="#" id="bq-print">In mã QR</a>
      </div>
      <p class="muted small">Hóa đơn in ra cũng tự kèm mã QR này, có sẵn số tiền cần trả.</p>
    </div>
  </div>
  <?php elseif ($shop['bank_bin'] || $shop['bank_account']): ?>
  <p class="wide muted">Chọn đủ ngân hàng và số tài khoản rồi bấm Lưu để tạo mã QR chuyển khoản.</p>
  <?php else: ?>
  <p class="wide muted">Nhập tài khoản ngân hàng rồi bấm Lưu: app sẽ tạo sẵn mã QR để khách quét chuyển khoản và tự in mã QR lên hóa đơn.</p>
  <?php endif; ?>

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
<?php if ($payQr): ?>
<script src="assets/qrcode.js"></script>
<script>
(function () {
  var box = document.querySelector('.bq-img');
  var qr = qrcode(0, 'M'); qr.addData(box.dataset.payload); qr.make();
  box.innerHTML = qr.createSvgTag({cellSize: 6, margin: 2, scalable: true});
  function txt(sel) { return document.querySelector(sel).textContent.trim(); }
  document.getElementById('bq-download').onclick = function (e) {
    e.preventDefault();
    var n = qr.getModuleCount(), cell = 14, qs = n * cell, W = qs + 120, top = 150, H = top + qs + 190;
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    var g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
    var grad = g.createLinearGradient(0, 0, W, 0);
    grad.addColorStop(0, '#4f46e5'); grad.addColorStop(1, '#c026d3');
    g.fillStyle = grad; g.fillRect(0, 0, W, 16);
    g.textAlign = 'center'; g.fillStyle = '#111827';
    g.font = '700 40px "Be Vietnam Pro", Arial, sans-serif'; g.fillText(txt('.bq-shop'), W / 2, 78, W - 40);
    g.fillStyle = '#4f46e5'; g.font = '700 28px "Be Vietnam Pro", Arial, sans-serif';
    g.fillText('QUÉT MÃ ĐỂ CHUYỂN KHOẢN', W / 2, 124, W - 40);
    g.fillStyle = '#000';
    for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (qr.isDark(r, k)) g.fillRect(60 + k * cell, top + r * cell, cell, cell);
    var y = top + qs + 56;
    g.fillStyle = '#374151'; g.font = '600 30px "Be Vietnam Pro", Arial, sans-serif'; g.fillText(txt('.bq-bank'), W / 2, y);
    g.fillStyle = '#111827'; g.font = '800 42px "Be Vietnam Pro", Arial, sans-serif'; g.fillText(txt('.bq-acc'), W / 2, y + 56);
    g.fillStyle = '#374151'; g.font = '600 30px "Be Vietnam Pro", Arial, sans-serif'; g.fillText(txt('.bq-name'), W / 2, y + 104, W - 40);
    var a = document.createElement('a');
    a.download = 'ma-qr-chuyen-khoan.png'; a.href = c.toDataURL('image/png');
    document.body.appendChild(a); a.click(); a.remove();
  };
  document.getElementById('bq-print').onclick = function (e) {
    e.preventDefault(); document.body.classList.add('print-bankqr'); window.print();
    setTimeout(function () { document.body.classList.remove('print-bankqr'); }, 500);
  };
})();
</script>
<?php endif; ?>
<?php layout_end();
