<?php
/**
 * Mở ca / chốt ca: đếm tiền mặt trong két cuối ca, so với số máy tính.
 * Nhân viên không có quyền xem doanh thu thì chốt ca "mù": chỉ nhập số tiền đếm được, chủ tiệm xem chênh lệch.
 */
$user = require_login();
$sid = sid();
$money = can_see_money();
$isOwner = $user['role'] === 'owner';
$shift = open_shift($sid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $amt = fn($k) => (int)preg_replace('/\D/', '', (string)post($k));
    if ($a === 'open' && !$shift) {
        q('INSERT INTO shifts (shop_id, opened_by, opening_cash) VALUES (?,?,?)', [$sid, mb_substr($user['name'], 0, 120), $amt('opening_cash')]);
        log_activity('shift', 'Mở ca, tiền đầu ca ' . money($amt('opening_cash')));
        flash('Đã mở ca.');
    } elseif ($a === 'cash' && $shift) {
        $v = $amt('amount');
        if ($v > 0) {
            cash_add($sid, post('kind') === 'in' ? 'in' : 'out', post('category') ?: (post('kind') === 'in' ? 'Thu khác' : 'Chi khác'), $v, 'cash', post('note') ?: null);
            flash('Đã ghi ' . (post('kind') === 'in' ? 'khoản thu ' : 'khoản chi ') . money($v) . ' (tiền mặt).');
        }
    } elseif ($a === 'close' && $shift) {
        if (trim((string)post('counted_cash')) === '') {
            flash('Nhập số tiền mặt đếm được trong két.', 'err', 'counted_cash');
            redirect(url('shift'));
        }
        $t = shift_totals($sid, $shift['opened_at']);
        $expected = (int)$shift['opening_cash'] + $t['cash'] + $t['cash_in'] - $t['cash_out'];
        $counted = $amt('counted_cash');
        q('UPDATE shifts SET closed_at = NOW(), closed_by = ?, cash_sales = ?, transfer_sales = ?, cash_in = ?, cash_out = ?, expected_cash = ?, counted_cash = ?, orders_count = ?, note = ? WHERE id = ?',
            [mb_substr($user['name'], 0, 120), $t['cash'], $t['transfer'], $t['cash_in'], $t['cash_out'], $expected, $counted, $t['orders'], mb_substr(post('note'), 0, 255) ?: null, $shift['id']]);
        $diff = $counted - $expected;
        log_activity('shift', 'Chốt ca: đếm được ' . money($counted) . ', máy tính ' . money($expected) . ($diff ? ', lệch ' . ($diff > 0 ? '+' : '−') . money(abs($diff)) : ', khớp'));
        flash($money ? 'Đã chốt ca. ' . ($diff === 0 ? 'Tiền mặt khớp.' : 'Lệch ' . ($diff > 0 ? 'thừa ' : 'thiếu ') . money(abs($diff)) . '.') : 'Đã chốt ca. Chủ tiệm sẽ đối chiếu số tiền.', $diff === 0 || !$money ? 'ok' : 'warn');
        redirect(url('shift', ['id' => $shift['id']]));
    }
    redirect(url('shift'));
}

$view = !empty($_GET['id']) ? q('SELECT * FROM shifts WHERE id = ? AND shop_id = ?', [(int)$_GET['id'], $sid])->fetch() : null;
$history = $money ? q('SELECT * FROM shifts WHERE shop_id = ? AND closed_at IS NOT NULL ORDER BY id DESC LIMIT 30', [$sid])->fetchAll() : [];
layout_start('Chốt ca');
?>
<h1>Mở ca / Chốt ca</h1>
<?php if ($view && $view['closed_at'] && $money):
    $diff = (int)$view['counted_cash'] - (int)$view['expected_cash']; ?>
<div class="card shiftcard">
  <h2 style="margin-top:0">Ca <?= date('d/m H:i', strtotime($view['opened_at'])) ?> → <?= date('H:i', strtotime($view['closed_at'])) ?></h2>
  <p class="muted">Mở: <?= h($view['opened_by']) ?> · Chốt: <?= h((string)$view['closed_by']) ?> · <?= (int)$view['orders_count'] ?> hóa đơn</p>
  <div class="sum"><span>Tiền đầu ca</span><b><?= money($view['opening_cash']) ?></b></div>
  <div class="sum"><span>+ Bán hàng tiền mặt</span><b><?= money($view['cash_sales']) ?></b></div>
  <div class="sum"><span>+ Thu khác tiền mặt</span><b><?= money($view['cash_in']) ?></b></div>
  <div class="sum"><span>− Chi tiền mặt</span><b><?= money($view['cash_out']) ?></b></div>
  <div class="sum big"><span>Tiền mặt phải có</span><b><?= money($view['expected_cash']) ?></b></div>
  <div class="sum big"><span>Đếm được</span><b><?= money($view['counted_cash']) ?></b></div>
  <div class="sum big <?= $diff ? 'num-out' : 'num-in' ?>"><span>Chênh lệch</span><b><?= $diff === 0 ? 'Khớp ✓' : ($diff > 0 ? 'Thừa ' : 'Thiếu ') . money(abs($diff)) ?></b></div>
  <div class="sum"><span>Chuyển khoản trong ca</span><b><?= money($view['transfer_sales']) ?></b></div>
  <?php if ($view['note']): ?><p class="note">📝 <?= h($view['note']) ?></p><?php endif; ?>
  <div class="actions noprint"><a class="btn alt" href="#" onclick="window.print();return false">In phiếu chốt ca</a><a class="btn alt" href="<?= url('shift') ?>">Quay lại</a></div>
