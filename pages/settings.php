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
    if ($name === '') {
        flash('Vui lòng nhập tên tiệm.', 'err', 'name');
    } elseif (!preg_match('/^\d{2}:\d{2}$/', $open) || !preg_match('/^\d{2}:\d{2}$/', $close) || $open >= $close) {
        flash('Giờ mở cửa phải trước giờ đóng cửa.', 'err', ['open_time', 'close_time']);
    } elseif ($bin !== '' && !isset(BANKS[$bin])) {
        flash('Ngân hàng không hợp lệ.', 'err', 'bank_bin');
    } else {
        $holder = mb_strtoupper(post('bank_holder'));
        if (is_support_mode()) {
            // Quản trị hỗ trợ KHÔNG được đổi tài khoản nhận tiền của tiệm
            [$bin, $acc, $holder] = [(string)$shop['bank_bin'], (string)$shop['bank_account'], (string)$shop['bank_holder']];
        } elseif ($bin !== (string)$shop['bank_bin'] || $acc !== (string)$shop['bank_account'] || $holder !== (string)$shop['bank_holder']) {
            log_activity('bank', 'Đổi tài khoản nhận tiền: ' . ($shop['bank_account'] ? (BANKS[$shop['bank_bin']] ?? '') . ' ' . $shop['bank_account'] : '(trống)')
                . ' → ' . ($acc ? (BANKS[$bin] ?? '') . ' ' . $acc : '(trống)'));
        }
        $maxDisc = max(0, min(100, (int)post('staff_max_discount', (string)$shop['staff_max_discount'])));
        $canRemove = post('staff_can_remove', $shop['staff_can_remove'] ? '1' : '0') === '1' ? 1 : 0;
        $paper = in_array(post('paper'), ['a6', '80', '58'], true) ? post('paper') : $shop['paper'];
        $shiftOn = post('shift_enabled', $shop['shift_enabled'] ? '1' : '0') === '1' ? 1 : 0;
        if ($shiftOn !== (int)$shop['shift_enabled']) {
            log_activity('settings', ($shiftOn ? 'Bật' : 'Tắt') . ' mục Chốt ca');
            q('UPDATE shops SET shift_enabled = ? WHERE id = ?', [$shiftOn, $shop['id']]);
        }
        if ($maxDisc !== (int)$shop['staff_max_discount'] || $canRemove !== (int)$shop['staff_can_remove']) {
            log_activity('settings', 'Quyền nhân viên: giảm giá tối đa ' . $maxDisc . '%, ' . ($canRemove ? 'được' : 'không được') . ' bớt / xóa món');
        }
        q('UPDATE shops SET staff_max_discount = ?, staff_can_remove = ?, paper = ? WHERE id = ?', [$maxDisc, $canRemove, $paper, $shop['id']]);
        q(
            'UPDATE shops SET name=?, phone=?, address=?, bank_bin=?, bank_account=?, bank_holder=?, open_time=?, close_time=?, slot_minutes=?, booking_enabled=?, industry=?, type=?, table_count=? WHERE id=?',
            [
                $name, normalize_phone(post('phone')) ?: null, post('address') ?: null,
                $bin ?: null, $acc ?: null, $holder ?: null,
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
  <?php $bankLock = is_support_mode() ? ' disabled' : ''; ?>
  <?php if ($bankLock): ?><p class="wide flash err" style="margin:0">🔒 Chế độ hỗ trợ: quản trị viên không được đổi tài khoản nhận tiền của tiệm. Chỉ chủ tiệm tự đổi được.</p><?php endif; ?>
  <label>Ngân hàng
    <select name="bank_bin"<?= $bankLock ?>><option value="">-- Chọn --</option>
      <?php foreach (BANKS as $bin => $bn): ?><option value="<?= $bin ?>" <?= $shop['bank_bin'] === (string)$bin ? 'selected' : '' ?>><?= h($bn) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Số tài khoản<input name="bank_account" inputmode="numeric" value="<?= h($shop['bank_account']) ?>"<?= $bankLock ?>></label>
  <label>Tên chủ tài khoản<input name="bank_holder" value="<?= h($shop['bank_holder']) ?>" placeholder="NGUYEN VAN A"<?= $bankLock ?>></label>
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
  <?php $bookLink = base_url() . 'book.php?s=' . urlencode($shop['slug']); ?>
  <div class="wide">
    <b>Link đặt lịch online của tiệm</b>
    <div class="copy"><input readonly value="<?= h($bookLink) ?>" onclick="this.select()"><a class="btn small" target="_blank" href="<?= h($bookLink) ?>">Mở</a></div>
    <p class="muted small" style="margin:6px 0 8px"><?= $shop['booking_enabled'] ? 'Gửi link này cho khách hoặc gắn vào Zalo OA, Facebook, Google Maps.' : 'Đặt lịch online đang tắt: khách mở link sẽ không đặt được. Bật ở ô "Cho khách đặt lịch online" bên dưới.' ?></p>
  </div>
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
  <h3 class="wide">Quyền của nhân viên (chống thất thoát)</h3>
  <label>Nhân viên được giảm giá tối đa
    <select name="staff_max_discount">
      <?php foreach ([0 => 'Không được giảm giá', 5 => '5% hóa đơn', 10 => '10% hóa đơn', 15 => '15% hóa đơn', 20 => '20% hóa đơn', 30 => '30% hóa đơn', 50 => '50% hóa đơn', 100 => 'Không giới hạn'] as $v => $l): ?>
        <option value="<?= $v ?>" <?= (int)$shop['staff_max_discount'] === $v ? 'selected' : '' ?>><?= $l ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Nhân viên bớt / xóa món trong hóa đơn chưa thu
    <select name="staff_can_remove"><option value="1" <?= $shop['staff_can_remove'] ? 'selected' : '' ?>>Được phép (có ghi nhật ký)</option><option value="0" <?= !$shop['staff_can_remove'] ? 'selected' : '' ?>>Không được, chỉ chủ tiệm</option></select>
  </label>
  <p class="wide muted small" style="margin:0">Mọi lần giảm giá, bớt món, hủy hóa đơn, đổi giá đều được ghi vào <a href="<?= url('log') ?>">Nhật ký hoạt động</a> (ai làm, lúc nào). Chỉ chủ tiệm xem được nhật ký.</p>

  <h3 class="wide">Chốt ca (đối chiếu tiền cuối ca)</h3>
  <label>Dùng mục Chốt ca
    <select name="shift_enabled"><option value="1" <?= $shop['shift_enabled'] ? 'selected' : '' ?>>Bật</option><option value="0" <?= !$shop['shift_enabled'] ? 'selected' : '' ?>>Tắt (ẩn khỏi menu)</option></select>
  </label>
  <p class="muted small" style="align-self:end;margin:0 0 10px">Nên bật khi có nhân viên giữ tiền hoặc chia nhiều ca: cuối ca đếm tiền trong két, app báo dư hay thiếu. Tự bán, tự giữ tiền thì có thể tắt cho menu gọn. Tắt không ảnh hưởng doanh thu, hóa đơn hay lịch sử chốt ca đã lưu.</p>

  <h3 class="wide">In hóa đơn</h3>
  <label>Khổ giấy
    <select name="paper">
      <?php foreach (PAPER_SIZES as $v => $l): ?><option value="<?= $v ?>" <?= $shop['paper'] === (string)$v ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
    </select>
  </label>
  <p class="muted small" style="align-self:end;margin:0 0 10px">Máy in nhiệt (in bill) thường dùng giấy cuộn 80mm hoặc 58mm. Máy in văn phòng chọn A6.</p>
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
    grad.addColorStop(0, '#1f4a73'); grad.addColorStop(1, '#3a78b0');
    g.fillStyle = grad; g.fillRect(0, 0, W, 16);
    g.textAlign = 'center'; g.fillStyle = '#111827';
    g.font = '700 40px "Be Vietnam Pro", Arial, sans-serif'; g.fillText(txt('.bq-shop'), W / 2, 78, W - 40);
    g.fillStyle = '#2d5f8f'; g.font = '700 28px "Be Vietnam Pro", Arial, sans-serif';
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
