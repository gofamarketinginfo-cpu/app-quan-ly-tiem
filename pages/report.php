<?php
require_login();
if (!can_see_money()) {
    flash('Chỉ chủ tiệm (hoặc nhân viên được chủ tiệm cho phép) mới xem được doanh thu.', 'err');
    redirect(url('dashboard'));
}
$sid = sid();
$days = limit_of('report_days');
$days = min($days, 90);
$rows = q(
    "SELECT DATE(paid_at) d, COUNT(*) n, SUM(total) s,
            SUM(CASE WHEN payment_method='cash' THEN total ELSE 0 END) cash,
            SUM(CASE WHEN payment_method='transfer' THEN total ELSE 0 END) transfer
     FROM orders WHERE shop_id = ? AND status = 'paid' AND paid_at >= CURDATE() - INTERVAL ? DAY
     GROUP BY DATE(paid_at) ORDER BY d DESC",
    [$sid, $days - 1]
)->fetchAll();
$top = q(
    "SELECT oi.name, SUM(oi.qty) qty, SUM(oi.amount) amount FROM order_items oi JOIN orders o ON o.id = oi.order_id
     WHERE o.shop_id = ? AND o.status = 'paid' AND o.paid_at >= CURDATE() - INTERVAL ? DAY
     GROUP BY oi.name ORDER BY amount DESC LIMIT 10",
    [$sid, $days - 1]
)->fetchAll();
$total = array_sum(array_column($rows, 's'));
// Lãi gộp = doanh thu − giá vốn hàng đã bán; lãi ước tính = lãi gộp − chi phí khác (không tính tiền nhập hàng vì đã nằm trong giá vốn)
$cogs = (int)q("SELECT COALESCE(SUM(oi.cost * oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
     WHERE o.shop_id = ? AND o.status = 'paid' AND o.paid_at >= CURDATE() - INTERVAL ? DAY", [$sid, $days - 1])->fetchColumn();
$otherCost = (int)q("SELECT COALESCE(SUM(amount),0) FROM cashbook WHERE shop_id = ? AND kind = 'out' AND category <> 'Nhập hàng' AND entry_date >= CURDATE() - INTERVAL ? DAY",
    [$sid, $days - 1])->fetchColumn();
$max = max(1, ...array_map('intval', array_column($rows, 's') ?: [1]));
layout_start('Doanh thu');
?>
<h1>Doanh thu <?= $days ?> ngày gần nhất</h1>
<div class="stats"><div class="stat"><span>Tổng doanh thu</span><b><?= money($total) ?></b></div>
<div class="stat"><span>Số hóa đơn</span><b><?= array_sum(array_column($rows, 'n')) ?></b></div>
<?php if ($cogs > 0): ?><div class="stat"><span>Giá vốn hàng đã bán</span><b><?= money($cogs) ?></b></div>
<div class="stat"><span>Lãi gộp</span><b class="num-in"><?= money($total - $cogs) ?></b></div><?php endif; ?>
<?php if ($otherCost > 0): ?><div class="stat"><span>Chi phí khác (sổ thu chi)</span><b class="num-out"><?= money($otherCost) ?></b></div>
<div class="stat"><span>Lãi ước tính</span><b><?= money($total - $cogs - $otherCost) ?></b></div><?php endif; ?></div>
<?php if ($cogs === 0): ?><p class="muted">Muốn biết lãi: nhập <b>giá vốn</b> cho <?= h(mb_strtolower(industry()['item'])) ?> (hoặc nhập hàng ở <a href="<?= url('stock') ?>">Kho hàng</a>), ghi chi phí ở <a href="<?= url('cashbook') ?>">Sổ thu chi</a>.</p><?php endif; ?>
<?php if (limit_of('report_days') < 3650): ?><p class="muted">Gói <?= h(PLAN_NAMES[effective_plan(current_shop())]) ?> xem được <?= limit_of('report_days') ?> ngày gần nhất.</p><?php endif; ?>
<table class="tbl">
  <tr><th>Ngày</th><th class="r">HĐ</th><th class="r">Tiền mặt</th><th class="r">Chuyển khoản</th><th class="r">Tổng</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr><td><a href="<?= url('orders', ['date' => $r['d']]) ?>"><?= date('d/m', strtotime($r['d'])) ?></a></td>
    <td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= money($r['cash']) ?></td><td class="r"><?= money($r['transfer']) ?></td>
    <td class="r"><b><?= money($r['s']) ?></b></td>
    <td class="barcell"><span class="bar" style="width:<?= round($r['s'] / $max * 100) ?>%"></span></td></tr>
  <?php endforeach; ?>
</table>
<h2>Bán chạy nhất</h2>
<table class="tbl">
  <tr><th>Tên</th><th class="r">Số lượng</th><th class="r">Doanh thu</th></tr>
  <?php foreach ($top as $t): ?><tr><td><?= h($t['name']) ?></td><td class="r"><?= (int)$t['qty'] ?></td><td class="r"><?= money($t['amount']) ?></td></tr><?php endforeach; ?>
</table>
<?php layout_end();
