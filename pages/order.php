<?php
require_login();
$sid = sid();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$o = q('SELECT * FROM orders WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
if (!$o) {
    flash('Không tìm thấy hóa đơn.', 'err');
    redirect(url('orders'));
}
// Nhân viên không có quyền xem doanh thu: chỉ mở hóa đơn hôm nay hoặc hóa đơn chưa thu
if (!can_see_money() && $o['status'] !== 'unpaid' && date('Y-m-d', strtotime($o['created_at'])) !== date('Y-m-d')) {
    flash('Bạn chỉ xem được hóa đơn trong ngày. Hóa đơn cũ chỉ chủ tiệm xem được.', 'err');
    redirect(url('orders'));
}
$isOwner = current_user()['role'] === 'owner';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $editable = $o['status'] === 'unpaid';
    if ($a === 'paid' && $editable) {
        $disc = min((int)$o['subtotal'], (int)preg_replace('/\D/', '', (string)post('discount', (string)$o['discount'])));
        if ($disc > (int)$o['discount'] && $disc > max_discount_for((int)$o['subtotal'])) {
            $pct = (int)current_shop()['staff_max_discount'];
            flash($pct > 0 ? 'Nhân viên chỉ được giảm tối đa ' . $pct . '% (' . money(max_discount_for((int)$o['subtotal'])) . ') cho hóa đơn này. Muốn giảm nhiều hơn, nhờ chủ tiệm.'
                : 'Nhân viên không được giảm giá. Muốn giảm giá, nhờ chủ tiệm.', 'err');
            redirect(url('order', ['id' => $id]));
        }
        $method = post('payment_method') === 'transfer' ? 'transfer' : 'cash';
        q("UPDATE orders SET status = 'paid', payment_method = ?, discount = ?, total = subtotal - ?, updated_at = NOW(), paid_at = NOW() WHERE id = ?",
            [$method, $disc, $disc, $id]);
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
        stock_apply_order($id);
        if ($disc !== (int)$o['discount']) {
            log_activity('discount', 'Giảm ' . money($disc) . ' cho ' . $o['code'], $id);
        }
        log_activity('order_paid', 'Thu ' . money((int)$o['subtotal'] - $disc) . ' ' . ($method === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $o['code'], $id);
        flash('Đã thu tiền ' . money((int)$o['subtotal'] - $disc) . '.');
    } elseif ($a === 'cancel' && $isOwner && $o['status'] !== 'cancelled') {
        q("UPDATE orders SET status = 'cancelled', updated_at = NOW() WHERE id = ?", [$id]);
        stock_apply_order($id, 1);
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
        log_activity('order_cancel', 'Hủy ' . $o['code'] . ($o['status'] === 'paid' ? ' (đã thu ' . money($o['total']) . ')' : ' (chưa thu, ' . money($o['total']) . ')'), $id);
        flash('Đã hủy hóa đơn.');
    } elseif ($a === 'seen') {
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
    } elseif ($editable && in_array($a, ['inc', 'dec', 'del'], true)) {
        $it = q('SELECT * FROM order_items WHERE id = ? AND order_id = ?', [(int)post('item'), $id])->fetch();
        if ($it && $a !== 'inc' && !can_remove_items()) {
            flash('Chủ tiệm đã tắt quyền bớt / xóa món của nhân viên. Nhờ chủ tiệm thao tác giúp.', 'err');
        } elseif ($it) {
            $qty = (int)$it['qty'] + ($a === 'inc' ? 1 : -1);
            if ($a === 'del' || $qty <= 0) {
                q('DELETE FROM order_items WHERE id = ?', [$it['id']]);
                log_activity('item_remove', 'Xóa ' . $it['qty'] . ' x ' . $it['name'] . ' (' . money($it['amount']) . ') khỏi ' . $o['code'], $id);
            } else {
                q('UPDATE order_items SET qty = ?, amount = price * ? WHERE id = ?', [$qty, $qty, $it['id']]);
                if ($a === 'dec') {
                    log_activity('item_remove', 'Bớt 1 ' . $it['name'] . ' (' . money($it['price']) . ') trong ' . $o['code'], $id);
                }
            }
            recalc_order($id);
        }
    } elseif ($editable && $a === 'add') {
        $p = q('SELECT id, name, price FROM products WHERE id = ? AND shop_id = ? AND is_material = 0', [(int)post('product_id'), $sid])->fetch();
        $qty = max(1, min(99, (int)post('qty', 1)));
        if ($p) {
            q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount) VALUES (?,?,?,?,?,?)',
                [$id, $p['id'], $p['name'], $p['price'], $qty, $p['price'] * $qty]);
            recalc_order($id);
        }
    } elseif ($editable && $a === 'table' && uses_seats()) {
        q('UPDATE orders SET table_no = ? WHERE id = ?', [post('table_no') !== '' ? mb_substr(post('table_no'), 0, 20) : null, $id]);
    }
    redirect(url('order', ['id' => $id]));
}
$items = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetchAll();
$hasNew = (bool)array_filter($items, fn($i) => $i['is_new']);
$publicLink = base_url() . 'invoice.php?t=' . $o['token'];
$customer = $o['customer_id'] ? q('SELECT * FROM customers WHERE id = ?', [$o['customer_id']])->fetch() : null;
$products = $o['status'] === 'unpaid' ? q('SELECT id, name, price FROM products WHERE shop_id = ? AND active = 1 AND is_material = 0 ORDER BY category, name', [$sid])->fetchAll() : [];
$shop = current_shop();
layout_start('Hóa đơn ' . $o['code']);
?>
<div class="actions noprint">
  <a class="btn alt" href="#" onclick="window.print();return false">In hóa đơn</a>
  <a class="btn alt" target="_blank" href="<?= h($publicLink) ?>">Link gửi khách</a>
  <?php if ($customer): ?><a class="btn alt" target="_blank" href="<?= h(zalo_link($customer['phone'])) ?>">Nhắn Zalo khách</a><?php endif; ?>
  <?php if ($hasNew): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn" name="action" value="seen">Đã nhận món mới</button></form><?php endif; ?>
  <?php if ($o['status'] !== 'cancelled' && $isOwner): ?>
    <form method="post" class="inline" onsubmit="return confirm('Hủy hóa đơn này?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn danger" name="action" value="cancel">Hủy</button></form>
  <?php endif; ?>
