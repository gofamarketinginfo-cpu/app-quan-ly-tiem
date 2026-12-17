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
if (!can_see_money() && !in_array($o['status'], ['unpaid', 'debt'], true) && date('Y-m-d', strtotime($o['created_at'])) !== date('Y-m-d')) {
    flash('Bạn chỉ xem được hóa đơn trong ngày. Hóa đơn cũ chỉ chủ tiệm xem được.', 'err');
    redirect(url('orders'));
}
$isOwner = current_user()['role'] === 'owner';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $editable = $o['status'] === 'unpaid';
    if ($a === 'paid' && in_array($o['status'], ['unpaid', 'debt'], true) && ((int)$o['prepaid'] > 0 || $o['status'] === 'debt')) {
        // Đơn đã cọc / trả dần / ghi nợ: thu nốt phần còn lại
        $left = order_remaining($o);
        order_receive($id, $left, post('payment_method'), 'final');
        flash('Đã thu ' . money($left) . '. Hóa đơn đã thanh toán đủ.');
    } elseif ($a === 'partial' && in_array($o['status'], ['unpaid', 'debt'], true)) {
        $amt = (int)preg_replace('/\D/', '', (string)post('amount'));
        if ($amt <= 0) {
            flash('Nhập số tiền khách trả.', 'err', 'amount');
        } else {
            $full = order_receive($id, $amt, post('payment_method'), $o['status'] === 'unpaid' && $o['delivery'] === 'pending' ? 'deposit' : 'partial');
            flash($full ? 'Đã thu đủ.' : 'Đã thu ' . money(min($amt, order_remaining($o))) . '. Còn lại ' . money(max(0, order_remaining($o) - $amt)) . '.');
        }
    } elseif ($a === 'debt' && $editable) {
        if (!$o['customer_id']) {
            flash('Ghi nợ cần có khách (số điện thoại). Tạo hóa đơn mới có SĐT khách.', 'err');
        } else {
            order_set_debt($id);
            flash('Đã ghi nợ ' . money(order_remaining($o)) . ' cho khách.');
        }
    } elseif ($a === 'delivered' && $o['delivery'] === 'pending') {
        q("UPDATE orders SET delivery = 'done', updated_at = NOW() WHERE id = ?", [$id]);
        log_activity('delivery', 'Đã giao ' . $o['code'], $id);
        flash('Đã đánh dấu giao xong.' . ($o['status'] !== 'paid' ? ' Còn ' . money(order_remaining($o)) . ' chưa thu.' : ''));
    } elseif ($a === 'delivery_edit' && $o['delivery'] === 'pending') {
        $dueRaw = str_replace('T', ' ', (string)post('due_at'));
        q('UPDATE orders SET due_at = ?, recipient = ?, recipient_phone = ?, delivery_addr = ?, card_msg = ? WHERE id = ?',
            [preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $dueRaw) ? $dueRaw . ':00' : $o['due_at'], mb_substr(post('recipient'), 0, 100) ?: null,
             normalize_phone(post('recipient_phone')) ?: null, mb_substr(post('delivery_addr'), 0, 255) ?: null, mb_substr(post('card_msg'), 0, 255) ?: null, $id]);
        flash('Đã lưu thông tin giao.');
    } elseif ($a === 'paid' && $editable) {
        $disc = min((int)$o['subtotal'], (int)preg_replace('/\D/', '', (string)post('discount', (string)$o['discount'])));
        if ($disc > (int)$o['discount'] && $disc > max_discount_for((int)$o['subtotal'])) {
            $pct = (int)current_shop()['staff_max_discount'];
            flash($pct > 0 ? 'Nhân viên chỉ được giảm tối đa ' . $pct . '% (' . money(max_discount_for((int)$o['subtotal'])) . ') cho hóa đơn này. Muốn giảm nhiều hơn, nhờ chủ tiệm.'
                : 'Nhân viên không được giảm giá. Muốn giảm giá, nhờ chủ tiệm.', 'err', 'discount');
            redirect(url('order', ['id' => $id]));
        }
        $method = post('payment_method') === 'transfer' ? 'transfer' : 'cash';
        q("UPDATE orders SET status = 'paid', payment_method = ?, discount = ?, total = subtotal - ?, updated_at = NOW(), paid_at = NOW() WHERE id = ?",
            [$method, $disc, $disc, $id]);
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
        order_on_paid($id);
        if ($disc !== (int)$o['discount']) {
            log_activity('discount', 'Giảm ' . money($disc) . ' cho ' . $o['code'], $id);
        }
        log_activity('order_paid', 'Thu ' . money((int)$o['subtotal'] - $disc) . ' ' . ($method === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $o['code'], $id);
        flash('Đã thu tiền ' . money((int)$o['subtotal'] - $disc) . '.');
    } elseif ($a === 'cancel' && $isOwner && $o['status'] !== 'cancelled') {
        q("UPDATE orders SET status = 'cancelled', updated_at = NOW() WHERE id = ?", [$id]);
        order_on_cancel($id);
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$id]);
        log_activity('order_cancel', 'Hủy ' . $o['code'] . ($o['status'] === 'paid' ? ' (đã thu ' . money($o['total']) . ')' : ' (' . order_status_label($o) . ', ' . money($o['total']) . ')'), $id);
        flash('Đã hủy hóa đơn.' . ($o['status'] !== 'paid' && (int)$o['prepaid'] > 0 ? ' Khách đã trả trước / cọc ' . money($o['prepaid']) . ': nhớ hoàn lại cho khách hoặc ghi vào sổ thu chi nếu giữ cọc.' : ''), $o['status'] !== 'paid' && (int)$o['prepaid'] > 0 ? 'err' : 'ok');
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
            } elseif ($a === 'inc' && $it['prep'] === 'done') {
                // Món đã ra: gọi thêm 1 phần thành dòng mới để bếp làm tiếp
                q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount, note) VALUES (?,?,?,?,1,?,?)',
                    [$id, $it['product_id'], $it['name'], $it['price'], $it['price'], $it['note']]);
                kitchen_queue($id);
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
            kitchen_queue($id);
        }
    } elseif ($editable && $a === 'table' && uses_seats()) {
        $to = post('table_no') !== '' ? mb_substr(post('table_no'), 0, 20) : null;
        $target = $to !== null ? other_open_order($sid, $to, $id) : null;
        if ($target && feature('tables') && (int)$target['prepaid'] === 0 && (int)$o['prepaid'] === 0) {
            // Bàn mới đang có khách: gộp hóa đơn này vào hóa đơn của bàn đó
            db()->beginTransaction();
            q('UPDATE order_items SET order_id = ? WHERE order_id = ?', [$target['id'], $id]);
            q('UPDATE orders SET discount = discount + ?, customer_id = COALESCE(customer_id, ?), note = NULLIF(CONCAT_WS(" | ", note, ?), "") WHERE id = ?',
                [(int)$o['discount'], $o['customer_id'], $o['note'], $target['id']]);
            q("UPDATE orders SET status = 'cancelled', discount = 0, note = ?, updated_at = NOW() WHERE id = ?",
                ['Đã gộp vào ' . seat_word() . ' ' . $to . ' (' . $target['code'] . ')', $id]);
            recalc_order($id);
            recalc_order((int)$target['id']);
            db()->commit();
            log_activity('table', 'Gộp ' . $o['code'] . ($o['table_no'] ? ' (' . seat_word() . ' ' . $o['table_no'] . ')' : '') . ' vào ' . $target['code'] . ' (' . seat_word() . ' ' . $to . ')', (int)$target['id']);
            flash('Đã gộp vào ' . seat_word() . ' ' . $to . ' (' . $target['code'] . ').');
            redirect(url('order', ['id' => $target['id']]));
        }
        q('UPDATE orders SET table_no = ?, updated_at = NOW() WHERE id = ?', [$to, $id]);
        if ((string)$to !== (string)$o['table_no']) {
            log_activity('table', 'Chuyển ' . $o['code'] . ' từ ' . ($o['table_no'] ? seat_word() . ' ' . $o['table_no'] : 'không bàn') . ' sang ' . ($to !== null ? seat_word() . ' ' . $to : 'không bàn'), $id);
            flash('Đã chuyển sang ' . ($to !== null ? seat_word() . ' ' . $to : 'không chọn ' . mb_strtolower(seat_word())) . '.');
        }
    } elseif ($editable && $a === 'split' && feature('tables') && (int)$o['prepaid'] === 0) {
        // Tách một phần món sang bàn khác / hóa đơn riêng
        $to = post('split_to');
        $moves = [];
        foreach ((array)($_POST['split'] ?? []) as $itemId => $q) {
            $q = (int)$q;
            $it = $q > 0 ? q('SELECT * FROM order_items WHERE id = ? AND order_id = ?', [(int)$itemId, $id])->fetch() : null;
            if ($it) {
                $moves[] = [$it, min($q, (int)$it['qty'])];
            }
        }
        $all = array_sum(array_map(fn($m) => $m[1], $moves)) >= (int)q('SELECT COALESCE(SUM(qty),0) FROM order_items WHERE order_id = ?', [$id])->fetchColumn();
        if (!$moves) {
            flash('Chọn số lượng món cần tách.', 'err');
        } elseif ($all) {
            flash('Không tách hết được. Muốn chuyển cả hóa đơn thì dùng "Chuyển / gộp ' . mb_strtolower(seat_word()) . '".', 'err');
        } else {
            $toTable = $to === '_same' ? $o['table_no'] : ($to !== '' ? mb_substr($to, 0, 20) : null);
            db()->beginTransaction();
            $target = $to !== '_same' && $toTable !== null ? other_open_order($sid, $toTable, $id) : null;
            $tid = $target && (int)$target['prepaid'] === 0 ? (int)$target['id'] : new_open_order($sid, $toTable, $to === '_same' ? ($o['customer_id'] ?: null) : null, (int)current_user()['id']);
            foreach ($moves as [$it, $q]) {
                move_item($it, $tid, $q);
            }
            recalc_order($id);
            recalc_order($tid);
            db()->commit();
            $t = q('SELECT code FROM orders WHERE id = ?', [$tid])->fetch();
            log_activity('table', 'Tách ' . array_sum(array_map(fn($m) => $m[1], $moves)) . ' món từ ' . $o['code'] . ' sang ' . $t['code'] . ($toTable ? ' (' . seat_word() . ' ' . $toTable . ')' : ''), $tid);
            flash('Đã tách sang ' . $t['code'] . ($toTable ? ' · ' . seat_word() . ' ' . $toTable : '') . '. Hóa đơn đó nằm trong danh sách Hóa đơn / Đơn gọi.');
        }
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
  <?php if (has_records() && $o['status'] !== 'cancelled'): $orec = q('SELECT id FROM visit_records WHERE order_id = ? AND shop_id = ? ORDER BY id DESC LIMIT 1', [$id, sid()])->fetchColumn(); ?>
    <a class="btn alt" href="<?= $orec ? url('records', ['id' => $orec]) : url('records', ['new' => 1, 'order' => $id]) ?>">📋 <?= $orec ? 'Xem ' . h(mb_strtolower(record_type()['word'])) : h(record_type()['new']) ?></a>
  <?php endif; ?>
  <?php if ($hasNew): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn" name="action" value="seen">Đã nhận món mới</button></form><?php endif; ?>
  <?php if ($o['status'] !== 'cancelled' && $isOwner): ?>
    <form method="post" class="inline" onsubmit="return confirm('Hủy hóa đơn này?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn danger" name="action" value="cancel">Hủy</button></form>
  <?php endif; ?>
</div>

<?php if ($o['delivery'] !== 'none'): ?>
<div class="card noprint delcard">
  <h3 style="margin-top:0">🚚 <?= h(delivery_word()) ?> <span class="tag <?= $o['delivery'] === 'done' ? 'done' : 'pending' ?>"><?= $o['delivery'] === 'done' ? 'Đã giao' : 'Chờ giao' ?></span></h3>
  <?php if ($o['delivery'] === 'pending'): ?>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <label>Giao lúc<input type="datetime-local" name="due_at" value="<?= $o['due_at'] ? date('Y-m-d\TH:i', strtotime($o['due_at'])) : '' ?>"></label>
    <label>Người nhận<input name="recipient" value="<?= h((string)$o['recipient']) ?>"></label>
    <label>SĐT người nhận<input name="recipient_phone" value="<?= h((string)$o['recipient_phone']) ?>"></label>
    <label>Địa chỉ<input name="delivery_addr" value="<?= h((string)$o['delivery_addr']) ?>"></label>
    <?php if (industry_key($shop['industry']) === 'flowers' || $o['card_msg']): ?><label class="wide">Lời nhắn thiệp<input name="card_msg" value="<?= h((string)$o['card_msg']) ?>"></label><?php endif; ?>
    <div class="wide actions"><button class="btn small alt" name="action" value="delivery_edit">Lưu</button>
      <button class="btn small" name="action" value="delivered" onclick="return confirm('Đánh dấu đã giao xong?')">✓ Đã giao xong</button>
      <?php if ($o['recipient_phone']): ?><a class="btn small alt" href="tel:<?= h($o['recipient_phone']) ?>">Gọi người nhận</a><?php endif; ?></div>
  </form>
  <?php else: ?><p class="muted">Đã giao. Hẹn giao <?= $o['due_at'] ? date('H:i d/m/Y', strtotime($o['due_at'])) : '' ?><?= $o['delivery_addr'] ? ' · ' . h($o['delivery_addr']) : '' ?></p><?php endif; ?>
</div>
<?php endif; ?>

<?php if (in_array($o['status'], ['unpaid', 'debt'], true) && ((int)$o['prepaid'] > 0 || $o['status'] === 'debt')):
    $pays = q('SELECT * FROM order_payments WHERE order_id = ? ORDER BY id', [$id])->fetchAll(); ?>
<form method="post" class="card noprint paycard"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <h3 style="margin-top:0"><?= $o['status'] === 'debt' ? '📒 Khách đang nợ' : '💵 Thanh toán' ?></h3>
  <div class="sum"><span>Tổng hóa đơn</span><b><?= money($o['total']) ?></b></div>
  <?php foreach ($pays as $p): ?><div class="sum muted"><span><?= ['deposit' => 'Đặt cọc', 'partial' => 'Trả trước', 'final' => 'Thu nốt'][$p['kind']] ?> <?= date('d/m H:i', strtotime($p['created_at'])) ?> · <?= $p['method'] === 'cash' ? 'tiền mặt' : 'chuyển khoản' ?></span><b>−<?= money($p['amount']) ?></b></div><?php endforeach; ?>
  <div class="sum big"><span>Còn lại</span><b><?= money(order_remaining($o)) ?></b></div>
  <div class="grid2">
    <label>Hình thức<select name="payment_method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản (QR)</option></select></label>
    <label>Khách trả một phần (đ)<input name="amount" inputmode="numeric" placeholder="VD: 200000"></label>
  </div>
  <div class="actions"><button class="btn" name="action" value="paid">Thu đủ <?= money(order_remaining($o)) ?></button><button class="btn alt" name="action" value="partial">Thu một phần</button></div>
</form>
<?php endif; ?>

<?php if ($o['status'] === 'unpaid'): ?>
<div class="pos noprint">
  <div class="card">
    <h2 style="margin-top:0"><?= h($o['code']) ?><?= $o['table_no'] ? ' · ' . h(seat_word() . ' ' . $o['table_no']) : '' ?>
      <?= $o['source'] === 'qr' ? '<span class="tag">khách tự gọi qua QR</span>' : '' ?></h2>
    <?php if ($o['note']): ?><p class="note">📝 <?= h($o['note']) ?></p><?php endif; ?>
    <?php foreach ($items as $it): ?>
      <div class="line <?= $it['is_new'] ? 'newline' : '' ?>">
        <span><?= $it['is_new'] ? '🆕 ' : '' ?><?= h($it['name']) ?><?= $it['prep'] === 'wait' ? ' <span class="tag pending">đang làm</span>' : ($it['prep'] === 'done' ? ' <span class="tag done">đã ra</span>' : '') ?><br><small class="muted"><?= money($it['price']) ?><?= $it['note'] ? ' · 📝 ' . h($it['note']) : '' ?></small></span>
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
    <?php if (uses_seats() && $shop['table_count'] > 0):
        $busy = q("SELECT table_no FROM orders WHERE shop_id = ? AND status = 'unpaid' AND table_no IS NOT NULL AND id <> ? AND created_at >= NOW() - INTERVAL 12 HOUR", [$sid, $id])->fetchAll(PDO::FETCH_COLUMN);
        $sw = mb_strtolower(seat_word()); ?>
    <form method="post" class="addline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="table">
      <select name="table_no"><option value="">Không chọn <?= $sw ?></option>
        <?php for ($i = 1; $i <= (int)$shop['table_count']; $i++): ?><option value="<?= $i ?>" <?= (string)$o['table_no'] === (string)$i ? 'selected' : '' ?>><?= h(seat_word() . ' ' . $i) ?><?= in_array((string)$i, $busy, true) ? ' (đang có khách: gộp vào)' : '' ?></option><?php endfor; ?>
      </select><button class="btn small alt" onclick="return !/gộp/.test(this.form.table_no.selectedOptions[0].text) || confirm('Bàn này đang có khách. Gộp hóa đơn này vào bàn đó?')"><?= feature('tables') ? 'Chuyển / gộp ' . $sw : 'Đổi ' . $sw ?></button></form>
    <?php if (feature('tables') && (int)$o['prepaid'] === 0 && array_sum(array_column($items, 'qty')) > 1): ?>
    <details class="splitbox"><summary>✂️ Tách món sang <?= $sw ?> khác / tách hóa đơn</summary>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="split">
        <?php foreach ($items as $it): ?>
        <label class="splitrow"><span><?= h($it['name']) ?> <small class="muted">(có <?= (int)$it['qty'] ?>)</small></span>
          <select name="split[<?= $it['id'] ?>]"><?php for ($q = 0; $q <= (int)$it['qty']; $q++): ?><option value="<?= $q ?>"><?= $q ? 'Tách ' . $q : '—' ?></option><?php endfor; ?></select></label>
        <?php endforeach; ?>
        <label>Tách sang<select name="split_to">
          <?php if ($o['table_no']): ?><option value="_same">Hóa đơn riêng, vẫn <?= h(seat_word() . ' ' . $o['table_no']) ?> (khách trả riêng)</option><?php endif; ?>
          <?php for ($i = 1; $i <= (int)$shop['table_count']; $i++): if ((string)$i === (string)$o['table_no']) continue; ?><option value="<?= $i ?>"><?= h(seat_word() . ' ' . $i) ?><?= in_array((string)$i, $busy, true) ? ' (đang có khách: thêm vào)' : '' ?></option><?php endfor; ?>
          <option value="">Mang về / không chọn <?= $sw ?></option>
        </select></label>
        <button class="btn small">Tách món</button>
      </form>
    </details>
    <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if ((int)$o['prepaid'] === 0): ?>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <h3 style="margin-top:0">Tính tiền</h3>
    <div class="sum"><span>Tạm tính</span><b><?= money($o['subtotal']) ?></b></div>
    <label>Giảm giá (đ)<input name="discount" inputmode="numeric" value="<?= (int)$o['discount'] ?>"<?= !$isOwner && (int)$shop['staff_max_discount'] === 0 ? ' readonly' : '' ?>><?php if (!$isOwner): ?><small class="muted"><?= (int)$shop['staff_max_discount'] > 0 ? 'Nhân viên giảm tối đa ' . (int)$shop['staff_max_discount'] . '% (' . money(max_discount_for((int)$o['subtotal'])) . ')' : 'Chỉ chủ tiệm được giảm giá' ?></small><?php endif; ?></label>
    <label>Hình thức<select name="payment_method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản (QR)</option></select></label>
    <button class="btn full" name="action" value="paid" <?= $items ? '' : 'disabled' ?>>Đã thu tiền</button>
    <?php if ($customer && !$o['table_no']): ?><button class="btn alt full" name="action" value="debt" onclick="return confirm('Khách lấy hàng và trả sau? Hóa đơn chuyển sang Ghi nợ.')" style="margin-top:8px">Ghi nợ (khách trả sau)</button><?php endif; ?>
    <p class="muted">Khách chuyển khoản: cho khách quét mã QR trên hóa đơn bên dưới.</p>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/inc/invoice_body.php'; ?>
<p class="muted noprint">Gửi link cho khách: <input readonly value="<?= h($publicLink) ?>" onclick="this.select()" class="wide-input"></p>
<?php layout_end();
