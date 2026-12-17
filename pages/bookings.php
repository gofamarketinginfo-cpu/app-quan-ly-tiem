<?php
require_login();
$sid = sid();
$shop = current_shop();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $id = (int)post('id', 0);
    if (in_array($a, ['confirmed', 'cancelled', 'done'], true) && $id) {
        q('UPDATE bookings SET status = ? WHERE id = ? AND shop_id = ?', [$a, $id, $sid]);
        flash('Đã cập nhật lịch hẹn.');
        redirect(url('bookings', ['date' => post('date')]));
    }
    if ($a === 'add') {
        $phone = normalize_phone(post('phone'));
        $date = post('date');
        $time = post('time');
        $pid = (int)post('product_id', 0);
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
            $p = $pid ? q('SELECT duration_min FROM products WHERE id = ? AND shop_id = ?', [$pid, $sid])->fetch() : null;
            $dur = max((int)$shop['slot_minutes'], (int)($p['duration_min'] ?? 0));
            if ($staff && !q('SELECT 1 FROM users WHERE id = ? AND shop_id = ?', [$staff, $sid])->fetch()) $staff = null;
            $cid = find_or_create_customer($sid, post('name'), $phone);
            q(
                "INSERT INTO bookings (shop_id, customer_id, staff_id, product_id, start_at, end_at, status, source, note)
                 VALUES (?,?,?,?,?,?, 'confirmed', 'admin', ?)",
                [$sid, $cid, $staff, $p ? $pid : null, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $start + $dur * 60), post('note') ?: null]
            );
            flash('Đã thêm lịch hẹn.');
        }
        redirect(url('bookings', ['date' => $date]));
    }
}

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$rows = q(
    "SELECT b.*, c.name cname, c.phone cphone, p.name pname, u.name sname
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     LEFT JOIN products p ON p.id = b.product_id LEFT JOIN users u ON u.id = b.staff_id
     WHERE b.shop_id = ? AND DATE(b.start_at) = ? ORDER BY b.start_at",
    [$sid, $date]
)->fetchAll();
$services = q('SELECT id, name FROM products WHERE shop_id = ? AND active = 1 AND is_service = 1 AND is_material = 0 ORDER BY name', [$sid])->fetchAll();
$staffList = q('SELECT id, name FROM users WHERE shop_id = ? AND active = 1 AND bookable = 1 ORDER BY name', [$sid])->fetchAll();
$used = bookings_this_month($sid);
$limit = limit_of('bookings_month');
$ind = industry();
$bw = $ind['booking_word'];
layout_start($bw);
?>
<h1><?= h($bw) ?></h1>
<p class="muted">Tháng này: <?= $used ?>/<?= $limit >= 1000000 ? '∞' : $limit ?> <?= h(mb_strtolower($bw)) ?></p>
<details class="card" <?= !empty($_GET['new']) ? 'open' : '' ?>><summary>+ Thêm <?= h(mb_strtolower($bw)) ?></summary>
<form method="post" class="grid">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label>SĐT khách<input name="phone" inputmode="tel" required></label>
  <label>Tên khách<input name="name"></label>
  <label><?= h($ind['item']) ?><select name="product_id"><option value="0">-- Chọn --</option><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= h($s['name']) ?></option><?php endforeach; ?></select></label>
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
<?php if (!$rows): ?><p class="muted">Không có lịch hẹn ngày này.</p><?php endif; ?>
<div class="list">
<?php foreach ($rows as $b): ?>
  <div class="row booking <?= h($b['status']) ?>">
    <b><?= date('H:i', strtotime($b['start_at'])) ?>–<?= date('H:i', strtotime($b['end_at'])) ?></b>
    <span>
      <a href="<?= url('customer', ['id' => $b['customer_id']]) ?>"><?= h($b['cname']) ?></a>
      · <a href="<?= h(zalo_link($b['cphone'])) ?>" target="_blank"><?= h($b['cphone']) ?></a><br>
      <?= h($b['pname'] ?? 'Chưa chọn dịch vụ') ?><?= $b['sname'] ? ' · ' . h($b['sname']) : '' ?>
      <?= $b['source'] === 'web' ? '<span class="tag">online</span>' : '' ?>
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
<?php endforeach; ?>
</div>
<?php layout_end();
