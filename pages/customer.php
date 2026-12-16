<?php
require_login();
$sid = sid();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = q('SELECT * FROM customers WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
if (!$c) {
    flash('Không tìm thấy khách.', 'err');
    redirect(url('customers'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bd = post('birthday');
    $name = post('name');
    if ($name !== '') {
        q('UPDATE customers SET name = ?, birthday = ?, note = ? WHERE id = ?',
            [$name, preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) ? $bd : null, post('note') ?: null, $id]);
        flash('Đã lưu.');
    }
    redirect(url('customer', ['id' => $id]));
}
$orders = q("SELECT * FROM orders WHERE customer_id = ? AND shop_id = ? ORDER BY id DESC LIMIT 50", [$id, $sid])->fetchAll();
$bookings = q(
    'SELECT b.*, p.name pname FROM bookings b LEFT JOIN products p ON p.id = b.product_id WHERE b.customer_id = ? AND b.shop_id = ? ORDER BY b.start_at DESC LIMIT 50',
    [$id, $sid]
)->fetchAll();
layout_start($c['name']);
?>
<h1><?= h($c['name']) ?></h1>
<?php $owed = customer_debt($sid, $id); if ($owed): ?><div class="card warnbox">📒 Khách đang nợ <b><?= money($owed) ?></b>. <a href="<?= url('debts', ['c' => $id]) ?>">Thu nợ</a></div><?php endif; ?>
<div class="actions">
  <a class="btn alt" target="_blank" href="<?= h(zalo_link($c['phone'])) ?>">Nhắn Zalo</a>
  <a class="btn alt" href="tel:<?= h($c['phone']) ?>">Gọi <?= h($c['phone']) ?></a>
</div>
<form method="post" class="card grid">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <label>Tên<input name="name" value="<?= h($c['name']) ?>" required></label>
  <label>Ngày sinh<input type="date" name="birthday" value="<?= h($c['birthday']) ?>"></label>
  <label class="wide">Ghi chú<input name="note" value="<?= h($c['note']) ?>"></label>
  <div><button class="btn">Lưu</button></div>
</form>
<?php if (feature('packages')): $pk = customer_packages($sid, $id, false); ?>
<h2><?= h(pkg_word()) ?> (<?= count(array_filter($pk, 'pkg_is_usable')) ?> đang dùng)</h2>
<?php if ($pk): ?><table class="tbl">
  <?php foreach ($pk as $k): ?><tr class="<?= pkg_is_usable($k) ? '' : 'off' ?>"><td><?= h($k['name']) ?></td><td><?= $k['status'] === 'cancelled' ? 'Đã hủy' : h(pkg_left($k)) ?></td><td><?= date('d/m/Y', strtotime($k['created_at'])) ?></td></tr><?php endforeach; ?>
</table><p><a href="<?= url('packages', ['phone' => $c['phone']]) ?>">Trừ buổi / điểm danh →</a></p>
<?php else: ?><p class="muted">Chưa mua gói nào.</p><?php endif; ?>
<?php endif; ?>
<?php if (has_records()): $rt = record_type(); $recs = customer_records($sid, $id); ?>
<h2><?= h($rt['word']) ?> (<?= count($recs) ?>)</h2>
<p><a class="btn small" href="<?= url('records', ['new' => 1, 'phone' => $c['phone']]) ?>">+ <?= h($rt['new']) ?></a></p>
<?php if ($recs): ?><div class="list">
  <?php foreach ($recs as $r): ?><a class="row" href="<?= url('records', ['id' => $r['id']]) ?>"><b><?= date('d/m/Y', strtotime($r['created_at'])) ?></b><span><?php if ($r['ref']): ?><b class="plate"><?= h($r['ref']) ?></b> <?php endif; ?><?= h(record_summary($r, $rt)) ?></span><?php if ($r['next_date'] && !$r['next_done']): ?><small class="muted">📅 <?= date('d/m', strtotime($r['next_date'])) ?></small><?php endif; ?></a><?php endforeach; ?>
</div><?php endif; ?>
<?php endif; ?>
<h2>Lịch sử mua (<?= count($orders) ?>)</h2>
<table class="tbl">
  <?php foreach ($orders as $o): ?>
  <tr><td><a href="<?= url('order', ['id' => $o['id']]) ?>"><?= h($o['code']) ?></a></td><td><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></td><td class="r"><?= money($o['total']) ?></td><td><?= h(order_status_label($o)) ?></td></tr>
  <?php endforeach; ?>
</table>
<?php if (feature('booking')): ?><h2><?= h(industry()['booking_word']) ?></h2>
<table class="tbl">
  <?php foreach ($bookings as $b): ?>
  <tr><td><?= date('d/m/Y H:i', strtotime($b['start_at'])) ?></td><td><?= h($b['pname']) ?></td><td><?= h(booking_status_label($b['status'])) ?></td></tr>
  <?php endforeach; ?>
</table><?php endif; ?>
<?php layout_end();
