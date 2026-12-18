<?php
/** Kho hàng: tồn kho, nhập hàng, kiểm kho, xuất dùng / hỏng, lịch sử. */
$user = require_login();
$sid = sid();
$shop = current_shop();
$ind = industry($shop);
$isOwner = $user['role'] === 'owner';
$tab = $_GET['tab'] ?? 'list';
if (!in_array($tab, ['list', 'used', 'in', 'check', 'out', 'history'], true)) {
    $tab = 'list';
}
if (!in_array($tab, ['list', 'used', 'history'], true) && !$isOwner) {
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
        $limit = limit_of('products');
        $count = (int)q('SELECT COUNT(*) FROM products WHERE shop_id = ?', [$sid])->fetchColumn();
        $created = [];
        db()->beginTransaction();
        foreach (is_array($lines) ? $lines : [] as $l) {
            $qty = qty_parse($l['qty'] ?? 0);
            $pid = (int)($l['id'] ?? 0);
            if (!$pid && $qty > 0) {
                // Mặt hàng mới gõ ngay trong phiếu nhập: dùng lại nếu đã có cùng tên, chưa có thì tạo.
                $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($l['n'] ?? ''))), 0, 100);
                if ($name === '') {
                    continue;
                }
                $pid = (int)q('SELECT id FROM products WHERE shop_id = ? AND name = ? ORDER BY active DESC, id LIMIT 1', [$sid, $name])->fetchColumn();
                if ($pid) {
                    q('UPDATE products SET active = 1 WHERE id = ?', [$pid]);
                } else {
                    if ($count >= $limit) {
                        db()->rollBack();
                        flash(upgrade_note($limit . ' dịch vụ/món'), 'err');
                        redirect(url('stock', ['tab' => 'in']));
                    }
                    $isMat = ($l['kind'] ?? '') === 'sell' ? 0 : 1;
                    $price = $isMat ? 0 : (int)preg_replace('/\D/', '', (string)($l['price'] ?? ''));
                    $unit = mb_substr(trim((string)($l['u'] ?? '')), 0, 20) ?: null;
                    q('INSERT INTO products (shop_id, name, price, is_service, unit, cost, track_stock, is_material, image) VALUES (?,?,?,0,?,0,1,?,?)',
                        [$sid, $name, $price, $unit, $isMat, $isMat ? null : guess_preset($name, $shop['industry'])]);
                    $pid = (int)db()->lastInsertId();
                    $count++;
                    $created[] = $name;
                }
            }
            $p = q('SELECT id, name, cost, stock, track_stock FROM products WHERE id = ? AND shop_id = ?', [$pid, $sid])->fetch();
            if (!$p || $qty <= 0) {
                continue;
            }
            $cost = (int)preg_replace('/\D/', '', (string)($l['cost'] ?? ''));
            // Nhập theo thùng: số lượng & giá là của 1 thùng, đổi ra đơn vị bán / dùng
            $pack = qty_parse($l['pack'] ?? 0);
            $packName = mb_substr(trim((string)($l['pn'] ?? '')), 0, 20) ?: 'thùng';
            if (array_key_exists('pack', $l)) {
                q('UPDATE products SET pack_qty = ?, pack_name = ? WHERE id = ?', [$pack > 1 ? $pack : 0, $pack > 1 ? $packName : null, $p['id']]);
            }
            $lineSum = (int)round($qty * $cost);
            $note = $supplier ?: null;
            if ($pack > 1) {
                $note = ($supplier ? $supplier . ' · ' : '') . qty_fmt($qty) . ' ' . $packName . ' x ' . qty_fmt($pack);
                $qty = round($qty * $pack, 3);
                $cost = (int)round($cost / $pack);
            }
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
            stock_move($sid, (int)$p['id'], 'in', $qty, $cost, $exp, null, $note);
            $sum += $lineSum;
            $n++;
        }
        db()->commit();
        if (!$n) {
            flash('Chưa có mặt hàng nào để nhập.', 'err');
            redirect(url('stock', ['tab' => 'in']));
        }
        foreach ($created as $c) {
            log_activity('product', 'Thêm "' . $c . '" khi nhập hàng');
        }
        log_activity('stock', 'Nhập ' . $n . ' mặt hàng' . ($sum ? ', tổng ' . money($sum) : '') . ($supplier ? ' từ ' . $supplier : ''));
        if ($sum > 0 && post('to_cashbook') === '1') {
            cash_add($sid, 'out', 'Nhập hàng', $sum, post('method'), 'Nhập ' . $n . ' mặt hàng' . ($supplier ? ' · ' . $supplier : ''));
        }
        flash('Đã nhập ' . $n . ' mặt hàng vào kho' . ($sum ? ' (' . money($sum) . ')' : '') . '.'
            . ($created ? ' Đã tạo mặt hàng mới: ' . implode(', ', $created) . '.' : ''));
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

