<?php
/** Thiết bị: máy móc, dụng cụ mua 1 lần dùng lâu (không trừ khi bán hàng). Chỉ chủ tiệm. */
require_owner();
$sid = sid();
const EQUIP_STATUS = ['using' => 'Đang dùng', 'broken' => 'Hỏng / đang sửa', 'gone' => 'Đã bán / bỏ đi'];
$date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $id = (int)post('id');
    if ($a === 'save') {
        $name = mb_substr(trim(post('name')), 0, 120);
        if ($name === '') {
            flash('Nhập tên thiết bị.', 'err', 'name');
            redirect(url('equipment', $id ? ['edit' => $id] : []));
        }
        $qty = max(1, (int)post('qty'));
        $price = (int)preg_replace('/\D/', '', (string)post('price'));
        $status = array_key_exists(post('status'), EQUIP_STATUS) ? post('status') : 'using';
        $vals = [$name, $qty, $price, $date(post('bought_at')), $date(post('warranty_to')), $status, mb_substr(post('note'), 0, 255) ?: null];
        if ($id && q('SELECT 1 FROM equipment WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch()) {
            q('UPDATE equipment SET name=?, qty=?, price=?, bought_at=?, warranty_to=?, status=?, note=? WHERE id=? AND shop_id=?', array_merge($vals, [$id, $sid]));
            log_activity('equipment', 'Sửa thiết bị "' . $name . '"');
            flash('Đã lưu ' . $name . '.');
        } else {
            q('INSERT INTO equipment (name, qty, price, bought_at, warranty_to, status, note, shop_id) VALUES (?,?,?,?,?,?,?,?)', array_merge($vals, [$sid]));
            log_activity('equipment', 'Thêm thiết bị "' . $name . '"' . ($price ? ' · ' . money($price * $qty) : ''));
            if ($price > 0 && post('to_cashbook') === '1') {
                cash_add($sid, 'out', 'Mua thiết bị', $price * $qty, post('method'), $name . ($qty > 1 ? ' x' . $qty : ''), $date(post('bought_at')) ?: date('Y-m-d'));
            }
            flash('Đã thêm ' . $name . '.');
        }
    } elseif ($a === 'delete' && $id) {
        $e = q('SELECT name FROM equipment WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
        if ($e) {
            q('DELETE FROM equipment WHERE id = ? AND shop_id = ?', [$id, $sid]);
            log_activity('equipment', 'Xóa thiết bị "' . $e['name'] . '"');
            flash('Đã xóa ' . $e['name'] . '.');
        }
    }
    redirect(url('equipment'));
}

$rows = q("SELECT * FROM equipment WHERE shop_id = ? ORDER BY status = 'gone', name", [$sid])->fetchAll();
$edit = null;
if (isset($_GET['edit'])) {
    $edit = q('SELECT * FROM equipment WHERE id = ? AND shop_id = ?', [(int)$_GET['edit'], $sid])->fetch() ?: null;
}
$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime('+30 days'));
$total = array_sum(array_map(fn($r) => (int)$r['price'] * (int)$r['qty'], $rows));
$using = array_sum(array_map(fn($r) => $r['status'] === 'using' ? (int)$r['qty'] : 0, $rows));
$broken = array_sum(array_map(fn($r) => $r['status'] === 'broken' ? (int)$r['qty'] : 0, $rows));
$warn = array_filter($rows, fn($r) => $r['status'] !== 'gone' && $r['warranty_to'] && $r['warranty_to'] >= $today && $r['warranty_to'] <= $soon);
$v = fn($k, $d = '') => $edit ? (string)($edit[$k] ?? $d) : $d;
layout_start('Thiết bị');
?>
<h1>Thiết bị</h1>
<p class="muted">Máy móc, dụng cụ mua 1 lần dùng lâu (máy pha, tủ lạnh, ghế, đèn...). Không bị trừ khi bán hàng.</p>
<div class="stats">
  <div class="stat"><span>Tổng tiền đã mua</span><b><?= money($total) ?></b></div>
  <div class="stat"><span>Đang dùng</span><b><?= $using ?></b></div>
  <div class="stat <?= $broken ? 'warn' : '' ?>"><span>Hỏng / đang sửa</span><b><?= $broken ?></b></div>
  <div class="stat <?= $warn ? 'warn' : '' ?>"><span>Sắp hết BH</span><b><?= count($warn) ?></b></div>
