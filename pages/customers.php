<?php
require_login();
$sid = sid();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    $name = post('name');
    if ($name === '') {
        flash('Vui lòng nhập tên.', 'err', 'name');
    } elseif (!valid_phone($phone)) {
        flash('Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).', 'err', 'phone');
    } elseif (q('SELECT 1 FROM customers WHERE shop_id = ? AND phone = ?', [$sid, $phone])->fetch()) {
        flash(industry()['customer_word'] . ' này đã có trong danh sách.', 'err', 'phone');
    } else {
        $bd = post('birthday');
        q('INSERT INTO customers (shop_id, name, phone, birthday, note) VALUES (?,?,?,?,?)',
            [$sid, $name, $phone, preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) ? $bd : null, post('note') ?: null]);
        flash('Đã thêm khách ' . $name . '.');
    }
    redirect(url('customers'));
}
$s = trim((string)($_GET['s'] ?? ''));
$params = [$sid];
$where = '';
if ($s !== '') {
    $where = ' AND (c.name LIKE ? OR c.phone LIKE ?)';
    $params[] = '%' . $s . '%';
    $params[] = '%' . $s . '%';
}
$rows = q(
    "SELECT c.*, COUNT(o.id) visits, COALESCE(SUM(o.total),0) spent, MAX(o.created_at) last_visit
     FROM customers c LEFT JOIN orders o ON o.customer_id = c.id AND o.status = 'paid'
     WHERE c.shop_id = ? $where GROUP BY c.id ORDER BY last_visit DESC, c.id DESC LIMIT 200",
    $params
)->fetchAll();
$cw = industry()['customer_word'];
$money = can_see_money();
layout_start($cw);
?>
<h1><?= h($cw) ?></h1>
<details class="card"><summary>+ Thêm <?= h(mb_strtolower($cw)) ?></summary>
<form method="post" class="grid">
  <?= csrf_field() ?>
  <label>Tên<input name="name" required></label>
  <label>Số điện thoại<input name="phone" inputmode="tel" required></label>
  <label>Ngày sinh<input type="date" name="birthday"></label>
  <label>Ghi chú<input name="note"></label>
  <div><button class="btn">Thêm</button></div>
</form></details>
<form class="filter"><input type="hidden" name="p" value="customers"><input name="s" value="<?= h($s) ?>" placeholder="Tìm tên hoặc SĐT"><button class="btn small">Tìm</button></form>
<table class="tbl">
  <tr><th>Tên</th><th>SĐT</th><th class="r">Số lần</th><?php if ($money): ?><th class="r">Đã chi</th><?php endif; ?><th>Lần cuối</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><a href="<?= url('customer', ['id' => $r['id']]) ?>"><?= h($r['name']) ?></a></td>
    <td><a href="<?= h(zalo_link($r['phone'])) ?>" target="_blank" title="Nhắn Zalo"><?= h($r['phone']) ?></a></td>
    <td class="r"><?= (int)$r['visits'] ?></td>
    <?php if ($money): ?><td class="r"><?= money($r['spent']) ?></td><?php endif; ?>
    <td><?= $r['last_visit'] ? date('d/m/Y', strtotime($r['last_visit'])) : '' ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php layout_end();
