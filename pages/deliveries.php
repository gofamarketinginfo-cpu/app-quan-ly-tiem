<?php
/** Đơn đặt trước / giao sau: lịch giao theo ngày, đã cọc bao nhiêu, còn phải thu. */
$user = require_login();
$sid = sid();
if (!has_delivery()) {
    redirect(url('dashboard'));
}
$word = delivery_word();
$tab = $_GET['tab'] ?? 'pending';
$rows = $tab === 'done'
    ? q("SELECT o.*, c.name cname, c.phone cphone FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
         WHERE o.shop_id = ? AND o.delivery = 'done' ORDER BY o.due_at DESC LIMIT 100", [$sid])->fetchAll()
    : q("SELECT o.*, c.name cname, c.phone cphone FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
         WHERE o.shop_id = ? AND o.delivery = 'pending' AND o.status <> 'cancelled' ORDER BY o.due_at", [$sid])->fetchAll();
$groups = [];
foreach ($rows as $r) {
    $d = $r['due_at'] ? substr($r['due_at'], 0, 10) : '';
    $groups[$d][] = $r;
}
$today = date('Y-m-d');
$dayName = function (string $d) use ($today): string {
    if ($d === '') return 'Chưa hẹn ngày';
    if ($d < $today) return 'Quá hẹn · ' . date('d/m', strtotime($d));
    if ($d === $today) return 'Hôm nay · ' . date('d/m', strtotime($d));
    if ($d === date('Y-m-d', strtotime('+1 day'))) return 'Ngày mai · ' . date('d/m', strtotime($d));
    return ['CN', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'][(int)date('w', strtotime($d))] . ' · ' . date('d/m', strtotime($d));
};
layout_start($word);
?>
<h1><?= h($word) ?></h1>
<div class="actions"><a class="btn" href="<?= url('pos') ?>">+ Tạo <?= h(mb_strtolower($word)) ?></a></div>
<div class="tabs">
  <a class="<?= $tab !== 'done' ? 'on' : '' ?>" href="<?= url('deliveries') ?>">Chờ giao (<?= $tab !== 'done' ? count($rows) : '…' ?>)</a>
  <a class="<?= $tab === 'done' ? 'on' : '' ?>" href="<?= url('deliveries', ['tab' => 'done']) ?>">Đã giao</a>
</div>
<?php foreach ($groups as $d => $list): ?>
<h2 class="<?= $d !== '' && $d < $today && $tab !== 'done' ? 'num-out' : '' ?>"><?= h($dayName($d)) ?> <small class="muted">(<?= count($list) ?>)</small></h2>
<div class="list">
  <?php foreach ($list as $o): $items = q('SELECT name, qty FROM order_items WHERE order_id = ?', [$o['id']])->fetchAll(); ?>
  <a class="row delrow" href="<?= url('order', ['id' => $o['id']]) ?>">
    <b><?= $o['due_at'] ? date('H:i', strtotime($o['due_at'])) : '--:--' ?></b>
    <span><b><?= h($o['code']) ?></b> · <?= h($o['recipient'] ?: ($o['cname'] ?? 'Khách lẻ')) ?><?= $o['recipient_phone'] ? ' · ' . h($o['recipient_phone']) : '' ?>
      <br><small><?= h(implode(', ', array_map(fn($i) => $i['qty'] . ' x ' . $i['name'], $items))) ?></small>
      <?php if ($o['delivery_addr']): ?><br><small class="muted">📍 <?= h($o['delivery_addr']) ?></small><?php endif; ?>
      <?php if ($o['card_msg']): ?><br><small class="muted">💌 <?= h($o['card_msg']) ?></small><?php endif; ?></span>
    <span class="tag <?= $o['status'] === 'paid' ? 'paid' : ((int)$o['prepaid'] > 0 ? 'confirmed' : 'unpaid') ?>"><?= $o['status'] === 'paid' ? 'Đã thanh toán' : ((int)$o['prepaid'] > 0 ? 'Cọc ' . money($o['prepaid']) . ' · còn ' . money(order_remaining($o)) : 'Chưa thu ' . money($o['total'])) ?></span>
  </a>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="muted"><?= $tab === 'done' ? 'Chưa có đơn đã giao.' : 'Không có đơn chờ giao. Khi bán hàng, tích "' . h($word) . '" để hẹn ngày giao và nhận cọc.' ?></p><?php endif; ?>
<?php layout_end();