</div>

<details class="card" id="form" <?= $edit || !$rows ? 'open' : '' ?>><summary><?= $edit ? 'Sửa: ' . h($edit['name']) : '+ Thêm thiết bị' ?></summary>
<form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
  <label class="wide">Tên thiết bị<input name="name" required maxlength="120" value="<?= h($v('name')) ?>" placeholder="VD: Máy pha cà phê, Tủ lạnh, Ghế làm nail"></label>
  <label>Số lượng<input name="qty" inputmode="numeric" value="<?= h($v('qty', '1')) ?>"></label>
  <label>Giá mua 1 cái (đ)<input name="price" inputmode="numeric" value="<?= $edit && $edit['price'] ? h($edit['price']) : '' ?>" placeholder="VD: 12000000"></label>
  <label>Ngày mua<input type="date" name="bought_at" value="<?= h($v('bought_at', $edit ? '' : $today)) ?>"></label>
  <label>Bảo hành đến<input type="date" name="warranty_to" value="<?= h($v('warranty_to')) ?>"></label>
  <label>Tình trạng<select name="status"><?php foreach (EQUIP_STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $v('status', 'using') === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
  <label>Ghi chú<input name="note" maxlength="255" value="<?= h($v('note')) ?>" placeholder="Nơi mua, số máy, SĐT bảo hành..."></label>
  <?php if (!$edit): ?>
  <label class="check wide"><input type="checkbox" name="to_cashbook" value="1"> Ghi khoản chi "Mua thiết bị" vào sổ thu chi</label>
  <label>Trả bằng<select name="method"><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option></select></label>
  <?php endif; ?>
  <div class="wide"><button class="btn"><?= $edit ? 'Lưu' : 'Thêm thiết bị' ?></button><?php if ($edit): ?> <a class="btn alt" href="<?= url('equipment') ?>">Hủy</a><?php endif; ?></div>
</form>
</details>

<?php if ($rows): ?>
<table class="tbl cardtbl">
  <tr><th>Tên</th><th class="r">SL</th><th class="r">Giá mua</th><th>Ngày mua</th><th>Bảo hành</th><th>Tình trạng</th><th></th></tr>
  <?php foreach ($rows as $r):
    $w = $r['warranty_to'];
    $wTag = !$w ? '' : ($w < $today ? '<span class="tag">Hết ' . date('d/m/Y', strtotime($w)) . '</span>'
        : '<span class="tag ' . ($w <= $soon ? 'pending' : 'paid') . '">Đến ' . date('d/m/Y', strtotime($w)) . '</span>'); ?>
  <tr<?= $r['status'] === 'gone' ? ' class="muted"' : '' ?>>
    <td><b><?= h($r['name']) ?></b><?= $r['note'] ? '<br><small class="muted">' . h($r['note']) . '</small>' : '' ?></td>
    <td class="r" data-l="Số lượng"><?= (int)$r['qty'] ?></td>
    <td class="r" data-l="Giá mua"><span><?= $r['price'] ? money((int)$r['price'] * (int)$r['qty']) : '' ?><?= $r['qty'] > 1 && $r['price'] ? '<br><small class="muted">' . money($r['price']) . ' / cái</small>' : '' ?></span></td>
    <td data-l="Ngày mua"><?= $r['bought_at'] ? date('d/m/Y', strtotime($r['bought_at'])) : '' ?></td>
    <td data-l="Bảo hành"><?= $r['status'] === 'gone' ? '' : $wTag ?></td>
    <td data-l="Tình trạng"><span class="tag <?= $r['status'] === 'broken' ? 'cancelled' : ($r['status'] === 'using' ? 'paid' : '') ?>"><?= h(EQUIP_STATUS[$r['status']] ?? $r['status']) ?></span></td>
    <td class="r"><a class="link" href="<?= url('equipment', ['edit' => $r['id']]) ?>#form">Sửa</a>
      <form method="post" class="inline" onsubmit="return confirm('Xóa thiết bị này khỏi danh sách?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="link" name="action" value="delete">Xóa</button></form></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php else: ?>
<p class="muted">Chưa có thiết bị nào. Bấm <b>+ Thêm thiết bị</b> ở trên.</p>
<?php endif; ?>
<?php layout_end();
