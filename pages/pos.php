<?php
$user = require_login();
$sid = sid();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = json_decode((string)post('items'), true);
    $lines = [];
    $pkgUses = [];
    $hasPkgSale = false;
    $subtotal = 0;
    if (is_array($items)) {
        foreach ($items as $it) {
            $pid = (int)($it['id'] ?? 0);
            $qty = max(1, min(999, (int)($it['qty'] ?? 1)));
            if (!empty($it['pkg'])) {
                // Dùng buổi trong gói khách đã mua: dòng 0 đồng
                $k = q('SELECT k.*, s.name sname FROM customer_packages k LEFT JOIN products s ON s.id = k.service_id WHERE k.id = ? AND k.shop_id = ?', [(int)$it['pkg'], $sid])->fetch();
                if ($k) {
                    $pkgUses[] = [$k, $qty];
                    $lines[] = [$k['service_id'] ?: null, ($k['sname'] ?: 'Dịch vụ') . ' (trừ ' . $k['name'] . ')', 0, $qty, 0];
                }
                continue;
            }
            $p = q('SELECT id, name, price, pkg_sessions, pkg_days, options FROM products WHERE id = ? AND shop_id = ? AND is_material = 0', [$pid, $sid])->fetch();
            if ($p) {
                $hasPkgSale = $hasPkgSale || is_package($p);
                // Size / topping / ghi chú (ăn uống): giá tính lại từ dữ liệu món
                [$lname, $lprice, $lnote] = has_options($p) ? opt_apply($p, $it['opt'] ?? []) : [$p['name'], (int)$p['price'], null];
                $amount = $lprice * $qty;
                $lines[] = [$p['id'], $lname, $lprice, $qty, $amount, $lnote];
                $subtotal += $amount;
            }
        }
    }
    if (!$lines) {
        flash('Hóa đơn chưa có dịch vụ/món nào.', 'err');
        redirect(url('pos'));
    }
    $discount = min($subtotal, (int)preg_replace('/\D/', '', (string)post('discount')));
    $maxDisc = max_discount_for($subtotal);
    if ($discount > $maxDisc) {
        $pct = (int)current_shop()['staff_max_discount'];
        flash($pct > 0 ? 'Nhân viên chỉ được giảm tối đa ' . $pct . '% (' . money($maxDisc) . ') cho hóa đơn này. Muốn giảm nhiều hơn, nhờ chủ tiệm.'
            : 'Nhân viên không được giảm giá. Muốn giảm giá, nhờ chủ tiệm.', 'err', 'discount');
        redirect(url('pos'));
    }
    $total = $subtotal - $discount;
    $method = post('payment_method') === 'transfer' ? 'transfer' : 'cash';
    $mode = post('paid');
    $status = $mode === '1' ? 'paid' : 'unpaid';
    $tableNo = uses_seats() ? mb_substr(post('table_no'), 0, 20) : '';
    // Ghi nợ / đặt cọc / đơn giao sau (chỉ đơn không gắn bàn)
    $isDebt = $mode === 'debt' && $tableNo === '';
    $isDelivery = has_delivery() && post('is_delivery') === '1' && $tableNo === '';
    $isDebt = $isDebt && !$isDelivery;
    $deposit = $isDelivery || $isDebt ? min($total, (int)preg_replace('/\D/', '', (string)post('deposit'))) : 0;
    $dueAt = null;
    if ($isDelivery) {
        $dueRaw = str_replace('T', ' ', (string)post('due_at'));
        $dueAt = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $dueRaw) ? $dueRaw . ':00' : null;
        if (!$dueAt) {
            flash('Chọn ngày giờ giao / hẹn trả.', 'err', 'due_at');
            redirect(url('pos'));
        }
    }

    $customerId = null;
    $phone = normalize_phone(post('customer_phone'));
    if ($phone !== '') {
        if (!valid_phone($phone)) {
            flash('Số điện thoại khách không hợp lệ (cần 10 số, bắt đầu bằng 0). Sửa lại ô này rồi bấm Lưu.', 'err', 'customer_phone');
            redirect(url('pos'));
        }
        $customerId = find_or_create_customer($sid, post('customer_name'), $phone);
    }
    if (($isDebt || $isDelivery) && !$customerId) {
        flash(($isDebt ? 'Ghi nợ' : 'Đơn giao sau') . ' cần nhập số điện thoại khách.', 'err', 'customer_phone');
        redirect(url('pos'));
    }
    if ($status === 'paid' && $deposit > 0) {
        $deposit = 0;
    }
    if (($hasPkgSale || $pkgUses) && !$customerId) {
        flash('Bán gói / trừ buổi cần nhập số điện thoại khách.', 'err', 'customer_phone');
        redirect(url('pos'));
    }
    foreach ($pkgUses as [$k, $qty]) {
        $err = (int)$k['customer_id'] !== $customerId ? 'Gói "' . $k['name'] . '" không phải của khách này.'
            : (!pkg_is_usable($k) ? 'Gói "' . $k['name'] . '" đã hết hạn hoặc hết buổi.'
            : ((int)$k['sessions_total'] > 0 && (int)$k['sessions_used'] + $qty > (int)$k['sessions_total'] ? 'Gói "' . $k['name'] . '" chỉ còn ' . ((int)$k['sessions_total'] - (int)$k['sessions_used']) . ' buổi.' : null));
        if ($err) {
            flash($err, 'err');
            redirect(url('pos'));
        }
    }

    $lines5 = array_map(fn($l) => [$l[0], $l[1], $l[2], $l[3], $l[5] ?? null], $lines);
    $existing = $tableNo !== '' ? open_order_for_table($sid, $tableNo) : null;
    if ($tableNo !== '') {
        // Bàn/ghế đang có đơn chưa thanh toán: thêm món vào đơn đó
        $o = add_to_table_order($sid, $tableNo, $lines5, 'pos', $customerId, post('note') ?: null, false);
        $oid = (int)$o['id'];
        $code = $o['code'];
        q('UPDATE orders SET user_id = COALESCE(user_id, ?), payment_method = ? WHERE id = ?', [$user['id'], $method, $oid]);
        if ($discount) {
            q('UPDATE orders SET total = subtotal - LEAST(subtotal, discount + ?), discount = LEAST(subtotal, discount + ?) WHERE id = ?', [$discount, $discount, $oid]);
            log_activity('discount', 'Giảm ' . money($discount) . ' cho ' . $code, $oid);
        }
        log_activity('order_new', ($existing ? 'Thêm món vào ' : 'Tạo ') . $code . ' (' . seat_word() . ' ' . $tableNo . '): ' . money($subtotal), $oid);
        if ($status === 'paid') {
            q("UPDATE orders SET status = 'paid', paid_at = NOW() WHERE id = ?", [$oid]);
            q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$oid]);
            order_on_paid($oid);
            $o = q('SELECT total FROM orders WHERE id = ?', [$oid])->fetch();
            log_activity('order_paid', 'Thu ' . money($o['total']) . ' ' . ($method === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $code, $oid);
        }
        if ($existing) {
            flash('Đã thêm vào đơn đang mở của ' . seat_word() . ' ' . $tableNo . '.');
            redirect(url('order', ['id' => $oid]));
        }
    } else {
        db()->beginTransaction();
        $code = next_order_code($sid);
        q(
            'INSERT INTO orders (shop_id, code, customer_id, user_id, table_no, subtotal, discount, total, payment_method, status, note, token, paid_at)
             VALUES (?,?,?,?,NULL,?,?,?,?,?,?,?,' . ($status === 'paid' ? 'NOW()' : 'NULL') . ')',
            [$sid, $code, $customerId, $user['id'], $subtotal, $discount, $total, $method, $status, post('note') ?: null, bin2hex(random_bytes(16))]
        );
        $oid = (int)db()->lastInsertId();
        foreach ($lines as $l) {
            [$pid, $name, $price, $qty, $amount] = $l;
            q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount, note) VALUES (?,?,?,?,?,?,?)', [$oid, $pid, $name, $price, $qty, $amount, $l[5] ?? null]);
        }
        kitchen_queue($oid);
        db()->commit();
        log_activity('order_new', 'Tạo ' . $code . ': ' . money($subtotal), $oid);
        if ($discount) {
            log_activity('discount', 'Giảm ' . money($discount) . ' cho ' . $code, $oid);
        }
        if ($status === 'paid') {
            order_on_paid($oid);
            log_activity('order_paid', 'Thu ' . money($total) . ' ' . ($method === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $code, $oid);
        }
        if ($isDelivery) {
            q("UPDATE orders SET delivery = 'pending', due_at = ?, recipient = ?, recipient_phone = ?, delivery_addr = ?, card_msg = ? WHERE id = ?",
                [$dueAt, mb_substr(post('recipient'), 0, 100) ?: null, normalize_phone(post('recipient_phone')) ?: null,
                 mb_substr(post('delivery_addr'), 0, 255) ?: null, mb_substr(post('card_msg'), 0, 255) ?: null, $oid]);
            log_activity('delivery', delivery_word() . ' ' . $code . ': giao ' . date('H:i d/m', strtotime($dueAt)), $oid);
        }
        if ($deposit > 0) {
            order_receive($oid, $deposit, post('deposit_method'), 'deposit');
        }
        if ($isDebt) {
            order_set_debt($oid);
        }
    }
    foreach ($pkgUses as [$k, $qty]) {
        package_use($sid, (int)$k['id'], $qty, $oid, $code);
        log_activity('package', 'Trừ ' . $qty . ' buổi gói "' . $k['name'] . '" (' . $code . ')', $oid);
    }
    if (!empty($_POST['booking_id'])) {
        q("UPDATE bookings SET status = 'done' WHERE id = ? AND shop_id = ?", [(int)$_POST['booking_id'], $sid]);
    }
    flash('Đã tạo hóa đơn ' . $code . '.');
    redirect(url('order', ['id' => $oid]));
}

