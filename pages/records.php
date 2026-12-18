<?php
/** Hồ sơ từng lần khách đến: bệnh án/đơn thuốc, hồ sơ liệu trình, phiếu sửa xe, công thức tóc. */
$user = require_login();
$sid = sid();
$shop = current_shop();
$type = record_type($shop);
if (!$type) {
    redirect(url('dashboard'));
}
if (!can_view_records($user)) {
    flash('Chủ tiệm chưa cho bạn xem ' . mb_strtolower($type['word']) . ' của khách. Nhờ chủ tiệm bật quyền trong mục Nhân viên.', 'err');
    redirect(url('dashboard'));
}
$isOwner = $user['role'] === 'owner';
$ind = industry();
$cword = $ind['customer_word'];
$hasRef = !empty($type['ref']);
$hasItems = !empty($type['items']);

// Tra khách theo SĐT hoặc biển số (điền sẵn ô khi lập hồ sơ)
if (isset($_GET['json'])) {
    header('Content-Type: application/json');
    $out = ['name' => '', 'phone' => '', 'last' => null, 'data' => null];
    $phone = normalize_phone((string)($_GET['phone'] ?? ''));
    $plate = plate_key((string)($_GET['plate'] ?? ''));
    $r = null;
    if ($plate !== '' && $hasRef) {
        $r = q('SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id WHERE r.shop_id = ? AND r.ref_key = ? ORDER BY r.id DESC LIMIT 1', [$sid, $plate])->fetch();
    } elseif ($phone !== '') {
        $c = q('SELECT * FROM customers WHERE shop_id = ? AND phone = ?', [$sid, $phone])->fetch();
        if ($c) {
            $out['name'] = $c['name'];
            $out['phone'] = $c['phone'];
            $r = q('SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id WHERE r.shop_id = ? AND r.customer_id = ? ORDER BY r.id DESC LIMIT 1', [$sid, $c['id']])->fetch();
        }
    }
    if ($r) {
        $out['name'] = $r['cname'];
        $out['phone'] = $r['cphone'];
        $out['last'] = date('d/m/Y', strtotime($r['created_at'])) . ($r['ref'] ? ' · ' . $r['ref'] : '') . ': ' . record_summary($r, $type);
        $out['id'] = (int)$r['id'];
        if ($hasRef && $plate !== '') {
            $d = record_data($r);
            $out['data'] = ['model' => $d['model'] ?? ''];
        }
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$rec = $id ? q('SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id WHERE r.id = ? AND r.shop_id = ?', [$id, $sid])->fetch() : null;
if ($id && !$rec) {
    flash('Không tìm thấy hồ sơ.', 'err');
    redirect(url('records'));
}
// Người lập hồ sơ được sửa (hồ sơ cũ chưa ghi id người lập thì so theo tên)
$canEdit = fn(array $r): bool => $isOwner || ($r['user_id'] !== null ? (int)$r['user_id'] === (int)$user['id'] : $r['user_name'] === $user['name']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'delete' && $rec && $isOwner) {
        foreach (record_photos($rec) as $p) {
            delete_upload($p);
        }
        q('DELETE FROM visit_records WHERE id = ?', [$rec['id']]);
        log_activity('record', 'Xóa ' . mb_strtolower($type['word']) . ' của ' . $rec['cphone'] . ' ngày ' . date('d/m/Y', strtotime($rec['created_at'])));
        flash('Đã xóa hồ sơ.');
        redirect(url('records'));
    }
    if ($a === 'next_done' && $rec) {
        q('UPDATE visit_records SET next_done = 1 WHERE id = ?', [$rec['id']]);
        flash('Đã đánh dấu xong lịch hẹn.');
        redirect(post('back') === 'customer' ? url('customer', ['id' => $rec['customer_id']]) : url('records', ['tab' => 'next']));
    }
    if ($a === 'save') {
        if ($rec && !$canEdit($rec)) {
            flash('Chỉ chủ tiệm hoặc người lập hồ sơ được sửa.', 'err');
            redirect(url('records', ['id' => $rec['id']]));
        }
        $phone = normalize_phone(post('phone'));
        $ref = $hasRef ? mb_strtoupper(trim(mb_substr(post('ref'), 0, 30))) : '';
        $back = $rec ? url('records', ['id' => $rec['id'], 'edit' => 1]) : url('records', ['new' => 1]);
        if (!$rec && !valid_phone($phone)) {
            flash('Nhập số điện thoại ' . mb_strtolower($cword) . ' (10 số, bắt đầu bằng 0).', 'err', 'phone');
            redirect($back);
        }
        if ($hasRef && plate_key($ref) === '') {
            flash('Nhập ' . mb_strtolower($type['ref'][0]) . '.', 'err', 'ref');
            redirect($back);
        }
        if ($ref !== '') {
            // Giữ cách viết biển số như lần trước (59X1-234.56 và 59x1 23456 là một xe)
            $prevRef = q('SELECT ref FROM visit_records WHERE shop_id = ? AND ref_key = ? AND id <> ? ORDER BY id DESC LIMIT 1', [$sid, plate_key($ref), $rec['id'] ?? 0])->fetchColumn();
            $ref = $prevRef ?: $ref;
        }
        $data = [];
        foreach ($type['fields'] as [$k, $label, $kind]) {
            $v = trim((string)($_POST['data'][$k] ?? ''));
            if ($v !== '') {
                $data[$k] = mb_substr($v, 0, $kind === 'textarea' ? 3000 : 200);
            }
        }
        $items = [];
        if ($hasItems) {
            foreach (array_slice((array)($_POST['items'] ?? []), 0, RECORD_MAX_ITEMS) as $row) {
                $row = array_map(fn($x) => mb_substr(trim((string)$x), 0, 200), array_slice(array_pad((array)$row, 3, ''), 0, 3));
                if ($row[0] !== '') {
                    $items[] = $row;
                }
            }
        }
        $photos = $rec ? record_photos($rec) : [];
        $remove = array_map('strval', (array)($_POST['remove_photo'] ?? []));
        foreach ($photos as $i => $p) {
            if (in_array($p, $remove, true)) {
                delete_upload($p);
                unset($photos[$i]);
            }
        }
        $photos = array_values($photos);
        [$newPhotos, $photoErr] = record_save_photos($sid, RECORD_MAX_PHOTOS - count($photos));
        $photos = array_merge($photos, $newPhotos);
        if (!$data && !$items && !$photos) {
            flash('Hồ sơ đang trống. Ghi ít nhất một mục.', 'err');
            redirect($back);
        }
        $next = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('next_date')) ? post('next_date') : null;
        $json = fn($v) => $v ? json_encode($v, JSON_UNESCAPED_UNICODE) : null;
        if ($rec) {
            q('UPDATE visit_records SET ref = ?, ref_key = ?, data = ?, items = ?, photos = ?, next_date = ?, next_done = IF(next_date <=> ?, next_done, 0), updated_at = NOW() WHERE id = ?',
                [$ref ?: null, $ref ? plate_key($ref) : null, $json($data), $json($items), $json($photos), $next, $next, $rec['id']]);
            $rid = (int)$rec['id'];
            log_activity('record', 'Sửa ' . mb_strtolower($type['word']) . ' của ' . $rec['cphone']);
        } else {
            $cid = find_or_create_customer($sid, post('name') ?: $phone, $phone);
            $oid = (int)post('order_id');
            $oid = $oid && q('SELECT id FROM orders WHERE id = ? AND shop_id = ?', [$oid, $sid])->fetch() ? $oid : null;
            q('INSERT INTO visit_records (shop_id, customer_id, order_id, ref, ref_key, data, items, photos, next_date, user_name, user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$sid, $cid, $oid, $ref ?: null, $ref ? plate_key($ref) : null, $json($data), $json($items), $json($photos), $next, $user['name'], (int)$user['id']]);
            $rid = (int)db()->lastInsertId();
            log_activity('record', 'Lập ' . mb_strtolower($type['word']) . ' cho ' . $phone . ($ref ? ' (' . $ref . ')' : ''), $oid);
        }
        flash('Đã lưu ' . mb_strtolower($type['word']) . '.' . ($photoErr ? ' ' . $photoErr : ''), $photoErr ? 'err' : 'ok');
        redirect(url('records', ['id' => $rid]));
    }
    redirect(url('records'));
}

// ---------- Xem / in một hồ sơ ----------
if ($rec && !isset($_GET['edit'])) {
    $d = record_data($rec);
    $items = record_items($rec);
    $photos = record_photos($rec);
    $past = q('SELECT * FROM visit_records WHERE shop_id = ? AND ' . ($hasRef && $rec['ref_key'] ? 'ref_key = ?' : 'customer_id = ?') . ' AND id <> ? ORDER BY created_at DESC LIMIT 20',
        [$sid, $hasRef && $rec['ref_key'] ? $rec['ref_key'] : $rec['customer_id'], $rec['id']])->fetchAll();
    $cust = q('SELECT * FROM customers WHERE id = ?', [$rec['customer_id']])->fetch();
    layout_start($type['word']);
    ?>
<style>@media print{@page{size:148mm 210mm;margin:8mm}body.print-rec main > :not(.recdoc){display:none!important}body.print-rec .recdoc{border:0;box-shadow:none;padding:0;max-width:none}.recdoc .recphotos{display:none}}</style>
<div class="actions noprint">
  <a class="btn alt" href="<?= url('records') ?>">← <?= h($type['word']) ?></a>
  <button class="btn" type="button" onclick="document.body.classList.add('print-rec');window.print();setTimeout(function(){document.body.classList.remove('print-rec')},500)">In <?= h(mb_strtolower($type['print'])) ?></button>
  <?php if ($canEdit($rec)): ?><a class="btn alt" href="<?= url('records', ['id' => $rec['id'], 'edit' => 1]) ?>">Sửa</a><?php endif; ?>
  <a class="btn alt" href="<?= url('records', ['new' => 1, 'phone' => $rec['cphone']] + ($rec['ref'] ? ['ref' => $rec['ref']] : [])) ?>">+ <?= h($type['new']) ?> mới</a>
  <a class="btn alt" target="_blank" href="<?= h(zalo_link($rec['cphone'])) ?>">Nhắn Zalo</a>
</div>
<div class="card recdoc">
  <div class="rechead">
    <div><b><?= h($shop['name']) ?></b><?php if ($shop['phone']): ?><br><small>ĐT: <?= h($shop['phone']) ?></small><?php endif; ?><?php if (!empty($shop['address'])): ?><br><small><?= h($shop['address']) ?></small><?php endif; ?></div>
    <div class="r"><small><?= date('H:i d/m/Y', strtotime($rec['created_at'])) ?></small><br><small>Người lập: <?= h($rec['user_name']) ?></small></div>
  </div>
  <h2 class="rectitle"><?= h($type['print']) ?></h2>
  <p><?= h($cword) ?>: <b><?= h($rec['cname']) ?></b> · <?= h($rec['cphone']) ?><?php if ($cust && $cust['birthday']): ?> · Sinh <?= date('d/m/Y', strtotime($cust['birthday'])) ?><?php endif; ?>
    <?php if ($rec['ref']): ?><br><?= h($type['ref'][0]) ?>: <b class="plate"><?= h($rec['ref']) ?></b><?php endif; ?></p>
  <dl class="recfields">
    <?php foreach ($type['fields'] as [$k, $label]): if (($d[$k] ?? '') === '') continue; ?>
    <dt><?= h($label) ?></dt><dd><?= nl2br(h($d[$k])) ?></dd>
    <?php endforeach; ?>
  </dl>
  <?php if ($items): ?>
  <h3><?= h($type['items'][0]) ?></h3>
  <table class="tbl rectbl"><tr><th>#</th><?php foreach ($type['items'][1] as $col): ?><th><?= h($col) ?></th><?php endforeach; ?></tr>
    <?php foreach ($items as $i => $row): ?><tr><td><?= $i + 1 ?></td><?php foreach ($row as $cell): ?><td><?= h($cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  </table>
  <?php endif; ?>
  <?php if ($rec['next_date']): ?><p class="recnext">📅 <?= h($type['next']) ?>: <b><?= date('d/m/Y', strtotime($rec['next_date'])) ?></b><?= $rec['next_done'] ? ' <span class="tag">đã xong</span>' : '' ?></p><?php endif; ?>
  <div class="recsign"><small>Ngày <?= date('d', strtotime($rec['created_at'])) ?> tháng <?= date('m', strtotime($rec['created_at'])) ?> năm <?= date('Y', strtotime($rec['created_at'])) ?></small><b><?= h($rec['user_name']) ?></b></div>
  <?php if ($photos): ?>
  <h3 class="recphotos"><?= h($type['photos']) ?></h3>
  <div class="recphotos photogrid"><?php foreach ($photos as $p): $src = product_img($p); if ($src): ?><a href="<?= h($src) ?>" target="_blank"><img src="<?= h($src) ?>" alt="" loading="lazy"></a><?php endif; endforeach; ?></div>
  <?php endif; ?>
  <?php if ($rec['order_id']): $o = q('SELECT code FROM orders WHERE id = ?', [$rec['order_id']])->fetch(); if ($o): ?><p class="noprint muted">Hóa đơn: <a href="<?= url('order', ['id' => $rec['order_id']]) ?>"><?= h($o['code']) ?></a></p><?php endif; endif; ?>
</div>
<?php if ($past): ?>
<h2 class="noprint">Các lần trước<?= $hasRef && $rec['ref'] ? ' của xe ' . h($rec['ref']) : '' ?> (<?= count($past) ?>)</h2>
<div class="list noprint">
  <?php foreach ($past as $p): ?>
  <a class="row" href="<?= url('records', ['id' => $p['id']]) ?>"><span><b><?= date('d/m/Y', strtotime($p['created_at'])) ?></b> · <?= h(record_summary($p, $type)) ?></span><span class="muted"><?= h($p['user_name']) ?></span></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($isOwner): ?>
<form method="post" class="noprint" style="margin-top:24px" onsubmit="return confirm('Xóa hồ sơ này? Không khôi phục được.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $rec['id'] ?>"><button class="btn small danger" name="action" value="delete">Xóa hồ sơ</button></form>
<?php endif; ?>
<?php
    layout_end();
    return;
}

// ---------- Lập / sửa hồ sơ ----------
if (isset($_GET['new']) || $rec) {
    $d = $rec ? record_data($rec) : [];
    $items = $rec ? record_items($rec) : [];
    $photos = $rec ? record_photos($rec) : [];
    $pre = ['phone' => '', 'name' => '', 'ref' => (string)($_GET['ref'] ?? ''), 'order_id' => 0];
    if (!$rec) {
        if (!empty($_GET['order'])) {
            $o = q('SELECT o.id, c.name, c.phone FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ? AND o.shop_id = ?', [(int)$_GET['order'], $sid])->fetch();
            if ($o) {
                $pre = ['phone' => (string)$o['phone'], 'name' => (string)$o['name'], 'ref' => $pre['ref'], 'order_id' => (int)$o['id']];
                // Phiếu sửa xe: lấy sẵn phụ tùng từ hóa đơn
                if ($hasRef) {
                    foreach (q('SELECT oi.name, oi.qty FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? AND (p.is_service = 0 OR p.id IS NULL)', [$o['id']]) as $it) {
                        $items[] = [$it['name'], (string)$it['qty'], ''];
                    }
                }
            }
        } elseif (!empty($_GET['phone'])) {
            $c = q('SELECT name, phone FROM customers WHERE shop_id = ? AND phone = ?', [$sid, normalize_phone((string)$_GET['phone'])])->fetch();
            $pre['phone'] = $c['phone'] ?? normalize_phone((string)$_GET['phone']);
            $pre['name'] = $c['name'] ?? '';
        }
        if ($hasRef && $pre['ref'] !== '') {
            $last = q('SELECT data FROM visit_records WHERE shop_id = ? AND ref_key = ? ORDER BY id DESC LIMIT 1', [$sid, plate_key($pre['ref'])])->fetch();
            if ($last) {
                $d['model'] = record_data($last)['model'] ?? '';
            }
        }
    }
    $rows = max(3, count($items) + 1);
    layout_start(($rec ? 'Sửa ' : '') . $type['word']);
    ?>
<h1><?= $rec ? 'Sửa ' . h(mb_strtolower($type['word'])) : h($type['new']) ?></h1>
<form method="post" enctype="multipart/form-data" class="card grid recform" id="recform">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $rec['id'] ?? 0 ?>"><input type="hidden" name="order_id" value="<?= (int)$pre['order_id'] ?>">
  <?php if ($rec): ?>
  <p class="wide"><?= h($cword) ?>: <b><?= h($rec['cname']) ?></b> · <?= h($rec['cphone']) ?> · lập lúc <?= date('H:i d/m/Y', strtotime($rec['created_at'])) ?></p>
  <?php if ($hasRef): ?><label><?= h($type['ref'][0]) ?> *<input name="ref" value="<?= h($rec['ref']) ?>" required></label><?php endif; ?>
  <?php else: ?>
  <?php if ($hasRef): ?><label><?= h($type['ref'][0]) ?> *<input name="ref" id="refin" value="<?= h($pre['ref']) ?>" placeholder="<?= h($type['ref'][1]) ?>" required autocomplete="off" style="text-transform:uppercase"></label><?php endif; ?>
  <label>SĐT <?= h(mb_strtolower($cword)) ?> *<input name="phone" id="phonein" inputmode="tel" value="<?= h($pre['phone']) ?>" required></label>
  <label>Tên <?= h(mb_strtolower($cword)) ?><input name="name" id="namein" value="<?= h($pre['name']) ?>"></label>
  <div class="wide recprev" id="recprev" hidden></div>
  <?php endif; ?>
  <?php foreach ($type['fields'] as [$k, $label, $kind, $ph]): ?>
  <label class="<?= $kind === 'textarea' ? 'wide' : '' ?>"><?= h($label) ?>
    <?php if ($kind === 'textarea'): ?><textarea name="data[<?= $k ?>]" rows="2" placeholder="<?= h($ph) ?>"><?= h($d[$k] ?? '') ?></textarea>
    <?php else: ?><input name="data[<?= $k ?>]" id="f_<?= $k ?>" value="<?= h($d[$k] ?? '') ?>" placeholder="<?= h($ph) ?>"><?php endif; ?>
  </label>
  <?php endforeach; ?>
  <?php if ($hasItems): [$iTitle, $cols, $ex] = $type['items']; ?>
  <div class="wide">
    <b><?= h($iTitle) ?></b>
    <table class="tbl itemtbl" id="itemtbl"><tr><?php foreach ($cols as $col): ?><th><?= h($col) ?></th><?php endforeach; ?></tr>
      <?php for ($i = 0; $i < $rows; $i++): $row = $items[$i] ?? ['', '', '']; ?>
      <tr><?php foreach ([0, 1, 2] as $j): ?><td><input name="items[<?= $i ?>][<?= $j ?>]" value="<?= h($row[$j] ?? '') ?>"<?= $i === 0 ? ' placeholder="' . h($ex[$j]) . '"' : '' ?>></td><?php endforeach; ?></tr>
      <?php endfor; ?>
    </table>
    <button type="button" class="btn small alt" id="addrow">+ Thêm dòng</button>
  </div>
  <?php endif; ?>
  <div class="wide">
    <b><?= h($type['photos']) ?></b> <small class="muted">(tối đa <?= RECORD_MAX_PHOTOS ?> ảnh, chụp bằng điện thoại được)</small>
    <?php if ($photos): ?><div class="photogrid"><?php foreach ($photos as $p): $src = product_img($p); if (!$src) continue; ?>
      <label class="ph"><img src="<?= h($src) ?>" alt=""><span><input type="checkbox" name="remove_photo[]" value="<?= h($p) ?>"> Xóa ảnh</span></label>
    <?php endforeach; ?></div><?php endif; ?>
    <input type="file" name="photos[]" accept="image/*" multiple>
  </div>
  <label><?= h($type['next']) ?><input type="date" name="next_date" value="<?= h($rec['next_date'] ?? '') ?>" min="<?= date('Y-m-d') ?>"></label>
  <div class="wide actions"><button class="btn">Lưu <?= h(mb_strtolower($type['word'])) ?></button> <a class="btn alt" href="<?= $rec ? url('records', ['id' => $rec['id']]) : url('records') ?>">Hủy</a></div>
</form>
<script>
(function () {
  var tbl = document.getElementById('itemtbl'), add = document.getElementById('addrow');
  if (add) add.addEventListener('click', function () {
    var n = tbl.rows.length - 1, tr = tbl.insertRow();
    for (var j = 0; j < 3; j++) { var td = tr.insertCell(), i = document.createElement('input'); i.name = 'items[' + n + '][' + j + ']'; td.appendChild(i); }
    tr.cells[0].firstChild.focus();
  });
  var phone = document.getElementById('phonein'), name = document.getElementById('namein'), ref = document.getElementById('refin'), prev = document.getElementById('recprev');
  if (!phone) return;
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  function show(j) {
    if (j.phone && !phone.value) phone.value = j.phone;
    if (j.name && !name.value) name.value = j.name;
    if (j.data && j.data.model) { var m = document.getElementById('f_model'); if (m && !m.value) m.value = j.data.model; }
    prev.hidden = !j.last;
    if (j.last) prev.innerHTML = '🕘 Lần trước: ' + esc(j.last) + ' · <a href="<?= url('records') ?>&id=' + j.id + '" target="_blank">Xem</a>';
  }
  function look(q) { fetch('<?= url('records') ?>&json=1&' + q).then(function (r) { return r.json(); }).then(show).catch(function () {}); }
  var last = '';
  phone.addEventListener('input', function () { var v = phone.value.replace(/\D/g, ''); if (v.length >= 10 && v !== last) { last = v; look('phone=' + v); } });
  if (ref) ref.addEventListener('change', function () { if (ref.value.trim()) look('plate=' + encodeURIComponent(ref.value)); });
  if (phone.value) look('phone=' + encodeURIComponent(phone.value));
})();
</script>
<?php
    layout_end();
    return;
}

// ---------- Danh sách ----------
$tab = $_GET['tab'] ?? 'recent';
$qs = trim((string)($_GET['q'] ?? ''));
if ($tab === 'next') {
    $rows = q(
        "SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id
         WHERE r.shop_id = ? AND r.next_date IS NOT NULL AND r.next_done = 0 AND r.next_date >= CURDATE() - INTERVAL 30 DAY
         ORDER BY r.next_date, r.id LIMIT 200", [$sid])->fetchAll();
} elseif ($qs !== '') {
    $like = '%' . $qs . '%';
    $pk = plate_key($qs);
    $rows = q(
        'SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id
         WHERE r.shop_id = ? AND (c.name LIKE ? OR c.phone LIKE ? OR (? <> \'\' AND r.ref_key LIKE ?))
         ORDER BY r.created_at DESC LIMIT 100', [$sid, $like, $like, $pk, '%' . $pk . '%'])->fetchAll();
} else {
    $rows = q('SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id WHERE r.shop_id = ? ORDER BY r.created_at DESC LIMIT 50', [$sid])->fetchAll();
}
$dueCount = (int)q('SELECT COUNT(*) FROM visit_records WHERE shop_id = ? AND next_date IS NOT NULL AND next_done = 0 AND next_date BETWEEN CURDATE() - INTERVAL 30 DAY AND CURDATE() + INTERVAL 3 DAY', [$sid])->fetchColumn();
$today = date('Y-m-d');
layout_start($type['word']);
?>
<h1><?= h($type['word']) ?></h1>
<div class="actions"><a class="btn" href="<?= url('records', ['new' => 1]) ?>">+ <?= h($type['new']) ?></a></div>
<form class="searchbar" method="get"><input type="hidden" name="p" value="records">
  <input name="q" value="<?= h($qs) ?>" placeholder="Tìm theo tên, SĐT<?= $hasRef ? ', biển số' : '' ?>…"><button class="btn alt">Tìm</button></form>
<div class="tabs">
  <a class="<?= $tab !== 'next' ? 'on' : '' ?>" href="<?= url('records') ?>"><?= $qs !== '' ? 'Kết quả tìm' : 'Mới nhất' ?></a>
  <a class="<?= $tab === 'next' ? 'on' : '' ?>" href="<?= url('records', ['tab' => 'next']) ?>"><?= h($type['next']) ?><?= $dueCount ? ' (' . $dueCount . ')' : '' ?></a>
</div>
<?php if (!$rows): ?>
<p class="muted"><?= $tab === 'next' ? 'Chưa có lịch hẹn nào.' : ($qs !== '' ? 'Không tìm thấy hồ sơ.' : 'Chưa có hồ sơ nào. Bấm "' . h($type['new']) . '" sau mỗi lần ' . h(mb_strtolower($cword)) . ' đến, hoặc từ trang hóa đơn.') ?></p>
<?php endif; ?>
<div class="list">
  <?php foreach ($rows as $r): ?>
  <div class="row recrow">
    <a href="<?= url('records', ['id' => $r['id']]) ?>">
      <?php if ($tab === 'next'): $nd = $r['next_date']; ?><span class="when <?= $nd < $today ? 'num-out' : ($nd === $today ? 'num-low' : '') ?>"><?= $nd < $today ? 'Quá hẹn ' : ($nd === $today ? 'Hôm nay ' : '') ?><?= date('d/m', strtotime($nd)) ?></span>
      <?php else: ?><span class="when"><?= date('d/m/Y', strtotime($r['created_at'])) ?></span><?php endif; ?>
      <span><b><?= h($r['cname']) ?></b> · <?= h($r['cphone']) ?><?php if ($r['ref']): ?> · <b class="plate"><?= h($r['ref']) ?></b><?php endif; ?><br><small class="muted"><?= h(record_summary($r, $type)) ?><?= record_photos($r) ? ' 📷' : '' ?></small></span>
    </a>
    <?php if ($tab === 'next'): ?>
    <span class="acts"><a class="btn small alt" target="_blank" href="<?= h(zalo_link($r['cphone'])) ?>">Nhắn Zalo</a>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn small" name="action" value="next_done">Xong</button></form></span>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php layout_end();
