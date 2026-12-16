<?php
/** Nhật ký hoạt động: chủ tiệm xem ai đã làm gì, lúc nào (giảm giá, bớt món, hủy đơn, đổi giá...). */
require_owner();
$sid = sid();
$from = (string)($_GET['from'] ?? date('Y-m-d', strtotime('-6 days')));
$to = (string)($_GET['to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d', strtotime('-6 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
$act = (string)($_GET['act'] ?? '');
$who = (string)($_GET['who'] ?? '');
$where = 'shop_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY';
$params = [$sid, $from, $to];
if ($act === 'risk') {
    $where .= " AND action IN ('discount','item_remove','order_cancel','price','bank','password','support')";
} elseif (isset(LOG_ACTIONS[$act])) {
    $where .= ' AND action = ?';
    $params[] = $act;
}
if ($who !== '') {
    $where .= ' AND user_name = ?';
    $params[] = $who;
}
$rows = q("SELECT * FROM activity_log WHERE $where ORDER BY id DESC LIMIT 500", $params)->fetchAll();
$names = q('SELECT DISTINCT user_name FROM activity_log WHERE shop_id = ? ORDER BY user_name', [$sid])->fetchAll(PDO::FETCH_COLUMN);
$warn = ['discount', 'item_remove', 'price', 'password', 'support'];
$bad = ['order_cancel', 'bank'];
layout_start('Nhật ký hoạt động');
?>
<h1>Nhật ký hoạt động</h1>
<p class="muted">Ghi lại ai làm gì, lúc nào: giảm giá, bớt món, hủy hóa đơn, đổi giá, đổi tài khoản ngân hàng, đăng nhập... Chỉ chủ tiệm xem được trang này. Nhân viên không xóa được nhật ký.</p>
<form class="filter wrapf"><input type="hidden" name="p" value="log">
  <label class="inline-l">Từ <input type="date" name="from" value="<?= h($from) ?>"></label>
  <label class="inline-l">đến <input type="date" name="to" value="<?= h($to) ?>"></label>
  <select name="act">
    <option value="">Mọi hoạt động</option>
    <option value="risk" <?= $act === 'risk' ? 'selected' : '' ?>>⚠️ Cần chú ý (giảm giá, bớt món, hủy...)</option>
    <?php foreach (LOG_ACTIONS as $k => $l): ?><option value="<?= $k ?>" <?= $act === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
  </select>
  <select name="who"><option value="">Mọi người</option><?php foreach ($names as $n): ?><option <?= $who === $n ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select>
  <button class="btn small">Xem</button>
</form>
<?php if (!$rows): ?>
  <p class="muted">Chưa có hoạt động nào trong khoảng thời gian này.</p>
<?php else: ?>
<table class="tbl logtbl">
  <tr><th>Lúc</th><th>Người làm</th><th>Hoạt động</th><th>Chi tiết</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td class="when"><?= date('H:i', strtotime($r['created_at'])) ?><br><?= date('d/m/Y', strtotime($r['created_at'])) ?></td>
    <td><b><?= h($r['user_name']) ?></b></td>
    <td><span class="logact <?= in_array($r['action'], $bad, true) ? 'bad' : (in_array($r['action'], $warn, true) ? 'warn' : '') ?>"><?= h(LOG_ACTIONS[$r['action']] ?? $r['action']) ?></span></td>
    <td><?= h($r['detail']) ?><?php if ($r['order_id']): ?> · <a href="<?= url('order', ['id' => $r['order_id']]) ?>">xem</a><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php if (count($rows) === 500): ?><p class="muted small">Đang hiện 500 dòng mới nhất. Chọn khoảng ngày ngắn hơn để xem thêm.</p><?php endif; ?>
<?php endif; ?>
<?php layout_end();
