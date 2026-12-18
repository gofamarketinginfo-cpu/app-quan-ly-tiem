<?php
require_login();
$sid = sid();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = q('SELECT * FROM customers WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
if (!$c) {
    flash('Không tìm thấy khách.', 'err');
    redirect(url('customers'));
}
$canPkg = feature('packages') && can_edit_packages();
$canAddPkg = feature('packages') && can_add_packages();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($canPkg || ($canAddPkg && post('action') === 'pkg_add')) && in_array(post('action'), ['pkg_add', 'pkg_edit', 'pkg_cancel'], true)) {
    $a = post('action');
    $back = url('customer', ['id' => $id]) . '#goi';
    if ($a === 'pkg_add') {
        [$d, $err] = pkg_form_read($sid, true);
        if ($err) {
            flash(reset($err), 'err', $err);
        } else {
            $oid = pkg_manual_add($sid, $id, $d);
            flash('Đã thêm "' . $d['name'] . '"' . ($oid ? '. Đây là hóa đơn để in / gửi cho khách' : '') . '.');
            if ($oid) {
                redirect(url('order', ['id' => $oid]));
            }
        }
        redirect($back);
    }
    $k = q('SELECT * FROM customer_packages WHERE id = ? AND shop_id = ? AND customer_id = ?', [(int)post('pk_id'), $sid, $id])->fetch();
    if (!$k) {
        redirect($back);
    }
    if ($a === 'pkg_cancel') {
        q("UPDATE customer_packages SET status = 'cancelled', note = CONCAT_WS(' | ', note, ?) WHERE id = ?", ['Chủ tiệm hủy ' . date('d/m/Y'), $k['id']]);
        log_activity('package', 'Hủy "' . $k['name'] . '" của ' . $c['phone']);
        flash('Đã hủy "' . $k['name'] . '".');
        redirect($back);
    }
    [$d, $err] = pkg_form_read($sid, true);
    if ($err) {
        flash(reset($err), 'err', $err);
    } else {
        q('UPDATE customer_packages SET product_id = ?, name = ?, service_id = COALESCE(?, service_id), sessions_total = ?, sessions_used = ?, start_date = ?, expires_on = ? WHERE id = ?',
            [$d['product_id'], $d['name'], $d['service_id'], $d['sessions_total'], $d['sessions_used'], $d['start_date'], $d['expires_on'], $k['id']]);
        log_activity('package', 'Sửa "' . $d['name'] . '" của ' . $c['phone'] . ': ' . date('d/m/Y', strtotime($d['start_date'])) . ($d['expires_on'] ? ' → ' . date('d/m/Y', strtotime($d['expires_on'])) : '') . ($d['sessions_total'] ? ', ' . $d['sessions_used'] . '/' . $d['sessions_total'] . ' buổi' : ''));
        flash('Đã lưu "' . $d['name'] . '".');
    }
    redirect($back);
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
    'SELECT b.* FROM bookings b WHERE b.customer_id = ? AND b.shop_id = ? ORDER BY b.start_at DESC LIMIT 50',
    [$id, $sid]
)->fetchAll();
$bookings = bookings_with_services($bookings, $sid);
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
<?php if (feature('packages')): $pk = customer_packages($sid, $id, false); $pw = pkg_word(); $pkProducts = $canAddPkg ? pkg_products($sid) : []; ?>
<h2 id="goi"><?= h($pw) ?> (<?= count(array_filter($pk, 'pkg_is_usable')) ?> đang dùng)</h2>
<?php if ($pk): ?><table class="tbl">
  <tr><th>Gói / thẻ</th><th>Ngày đăng ký</th><th>Hết hạn</th><th>Còn lại</th><th>Nguồn</th><?php if ($canPkg): ?><th></th><?php endif; ?></tr>
  <?php foreach ($pk as $k): $st = pkg_state($k); ?>
  <tr class="<?= $st[0] === 'off' ? 'off' : '' ?>">
    <td><b><?= h($k['name']) ?></b><?= $k['service_name'] ? '<br><small class="muted">' . h($k['service_name']) . '</small>' : '' ?></td>
    <td><?= date('d/m/Y', strtotime($k['start_date'])) ?></td>
    <td><?= $k['expires_on'] ? date('d/m/Y', strtotime($k['expires_on'])) : '<span class="muted">Không hạn</span>' ?></td>
    <td><span class="tag <?= $st[0] ?>"><?= h($st[1]) ?></span></td>
    <td><?php if ($k['order_id']): $oc = q('SELECT code FROM orders WHERE id = ?', [$k['order_id']])->fetchColumn(); ?><a href="<?= url('order', ['id' => $k['order_id']]) ?>"><?= h($oc ?: 'Hóa đơn') ?></a><?php else: ?><span class="muted">Nhập tay</span><?php endif; ?></td>
    <?php if ($canPkg): ?><td><?php if ($k['status'] === 'active'): ?>
      <details class="pkrow-edit"><summary>Sửa</summary></details>
    <?php endif; ?></td><?php endif; ?>
  </tr>
  <?php if ($canPkg && $k['status'] === 'active'): ?>
  <tr class="pkedit" id="pk<?= $k['id'] ?>" hidden><td colspan="6">
    <form method="post" class="grid">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="pk_id" value="<?= $k['id'] ?>">
      <?= pkg_form_fields($pkProducts, 'Gói / thẻ', $k) ?>
      <div class="btns wide"><button class="btn" name="action" value="pkg_edit">Lưu thay đổi</button>
        <button class="btn alt danger-text" name="action" value="pkg_cancel" formnovalidate onclick="return confirm('Hủy gói / thẻ này? Khách sẽ không dùng được nữa.')">Hủy gói</button></div>
    </form>
  </td></tr>
  <?php endif; ?>
  <?php endforeach; ?>
</table><p><a href="<?= url('packages', ['phone' => $c['phone']]) ?>">Trừ buổi / điểm danh →</a></p>
<?php else: ?><p class="muted">Chưa có <?= h(mb_strtolower($pw)) ?> nào.</p><?php endif; ?>
<?php if ($canAddPkg): ?>
<details class="card"<?= old_input() ? ' open' : '' ?>><summary>+ Đăng ký <?= h(mb_strtolower($pw)) ?> cho khách</summary>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <?= pkg_form_fields($pkProducts, 'Chọn ' . mb_strtolower($pw)) ?>
    <div><button class="btn" name="action" value="pkg_add">Thêm</button></div>
  </form>
  <p class="muted small">Có giá và đã thu tiền (hoặc ghi nợ): app tạo hóa đơn, tính vào doanh thu. Thẻ cũ khách đã trả trước khi dùng app: chọn "Không tạo hóa đơn"<?= $canPkg ? '' : ' (chỉ chủ tiệm)' ?>.</p>
</details>
<script src="assets/pkgform.js?v=<?= APP_VERSION ?>"></script>
<script>document.querySelectorAll('.pkrow-edit').forEach(function (d) { d.addEventListener('toggle', function () { var r = d.closest('tr').nextElementSibling; if (r && r.classList.contains('pkedit')) r.hidden = !d.open; }); });</script>
<?php endif; ?>
<?php endif; ?>
<?php if (has_records() && can_view_records()): $rt = record_type(); $recs = customer_records($sid, $id); ?>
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
