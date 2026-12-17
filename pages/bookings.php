<?php
require_login();
$sid = sid();
$shop = current_shop();

$merged = bookings_merged($shop);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $id = (int)post('id', 0);
    if ($a === 'seen' && $merged && $id) {
        // Đã nhận khách quét QR (trước đây ở mục Đơn gọi)
        if (q('SELECT 1 FROM orders WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch()) {
            q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
        }
        redirect(url('bookings', ['date' => post('date')]));
    }
    if (in_array($a, ['confirmed', 'cancelled', 'done'], true) && $id) {
        q('UPDATE bookings SET status = ? WHERE id = ? AND shop_id = ?', [$a, $id, $sid]);
        flash('Đã cập nhật lịch hẹn.');
        redirect(url('bookings', ['date' => post('date')]));
    }
    if ($a === 'add') {
        $phone = normalize_phone(post('phone'));
        $date = post('date');
        $time = post('time');
        $want = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['product_ids'] ?? [])))));
        $staff = (int)post('staff_id', 0) ?: null;
        $start = strtotime($date . ' ' . $time);
        $limit = limit_of('bookings_month');
        if (!valid_phone($phone)) {
            flash('Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).', 'err', 'phone');
        } elseif (!$start) {
            flash('Chọn ngày và giờ hẹn.', 'err', $date === '' ? 'date' : 'time');
        } elseif (bookings_this_month($sid) >= $limit) {
            flash(upgrade_note($limit . ' lịch hẹn mỗi tháng'), 'err');
        } else {
            // Chỉ giữ dịch vụ của tiệm, theo thứ tự đã chọn; thời gian = tổng các dịch vụ
            $ids = [];
            $sum = 0;
            if ($want) {
                $in = implode(',', array_fill(0, count($want), '?'));
                $found = array_column(q("SELECT id, duration_min FROM products WHERE shop_id = ? AND id IN ($in)", array_merge([$sid], $want))->fetchAll(), 'duration_min', 'id');
                foreach ($want as $w) {
                    if (isset($found[$w]) && count($ids) < 10) {
                        $ids[] = $w;
                        $sum += (int)$found[$w];
                    }
                }
            }
            $dur = max((int)$shop['slot_minutes'], $sum);
            if ($staff && !q('SELECT 1 FROM users WHERE id = ? AND shop_id = ?', [$staff, $sid])->fetch()) $staff = null;
            $cid = find_or_create_customer($sid, post('name'), $phone);
            q(
                "INSERT INTO bookings (shop_id, customer_id, staff_id, product_id, product_ids, start_at, end_at, status, source, note)
                 VALUES (?,?,?,?,?,?,?, 'confirmed', 'admin', ?)",
                [$sid, $cid, $staff, $ids[0] ?? null, $ids ? implode(',', $ids) : null, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $start + $dur * 60), post('note') ?: null]
            );
            flash('Đã thêm lịch hẹn.');
        }
        redirect(url('bookings', ['date' => $date]));
    }
}

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$rows = q(
    "SELECT b.*, c.name cname, c.phone cphone, u.name sname
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     LEFT JOIN users u ON u.id = b.staff_id
     WHERE b.shop_id = ? AND DATE(b.start_at) = ? ORDER BY b.start_at",
    [$sid, $date]
)->fetchAll();
$rows = bookings_with_services($rows, $sid);
// Khách quét QR tại quầy / ghế (đơn chưa thanh toán): hiện chung trong lịch hôm nay
$walkins = [];
if ($merged && $date === date('Y-m-d')) {
    $walkins = q(
        "SELECT o.*, c.name cname, c.phone cphone,
            (SELECT COUNT(*) FROM order_items WHERE order_id = o.id AND is_new = 1) newcount
         FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
         WHERE o.shop_id = ? AND o.status = 'unpaid'
         ORDER BY o.created_at",
        [$sid]
    )->fetchAll();
}
$timeline = [];
foreach ($rows as $b) {
    $timeline[] = ['k' => 'b', 't' => $b['start_at'], 'top' => 0, 'r' => $b];
}
foreach ($walkins as $o) {
    $timeline[] = ['k' => 'o', 't' => $o['created_at'], 'top' => $o['newcount'] ? 1 : 0, 'r' => $o];
}
// Khách vừa quét QR chưa nhận lên đầu, còn lại xếp theo giờ
usort($timeline, fn($x, $y) => [$y['top'], $x['t']] <=> [$x['top'], $y['t']]);
$newWalk = count(array_filter($walkins, fn($o) => $o['newcount']));
$seat = seat_word($shop);
$services = q('SELECT id, name FROM products WHERE shop_id = ? AND active = 1 AND is_service = 1 AND is_material = 0 ORDER BY name', [$sid])->fetchAll();
$staffList = q('SELECT id, name FROM users WHERE shop_id = ? AND active = 1 AND bookable = 1 ORDER BY name', [$sid])->fetchAll();
$used = bookings_this_month($sid);
$limit = limit_of('bookings_month');
$ind = industry();
$bw = $ind['booking_word'];
layout_start($bw);
?>
<h1><?= h($bw) ?></h1>
<?php if ($merged): ?><p class="muted">Khách đặt lịch online và khách quét QR tại tiệm đều hiện chung ở đây.</p><?php endif; ?>
<p class="muted">Tháng này: <?= $used ?>/<?= $limit >= 1000000 ? '∞' : $limit ?> <?= h(mb_strtolower($bw)) ?></p>
<details class="card" <?= !empty($_GET['new']) ? 'open' : '' ?>><summary>+ Thêm <?= h(mb_strtolower($bw)) ?></summary>
<form method="post" class="grid">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label>SĐT khách<input name="phone" inputmode="tel" required></label>
  <label>Tên khách<input name="name"></label>
  <div class="wide"><div class="label"><?= h($ind['item']) ?> <span class="muted">(chọn được nhiều)</span></div>
    <div class="svc-picks"><?php foreach ($services as $s): ?><label class="chk"><input type="checkbox" name="product_ids[]" value="<?= $s['id'] ?>"> <?= h($s['name']) ?></label><?php endforeach; ?></div></div>
  <label><?= h($ind['staff_word']) ?><select name="staff_id"><option value="0">Bất kỳ</option><?php foreach ($staffList as $s): ?><option value="<?= $s['id'] ?>"><?= h($s['name']) ?></option><?php endforeach; ?></select></label>
  <label>Ngày<input type="date" name="date" value="<?= h($date) ?>" required></label>
  <label>Giờ<input type="time" name="time" required></label>
  <label class="wide">Ghi chú<input name="note"></label>
  <div><button class="btn">Lưu</button></div>
