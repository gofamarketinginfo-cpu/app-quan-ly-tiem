<?php
/** Sổ thu chi: tiền bán hàng (tự động) + các khoản thu / chi khác do tiệm ghi. */
$user = require_login();
if (!can_see_money()) {
    flash('Chỉ chủ tiệm (hoặc nhân viên được cho phép xem doanh thu) mới mở được sổ thu chi. Muốn ghi khoản chi trong ca, vào Chốt ca.', 'err');
    redirect(url('dashboard'));
}
$sid = sid();
$isOwner = $user['role'] === 'owner';
$from = (string)($_GET['from'] ?? date('Y-m-01'));
$to = (string)($_GET['to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'add') {
        $kind = post('kind') === 'in' ? 'in' : 'out';
        $amount = (int)preg_replace('/\D/', '', (string)post('amount'));
        $cat = post('category') ?: ($kind === 'in' ? 'Thu khác' : 'Chi khác');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('entry_date')) ? post('entry_date') : date('Y-m-d');
        if ($amount <= 0) {
            flash('Nhập số tiền.', 'err', 'amount');
        } else {
            cash_add($sid, $kind, $cat, $amount, post('method'), post('note') ?: null, $date);
            flash('Đã ghi ' . ($kind === 'in' ? 'khoản thu ' : 'khoản chi ') . money($amount) . '.');
        }
    } elseif ($a === 'delete' && $isOwner) {
        $e = q('SELECT * FROM cashbook WHERE id = ? AND shop_id = ?', [(int)post('id'), $sid])->fetch();
        if ($e) {
            q('DELETE FROM cashbook WHERE id = ?', [$e['id']]);
            log_activity('cash', 'Xóa ' . ($e['kind'] === 'in' ? 'khoản thu ' : 'khoản chi ') . money($e['amount']) . ' · ' . $e['category'] . ' (' . date('d/m/Y', strtotime($e['entry_date'])) . ')');
            flash('Đã xóa.');
        }
    }
    redirect(url('cashbook', ['from' => $from, 'to' => $to]));
}

// Tiền bán hàng thực thu mỗi ngày: hóa đơn thu 1 lần + các lần thu cọc / trả dần / trả nợ
$sales = q("SELECT d, SUM(n) n, SUM(s) s, SUM(cash) cash, SUM(transfer) transfer FROM (
              SELECT DATE(paid_at) d, COUNT(*) n, SUM(total) s, SUM(CASE WHEN payment_method='cash' THEN total ELSE 0 END) cash, SUM(CASE WHEN payment_method='transfer' THEN total ELSE 0 END) transfer
              FROM orders WHERE shop_id = ? AND status = 'paid' AND split_pay = 0 AND paid_at >= ? AND paid_at < ? + INTERVAL 1 DAY GROUP BY DATE(paid_at)
              UNION ALL
              SELECT DATE(created_at) d, COUNT(*) n, SUM(amount) s, SUM(CASE WHEN method='cash' THEN amount ELSE 0 END) cash, SUM(CASE WHEN method='transfer' THEN amount ELSE 0 END) transfer
              FROM order_payments WHERE shop_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY GROUP BY DATE(created_at)
            ) x GROUP BY d", [$sid, $from, $to, $sid, $from, $to])->fetchAll();
$entries = q('SELECT * FROM cashbook WHERE shop_id = ? AND entry_date BETWEEN ? AND ? ORDER BY entry_date DESC, id DESC', [$sid, $from, $to])->fetchAll();
$saleSum = array_sum(array_column($sales, 's'));
$in = array_sum(array_map(fn($e) => $e['kind'] === 'in' ? (int)$e['amount'] : 0, $entries));
$out = array_sum(array_map(fn($e) => $e['kind'] === 'out' ? (int)$e['amount'] : 0, $entries));
$cashLeft = array_sum(array_column($sales, 'cash'))
    + array_sum(array_map(fn($e) => $e['method'] === 'cash' ? ($e['kind'] === 'in' ? 1 : -1) * (int)$e['amount'] : 0, $entries));
$bankLeft = array_sum(array_column($sales, 'transfer'))
    + array_sum(array_map(fn($e) => $e['method'] === 'transfer' ? ($e['kind'] === 'in' ? 1 : -1) * (int)$e['amount'] : 0, $entries));
$byCat = [];
foreach ($entries as $e) if ($e['kind'] === 'out') $byCat[$e['category']] = ($byCat[$e['category']] ?? 0) + (int)$e['amount'];
arsort($byCat);

