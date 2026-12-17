<?php
/** Kho hàng: tồn kho, nhập hàng, kiểm kho, xuất dùng / hỏng, lịch sử. */
$user = require_login();
$sid = sid();
$shop = current_shop();
$ind = industry($shop);
$isOwner = $user['role'] === 'owner';
$tab = $_GET['tab'] ?? 'list';
if (!in_array($tab, ['list', 'in', 'check', 'out', 'history'], true)) {
    $tab = 'list';
}
if ($tab !== 'list' && $tab !== 'history' && !$isOwner) {
    flash('Chỉ chủ tiệm được nhập hàng, kiểm kho.', 'err');
    redirect(url('stock'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isOwner) {
        flash('Chỉ chủ tiệm được nhập hàng, kiểm kho.', 'err');
        redirect(url('stock'));
    }
    $a = post('action');
    if ($a === 'in') {
        $lines = json_decode((string)post('lines'), true);
        $n = 0;
        $sum = 0;
        $supplier = mb_substr(post('supplier'), 0, 100);
        db()->beginTransaction();
        foreach (is_array($lines) ? $lines : [] as $l) {
            $p = q('SELECT id, name, cost, stock, track_stock FROM products WHERE id = ? AND shop_id = ?', [(int)($l['id'] ?? 0), $sid])->fetch();
            $qty = qty_parse($l['qty'] ?? 0);
            if (!$p || $qty <= 0) {
                continue;
            }
            $cost = (int)preg_replace('/\D/', '', (string)($l['cost'] ?? ''));
            $exp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($l['exp'] ?? '')) ? $l['exp'] : null;
            if (!$p['track_stock']) {
                q('UPDATE products SET track_stock = 1 WHERE id = ?', [$p['id']]);
            }
            // Giá vốn bình quân: (tồn cũ x giá cũ + nhập mới x giá mới) / tổng
            if ($cost > 0) {
                $oldQty = max(0, (float)$p['stock']);
                $avg = $oldQty + $qty > 0 ? (int)round(($oldQty * (int)$p['cost'] + $qty * $cost) / ($oldQty + $qty)) : $cost;
                q('UPDATE products SET cost = ? WHERE id = ?', [$avg, $p['id']]);
            }
            stock_move($sid, (int)$p['id'], 'in', $qty, $cost, $exp, null, $supplier ?: null);
            $sum += (int)round($qty * $cost);
            $n++;
        }
        db()->commit();
        if (!$n) {
            flash('Chưa có mặt hàng nào để nhập.', 'err');
            redirect(url('stock', ['tab' => 'in']));
        }
        log_activity('stock', 'Nhập ' . $n . ' mặt hàng' . ($sum ? ', tổng ' . money($sum) : '') . ($supplier ? ' từ ' . $supplier : ''));
        if ($sum > 0 && post('to_cashbook') === '1') {
            cash_add($sid, 'out', 'Nhập hàng', $sum, post('method'), 'Nhập ' . $n . ' mặt hàng' . ($supplier ? ' · ' . $supplier : ''));
        }
        flash('Đã nhập ' . $n . ' mặt hàng vào kho' . ($sum ? ' (' . money($sum) . ')' : '') . '.');
        redirect(url('stock'));
    }
    if ($a === 'check') {
        $n = 0;
        foreach ((array)($_POST['real'] ?? []) as $pid => $v) {
            if (trim((string)$v) === '') {
                continue;
            }
            $p = q('SELECT id, name, stock, cost FROM products WHERE id = ? AND shop_id = ? AND track_stock = 1', [(int)$pid, $sid])->fetch();
            $real = qty_parse($v);
            if (!$p || abs($real - (float)$p['stock']) < 0.0005) {
                continue;
            }
            $diff = round($real - (float)$p['stock'], 3);
            stock_move($sid, (int)$p['id'], 'adjust', $diff, (int)$p['cost'], null, null, 'Kiểm kho: ' . qty_fmt($p['stock']) . ' → ' . qty_fmt($real));
            log_activity('stock', 'Kiểm kho "' . $p['name'] . '": ' . qty_fmt($p['stock']) . ' → ' . qty_fmt($real));
            $n++;
        }
        flash($n ? 'Đã cập nhật tồn kho cho ' . $n . ' mặt hàng.' : 'Không có mặt hàng nào thay đổi.');
        redirect(url('stock'));
    }
    if ($a === 'out') {
        $p = q('SELECT id, name, cost FROM products WHERE id = ? AND shop_id = ? AND track_stock = 1', [(int)post('product_id'), $sid])->fetch();
        $qty = qty_parse(post('qty'));
        if (!$p || $qty <= 0) {
            flash('Chọn mặt hàng và nhập số lượng.', 'err', $p ? 'qty' : 'product_id');
            redirect(url('stock', ['tab' => 'out']));
        }
        $note = mb_substr(post('reason') . (post('note') !== '' ? ': ' . post('note') : ''), 0, 255);
        stock_move($sid, (int)$p['id'], 'use', -$qty, (int)$p['cost'], null, null, $note);
        log_activity('stock', 'Xuất ' . qty_fmt($qty) . ' "' . $p['name'] . '" (' . $note . ')');
        flash('Đã xuất kho ' . qty_fmt($qty) . ' ' . $p['name'] . '.');
        redirect(url('stock'));
    }
    if ($a === 'dismiss_exp') {
        q("UPDATE stock_moves SET expiry = NULL WHERE shop_id = ? AND product_id = ? AND kind = 'in' AND expiry <= CURDATE() + INTERVAL 30 DAY", [$sid, (int)post('product_id')]);
        flash('Đã bỏ cảnh báo hạn dùng cho mặt hàng này.');
        redirect(url('stock'));
    }
    redirect(url('stock'));
}