$products = q('SELECT id, name, price, category, image, barcode, track_stock, stock, min_stock, unit, options FROM products p WHERE shop_id = ? AND active = 1 AND is_material = 0 ORDER BY ' . GROUP_ORDER_SQL, [$sid])->fetchAll();
// Tạo hóa đơn từ lịch hẹn
$prefill = null;
if (!empty($_GET['booking'])) {
    $prefill = q(
        'SELECT b.id, b.product_id, b.product_ids, c.name, c.phone FROM bookings b JOIN customers c ON c.id = b.customer_id WHERE b.id = ? AND b.shop_id = ?',
        [(int)$_GET['booking'], $sid]
    )->fetch() ?: null;
}
// Báo lỗi lúc lưu: dựng lại giỏ hàng vừa chọn để không phải chọn lại từ đầu
$restoreCart = [];
$oldItems = json_decode((string)(old_input()['data']['items'] ?? ''), true);
if (is_array($oldItems)) {
    foreach (array_slice($oldItems, 0, 200) as $it) {
        $qty = max(1, min(999, (int)($it['qty'] ?? 1)));
        if (!empty($it['pkg'])) {
            $k = q('SELECT k.*, s.name sname FROM customer_packages k LEFT JOIN products s ON s.id = k.service_id WHERE k.id = ? AND k.shop_id = ?', [(int)$it['pkg'], $sid])->fetch();
            if ($k) {
                $left = (int)$k['sessions_total'] > 0 ? max(0, (int)$k['sessions_total'] - (int)$k['sessions_used']) : 0;
                $restoreCart[] = ['key' => 'p' . $k['id'], 'name' => ($k['sname'] ?: 'Dịch vụ') . ' (trừ gói)', 'price' => 0, 'qty' => $qty, 'pkg' => (int)$k['id'], 'max' => $left];
            }
            continue;
        }
        $p = q('SELECT id, name, price, pkg_sessions, pkg_days, options FROM products WHERE id = ? AND shop_id = ? AND active = 1 AND is_material = 0', [(int)($it['id'] ?? 0), $sid])->fetch();
        if (!$p) {
            continue;
        }
        if (has_options($p) && !empty($it['opt'])) {
            [$lname, $lprice, $lnote] = opt_apply($p, $it['opt']);
            $restoreCart[] = ['key' => $p['id'] . '#' . rawurlencode(json_encode($it['opt'])), 'name' => $lname, 'price' => (int)$lprice, 'qty' => $qty, 'opt' => $it['opt'], 'note' => (string)$lnote];
        } else {
            $restoreCart[] = ['key' => (string)$p['id'], 'name' => $p['name'], 'price' => (int)$p['price'], 'qty' => $qty];
        }
    }
}
$ind = industry();
$tableCount = (int)current_shop()['table_count'];
$seats = uses_seats() && $tableCount > 0;
$busyTables = $seats ? array_column(open_table_orders($sid), 'table_no') : [];
$preTable = (string)($_GET['table'] ?? '');
layout_start('Bán hàng');
?>
<h1>Tạo hóa đơn</h1>
<?php if (!$products): ?>
  <div class="flash err">Chưa có dịch vụ/món. <a href="<?= url('products') ?>">Thêm ngay</a>.</div>
