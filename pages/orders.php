<?php
require_login();
$sid = sid();
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$money = can_see_money();
// Nhân viên không có quyền xem doanh thu: chỉ xem hóa đơn trong ngày hôm nay
if (!$money) $date = date('Y-m-d');
$rows = q(
    'SELECT o.*, c.name cname FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
     WHERE o.shop_id = ? AND (DATE(o.created_at) = ? OR DATE(o.paid_at) = ?) ORDER BY o.id DESC',
    [$sid, $date, $date]
)->fetchAll();
$sum = 0;
// Doanh thu trong ngày = hóa đơn THU TIỀN trong ngày (đơn mở hôm trước, thu hôm nay vẫn tính hôm nay)
foreach ($rows as $r) if ($r['status'] === 'paid' && substr((string)$r['paid_at'], 0, 10) === $date) $sum += $r['total'];
layout_start('Hóa đơn');
?>
<h1>Hóa đơn</h1>
<?php if ($money): ?>
<form class="filter"><input type="hidden" name="p" value="orders"><input type="date" name="date" value="<?= h($date) ?>" onchange="this.form.submit()"></form>
<p>Đã thu: <b><?= money($sum) ?></b> · <?= count($rows) ?> hóa đơn</p>
<?php else: ?>
<p class="muted">Hóa đơn hôm nay · <?= count($rows) ?> hóa đơn. Tổng doanh thu chỉ chủ tiệm xem được.</p>
<?php endif; ?>
<table class="tbl">
  <tr><th>Mã</th><th>Giờ</th><th>Khách<?= uses_seats() ? ' / ' . h(seat_word()) : '' ?></th><th class="r">Tổng</th><th>Trạng thái</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['status'] === 'cancelled' ? 'off' : '' ?>">
    <td><a href="<?= url('order', ['id' => $r['id']]) ?>"><?= h($r['code']) ?></a></td>
    <td><?= date('H:i', strtotime($r['created_at'])) ?></td>
    <td><?= h($r['cname'] ?? 'Khách lẻ') ?><?= $r['table_no'] ? ' · ' . h(seat_word()) . ' ' . h($r['table_no']) : '' ?><?= ($r['source'] ?? '') === 'qr' ? ' <span class="tag">QR</span>' : '' ?></td>
    <td class="r"><?= money($r['total']) ?></td>
    <td><span class="tag <?= h($r['status']) ?>"><?= ['paid' => 'Đã thu', 'unpaid' => 'Chưa thu', 'cancelled' => 'Đã hủy'][$r['status']] ?></span></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php layout_end();