$items = q('SELECT id, name, category, unit, barcode, stock, min_stock, cost, price, is_material, track_stock FROM products
            WHERE shop_id = ? AND active = 1 AND (track_stock = 1 OR is_service = 0) ORDER BY is_material, category, name', [$sid])->fetchAll();
$tracked = array_values(array_filter($items, fn($p) => $p['track_stock']));
$low = low_stock_items($sid);
$exp = expiring_items($sid);
$value = array_sum(array_map(fn($p) => max(0, (float)$p['stock']) * (int)$p['cost'], $tracked));
$pre = (int)($_GET['pid'] ?? 0);
$tabs = ['list' => 'Tồn kho', 'in' => 'Nhập hàng', 'check' => 'Kiểm kho', 'out' => 'Xuất dùng / hỏng', 'history' => 'Lịch sử'];
if (!$isOwner) {
    $tabs = ['list' => 'Tồn kho', 'history' => 'Lịch sử'];
}
layout_start('Kho hàng');
?>
<h1>Kho hàng</h1>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= url('stock', ['tab' => $k]) ?>"><?= h($l) ?></a><?php endforeach; ?></div>

<?php if ($tab === 'list'): ?>
<div class="stats">
  <div class="stat"><span>Mặt hàng theo dõi</span><b><?= count($tracked) ?></b></div>
  <?php if ($isOwner): ?><div class="stat"><span>Giá trị tồn kho (giá vốn)</span><b><?= money(round($value)) ?></b></div><?php endif; ?>
  <div class="stat <?= $low ? 'warn' : '' ?>"><span>Sắp hết hàng</span><b><?= count($low) ?></b></div>
  <div class="stat <?= $exp ? 'warn' : '' ?>"><span>Sắp hết hạn (30 ngày)</span><b><?= count($exp) ?></b></div>
</div>
<?php if ($exp): ?>
<div class="card warnbox"><b>⏰ Sắp hết hạn / đã hết hạn</b>
  <?php foreach ($exp as $e): $past = $e['expiry'] < date('Y-m-d'); ?>
  <div class="row"><span><?= h($e['name']) ?> · còn <?= qty_fmt($e['stock']) ?> <?= h((string)$e['unit']) ?></span>
    <span class="tag <?= $past ? 'cancelled' : 'pending' ?>"><?= $past ? 'Hết hạn ' : 'HSD ' ?><?= date('d/m/Y', strtotime($e['expiry'])) ?></span>
    <?php if ($isOwner): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= $e['id'] ?>"><button class="link" name="action" value="dismiss_exp" title="Đã bán hết / đã xử lý lô này">Bỏ cảnh báo</button></form><?php endif; ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($isOwner): ?>
<div class="actions"><a class="btn" href="<?= url('stock', ['tab' => 'in']) ?>">+ Nhập hàng</a><a class="btn alt" href="<?= url('stock', ['tab' => 'check']) ?>">Kiểm kho</a></div>
<?php endif; ?>
<input id="q" class="wide-input" placeholder="Tìm tên hoặc mã vạch..." autocomplete="off">
<table class="tbl" id="stocktbl">
  <tr><th>Tên</th><th>Nhóm</th><th class="r">Tồn</th><th class="r">Tối thiểu</th><?php if ($isOwner): ?><th class="r">Giá vốn</th><th class="r">Giá trị</th><?php endif; ?></tr>
  <?php foreach ($tracked as $p): ?>
  <tr data-s="<?= h(mb_strtolower($p['name'] . ' ' . $p['barcode'])) ?>">
    <td><a href="<?= url('stock', ['tab' => 'history', 'pid' => $p['id']]) ?>"><?= h($p['name']) ?></a><?= $p['is_material'] ? ' <span class="tag">' . h(material_word()) . '</span>' : '' ?><?= $p['barcode'] ? '<br><small class="muted">' . h($p['barcode']) . '</small>' : '' ?></td>
    <td><?= h((string)$p['category']) ?></td>
    <td class="r"><?= stock_cell($p) ?></td>
    <td class="r"><?= qty_fmt($p['min_stock']) ?></td>
    <?php if ($isOwner): ?><td class="r"><?= money($p['cost']) ?></td><td class="r"><?= money(round(max(0, (float)$p['stock']) * (int)$p['cost'])) ?></td><?php endif; ?>
  </tr>
  <?php endforeach; ?>
</table>
<?php if (!$tracked): ?><p class="muted">Chưa có mặt hàng nào theo dõi tồn kho. Bấm <b>Nhập hàng</b> để nhập lần đầu, hoặc vào <a href="<?= url('products') ?>"><?= h($ind['item']) ?></a> bật "Theo dõi tồn kho".</p><?php endif; ?>
<script>
document.getElementById('q').addEventListener('input', function () {
  var s = this.value.toLowerCase();
  document.querySelectorAll('#stocktbl tr[data-s]').forEach(function (r) { r.style.display = r.dataset.s.indexOf(s) >= 0 ? '' : 'none'; });
});
</script>

<?php elseif ($tab === 'in'): ?>
<form method="post" class="card" id="inform"><?= csrf_field() ?><input type="hidden" name="action" value="in"><input type="hidden" name="lines" id="lines">
  <div class="searchbar"><input id="pick" list="plist" placeholder="Gõ tên hoặc quét mã vạch để thêm..." autocomplete="off">
    <button type="button" class="btn alt scanbtn" id="scan">📷 Quét</button></div>
  <datalist id="plist"><?php foreach ($items as $p): ?><option value="<?= h($p['name']) ?>"><?php endforeach; ?></datalist>
  <table class="tbl" id="intbl"><tr><th>Mặt hàng</th><th class="r">Số lượng</th><th class="r">Giá nhập / đơn vị</th><th>Hạn dùng</th><th class="r">Thành tiền</th><th></th></tr></table>
  <p class="muted" id="empty">Chưa có mặt hàng. Gõ tên hoặc quét mã vạch ở trên.</p>
  <div class="sum big"><span>Tổng tiền nhập</span><b id="insum">0 đ</b></div>
  <div class="grid">
    <label>Nhà cung cấp / ghi chú<input name="supplier" placeholder="VD: Đại lý Minh Phát"></label>
    <label>Trả bằng<select name="method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
    <label class="check wide"><input type="checkbox" name="to_cashbook" value="1" checked> Ghi khoản chi "Nhập hàng" vào sổ thu chi</label>
  </div>
  <button class="btn full">Lưu phiếu nhập</button>
  <p class="muted">Không có trong danh sách? <a href="<?= url('products') ?>">Thêm mặt hàng mới</a> trước (có ô mã vạch, giá vốn).</p>
</form>
<script src="assets/scan.js?v=<?= APP_VERSION ?>"></script>
<script>
(function () {
  var P = <?= json_encode(array_map(fn($p) => ['id' => (int)$p['id'], 'n' => $p['name'], 'c' => (string)$p['barcode'], 'u' => (string)$p['unit'], 'cost' => (int)$p['cost']], $items), JSON_UNESCAPED_UNICODE) ?>;
  var rows = [], tbl = document.getElementById('intbl'), pick = document.getElementById('pick');
  var fmt = function (n) { return Math.round(n).toLocaleString('vi-VN') + ' đ'; };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
  var num = function (v) { v = String(v || '').replace(/\s/g, '').replace(',', '.'); return parseFloat(v) || 0; };
  function render() {
    tbl.querySelectorAll('tr.l').forEach(function (r) { r.remove(); });
    var sum = 0;
    rows.forEach(function (r, i) {
      var tr = document.createElement('tr'); tr.className = 'l';
      var t = num(r.qty) * (parseInt(String(r.cost).replace(/\D/g, ''), 10) || 0); sum += t;
      tr.innerHTML = '<td>' + esc(r.n) + (r.u ? ' <small class="muted">(' + esc(r.u) + ')</small>' : '') + '</td>' +
        '<td class="r"><input class="mini" data-i="' + i + '" data-k="qty" inputmode="decimal" value="' + esc(r.qty) + '"></td>' +
        '<td class="r"><input class="mid" data-i="' + i + '" data-k="cost" inputmode="numeric" value="' + esc(r.cost) + '"></td>' +
        '<td><input type="date" data-i="' + i + '" data-k="exp" value="' + esc(r.exp) + '"></td>' +
        '<td class="r">' + fmt(t) + '</td><td><button type="button" class="link" data-del="' + i + '">Xóa</button></td>';
      tbl.appendChild(tr);
    });
    document.getElementById('empty').hidden = rows.length > 0;
    document.getElementById('insum').textContent = fmt(sum);
    document.getElementById('lines').value = JSON.stringify(rows);
  }
  function addP(p) {
    var ex = rows.filter(function (r) { return r.id === p.id; })[0];
    if (ex) ex.qty = String(num(ex.qty) + 1); else rows.push({id: p.id, n: p.n, u: p.u, qty: '1', cost: p.cost ? String(p.cost) : '', exp: ''});
    render();
  }
  function find(v) {
    v = String(v).trim(); if (!v) return null;
    return P.filter(function (p) { return p.c === v; })[0] || P.filter(function (p) { return p.n.toLowerCase() === v.toLowerCase(); })[0] || null;
  }
  pick.addEventListener('change', function () { var p = find(pick.value); if (p) { addP(p); pick.value = ''; } });
  pick.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return; e.preventDefault();
    var p = find(pick.value); if (p) { addP(p); pick.value = ''; } else if (pick.value.trim()) alert('Không tìm thấy "' + pick.value + '". Thêm mặt hàng mới ở trang danh mục trước.');
  });
  tbl.addEventListener('change', function (e) { var t = e.target; if (t.dataset.k) { rows[t.dataset.i][t.dataset.k] = t.value; render(); } });
  tbl.addEventListener('click', function (e) { if (e.target.dataset.del !== undefined) { rows.splice(+e.target.dataset.del, 1); render(); } });
  document.getElementById('scan').onclick = function () {
    qlqScan(function (c) { var p = find(c); if (p) addP(p); else alert('Chưa có mặt hàng mã ' + c + '. Thêm ở trang danh mục trước.'); return false; });
  };
  document.getElementById('inform').addEventListener('submit', function (e) { if (!rows.length) { e.preventDefault(); alert('Chưa có mặt hàng nào.'); } });
  <?php if ($pre): ?>P.forEach(function (p) { if (p.id === <?= $pre ?>) addP(p); });<?php endif; ?>
  render();
})();
</script>