<?php endif; ?>
<div class="pos">
  <div class="pos-items">
    <div class="searchbar"><input id="search" placeholder="Tìm tên hoặc quét mã vạch..." autocomplete="off" enterkeyhint="search">
      <button type="button" class="btn alt scanbtn" id="scanbtn" title="Quét mã vạch bằng camera">📷 Quét</button></div>
    <div class="tiles">
      <?php foreach ($products as $p): ?>
        <button type="button" class="tile" data-id="<?= $p['id'] ?>" data-name="<?= h($p['name']) ?>" data-price="<?= (int)$p['price'] ?>" data-code="<?= h((string)$p['barcode']) ?>"<?= has_options($p) ? ' data-opts="' . options_js($p) . '"' : '' ?>>
          <?= product_thumb($p, 'tileimg') ?><span><?= h($p['name']) ?></span><b><?= money($p['price']) ?></b>
          <?php if ($p['track_stock']): ?><small class="stockleft <?= $p['stock'] <= $p['min_stock'] ? 'out' : '' ?>">Còn <?= qty_fmt($p['stock']) ?><?= $p['unit'] ? ' ' . h($p['unit']) : '' ?></small><?php endif; ?>
        </button>
      <?php endforeach; ?>
    </div>
  </div>
  <form method="post" class="card pos-cart" id="cartForm">
    <?= csrf_field() ?>
    <input type="hidden" name="items" id="items">
    <?php if ($prefill): ?><input type="hidden" name="booking_id" value="<?= $prefill['id'] ?>"><?php endif; ?>
    <?php if ($seats): ?>
    <label><?= h(seat_word()) ?>
      <select name="table_no"><option value=""><?= $ind['tables'] ? 'Mang về / Không chọn bàn' : 'Không chọn' ?></option>
        <?php for ($i = 1; $i <= $tableCount; $i++): $tn = (string)$i; ?>
          <option value="<?= $tn ?>" <?= $preTable === $tn ? 'selected' : '' ?>><?= h(seat_word()) ?> <?= $tn ?><?= in_array($tn, $busyTables, true) ? ' (đang có khách)' : '' ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <?php endif; ?>
    <div id="cart"><p class="muted">Bấm vào dịch vụ/món để thêm.</p></div>
    <div class="sum"><span>Tạm tính</span><b id="subtotal">0 đ</b></div>
    <label>Giảm giá (đ)<input name="discount" id="discount" inputmode="numeric" value="0"<?= $user['role'] !== 'owner' && (int)current_shop()['staff_max_discount'] === 0 ? ' readonly' : '' ?>><?php if ($user['role'] !== 'owner'): ?><small class="muted"><?= (int)current_shop()['staff_max_discount'] > 0 ? 'Nhân viên giảm tối đa ' . (int)current_shop()['staff_max_discount'] . '% hóa đơn' : 'Chỉ chủ tiệm được giảm giá' ?></small><?php endif; ?></label>
    <div class="sum big"><span>Tổng cộng</span><b id="total">0 đ</b></div>
    <label>SĐT khách (để tích lũy lịch sử)<input name="customer_phone" inputmode="tel" value="<?= h($prefill['phone'] ?? '') ?>"></label>
    <label>Tên khách<input name="customer_name" value="<?= h($prefill['name'] ?? '') ?>"></label>
    <?php if (feature('packages')): ?><div id="pkgbox" class="pkgbox" hidden></div><?php endif; ?>
    <label>Thanh toán
      <select name="payment_method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản (QR)</option></select>
    </label>
    <label>Trạng thái
      <select name="paid" id="paidsel"><?php if ($ind['tables']): ?><option value="0">Chưa thanh toán (khách đang dùng)</option><option value="1">Đã thanh toán</option><?php else: ?><option value="1">Đã thanh toán</option><option value="0">Chưa thanh toán</option><?php endif; ?>
        <option value="debt">Ghi nợ (khách lấy hàng, trả sau)</option></select>
    </label>
    <?php if (has_delivery()): ?>
    <label class="check"><input type="checkbox" name="is_delivery" value="1" id="isdel"> <?= h(delivery_word()) ?> (hẹn ngày giao / đặt cọc)</label>
    <div id="delbox" class="delbox" hidden>
      <label><?= industry_key(current_shop()['industry']) === 'vehicles' ? 'Hẹn trả xe lúc' : 'Ngày giờ giao' ?><input type="datetime-local" name="due_at"></label>
      <?php if (industry_key(current_shop()['industry']) !== 'vehicles'): ?>
      <label>Người nhận<input name="recipient" placeholder="Để trống nếu là khách"></label>
      <label>SĐT người nhận<input name="recipient_phone" inputmode="tel"></label>
      <label>Địa chỉ giao<input name="delivery_addr" placeholder="Để trống nếu khách tự lấy"></label>
      <?php endif; ?>
      <?php if (industry_key(current_shop()['industry']) === 'flowers'): ?><label>Lời nhắn trên thiệp<input name="card_msg" maxlength="255"></label><?php endif; ?>
    </div>
    <?php endif; ?>
    <div id="depbox" class="delbox" hidden>
      <label id="deplabel">Tiền cọc / khách trả trước (đ)<input name="deposit" inputmode="numeric" value="0"></label>
      <label>Trả bằng<select name="deposit_method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
    </div>
    <label>Ghi chú<input name="note"></label>
    <button class="btn full">Lưu hóa đơn</button>
  </form>
