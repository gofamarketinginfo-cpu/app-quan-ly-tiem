<?php
require_login();
$sid = sid();
$hasPkg = feature('packages');
$canPkg = $hasPkg && can_add_packages();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    $name = post('name');
    [$pkData, $pkErr] = $canPkg ? pkg_form_read($sid) : [null, null];
    if ($name === '') {
        flash('Vui lòng nhập tên.', 'err', 'name');
    } elseif (!valid_phone($phone)) {
        flash('Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).', 'err', 'phone');
    } elseif (q('SELECT 1 FROM customers WHERE shop_id = ? AND phone = ?', [$sid, $phone])->fetch()) {
        flash(industry()['customer_word'] . ' này đã có trong danh sách.', 'err', 'phone');
    } elseif ($pkErr) {
        flash(reset($pkErr), 'err', $pkErr);
    } else {
        $bd = post('birthday');
        q('INSERT INTO customers (shop_id, name, phone, birthday, note) VALUES (?,?,?,?,?)',
            [$sid, $name, $phone, preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) ? $bd : null, post('note') ?: null]);
        $cid = (int)db()->lastInsertId();
        $oid = $pkData ? pkg_manual_add($sid, $cid, $pkData) : null;
        flash('Đã thêm ' . $name . ($pkData ? ' kèm "' . $pkData['name'] . '"' : '') . ($oid ? '. Đây là hóa đơn để in / gửi cho khách' : '') . '.');
        if ($oid) {
            redirect(url('order', ['id' => $oid]));
        }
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
     WHERE c.shop_id = ? $where GROUP BY c.id ORDER BY last_visit DESC, c.id DESC LIMIT 500",
    $params
)->fetchAll();

// Gói / thẻ chính của mỗi khách: gói đang dùng hết hạn sớm nhất, nếu không có thì gói gần nhất đã hết
$main = [];
$extra = [];
if ($hasPkg && $rows) {
    $all = q("SELECT * FROM customer_packages WHERE shop_id = ? AND status = 'active' ORDER BY id DESC", [$sid])->fetchAll();
    $rank = ['soon' => 0, 'ok' => 1, 'future' => 2, 'end' => 3];
    foreach ($all as $k) {
        $st = pkg_state($k);
        $k['_st'] = $st;
        $cid = (int)$k['customer_id'];
        if ($st[0] !== 'end' && $st[0] !== 'future') $extra[$cid] = ($extra[$cid] ?? 0) + 1;
        $cur = $main[$cid] ?? null;
        if (!$cur) { $main[$cid] = $k; continue; }
        $a = $rank[$st[0]]; $b = $rank[$cur['_st'][0]];
        $aU = $a <= 1; $bU = $b <= 1;
        // Ưu tiên gói đang dùng (sắp hết hoặc còn hạn: lấy gói hết hạn sớm nhất), sau đó thẻ nối tiếp, cuối cùng gói hết gần nhất
        if ($aU && !$bU || ($aU && $bU && ($k['expires_on'] ?? '9999') < ($cur['expires_on'] ?? '9999')) || (!$aU && !$bU && $a < $b)) {
            $main[$cid] = $k;
        }
    }
}
$f = $_GET['f'] ?? '';
$counts = ['' => count($rows), 'ok' => 0, 'soon' => 0, 'end' => 0, 'none' => 0];
foreach ($rows as $r) {
    $st = isset($main[$r['id']]) ? $main[$r['id']]['_st'][0] : 'none';
    $key = $st === 'future' ? 'ok' : $st;
    $counts[$key]++;
}
if ($hasPkg && $f !== '' && isset($counts[$f])) {
    $rows = array_values(array_filter($rows, function ($r) use ($main, $f) {
        $st = isset($main[$r['id']]) ? $main[$r['id']]['_st'][0] : 'none';
        return ($st === 'future' ? 'ok' : $st) === $f;
    }));
}
$cw = industry()['customer_word'];
$pw = $hasPkg ? pkg_word() : '';
$money = can_see_money();
$pkProducts = $canPkg ? pkg_products($sid) : [];
layout_start($cw);
?>
<h1><?= h($cw) ?></h1>
<details class="card"<?= old_input() ? ' open' : '' ?>><summary>+ Thêm <?= h(mb_strtolower($cw)) ?></summary>
<form method="post" class="grid">
  <?= csrf_field() ?>
  <label>Tên<input name="name" required></label>
  <label>Số điện thoại<input name="phone" inputmode="tel" required></label>
  <label>Ngày sinh<input type="date" name="birthday"></label>
  <label>Ghi chú<input name="note"></label>
  <?php if ($canPkg): ?>
  <h3>Đăng ký <?= h(mb_strtolower($pw)) ?> <small class="muted">(không bắt buộc)</small></h3>
  <?= pkg_form_fields($pkProducts, 'Chọn ' . mb_strtolower($pw)) ?>
  <?php endif; ?>
  <div><button class="btn">Thêm</button></div>