<?php elseif ($tab === 'check'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="check">
<p class="muted">Đếm hàng thực tế rồi nhập vào cột "Thực tế". Ô để trống = không đổi. Chênh lệch được ghi vào lịch sử kho.</p>
<input id="q" class="wide-input" placeholder="Tìm tên hoặc mã vạch..." autocomplete="off">
<table class="tbl" id="stocktbl">
  <tr><th>Tên</th><th class="r">Trên máy</th><th class="r">Thực tế</th></tr>
  <?php foreach ($tracked as $p): ?>
  <tr data-s="<?= h(mb_strtolower($p['name'] . ' ' . $p['barcode'])) ?>"<?= $pre === (int)$p['id'] ? ' class="hl"' : '' ?>><td><?= h($p['name']) ?></td><td class="r"><?= qty_fmt($p['stock']) ?> <?= h((string)$p['unit']) ?></td>
    <td class="r"><input class="mini" name="real[<?= $p['id'] ?>]" inputmode="decimal"<?= $pre === (int)$p['id'] ? ' autofocus' : '' ?>></td></tr>
  <?php endforeach; ?>
</table>
<button class="btn">Lưu kiểm kho</button>
</form>
<script>
document.getElementById('q').addEventListener('input', function () {
  var s = this.value.toLowerCase();
  document.querySelectorAll('#stocktbl tr[data-s]').forEach(function (r) { r.style.display = r.dataset.s.indexOf(s) >= 0 ? '' : 'none'; });
});
</script>

<?php elseif ($tab === 'out'): ?>
<form method="post" class="card grid"><?= csrf_field() ?><input type="hidden" name="action" value="out">
  <label>Mặt hàng<select name="product_id"><?php foreach ($tracked as $p): ?><option value="<?= $p['id'] ?>" <?= $pre === (int)$p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?> (còn <?= qty_fmt($p['stock']) ?>)</option><?php endforeach; ?></select></label>
  <label>Số lượng<input name="qty" inputmode="decimal" required></label>
  <label>Lý do<select name="reason"><option>Dùng trong tiệm</option><option>Hư hỏng</option><option>Hết hạn</option><option>Tặng khách</option><option>Trả nhà cung cấp</option><option>Khác</option></select></label>
  <label>Ghi chú<input name="note"></label>
  <div class="wide"><button class="btn">Xuất kho</button></div>
</form>

<?php else:
    $where = 'm.shop_id = ?';
    $args = [$sid];
    if ($pre) {
        $where .= ' AND m.product_id = ?';
        $args[] = $pre;
    }
    $moves = q("SELECT m.*, p.name, p.unit FROM stock_moves m JOIN products p ON p.id = m.product_id WHERE $where ORDER BY m.id DESC LIMIT 300", $args)->fetchAll();
    $pname = $pre ? q('SELECT name FROM products WHERE id = ? AND shop_id = ?', [$pre, $sid])->fetchColumn() : '';
?>
<?php if ($pname): ?><p>Lịch sử của <b><?= h($pname) ?></b> · <a href="<?= url('stock', ['tab' => 'history']) ?>">Xem tất cả</a></p><?php endif; ?>
<table class="tbl">
  <tr><th>Lúc</th><th>Mặt hàng</th><th>Loại</th><th class="r">Số lượng</th><th>Ghi chú</th><th>Người làm</th></tr>
  <?php foreach ($moves as $m): ?>
  <tr><td><?= date('d/m H:i', strtotime($m['created_at'])) ?></td><td><?= h($m['name']) ?></td><td><?= h(STOCK_KINDS[$m['kind']] ?? $m['kind']) ?></td>
    <td class="r <?= $m['qty'] < 0 ? 'num-out' : 'num-in' ?>"><?= $m['qty'] > 0 ? '+' : '' ?><?= qty_fmt($m['qty']) ?> <?= h((string)$m['unit']) ?></td>
    <td><?php if ($m['order_id']): ?><a href="<?= url('order', ['id' => $m['order_id']]) ?>"><?= h((string)$m['note']) ?></a><?php else: ?><?= h((string)$m['note']) ?><?php endif; ?><?= $m['expiry'] ? ' · HSD ' . date('d/m/Y', strtotime($m['expiry'])) : '' ?></td>
    <td><?= h($m['user_name']) ?></td></tr>
  <?php endforeach; ?>
</table>
<?php if (!$moves): ?><p class="muted">Chưa có lịch sử.</p><?php endif; ?>
<?php endif; ?>
<?php layout_end();