</div>

<?php if ($o['status'] === 'unpaid'): ?>
<div class="pos noprint">
  <div class="card">
    <h2 style="margin-top:0"><?= h($o['code']) ?><?= $o['table_no'] ? ' · ' . h(seat_word() . ' ' . $o['table_no']) : '' ?>
      <?= $o['source'] === 'qr' ? '<span class="tag">khách tự gọi qua QR</span>' : '' ?></h2>
    <?php if ($o['note']): ?><p class="note">📝 <?= h($o['note']) ?></p><?php endif; ?>
    <?php foreach ($items as $it): ?>
      <div class="line <?= $it['is_new'] ? 'newline' : '' ?>">
        <span><?= $it['is_new'] ? '🆕 ' : '' ?><?= h($it['name']) ?><br><small class="muted"><?= money($it['price']) ?></small></span>
        <form method="post" class="qty"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="item" value="<?= $it['id'] ?>">
          <button name="action" value="dec"<?= can_remove_items() ? '' : ' disabled title="Chủ tiệm đã tắt quyền bớt món"' ?>>−</button><?= (int)$it['qty'] ?><button name="action" value="inc">+</button></form>
        <b><?= money($it['amount']) ?></b>
      </div>
    <?php endforeach; ?>
    <?php if (!$items): ?><p class="muted">Chưa có món/dịch vụ.</p><?php endif; ?>
    <form method="post" class="addline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add">
      <select name="product_id"><?php foreach ($products as $p): ?><option value="<?= $p['id'] ?>"><?= h($p['name']) ?> · <?= money($p['price']) ?></option><?php endforeach; ?></select>
      <input type="number" name="qty" value="1" min="1" max="99" class="mini">
      <button class="btn small">+ Thêm</button></form>
    <?php if (uses_seats() && $shop['table_count'] > 0): ?>
    <form method="post" class="addline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="table">
      <select name="table_no"><option value="">Không chọn <?= mb_strtolower(seat_word()) ?></option>
        <?php for ($i = 1; $i <= (int)$shop['table_count']; $i++): ?><option value="<?= $i ?>" <?= (string)$o['table_no'] === (string)$i ? 'selected' : '' ?>><?= h(seat_word() . ' ' . $i) ?></option><?php endfor; ?>
      </select><button class="btn small alt">Đổi <?= mb_strtolower(seat_word()) ?></button></form>
    <?php endif; ?>
  </div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <h3 style="margin-top:0">Tính tiền</h3>
    <div class="sum"><span>Tạm tính</span><b><?= money($o['subtotal']) ?></b></div>
    <label>Giảm giá (đ)<input name="discount" inputmode="numeric" value="<?= (int)$o['discount'] ?>"<?= !$isOwner && (int)$shop['staff_max_discount'] === 0 ? ' readonly' : '' ?>><?php if (!$isOwner): ?><small class="muted"><?= (int)$shop['staff_max_discount'] > 0 ? 'Nhân viên giảm tối đa ' . (int)$shop['staff_max_discount'] . '% (' . money(max_discount_for((int)$o['subtotal'])) . ')' : 'Chỉ chủ tiệm được giảm giá' ?></small><?php endif; ?></label>
    <label>Hình thức<select name="payment_method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản (QR)</option></select></label>
    <button class="btn full" name="action" value="paid" <?= $items ? '' : 'disabled' ?>>Đã thu tiền</button>
    <p class="muted">Khách chuyển khoản: cho khách quét mã QR trên hóa đơn bên dưới.</p>
  </form>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/inc/invoice_body.php'; ?>
<p class="muted noprint">Gửi link cho khách: <input readonly value="<?= h($publicLink) ?>" onclick="this.select()" class="wide-input"></p>
<?php layout_end();
