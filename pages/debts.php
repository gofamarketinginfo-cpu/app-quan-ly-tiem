<?php
/** Công nợ: khách đang nợ, thu nợ (trừ dần vào hóa đơn cũ nhất). */
$user = require_login();
$sid = sid();
$ind = industry();
$cid = (int)($_GET['c'] ?? $_POST['c'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'collect') {
    $amt = (int)preg_replace('/\D/', '', (string)post('amount'));
    $owed = customer_debt($sid, $cid);
    if ($amt <= 0 || !$owed) {
        flash('Nhập số tiền khách trả.', 'err', 'amount');
    } else {
        $got = debt_collect($sid, $cid, min($amt, $owed), post('method'));
        flash('Đã thu nợ ' . money($got) . '. ' . ($owed - $got > 0 ? 'Khách còn nợ ' . money($owed - $got) . '.' : 'Khách đã trả hết nợ.') . ($amt > $owed ? ' (Khách đưa dư ' . money($amt - $owed) . ', nhớ thối lại.)' : ''));
    }
    redirect(url('debts', ['c' => $cid]));
}

$list = debt_by_customer($sid);
$total = array_sum(array_column($list, 'owed'));
$cust = $cid ? q('SELECT * FROM customers WHERE id = ? AND shop_id = ?', [$cid, $sid])->fetch() : null;
layout_start('Công nợ');
?>
<h1>Công nợ khách hàng</h1>
<div class="stats">
  <div class="stat"><span><?= h($ind['customer_word']) ?> đang nợ</span><b><?= count($list) ?></b></div>
  <?php if (can_see_money()): ?><div class="stat"><span>Tổng tiền khách nợ</span><b class="num-out"><?= money($total) ?></b></div><?php endif; ?>
</div>

<?php if ($cust):
    $owed = customer_debt($sid, $cid);
    $orders = q("SELECT * FROM orders WHERE shop_id = ? AND customer_id = ? AND status = 'debt' ORDER BY created_at", [$sid, $cid])->fetchAll();
    $paid = q("SELECT p.*, o.code FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE o.customer_id = ? AND p.shop_id = ? ORDER BY p.id DESC LIMIT 10", [$cid, $sid])->fetchAll(); ?>
<div class="two">
  <div class="card">
    <h2 style="margin-top:0"><a href="<?= url('customer', ['id' => $cid]) ?>"><?= h($cust['name']) ?></a> <small class="muted"><?= h($cust['phone']) ?></small></h2>
    <div class="sum big"><span>Đang nợ</span><b class="num-out"><?= money($owed) ?></b></div>
    <?php if ($owed): ?>
    <form method="post" class="grid2"><?= csrf_field() ?><input type="hidden" name="action" value="collect"><input type="hidden" name="c" value="<?= $cid ?>">
      <label>Khách trả (đ)<input name="amount" inputmode="numeric" value="<?= $owed ?>" required></label>
      <label>Hình thức<select name="method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
      <div class="wide"><button class="btn">Thu nợ</button> <a class="btn alt" target="_blank" href="<?= h(zalo_link($cust['phone'])) ?>">Nhắn Zalo nhắc nợ</a></div>
    </form>
    <p class="muted small">Tiền trả được trừ vào hóa đơn nợ cũ nhất trước.</p>
    <?php endif; ?>
  </div>
  <div class="card">
    <h3 style="margin-top:0">Hóa đơn còn nợ</h3>
    <?php foreach ($orders as $o): ?><div class="row"><span><a href="<?= url('order', ['id' => $o['id']]) ?>"><?= h($o['code']) ?></a> · <?= date('d/m/Y', strtotime($o['created_at'])) ?></span><b><?= money(order_remaining($o)) ?></b></div><?php endforeach; ?>
    <?php if (!$orders): ?><p class="muted">Không còn hóa đơn nợ.</p><?php endif; ?>
    <?php if ($paid): ?><h3>Đã trả gần đây</h3>
    <?php foreach ($paid as $p): ?><div class="row"><span><?= date('d/m H:i', strtotime($p['created_at'])) ?> · <?= h($p['code']) ?></span><b class="num-in"><?= money($p['amount']) ?></b></div><?php endforeach; endif; ?>
  </div>
</div>
<?php endif; ?>

<table class="tbl">
  <tr><th><?= h($ind['customer_word']) ?></th><th class="r">Số hóa đơn</th><th>Nợ từ</th><th class="r">Đang nợ</th><th></th></tr>
  <?php foreach ($list as $r): $days = (int)floor((time() - strtotime($r['oldest'])) / 86400); ?>
  <tr<?= $cid === (int)$r['id'] ? ' class="hl"' : '' ?>><td><a href="<?= url('debts', ['c' => $r['id']]) ?>"><?= h($r['name']) ?></a><br><small class="muted"><?= h($r['phone']) ?></small></td>
    <td class="r"><?= (int)$r['n'] ?></td><td><?= date('d/m/Y', strtotime($r['oldest'])) ?><?= $days >= 30 ? ' <span class="tag cancelled">' . $days . ' ngày</span>' : '' ?></td>
    <td class="r num-out"><b><?= money($r['owed']) ?></b></td><td class="r"><a class="btn small alt" href="<?= url('debts', ['c' => $r['id']]) ?>">Thu nợ</a></td></tr>
  <?php endforeach; ?>
</table>
<?php if (!$list): ?><p class="muted">Không có khách nào đang nợ. Khi bán hàng, chọn trạng thái <b>Ghi nợ</b> để ghi sổ nợ cho khách.</p><?php endif; ?>
<?php layout_end();