</form></details>

<form class="filter">
  <input type="hidden" name="p" value="bookings">
  <a class="btn small alt" href="<?= url('bookings', ['date' => date('Y-m-d', strtotime($date . ' -1 day'))]) ?>">‹</a>
  <input type="date" name="date" value="<?= h($date) ?>" onchange="this.form.submit()">
  <a class="btn small alt" href="<?= url('bookings', ['date' => date('Y-m-d', strtotime($date . ' +1 day'))]) ?>">›</a>
</form>
<?php if ($newWalk): ?><p class="flash ok">🔔 <?= $newWalk ?> khách vừa quét QR tại tiệm, đang chờ nhận.</p><?php endif; ?>
<?php if (!$timeline): ?><p class="muted">Không có <?= h(mb_strtolower($bw)) ?> ngày này.<?= $merged && $date === date('Y-m-d') ? ' Khách quét QR tại tiệm hoặc đặt lịch online sẽ tự hiện ở đây.' : '' ?></p><?php endif; ?>
<div class="list">
<?php foreach ($timeline as $row):
  if ($row['k'] === 'o'):
    $o = $row['r'];
    $its = q('SELECT name, qty, is_new FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
    $at = strtotime($o['created_at']); ?>
  <div class="row booking walkin <?= $o['newcount'] ? 'isnew' : '' ?>">
    <b><?= date('H:i', $at) ?><?= date('Y-m-d', $at) !== $date ? ' ' . date('d/m', $at) : '' ?></b>
    <span>
      <b><?= $o['table_no'] ? h($seat . ' ' . $o['table_no']) : 'Tại quầy' ?></b>
      <?php if ($o['cname']): ?>· <a href="<?= url('customer', ['id' => $o['customer_id']]) ?>"><?= h($o['cname']) ?></a> · <a href="<?= h(zalo_link($o['cphone'])) ?>" target="_blank"><?= h($o['cphone']) ?></a><?php endif; ?><br>
      <?= h(implode(', ', array_map(fn($it) => ($it['is_new'] ? '🆕 ' : '') . $it['name'] . ($it['qty'] > 1 ? ' x' . (int)$it['qty'] : ''), $its))) ?: 'Chưa chọn dịch vụ' ?>
      · <b><?= money($o['total']) ?></b>
      <?= $o['source'] === 'qr' ? '<span class="tag">quét QR</span>' : '' ?>
      <?= $o['note'] ? '<br><i>' . h($o['note']) . '</i>' : '' ?>
    </span>
    <span class="tag <?= $o['newcount'] ? 'pending' : 'confirmed' ?>"><?= $o['newcount'] ? 'Khách mới đến' : 'Đang phục vụ' ?></span>
    <span class="btns">
      <?php if ($o['newcount']): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="seen"><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="date" value="<?= h($date) ?>"><button class="btn small">Đã nhận</button></form><?php endif; ?>
      <a class="btn small" href="<?= url('order', ['id' => $o['id']]) ?>">Sửa / Tính tiền</a>
    </span>
  </div>
<?php else: $b = $row['r']; ?>
  <div class="row booking <?= h($b['status']) ?>">
    <b><?= date('H:i', strtotime($b['start_at'])) ?>–<?= date('H:i', strtotime($b['end_at'])) ?></b>
    <span>
      <a href="<?= url('customer', ['id' => $b['customer_id']]) ?>"><?= h($b['cname']) ?></a>
      · <a href="<?= h(zalo_link($b['cphone'])) ?>" target="_blank"><?= h($b['cphone']) ?></a><br>
      <?= h($b['pname'] ?? 'Chưa chọn dịch vụ') ?><?= $b['sname'] ? ' · ' . h($b['sname']) : '' ?>
      <?= $b['source'] === 'web' ? '<span class="tag">đặt online</span>' : '' ?>
      <?= $b['note'] ? '<br><i>' . h($b['note']) . '</i>' : '' ?>
    </span>
    <span class="tag <?= h($b['status']) ?>"><?= h(booking_status_label($b['status'])) ?></span>
    <span class="btns">
      <?php if (in_array($b['status'], ['pending', 'confirmed'], true)): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>"><input type="hidden" name="date" value="<?= h($date) ?>">
          <?php if ($b['status'] === 'pending'): ?><button class="btn small" name="action" value="confirmed">Xác nhận</button><?php endif; ?>
          <button class="btn small alt" name="action" value="cancelled" onclick="return confirm('Hủy lịch hẹn này?')">Hủy</button>
        </form>
        <a class="btn small" href="<?= url('pos', ['booking' => $b['id']]) ?>">Tính tiền</a>
      <?php endif; ?>
    </span>
  </div>
<?php endif; endforeach; ?>
</div>
<script>
// Có khách mới (quét QR / đặt online): tự tải lại danh sách nếu đang không nhập dở
window.qlqOnNew = function () {
  var f = document.querySelector('details.card[open]'), a = document.activeElement;
  if (!f && !(a && /INPUT|SELECT|TEXTAREA/.test(a.tagName))) location.reload();
};
</script>
<?php layout_end();