</form>
<?php if ($canPkg): ?><p class="muted small">Có giá và đã thu tiền (hoặc ghi nợ): app tạo hóa đơn, tính vào doanh thu, sổ thu chi, chốt ca. Thẻ cũ khách đã trả trước khi dùng app: chọn "Không tạo hóa đơn"<?= can_edit_packages() ? '' : ' (chỉ chủ tiệm)' ?>.</p><?php endif; ?>
</details>
<form class="filter"><input type="hidden" name="p" value="customers"><?php if ($f !== ''): ?><input type="hidden" name="f" value="<?= h($f) ?>"><?php endif; ?><input name="s" value="<?= h($s) ?>" placeholder="Tìm tên hoặc SĐT"><button class="btn small">Tìm</button></form>
<?php if ($hasPkg): $tabs = ['' => 'Tất cả', 'ok' => 'Còn hạn', 'soon' => 'Sắp hết hạn', 'end' => 'Đã hết hạn', 'none' => 'Chưa có ' . mb_strtolower($pw)]; ?>
<div class="tabs"><?php foreach ($tabs as $k => $lab): ?><a class="<?= $f === (string)$k ? 'on' : '' ?>" href="<?= url('customers', array_filter(['f' => $k, 's' => $s])) ?>"><?= h($lab) ?> <span class="n"><?= $counts[$k] ?></span></a><?php endforeach; ?></div>
<?php endif; ?>
<table class="tbl">
  <tr><th>Tên</th><th>SĐT</th><?php if ($hasPkg): ?><th><?= h($pw) ?></th><th>Ngày đăng ký</th><th>Hết hạn</th><?php endif; ?><th class="r">Số lần</th><?php if ($money): ?><th class="r">Đã chi</th><?php endif; ?><th>Lần cuối</th></tr>
  <?php foreach ($rows as $r): $k = $main[$r['id']] ?? null; ?>
  <tr>
    <td><a href="<?= url('customer', ['id' => $r['id']]) ?>"><?= h($r['name']) ?></a></td>
    <td><a href="<?= h(zalo_link($r['phone'])) ?>" target="_blank" title="Nhắn Zalo"><?= h($r['phone']) ?></a></td>
    <?php if ($hasPkg): ?>
    <td class="pkcell"><?php if ($k): ?><b><?= h($k['name']) ?><?php if (($extra[$r['id']] ?? 0) > 1): ?> <small>+<?= $extra[$r['id']] - 1 ?> gói</small><?php endif; ?></b><span class="tag <?= $k['_st'][0] ?>"><?= h($k['_st'][1]) ?></span>
      <?php else: ?><a class="muted small" href="<?= url('customer', ['id' => $r['id']]) ?>#goi"><?= $canPkg ? '+ Thêm' : 'Chưa có' ?></a><?php endif; ?></td>
    <td><?= $k ? date('d/m/Y', strtotime($k['start_date'])) : '' ?></td>
    <td><?= $k && $k['expires_on'] ? date('d/m/Y', strtotime($k['expires_on'])) : '' ?></td>
    <?php endif; ?>
    <td class="r"><?= (int)$r['visits'] ?></td>
    <?php if ($money): ?><td class="r"><?= money($r['spent']) ?></td><?php endif; ?>
    <td><?= $r['last_visit'] ? date('d/m/Y', strtotime($r['last_visit'])) : '' ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php if (!$rows): ?><p class="muted">Không có ai.</p><?php endif; ?>
<?php if ($canPkg): ?><script src="assets/pkgform.js?v=<?= APP_VERSION ?>"></script><?php endif; ?>
<?php layout_end();