// Gộp dòng: mỗi ngày 1 dòng "Bán hàng" + các khoản thu chi
$lines = [];
foreach ($sales as $s) {
    $lines[] = ['d' => $s['d'], 't' => 'sale', 'cat' => 'Bán hàng (' . $s['n'] . ' lần thu)', 'in' => (int)$s['s'], 'out' => 0, 'm' => 'TM ' . money($s['cash']) . ' · CK ' . money($s['transfer']), 'who' => '', 'id' => 0];
}
foreach ($entries as $e) {
    $lines[] = ['d' => $e['entry_date'], 't' => $e['kind'], 'cat' => $e['category'], 'in' => $e['kind'] === 'in' ? (int)$e['amount'] : 0, 'out' => $e['kind'] === 'out' ? (int)$e['amount'] : 0,
        'm' => ($e['method'] === 'cash' ? 'Tiền mặt' : 'Chuyển khoản') . ($e['note'] ? ' · ' . $e['note'] : ''), 'who' => $e['user_name'], 'id' => (int)$e['id']];
}
usort($lines, fn($a, $b) => [$b['d'], $b['id']] <=> [$a['d'], $a['id']]);
layout_start('Sổ thu chi');
?>
<h1>Sổ thu chi</h1>
<form class="filter" method="get"><input type="hidden" name="p" value="cashbook">
  <label>Từ<input type="date" name="from" value="<?= h($from) ?>"></label><label>Đến<input type="date" name="to" value="<?= h($to) ?>"></label>
  <button class="btn small alt">Xem</button>
  <a class="chip" href="<?= url('cashbook', ['from' => date('Y-m-d'), 'to' => date('Y-m-d')]) ?>">Hôm nay</a>
  <a class="chip" href="<?= url('cashbook', ['from' => date('Y-m-01'), 'to' => date('Y-m-d')]) ?>">Tháng này</a>
  <a class="chip" href="<?= url('cashbook', ['from' => date('Y-m-01', strtotime('first day of last month')), 'to' => date('Y-m-t', strtotime('first day of last month'))]) ?>">Tháng trước</a>
</form>
<div class="stats">
  <div class="stat"><span>Tiền bán hàng</span><b><?= money($saleSum) ?></b></div>
  <div class="stat"><span>Thu khác</span><b class="num-in"><?= money($in) ?></b></div>
  <div class="stat"><span>Tổng chi</span><b class="num-out"><?= money($out) ?></b></div>
  <div class="stat"><span>Còn lại (thu − chi)</span><b><?= money($saleSum + $in - $out) ?></b></div>
</div>
<p class="muted">Trong kỳ: tiền mặt <?= money($cashLeft) ?> · chuyển khoản <?= money($bankLeft) ?> (đã trừ các khoản chi).</p>

<details class="card" open><summary>+ Ghi khoản thu / chi</summary>
<form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label>Loại<select name="kind" id="ckind"><option value="out">Chi tiền</option><option value="in">Thu tiền</option></select></label>
  <label>Số tiền (đ)<input name="amount" inputmode="numeric" required placeholder="VD: 500000"></label>
  <label>Khoản<input name="category" id="ccat" list="cats-out" placeholder="VD: Tiền điện"></label>
  <datalist id="cats-out"><?php foreach (CASH_OUT_CATS as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
  <datalist id="cats-in"><?php foreach (CASH_IN_CATS as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
  <label>Hình thức<select name="method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
  <label>Ngày<input type="date" name="entry_date" value="<?= date('Y-m-d') ?>"></label>
  <label>Ghi chú<input name="note"></label>
  <div class="wide"><button class="btn">Lưu</button></div>
</form>
</details>
<script>document.getElementById('ckind').onchange = function () { document.getElementById('ccat').setAttribute('list', this.value === 'in' ? 'cats-in' : 'cats-out'); };</script>

<?php if ($byCat): ?>
<h2>Chi theo khoản</h2>
<div class="chips"><?php foreach ($byCat as $c => $v): ?><span class="chip"><?= h($c) ?>: <b><?= money($v) ?></b></span><?php endforeach; ?></div>
<?php endif; ?>

<h2>Chi tiết</h2>
<table class="tbl">
  <tr><th>Ngày</th><th>Khoản</th><th class="r">Thu</th><th class="r">Chi</th><th>Ghi chú</th><th>Người ghi</th><th></th></tr>
  <?php foreach ($lines as $l): ?>
  <tr<?= $l['t'] === 'sale' ? ' class="saleline"' : '' ?>><td><?= date('d/m', strtotime($l['d'])) ?></td><td><?= $l['t'] === 'sale' ? '<a href="' . url('orders', ['date' => $l['d']]) . '">' . h($l['cat']) . '</a>' : h($l['cat']) ?></td>
    <td class="r num-in"><?= $l['in'] ? money($l['in']) : '' ?></td><td class="r num-out"><?= $l['out'] ? money($l['out']) : '' ?></td>
    <td><small><?= h($l['m']) ?></small></td><td><?= h($l['who']) ?></td>
    <td class="r"><?php if ($l['id'] && $isOwner): ?><form method="post" class="inline" onsubmit="return confirm('Xóa khoản này?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="link" name="action" value="delete">Xóa</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
</table>
<?php if (!$lines): ?><p class="muted">Chưa có thu chi trong khoảng này.</p><?php endif; ?>
<p class="muted">Từ 2026 hộ kinh doanh không còn nộp thuế khoán mà kê khai theo doanh thu thực tế. Sổ này giúp bạn có số liệu doanh thu, chi phí rõ ràng. Xuất ra Excel ở mục Xuất Excel.</p>
<?php layout_end();