</div>
<?php elseif (!$shift): ?>
<form method="post" class="card narrowcard"><?= csrf_field() ?><input type="hidden" name="action" value="open">
  <p>Chưa có ca nào đang mở. Đếm tiền lẻ có sẵn trong két rồi mở ca.</p>
  <label>Tiền mặt đầu ca (đ)<input name="opening_cash" inputmode="numeric" value="0"></label>
  <button class="btn full">Mở ca</button>
</form>
<?php else:
    $t = shift_totals($sid, $shift['opened_at']);
    $expected = (int)$shift['opening_cash'] + $t['cash'] + $t['cash_in'] - $t['cash_out'];
    $spent = q("SELECT * FROM cashbook WHERE shop_id = ? AND shift_id = ? ORDER BY id", [$sid, $shift['id']])->fetchAll(); ?>
<div class="two">
<div class="card">
  <h2 style="margin-top:0">Ca đang mở</h2>
  <p class="muted">Mở lúc <?= date('H:i d/m', strtotime($shift['opened_at'])) ?> bởi <?= h($shift['opened_by']) ?></p>
  <?php if ($money): ?>
  <div class="sum"><span>Tiền đầu ca</span><b><?= money($shift['opening_cash']) ?></b></div>
  <div class="sum"><span>+ Bán hàng tiền mặt (<?= $t['cash_n'] ?> lần thu)</span><b><?= money($t['cash']) ?></b></div>
  <div class="sum"><span>+ Thu khác tiền mặt</span><b><?= money($t['cash_in']) ?></b></div>
  <div class="sum"><span>− Chi tiền mặt</span><b><?= money($t['cash_out']) ?></b></div>
  <div class="sum big"><span>Tiền mặt phải có</span><b><?= money($expected) ?></b></div>
  <div class="sum"><span>Chuyển khoản (<?= $t['transfer_n'] ?> lần thu)</span><b><?= money($t['transfer']) ?></b></div>
  <?php else: ?>
  <p>Cuối ca, đếm toàn bộ tiền mặt trong két và nhập vào ô bên dưới. Chủ tiệm sẽ đối chiếu.</p>
  <?php endif; ?>
  <form method="post" onsubmit="return confirm('Chốt ca với số tiền này?')"><?= csrf_field() ?><input type="hidden" name="action" value="close">
    <label>Tiền mặt đếm được trong két (đ)<input name="counted_cash" inputmode="numeric" required></label>
    <label>Ghi chú<input name="note" placeholder="VD: thiếu tiền lẻ, đã đưa chủ 2 triệu"></label>
    <button class="btn full">Chốt ca</button>
  </form>
</div>
<div class="card">
  <h3 style="margin-top:0">Thu / chi tiền mặt trong ca</h3>
  <form method="post" class="grid2"><?= csrf_field() ?><input type="hidden" name="action" value="cash">
    <label>Loại<select name="kind"><option value="out">Chi</option><option value="in">Thu</option></select></label>
    <label>Số tiền<input name="amount" inputmode="numeric" required></label>
    <label>Khoản<input name="category" list="scats" placeholder="VD: Mua đá"></label>
    <datalist id="scats"><?php foreach (array_merge(CASH_OUT_CATS, CASH_IN_CATS) as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
    <label>Ghi chú<input name="note"></label>
    <div class="wide"><button class="btn small">Ghi</button></div>
  </form>
  <?php foreach ($spent as $e): ?><div class="row"><span><?= date('H:i', strtotime($e['created_at'])) ?> · <?= h($e['category']) ?><?= $e['note'] ? ' · ' . h($e['note']) : '' ?></span><b class="<?= $e['kind'] === 'in' ? 'num-in' : 'num-out' ?>"><?= $e['kind'] === 'in' ? '+' : '−' ?><?= money($e['amount']) ?></b></div><?php endforeach; ?>
</div>
</div>
<?php endif; ?>

<?php if ($history && !$view): ?>
<h2>Các ca đã chốt</h2>
<table class="tbl">
  <tr><th>Ca</th><th>Người chốt</th><th class="r">Phải có</th><th class="r">Đếm được</th><th class="r">Chênh lệch</th></tr>
  <?php foreach ($history as $s): $d = (int)$s['counted_cash'] - (int)$s['expected_cash']; ?>
  <tr><td><a href="<?= url('shift', ['id' => $s['id']]) ?>"><?= date('d/m H:i', strtotime($s['opened_at'])) ?> → <?= date('H:i', strtotime($s['closed_at'])) ?></a></td><td><?= h((string)$s['closed_by']) ?></td>
    <td class="r"><?= money($s['expected_cash']) ?></td><td class="r"><?= money($s['counted_cash']) ?></td>
    <td class="r <?= $d ? 'num-out' : 'num-in' ?>"><?= $d === 0 ? 'Khớp' : ($d > 0 ? '+' : '−') . money(abs($d)) ?></td></tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php layout_end();