</div>
<script src="assets/scan.js?v=<?= APP_VERSION ?>"></script>
<script src="assets/options.js?v=<?= APP_VERSION ?>"></script>
<script>
(function () {
  var cart = {};
  var fmt = function (n) { return n.toLocaleString('vi-VN') + ' đ'; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  function render() {
    var el = document.getElementById('cart'), sub = 0, html = '';
    Object.keys(cart).forEach(function (id) {
      var it = cart[id]; sub += it.price * it.qty;
      html += '<div class="line"><span>' + esc(it.name) + (it.note ? '<br><small class="muted">📝 ' + esc(it.note) + '</small>' : '') + '</span>' +
        '<span class="qty"><button type="button" data-d="-1" data-id="' + id + '">−</button>' + it.qty +
        '<button type="button" data-d="1" data-id="' + id + '">+</button></span><b>' + fmt(it.price * it.qty) + '</b></div>';
    });
    el.innerHTML = html || '<p class="muted">Bấm vào dịch vụ/món để thêm.</p>';
    var disc = parseInt((document.getElementById('discount').value || '0').replace(/\D/g, ''), 10) || 0;
    document.getElementById('subtotal').textContent = fmt(sub);
    document.getElementById('total').textContent = fmt(Math.max(0, sub - disc));
    document.getElementById('items').value = JSON.stringify(Object.keys(cart).map(function (id) { return cart[id].pkg ? {id: 0, qty: cart[id].qty, pkg: cart[id].pkg} : (cart[id].opt ? {id: parseInt(id, 10), qty: cart[id].qty, opt: cart[id].opt} : {id: +id, qty: cart[id].qty}); }));
  }
  function add(id, name, price, pkg, max, opt, note) {
    if (!cart[id]) cart[id] = {name: name, price: price, qty: 0, pkg: pkg || 0, max: max || 0, opt: opt || null, note: note || ''};
    if (cart[id].max && cart[id].qty >= cart[id].max) { alert('Gói chỉ còn ' + cart[id].max + ' buổi.'); return; }
    cart[id].qty++; render();
  }
  // Gói / thẻ của khách: nhập SĐT là hiện các gói còn dùng được
  var pkgbox = document.getElementById('pkgbox'), phoneIn = document.querySelector('input[name=customer_phone]'), lastPhone = '';
  function loadPkgs() {
    if (!pkgbox) return;
    var ph = phoneIn.value.replace(/\D/g, '');
    if (ph === lastPhone) return; lastPhone = ph;
    Object.keys(cart).forEach(function (k) { if (cart[k].pkg) delete cart[k]; }); render();
    if (ph.length < 9) { pkgbox.hidden = true; return; }
    fetch('index.php?p=packages&json=1&phone=' + encodeURIComponent(ph), {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
      if (d.name && !document.querySelector('input[name=customer_name]').value) document.querySelector('input[name=customer_name]').value = d.name;
      if (!d.packages || !d.packages.length) { pkgbox.hidden = true; return; }
      pkgbox.innerHTML = '<b>' + esc(d.word) + ' của khách</b>' + d.packages.map(function (k) {
        return '<div class="pkgrow"><span>' + esc(k.name) + '<small>' + esc(k.left) + '</small></span>' +
          (k.sessions_total > 0 ? '<button type="button" class="btn small" data-pkg="' + k.id + '" data-svc="' + esc(k.service || 'Dịch vụ') + '" data-max="' + (k.sessions_total - k.sessions_used) + '">Trừ 1 buổi</button>' : '<span class="tag done">Còn hạn</span>') + '</div>';
      }).join('');
      pkgbox.hidden = false;
    }).catch(function () {});
  }
  if (pkgbox) {
    phoneIn.addEventListener('change', loadPkgs); phoneIn.addEventListener('input', function () { if (phoneIn.value.replace(/\D/g, '').length >= 10) loadPkgs(); });
    pkgbox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-pkg]'); if (!b) return;
      add('p' + b.dataset.pkg, b.dataset.svc + ' (trừ gói)', 0, +b.dataset.pkg, +b.dataset.max);
    });
    if (phoneIn.value) loadPkgs();
  }
  document.querySelectorAll('.tile').forEach(function (b) {
    b.addEventListener('click', function () {
      if (b.dataset.opts && window.qlqOptions) {
        // Món có size / topping / ghi chú: chọn rồi mới thêm (mỗi kiểu chọn là 1 dòng)
        qlqOptions(JSON.parse(b.dataset.opts), b.dataset.name, +b.dataset.price, function (r) {
          add(b.dataset.id + '#' + encodeURIComponent(JSON.stringify(r.sel)), r.label, r.price, 0, 0, r.sel, r.note);
        });
        return;
      }
      add(b.dataset.id, b.dataset.name, +b.dataset.price);
    });
  });
  document.getElementById('cart').addEventListener('click', function (e) {
    var t = e.target; if (!t.dataset.id) return;
    if (+t.dataset.d > 0 && cart[t.dataset.id].max && cart[t.dataset.id].qty >= cart[t.dataset.id].max) return;
    cart[t.dataset.id].qty += +t.dataset.d;
    if (cart[t.dataset.id].qty <= 0) delete cart[t.dataset.id];
    render();
  });
  document.getElementById('discount').addEventListener('input', render);
  var paidsel = document.getElementById('paidsel'), isdel = document.getElementById('isdel');
  function modeUi() {
    var del = isdel && isdel.checked, debt = paidsel.value === 'debt';
    if (document.getElementById('delbox')) document.getElementById('delbox').hidden = !del;
    document.getElementById('depbox').hidden = !(del || debt) || paidsel.value === '1';
    document.getElementById('deplabel').firstChild.textContent = del ? 'Tiền cọc (đ)' : 'Khách trả trước (đ)';
  }
  paidsel.addEventListener('change', modeUi);
  // Đơn giao sau thường chưa trả đủ: tự chuyển sang "Chưa thanh toán" để hiện ô tiền cọc
  if (isdel) isdel.addEventListener('change', function () { if (isdel.checked && paidsel.value === '1') paidsel.value = '0'; modeUi(); });
  var search = document.getElementById('search');
  function filter() {
    var s = search.value.toLowerCase();
    document.querySelectorAll('.tile').forEach(function (b) { b.style.display = (b.dataset.name.toLowerCase().indexOf(s) >= 0 || (s && b.dataset.code === s)) ? '' : 'none'; });
  }
  // Mã vạch: máy quét cầm tay gõ mã + Enter, hoặc quét bằng camera điện thoại
  function byCode(code) {
    code = String(code).trim();
    var t = code && document.querySelector('.tile[data-code="' + code.replace(/"/g, '') + '"]');
    if (t) { add(t.dataset.id, t.dataset.name, +t.dataset.price); search.value = ''; filter(); t.classList.add('flashok'); setTimeout(function () { t.classList.remove('flashok'); }, 500); return true; }
    return false;
  }
  search.addEventListener('input', filter);
  search.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    if (!byCode(search.value)) {
      var vis = Array.prototype.filter.call(document.querySelectorAll('.tile'), function (b) { return b.style.display !== 'none'; });
      if (vis.length === 1) { vis[0].click(); search.value = ''; filter(); }
      else if (/^\d{6,}$/.test(search.value.trim())) { alert('Không tìm thấy sản phẩm có mã ' + search.value.trim() + '. Vào Sản phẩm để gắn mã vạch.'); }
    }
  });
  document.getElementById('scanbtn').onclick = function () {
    qlqScan(function (code) { if (!byCode(code)) alert('Không tìm thấy sản phẩm có mã ' + code + '. Vào Sản phẩm để gắn mã vạch.'); return true; });
  };
  <?php if ($restoreCart): ?>
  // Chạy sau khi các ô khác đã được điền lại
  document.addEventListener('DOMContentLoaded', function () {
    <?= json_encode($restoreCart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>.forEach(function (r) {
      cart[r.key] = {name: r.name, price: r.price, qty: r.qty, pkg: r.pkg || 0, max: r.max || 0, opt: r.opt || null, note: r.note || ''};
    });
    modeUi(); render();
  });
  <?php endif; ?>
  <?php if ($prefill && !$restoreCart):
      $byId = array_column($products, null, 'id');
      foreach (booking_ids($prefill) as $bid) if (isset($byId[$bid])): $p = $byId[$bid]; ?>
  add('<?= (int)$p['id'] ?>', <?= json_encode($p['name']) ?>, <?= (int)$p['price'] ?>);
  <?php endif; endif; ?>
})();
</script>
<?php layout_end();