$items = q('SELECT id, name, category, unit, barcode, stock, min_stock, cost, price, is_material, track_stock, pack_qty, pack_name FROM products
            WHERE shop_id = ? AND active = 1 AND (track_stock = 1 OR is_service = 0) ORDER BY is_material, category, name', [$sid])->fetchAll();
$tracked = array_values(array_filter($items, fn($p) => $p['track_stock']));
$low = low_stock_items($sid);
$exp = expiring_items($sid);
$value = array_sum(array_map(fn($p) => max(0, (float)$p['stock']) * (int)$p['cost'], $tracked));
$pre = (int)($_GET['pid'] ?? 0);
$tabs = ['list' => 'Tồn kho', 'used' => 'Đã dùng', 'in' => 'Nhập hàng', 'check' => 'Kiểm kho', 'out' => 'Xuất dùng / hỏng', 'history' => 'Lịch sử'];
if (!$isOwner) {
    $tabs = ['list' => 'Tồn kho', 'used' => 'Đã dùng', 'history' => 'Lịch sử'];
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

<?php elseif ($tab === 'used'):
    // Đã dùng trong kỳ: bán (kể cả trừ nguyên liệu theo định lượng) + xuất dùng / hỏng, trừ phần trả lại khi hủy hóa đơn
    $from = (string)($_GET['from'] ?? date('Y-m-d'));
    $to = (string)($_GET['to'] ?? $from);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = $from;
    if ($from > $to) [$from, $to] = [$to, $from];
    $used = q("SELECT p.id, p.name, p.unit, p.is_material, p.stock,
                 SUM(CASE WHEN m.kind IN ('sale','return','use') THEN -m.qty ELSE 0 END) used,
                 SUM(CASE WHEN m.kind IN ('sale','return','use') THEN -m.qty * m.cost ELSE 0 END) used_cost,
                 SUM(CASE WHEN m.kind = 'in' THEN m.qty ELSE 0 END) inq
               FROM stock_moves m JOIN products p ON p.id = m.product_id AND p.shop_id = m.shop_id
               WHERE m.shop_id = ? AND m.created_at >= ? AND m.created_at < ? + INTERVAL 1 DAY
               GROUP BY p.id, p.name, p.unit, p.is_material, p.stock
               HAVING used <> 0 OR inq <> 0
               ORDER BY p.is_material DESC, used DESC, p.name", [$sid, $from, $to])->fetchAll();
    $days = max(1, (int)round((strtotime(min($to, date('Y-m-d'))) - strtotime($from)) / 86400) + 1);
    $usedCost = array_sum(array_map(fn($r) => max(0, (float)$r['used_cost']), $used));
    $groups = [material_word() => array_filter($used, fn($r) => $r['is_material']), 'Hàng bán' => array_filter($used, fn($r) => !$r['is_material'])];
    $lastM = strtotime('first day of last month');
    $chips = ['Hôm nay' => [date('Y-m-d'), date('Y-m-d')], 'Hôm qua' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
        'Tháng này' => [date('Y-m-01'), date('Y-m-d')], 'Tháng trước' => [date('Y-m-01', $lastM), date('Y-m-t', $lastM)]];
?>
<form class="filter" method="get"><input type="hidden" name="p" value="stock"><input type="hidden" name="tab" value="used">
  <?php foreach ($chips as $l => [$f, $t]): ?><a class="chip<?= $f === $from && $t === $to ? ' on' : '' ?>" href="<?= url('stock', ['tab' => 'used', 'from' => $f, 'to' => $t]) ?>"><?= $l ?></a><?php endforeach; ?>
  <label>Từ<input type="date" name="from" value="<?= h($from) ?>"></label><label>Đến<input type="date" name="to" value="<?= h($to) ?>"></label>
  <button class="btn small alt">Xem</button>
</form>
<p class="muted"><?= $from === $to ? 'Ngày ' . date('d/m/Y', strtotime($from)) : 'Từ ' . date('d/m/Y', strtotime($from)) . ' đến ' . date('d/m/Y', strtotime($to)) ?>.
  Tính cả nguyên liệu tự trừ khi bán món và phiếu xuất dùng / hỏng.<?php if ($isOwner && $usedCost > 0): ?> Tiền vốn đã dùng: <b><?= money(round($usedCost)) ?></b>.<?php endif; ?></p>
<?php foreach ($groups as $gname => $list): if (!$list) continue; ?>
<h2><?= h($gname) ?></h2>
<table class="tbl cardtbl">
  <tr><th>Tên</th><th class="r">Đã dùng</th><?php if ($days > 1): ?><th class="r">TB / ngày</th><?php endif; ?><th class="r">Nhập thêm</th><th class="r">Còn lại</th><?php if ($isOwner): ?><th class="r">Tiền vốn</th><?php endif; ?></tr>
  <?php foreach ($list as $r): $u = h((string)$r['unit']); ?>
  <tr><td><a href="<?= url('stock', ['tab' => 'history', 'pid' => $r['id']]) ?>"><?= h($r['name']) ?></a></td>
    <td class="r" data-l="Đã dùng"><span><b><?= qty_fmt(max(0, (float)$r['used'])) ?></b> <?= $u ?></span></td>
    <?php if ($days > 1): ?><td class="r" data-l="TB / ngày"><?= qty_fmt(round(max(0, (float)$r['used']) / $days, 2)) ?> <?= $u ?></td><?php endif; ?>
    <td class="r num-in" data-l="Nhập thêm"><?= (float)$r['inq'] ? '+' . qty_fmt($r['inq']) . ' ' . $u : '' ?></td>
    <td class="r" data-l="Còn lại"><?= qty_fmt($r['stock']) ?> <?= $u ?></td>
    <?php if ($isOwner): ?><td class="r" data-l="Tiền vốn"><?= money(round(max(0, (float)$r['used_cost']))) ?></td><?php endif; ?></tr>
  <?php endforeach; ?>
</table>
<?php endforeach; ?>
<?php if (!$used): ?><p class="muted">Chưa dùng mặt hàng nào trong khoảng này.</p><?php endif; ?>

<?php elseif ($tab === 'in'):
$defKind = industry($shop)['group'] === 'retail' ? 'sell' : 'mat'; ?>
<form method="post" class="card" id="inform"><?= csrf_field() ?><input type="hidden" name="action" value="in"><input type="hidden" name="lines" id="lines">
  <div class="searchbar"><div class="pickwrap"><input id="pick" placeholder="Gõ tên (không dấu cũng được) hoặc quét mã vạch..." autocomplete="off" role="combobox" aria-expanded="false">
    <div class="picklist" id="picklist" hidden></div></div>
    <button type="button" class="btn alt scanbtn" id="scan">📷 Quét</button></div>
  <table class="tbl" id="intbl"><tr><th>Mặt hàng</th><th class="r">Số lượng</th><th class="r">Giá nhập / đơn vị</th><th>Hạn dùng</th><th class="r">Thành tiền</th><th></th></tr></table>
  <p class="muted">Mua theo thùng, gói, lốc, bộ...? Dưới số lượng, tự gõ tên (VD <b>thùng</b>) và số trong 1 thùng (VD 24). App tự đổi ra đơn vị bán / dùng và nhớ cho lần sau.</p>
  <p class="muted" id="empty">Chưa có mặt hàng. Gõ tên hoặc quét mã vạch ở trên. Hàng chưa có trong danh mục thì gõ tên rồi chọn <b>+ Tạo mặt hàng mới</b>.</p>
  <div class="sum big"><span>Tổng tiền nhập</span><b id="insum">0 đ</b></div>
  <div class="grid">
    <label>Nhà cung cấp / ghi chú<input name="supplier" placeholder="VD: Đại lý Minh Phát"></label>
    <label>Trả bằng<select name="method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
    <label class="check wide"><input type="checkbox" name="to_cashbook" value="1" checked> Ghi khoản chi "Nhập hàng" vào sổ thu chi</label>
  </div>
  <button class="btn full">Lưu phiếu nhập</button>
  <p class="muted">Cần thêm mã vạch, ảnh, nhóm cho mặt hàng? Sửa sau ở trang <a href="<?= url('products') ?>"><?= h($ind['item']) ?></a>.</p>
</form>
<script src="assets/scan.js?v=<?= APP_VERSION ?>"></script>
<script>
(function () {
  var P = <?= json_encode(array_map(fn($p) => ['id' => (int)$p['id'], 'n' => $p['name'], 'c' => (string)$p['barcode'], 'u' => (string)$p['unit'], 'cost' => (int)$p['cost'], 'st' => $p['track_stock'] ? qty_fmt($p['stock']) : '', 'pk' => (float)$p['pack_qty'] > 1 ? qty_fmt($p['pack_qty']) : '', 'pn' => (string)$p['pack_name']], $items), JSON_UNESCAPED_UNICODE) ?>;
  var MAT = <?= json_encode(material_word(), JSON_UNESCAPED_UNICODE) ?>, DEFKIND = '<?= $defKind ?>';
  var rows = [], tbl = document.getElementById('intbl'), pick = document.getElementById('pick'), list = document.getElementById('picklist'), hits = [], cur = -1;
  var fmt = function (n) { return Math.round(n).toLocaleString('vi-VN') + ' đ'; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  var num = function (v) { v = String(v || '').replace(/\s/g, '').replace(',', '.'); return parseFloat(v) || 0; };
  // Bỏ dấu để "bo" tìm ra "Bơ", "Bò"; chuẩn hóa NFC/NFD (bộ gõ Unikey, điện thoại khác nhau).
  var fold = function (s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase().replace(/\s+/g, ' ').trim(); };
  var same = function (a, b) { return String(a).normalize('NFC').toLowerCase().trim() === String(b).normalize('NFC').toLowerCase().trim(); };
  P.forEach(function (p) { p.f = fold(p.n); });
  function render() {
    tbl.querySelectorAll('tr.l').forEach(function (r) { r.remove(); });
    var sum = 0;
    rows.forEach(function (r, i) {
      var tr = document.createElement('tr'); tr.className = 'l';
      var t = num(r.qty) * (parseInt(String(r.cost).replace(/\D/g, ''), 10) || 0); sum += t;
      var name = esc(r.n) + (r.u ? ' <small class="muted">(' + esc(r.u) + ')</small>' : '');
      if (!r.id) {
        name = '<b>' + esc(r.n) + '</b> <span class="tag pending">Mới</span><div class="newp">' +
          '<input class="mini" data-i="' + i + '" data-k="u" placeholder="Đơn vị: kg, hộp..." value="' + esc(r.u) + '">' +
          '<select data-i="' + i + '" data-k="kind"><option value="mat"' + (r.kind === 'mat' ? ' selected' : '') + '>' + esc(MAT) + ' (không bán)</option>' +
          '<option value="sell"' + (r.kind === 'sell' ? ' selected' : '') + '>Hàng bán cho khách</option></select>' +
          (r.kind === 'sell' ? '<input class="mid" data-i="' + i + '" data-k="price" inputmode="numeric" placeholder="Giá bán" value="' + esc(r.price) + '">' : '') + '</div>';
      }
      // Nhập theo thùng: "1 thùng = 24 lon" -> số lượng và giá nhập tính theo thùng
      var pk = num(r.pack), unit = r.u || 'cái', pn = r.pn || 'thùng';
      var packTxt = '<div class="packline"><small>1</small> <input class="tiny pn" data-i="' + i + '" data-k="pn" placeholder="thùng" value="' + esc(r.pn) + '"> <small>=</small> <input class="tiny" data-i="' + i + '" data-k="pack" inputmode="decimal" placeholder="—" value="' + esc(r.pack) + '"> <small>' + esc(unit) + '</small>' +
        (pk > 1 ? '<div class="packsum">= ' + (Math.round(num(r.qty) * pk * 1000) / 1000).toLocaleString('vi-VN') + ' ' + esc(unit) + '</div>' : '') + '</div>';
      tr.innerHTML = '<td>' + name + '</td>' +
        '<td class="r"><input class="mini" data-i="' + i + '" data-k="qty" inputmode="decimal" value="' + esc(r.qty) + '">' + (pk > 1 ? ' <small>' + esc(pn) + '</small>' : '') + packTxt + '</td>' +
        '<td class="r"><input class="mid" data-i="' + i + '" data-k="cost" inputmode="numeric" value="' + esc(r.cost) + '">' + (pk > 1 ? '<br><small class="muted">giá 1 ' + esc(pn) + '</small>' : '') + '</td>' +
        '<td><input type="date" data-i="' + i + '" data-k="exp" value="' + esc(r.exp) + '"></td>' +
        '<td class="r">' + fmt(t) + '</td><td><button type="button" class="link" data-del="' + i + '">Xóa</button></td>';
      tbl.appendChild(tr);
    });
    document.getElementById('empty').hidden = rows.length > 0;
    document.getElementById('insum').textContent = fmt(sum);
    document.getElementById('lines').value = JSON.stringify(rows);
  }
  function addP(p) {
    var ex = rows.filter(function (r) { return p.id ? r.id === p.id : (!r.id && same(r.n, p.n)); })[0];
    if (ex) ex.qty = String(num(ex.qty) + 1);
    else rows.push(p.id ? {id: p.id, n: p.n, u: p.u, qty: '1', pack: p.pk, pn: p.pn, cost: p.cost ? String(Math.round(p.cost * (num(p.pk) > 1 ? num(p.pk) : 1))) : '', exp: ''}
                        : {id: 0, n: p.n, u: '', kind: DEFKIND, price: '', qty: '1', pack: '', pn: '', cost: '', exp: ''});
    render();
    var inp = tbl.querySelector('tr.l:last-child input[data-k="' + (p.id ? 'qty' : 'u') + '"]');
    if (!ex && inp) inp.focus();
  }
  function choose(h) { pick.value = ''; close(); addP(h); }
  function close() { list.hidden = true; pick.setAttribute('aria-expanded', 'false'); hits = []; cur = -1; }
  function show() {
    var raw = pick.value.trim(), v = fold(raw);
    if (!v) { close(); return; }
    var byCode = P.filter(function (p) { return p.c && p.c === raw; });
    var first = [], word = [], has = [];
    P.forEach(function (p) {
      if (byCode.indexOf(p) >= 0) return;
      var k = p.f.indexOf(v);
      if (k === 0) first.push(p); else if (k > 0 && p.f.indexOf(' ' + v) >= 0) word.push(p); else if (k > 0) has.push(p);
    });
    hits = byCode.concat(first, word, has).slice(0, 8);
    if (!P.some(function (p) { return same(p.n, raw); })) hits.push({id: 0, n: raw.replace(/\s+/g, ' ')});
    // Enter chọn sẵn: mục bắt đầu đúng như chữ đã gõ (gõ có dấu thì phải đúng dấu: "bơ" không chọn nhầm "Bò kho"), không có thì "Tạo mới".
    var lc = function (s) { return String(s).normalize('NFC').toLowerCase().replace(/\s+/g, ' ').trim(); }, typed = lc(raw), plain = typed === v;
    cur = -1;
    hits.some(function (h, i) { if (h.id && (plain ? h.f : lc(h.n)).indexOf(typed) === 0) { cur = i; return true; } return false; });
    if (cur < 0) cur = hits.length - 1;
    list.innerHTML = hits.map(function (h, i) {
      return '<div class="opt' + (i === cur ? ' on' : '') + (h.id ? '' : ' new') + '" data-h="' + i + '">' +
        (h.id ? esc(h.n) + (h.u ? ' <small class="muted">(' + esc(h.u) + ')</small>' : '') + (h.st !== '' ? ' <small class="muted">· còn ' + esc(h.st) + '</small>' : '')
              : '+ Tạo mặt hàng mới “<b>' + esc(h.n) + '</b>”') + '</div>';
    }).join('');
    list.hidden = false; pick.setAttribute('aria-expanded', 'true');
  }
  pick.addEventListener('input', show);
  pick.addEventListener('focus', function () { if (pick.value.trim()) show(); });
  pick.addEventListener('blur', function () { setTimeout(close, 150); });
  pick.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (list.hidden || !hits.length) return; e.preventDefault();
      cur = (cur + (e.key === 'ArrowDown' ? 1 : hits.length - 1)) % hits.length;
      list.querySelectorAll('.opt').forEach(function (o, i) { o.classList.toggle('on', i === cur); });
    } else if (e.key === 'Escape') { close(); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (!pick.value.trim()) return;
      if (list.hidden) show();
      var exact = P.filter(function (p) { return (p.c && p.c === pick.value.trim()) || same(p.n, pick.value); })[0];
      if (exact) choose(exact); else if (hits[cur]) choose(hits[cur]); else if (hits.length) choose(hits[hits.length - 1]);
    }
  });
  list.addEventListener('mousedown', function (e) { e.preventDefault(); });
  list.addEventListener('click', function (e) { var o = e.target.closest('.opt'); if (o) choose(hits[+o.dataset.h]); });
  tbl.addEventListener('change', function (e) {
    var t = e.target, r = rows[t.dataset.i];
    if (!t.dataset.k) return;
    if (t.dataset.k === 'pack') {
      // Đổi quy cách thùng: giá nhập đang ghi đổi theo (giữ nguyên giá 1 đơn vị)
      var o = Math.max(num(r.pack), 1), n = Math.max(num(t.value), 1), c = parseInt(String(r.cost).replace(/\D/g, ''), 10);
      if (c && o !== n) r.cost = String(Math.round(c / o * n));
    }
    r[t.dataset.k] = t.value; render();
  });
  tbl.addEventListener('click', function (e) { if (e.target.dataset.del !== undefined) { rows.splice(+e.target.dataset.del, 1); render(); } });
  document.getElementById('scan').onclick = function () {
    qlqScan(function (c) {
      var p = P.filter(function (x) { return x.c === c; })[0];
      if (p) addP(p); else alert('Chưa có mặt hàng mã ' + c + '. Gõ tên để tạo mặt hàng mới, rồi thêm mã vạch ở trang danh mục.');
      return false;
    });
  };
  document.getElementById('inform').addEventListener('submit', function (e) {
    if (!rows.length) { e.preventDefault(); alert('Chưa có mặt hàng nào. Gõ tên mặt hàng ở ô trên cùng.'); return; }
    document.getElementById('lines').value = JSON.stringify(rows);
  });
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
