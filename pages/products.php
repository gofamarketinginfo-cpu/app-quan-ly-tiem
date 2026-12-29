<?php
require_login();
$sid = sid();
$shop = current_shop();
$isOwner = current_user()['role'] === 'owner';
$limit = limit_of('products');
$count = (int)q('SELECT COUNT(*) FROM products WHERE shop_id = ?', [$sid])->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isOwner) {
        flash('Chỉ chủ tiệm được sửa danh mục.', 'err');
        redirect(url('products'));
    }
    $action = post('action');
    $id = (int)post('id', 0);
    if ($action === 'samples') {
        $n = seed_samples($sid, $shop['industry']);
        flash($n ? "Đã thêm $n mục mẫu." : 'Các mục mẫu đã có sẵn.');
        redirect(url('products'));
    }
    // ---- Nhóm do chủ tiệm tự tạo ----
    $gid = (int)post('gid', 0);
    $grp = $gid ? q('SELECT * FROM product_groups WHERE id = ? AND shop_id = ?', [$gid, $sid])->fetch() : null;
    if ($action === 'group_add') {
        $names = array_filter(array_map('trim', explode(',', (string)post('gname'))));
        if (!$names) {
            flash('Nhập tên nhóm.', 'err', 'gname');
            redirect(url('products', ['groups' => 1]) . '#groups');
        }
        foreach ($names as $gn) {
            group_ensure($sid, $gn);
        }
        log_activity('product', 'Thêm nhóm "' . implode('", "', $names) . '"');
        flash(count($names) > 1 ? 'Đã thêm ' . count($names) . ' nhóm.' : 'Đã thêm nhóm "' . reset($names) . '".');
        redirect(url('products', ['groups' => 1]) . '#groups');
    }
    if ($action === 'group_rename' && $grp) {
        $new = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)post('gname'))), 0, 60);
        if ($new === '') {
            flash('Tên nhóm không được để trống.', 'err');
            redirect(url('products', ['groups' => 1]) . '#groups');
        }
        if ($new !== $grp['name']) {
            $dup = q('SELECT id FROM product_groups WHERE shop_id = ? AND name = ? AND id <> ?', [$sid, $new, $gid])->fetchColumn();
            if ($dup) {
                q('DELETE FROM product_groups WHERE id = ?', [$gid]); // trùng tên nhóm khác -> gộp vào nhóm đó
            } else {
                q('UPDATE product_groups SET name = ? WHERE id = ?', [$new, $gid]);
            }
            q('UPDATE products SET category = ? WHERE shop_id = ? AND category = ?', [$new, $sid, $grp['name']]);
            log_activity('product', 'Đổi tên nhóm "' . $grp['name'] . '" thành "' . $new . '"');
            flash($dup ? 'Đã gộp nhóm "' . $grp['name'] . '" vào "' . $new . '".' : 'Đã đổi tên nhóm.');
        }
        redirect(url('products', ['groups' => 1]) . '#groups');
    }
    if (($action === 'group_up' || $action === 'group_down') && $grp) {
        $ids = array_column(shop_groups($sid), 'id');
        $i = array_search($gid, $ids);
        $j = $action === 'group_up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        foreach ($ids as $k => $x) {
            q('UPDATE product_groups SET sort_order = ? WHERE id = ?', [$k + 1, $x]);
        }
        redirect(url('products', ['groups' => 1]) . '#groups');
    }
    if ($action === 'group_del' && $grp) {
        q('UPDATE products SET category = \'\' WHERE shop_id = ? AND category = ?', [$sid, $grp['name']]);
        q('DELETE FROM product_groups WHERE id = ?', [$gid]);
        log_activity('product', 'Xóa nhóm "' . $grp['name'] . '"');
        flash('Đã xóa nhóm "' . $grp['name'] . '". Các mục trong nhóm vẫn còn, chỉ chuyển sang "Chưa có nhóm".');
        redirect(url('products', ['groups' => 1]) . '#groups');
    }
    if ($action === 'autoimg') {
        $n = 0;
        foreach (q("SELECT id, name FROM products WHERE shop_id = ? AND (image IS NULL OR image = '')", [$sid])->fetchAll() as $p) {
            if ($img = guess_preset($p['name'], $shop['industry'])) {
                q('UPDATE products SET image = ? WHERE id = ?', [$img, $p['id']]);
                $n++;
            }
        }
        flash($n ? "Đã gắn ảnh có sẵn cho $n mục. Mục nào chưa đúng, bấm Sửa để đổi." : 'Không tìm được ảnh phù hợp cho các mục chưa có ảnh. Bấm Sửa để chọn tay.');
        redirect(url('products'));
    }
    if ($action === 'delete' && $id) {
        q('UPDATE products SET active = 0 WHERE id = ? AND shop_id = ?', [$id, $sid]);
        $pn = q('SELECT name FROM products WHERE id = ? AND shop_id = ?', [$id, $sid])->fetchColumn();
        log_activity('product', 'Ẩn "' . $pn . '"');
        flash('Đã ẩn mục.');
        redirect(url('products'));
    }
    if ($action === 'recipe_add' && $id) {
        $mid = (int)post('material_id');
        $rq = qty_parse(post('qty'));
        $ok = q('SELECT 1 FROM products WHERE id = ? AND shop_id = ? AND is_material = 0', [$id, $sid])->fetch()
            && q('SELECT 1 FROM products WHERE id = ? AND shop_id = ? AND is_material = 1', [$mid, $sid])->fetch();
        if ($ok && $rq > 0) {
            q('INSERT INTO recipes (shop_id, product_id, material_id, qty) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)', [$sid, $id, $mid, $rq]);
            flash('Đã lưu định lượng.');
        } else {
            flash('Chọn ' . mb_strtolower(material_word()) . ' và nhập số lượng lớn hơn 0.', 'err', $mid ? 'qty' : 'material_id');
        }
        redirect(url('products', ['edit' => $id]) . '#recipe');
    }
    if ($action === 'recipe_del' && $id) {
        q('DELETE FROM recipes WHERE id = ? AND shop_id = ? AND product_id = ?', [(int)post('rid'), $sid, $id]);
        redirect(url('products', ['edit' => $id]) . '#recipe');
    }
    if ($action === 'restore' && $id) {
        q('UPDATE products SET active = 1 WHERE id = ? AND shop_id = ?', [$id, $sid]);
        flash('Đã hiện lại mục.');
        redirect(url('products'));
    }

    $name = post('name');
    $price = (int)preg_replace('/\D/', '', (string)post('price'));
    $dur = feature('booking') ? max(0, min(600, (int)post('duration_min', 0))) : 0;
    $cat = post('category') === '_new' ? post('category_new') : post('category');
    $cat = group_ensure($sid, (string)$cat);
    $desc = mb_substr(post('description'), 0, 250);
    $isMaterial = post('kind') === 'material' ? 1 : 0;
    $isService = !$isMaterial && feature('booking') && post('is_service') === '1' ? 1 : 0;
    $old = $id ? q('SELECT * FROM products WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch() : null;
    $barcode = preg_replace('/[^0-9A-Za-z\-.]/', '', (string)post('barcode'));
    $barcode = $barcode !== '' ? substr($barcode, 0, 50) : null;
    $unit = mb_substr(post('unit'), 0, 20) ?: null;
    $cost = (int)preg_replace('/\D/', '', (string)post('cost'));
    $track = $isMaterial || post('track_stock') === '1' ? 1 : 0;
    $minStock = max(0, qty_parse(post('min_stock')));
    $pkgOn = feature('packages') && !$isMaterial && post('is_pkg') === '1';
    $pkgSes = $pkgOn ? max(0, min(999, (int)post('pkg_sessions'))) : 0;
    $pkgDays = $pkgOn ? max(0, min(3650, (int)post('pkg_days'))) : 0;
    $pkgSvc = $pkgOn && $pkgSes > 0 && (int)post('pkg_service_id') ? (int)post('pkg_service_id') : null;
    if ($pkgOn && !$pkgSes && !$pkgDays) {
        flash('Gói cần có số buổi hoặc số ngày hiệu lực.', 'err', ['pkg_sessions', 'pkg_days']);
        redirect(url('products', $id ? ['edit' => $id] : []));
    }
    if ($pkgOn) {
        $isService = 0;
    }
    if ($barcode && q('SELECT 1 FROM products WHERE shop_id = ? AND barcode = ? AND id <> ?', [$sid, $barcode, $id])->fetch()) {
        flash('Mã vạch ' . $barcode . ' đã gắn cho mục khác.', 'err', 'barcode');
        redirect(url('products', $id ? ['edit' => $id] : []));
    }
    if ($name === '') {
        flash('Vui lòng nhập tên.', 'err', 'name');
        redirect(url('products', $id ? ['edit' => $id] : []));
    }
    if (!$old && $count >= $limit) {
        flash(upgrade_note($limit . ' dịch vụ/món'), 'err');
        redirect(url('products'));
    }

    // Ảnh: tải lên > chọn ảnh có sẵn > xóa ảnh > giữ nguyên
    $image = $old['image'] ?? null;
    [$uploaded, $err] = save_upload($_FILES['photo'] ?? [], $sid);
    if ($err) {
        flash($err . ' Các thông tin khác vẫn giữ nguyên, chỉ cần chọn lại ảnh.', 'err', 'photo');
        redirect(url('products', $id ? ['edit' => $id] : []));
    }
    $choice = post('preset');
    if ($uploaded) {
        $image = $uploaded;
    } elseif ($choice === '_none') {
        $image = null;
    } elseif ($choice === '_auto') {
        $image = $image ?: guess_preset($name, $shop['industry']);
    } elseif (isset(PRESETS[$choice])) {
        $image = 'preset:' . $choice;
    }
    if ($old && $old['image'] !== $image) {
        delete_upload($old['image']);
    }

    if ($old) {
        q('UPDATE products SET name=?, price=?, duration_min=?, category=?, is_service=?, image=?, description=?, barcode=?, unit=?, cost=?, track_stock=?, min_stock=?, is_material=?, pkg_sessions=?, pkg_days=?, pkg_service_id=? WHERE id=? AND shop_id=?',
            [$name, $price, $dur, $cat ?: null, $isService, $image, $desc ?: null, $barcode, $unit, $cost, $track, $minStock, $isMaterial, $pkgSes, $pkgDays, $pkgSvc, $id, $sid]);
        if ((int)$old['cost'] !== $cost) {
            log_activity('price', 'Giá vốn "' . $name . '": ' . money($old['cost']) . ' → ' . money($cost));
        }
        if ((int)$old['price'] !== $price) {
            log_activity('price', '"' . $name . '": ' . money($old['price']) . ' → ' . money($price));
        }
        $savedId = $id;
        flash('Đã cập nhật "' . $name . '".');
    } else {
        q('INSERT INTO products (shop_id, name, price, duration_min, category, is_service, image, description, barcode, unit, cost, track_stock, min_stock, is_material, pkg_sessions, pkg_days, pkg_service_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$sid, $name, $price, $dur, $cat ?: null, $isService, $image, $desc ?: null, $barcode, $unit, $cost, $track, $minStock, $isMaterial, $pkgSes, $pkgDays, $pkgSvc]);
        $newId = (int)db()->lastInsertId();
        $savedId = $newId;
        $opening = qty_parse(post('opening_stock'));
        if ($track && $opening > 0) {
            stock_move($sid, $newId, 'adjust', $opening, $cost, null, null, 'Tồn đầu kỳ');
        }
        log_activity('product', 'Thêm "' . $name . '" giá ' . money($price));
        flash('Đã thêm "' . $name . '".');
    }
    if (has_kitchen() && !$isMaterial) {
        // Ăn uống: size / topping / ghi chú nhanh + nơi làm món
        $opts = ['size' => opt_parse(post('opt_size')), 'extra' => opt_parse(post('opt_extra')), 'note' => opt_parse(post('opt_note'), false)];
        $st = array_key_exists(post('station'), STATIONS) ? post('station') : 'kitchen';
        q('UPDATE products SET options = ?, station = ? WHERE id = ? AND shop_id = ?',
            [$opts['size'] || $opts['extra'] || $opts['note'] ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null, $st, $savedId, $sid]);
    }
    redirect(url('products'));
}

$edit = null;
if (!empty($_GET['edit'])) {
    $edit = q('SELECT * FROM products WHERE id = ? AND shop_id = ?', [(int)$_GET['edit'], $sid])->fetch() ?: null;
}
$all = q('SELECT * FROM products p WHERE shop_id = ? ORDER BY active DESC, ' . GROUP_ORDER_SQL, [$sid])->fetchAll();
$rows = array_values(array_filter($all, fn($r) => !$r['is_material']));
$materials = array_values(array_filter($all, fn($r) => $r['is_material']));
$recipe = $edit && !$edit['is_material'] ? q('SELECT r.id, r.qty, m.name, m.unit, m.cost FROM recipes r JOIN products m ON m.id = r.material_id WHERE r.product_id = ? AND r.shop_id = ? ORDER BY m.name', [$edit['id'], $sid])->fetchAll() : [];
$mWord = material_word();
$newMaterial = !$edit && ($_GET['kind'] ?? '') === 'material';
$isMat = $edit ? (bool)$edit['is_material'] : $newMaterial;
$noImg = count(array_filter($rows, fn($r) => !$r['image']));
$ind = industry();
$isSalon = $ind['booking'];
$sample = $ind['samples'][0] ?? ['Áo thun', '', 100000, 0];
$title = $ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'];
$myGroups = INDUSTRY_PRESET_GROUPS[industry_key($shop['industry'])] ?? array_keys(PRESET_GROUPS);
$groups = shop_groups($sid);
$groupNames = array_column($groups, 'name');
$curCat = (string)($edit['category'] ?? '');
if ($curCat !== '' && !in_array($curCat, $groupNames, true)) {
    $groupNames[] = $curCat; // dữ liệu cũ chưa có trong danh sách nhóm
}
$suggest = array_values(array_filter($ind['categories'], fn($c) => !in_array($c, $groupNames, true)));
$curImg = product_img($edit['image'] ?? null);
$curPreset = str_starts_with((string)($edit['image'] ?? ''), 'preset:') ? substr($edit['image'], 7) : '';

layout_start($title);
?>
<h1><?= h($title) ?> <small class="muted"><?= $count ?>/<?= $limit >= 100000 ? '∞' : $limit ?></small></h1>
<?php if ($isOwner): ?>
<details class="card" <?= $edit || !$rows || $newMaterial ? 'open' : '' ?>><summary><?= $edit ? 'Sửa "' . h($edit['name']) . '"' : ($newMaterial ? '+ Thêm ' . h(mb_strtolower($mWord)) : '+ Thêm ' . h(mb_strtolower($ind['item']))) ?></summary>
<form method="post" enctype="multipart/form-data" class="grid" id="pform">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <label>Loại
    <select name="kind" id="kind">
      <option value="sell"><?= h($ind['item']) ?> (bán cho khách)</option>
      <option value="material" <?= $isMat ? 'selected' : '' ?>><?= h($mWord) ?> (dùng nội bộ, không bán)</option>
    </select>
  </label>
  <label>Tên<input name="name" required value="<?= h($edit['name'] ?? '') ?>" placeholder="VD: <?= h($sample[0]) ?>"></label>
  <label class="sellonly">Giá bán (đ)<input name="price" inputmode="numeric" value="<?= h($edit['price'] ?? '') ?>" placeholder="100000"></label>
  <label>Giá vốn / giá nhập (đ)<input name="cost" inputmode="numeric" value="<?= h($edit['cost'] ?? '') ?>" placeholder="Để tính lãi"></label>
  <label>Đơn vị tính<input name="unit" value="<?= h($edit['unit'] ?? '') ?>" list="units" placeholder="VD: cái, hộp, kg, chai"></label>
  <datalist id="units"><?php foreach (['cái', 'hộp', 'chai', 'gói', 'thùng', 'kg', 'g', 'lít', 'ml', 'vỉ', 'viên', 'tuýp', 'bó', 'bộ', 'đôi'] as $un): ?><option value="<?= $un ?>"><?php endforeach; ?></datalist>
  <label>Mã vạch<span class="inrow"><input name="barcode" id="barcode" value="<?= h($edit['barcode'] ?? '') ?>" inputmode="numeric" placeholder="Quét hoặc gõ mã"><button type="button" class="btn alt small" id="scanbc">📷</button></span></label>
  <label class="check sellonly"><input type="checkbox" name="track_stock" value="1" <?= ($edit ? $edit['track_stock'] : stock_default_on()) ? 'checked' : '' ?>> Theo dõi tồn kho (tự trừ khi bán)</label>
  <label>Báo sắp hết khi còn<input name="min_stock" inputmode="decimal" value="<?= $edit ? h(qty_fmt($edit['min_stock'])) : '' ?>" placeholder="VD: 5"></label>
  <?php if (!$edit): ?><label>Tồn kho hiện có<input name="opening_stock" inputmode="decimal" placeholder="VD: 20"></label>
  <?php else: ?><div class="label-like">Tồn kho: <b><?= qty_fmt($edit['stock']) ?> <?= h((string)$edit['unit']) ?></b> · <a href="<?= url('stock', ['tab' => 'in', 'pid' => $edit['id']]) ?>">Nhập hàng</a> · <a href="<?= url('stock', ['tab' => 'check', 'pid' => $edit['id']]) ?>">Kiểm kho</a></div><?php endif; ?>
  <label>Nhóm
    <select name="category" id="catsel">
      <option value="">Chưa có nhóm</option>
      <?php foreach ($groupNames as $gn): ?><option value="<?= h($gn) ?>" <?= $curCat === $gn ? 'selected' : '' ?>><?= h($gn) ?></option><?php endforeach; ?>
      <option value="_new" <?= !$groupNames && !$edit ? 'selected' : '' ?>>+ Tạo nhóm mới...</option>
    </select>
    <input name="category_new" id="catnew" maxlength="60" placeholder="Tên nhóm mới, VD: <?= h($ind['categories'][0] ?? 'Đồ uống') ?>"<?= !$groupNames && !$edit ? '' : ' hidden' ?>>
  </label>
  <?php if ($isSalon): ?>
  <label class="sellonly">Thời gian (phút)<input name="duration_min" type="number" min="0" value="<?= h($edit['duration_min'] ?? 30) ?>"></label>
  <label class="sellonly">Cách bán
    <select name="is_service">
      <option value="1" <?= ($edit['is_service'] ?? 1) ? 'selected' : '' ?>>Dịch vụ (cho phép đặt lịch)</option>
      <option value="0" <?= !($edit['is_service'] ?? 1) ? 'selected' : '' ?>>Sản phẩm bán kèm</option>
    </select>
  </label>
  <?php endif; ?>
  <?php if (feature('packages')): $isPkg = $edit ? is_package($edit) : !empty($_GET['pkg']); ?>
  <div class="wide sellonly pkgbox">
    <label class="check"><input type="checkbox" name="is_pkg" value="1" id="ispkg" <?= $isPkg ? 'checked' : '' ?>> Đây là <?= h(mb_strtolower(pkg_word())) ?> (bán 1 lần, khách dùng nhiều buổi hoặc trong một thời hạn)</label>
    <div class="grid" id="pkgfields"<?= $isPkg ? '' : ' hidden' ?>>
      <label>Số buổi<input name="pkg_sessions" type="number" min="0" value="<?= (int)($edit['pkg_sessions'] ?? 10) ?>"><small class="muted">0 = không giới hạn (thẻ tháng)</small></label>
      <label>Hiệu lực (ngày)<input name="pkg_days" type="number" min="0" value="<?= (int)($edit['pkg_days'] ?? 180) ?>"><small class="muted">0 = không hết hạn. 30 = 1 tháng</small></label>
      <label>Mỗi buổi dùng cho<select name="pkg_service_id"><option value="">Dịch vụ bất kỳ</option>
        <?php foreach ($rows as $sv) if ($sv['is_service'] && $sv['active'] && !is_package($sv)): ?><option value="<?= $sv['id'] ?>" <?= (int)($edit['pkg_service_id'] ?? 0) === (int)$sv['id'] ? 'selected' : '' ?>><?= h($sv['name']) ?></option><?php endif; ?>
      </select></label>
    </div>
  </div>
  <?php endif; ?>
  <?php if (has_kitchen()): $po = $edit ? product_options($edit) : ['size' => [], 'extra' => [], 'note' => []]; ?>
  <div class="wide sellonly optedit">
    <b>Size, topping, ghi chú</b> <small class="muted">(cách nhau bằng dấu phẩy; giá cộng thêm ghi sau dấu +, VD: <i>L +7000</i>)</small>
    <div class="grid2">
      <label>Size (khách chọn 1)<input name="opt_size" value="<?= h(opt_text($po['size'])) ?>" placeholder="VD: M, L +7000"></label>
      <label>Thêm / topping (chọn nhiều)<input name="opt_extra" value="<?= h(opt_text($po['extra'])) ?>" placeholder="VD: Trân châu +5000, Thêm trứng +6000"></label>
      <label>Ghi chú nhanh (không tính tiền)<input name="opt_note" value="<?= h(opt_text($po['note'])) ?>" placeholder="VD: Ít đá, Ít đường, Không hành"></label>
      <label>Làm ở<select name="station"><?php foreach (STATIONS as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['station'] ?? ($ind['station_default'] ?? 'kitchen')) === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
    </div>
  </div>
  <?php endif; ?>
  <label class="wide sellonly">Mô tả ngắn (khách thấy khi quét QR, đặt lịch)<input name="description" maxlength="250" value="<?= h($edit['description'] ?? '') ?>" placeholder="<?= h($ind['hint']) ?>"></label>

  <div class="wide imgpick">
    <div class="label">Ảnh minh họa</div>
    <div class="imgrow">
      <div class="preview" id="preview"><?= $curImg ? '<img src="' . h($curImg) . '" alt="">' : '<span>Chưa có ảnh</span>' ?></div>
      <div>
        <label class="btn alt small filebtn">Tải ảnh từ máy / điện thoại
          <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp" hidden></label>
        <p class="muted">JPG, PNG hoặc WebP, tối đa <?= IMG_MAX_BYTES / 1024 / 1024 ?> MB. Ảnh tự thu nhỏ còn <?= IMG_MAX_SIDE ?>px.</p>
        <p class="muted">Hoặc chọn một ảnh có sẵn bên dưới.</p>
      </div>
    </div>
    <input type="hidden" name="preset" id="preset" value="<?= $edit ? '' : '_auto' ?>">
    <div class="presettabs">
      <?php foreach (PRESET_GROUPS as $g => $gl): ?>
        <button type="button" class="ptab <?= $g === $myGroups[0] ? 'on' : '' ?>" data-g="<?= $g ?>"><?= h($gl) ?></button>
      <?php endforeach; ?>
      <?php if ($curImg): ?><button type="button" class="ptab danger-text" id="noimg">Bỏ ảnh</button><?php endif; ?>
    </div>
    <div class="presets">
      <?php foreach (PRESETS as $k => $label): $g = explode('-', $k)[0]; ?>
        <button type="button" class="pre <?= $curPreset === $k ? 'on' : '' ?>" data-k="<?= $k ?>" data-g="<?= $g ?>" title="<?= h($label) ?>" <?= $g === $myGroups[0] ? '' : 'hidden' ?>>
          <img src="assets/presets/<?= $k ?>.jpg?v=<?= APP_VERSION ?>" alt="" loading="lazy"><span><?= h($label) ?></span></button>
      <?php endforeach; ?>
    </div>
    <?php if (!$edit): ?><p class="muted">Không chọn ảnh: hệ thống tự gắn ảnh có sẵn hợp với tên (nếu tìm được).</p><?php endif; ?>
  </div>
  <div class="wide"><button class="btn"><?= $edit ? 'Lưu' : 'Thêm' ?></button> <?php if ($edit): ?><a href="<?= url('products') ?>">Hủy</a><?php endif; ?></div>
</form>
<?php if ($edit && !$edit['is_material']): ?>
<div class="recipe" id="recipe">
  <h3>Định lượng <?= h(mb_strtolower($mWord)) ?> <small class="muted">(không bắt buộc)</small></h3>
  <p class="muted">Mỗi lần bán 1 "<?= h($edit['name']) ?>", kho tự trừ các <?= h(mb_strtolower($mWord)) ?> dưới đây và tính giá vốn.</p>
  <?php if ($recipe): ?>
  <table class="tbl"><tr><th><?= h($mWord) ?></th><th class="r">Số lượng</th><th class="r">Giá vốn</th><th></th></tr>
    <?php $rc = 0; foreach ($recipe as $r): $rc += (float)$r['qty'] * (int)$r['cost']; ?>
    <tr><td><?= h($r['name']) ?></td><td class="r"><?= qty_fmt($r['qty']) ?> <?= h((string)$r['unit']) ?></td><td class="r"><?= money(round((float)$r['qty'] * (int)$r['cost'])) ?></td>
      <td class="r"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><input type="hidden" name="rid" value="<?= $r['id'] ?>"><button class="link" name="action" value="recipe_del">Xóa</button></form></td></tr>
    <?php endforeach; ?>
    <tr><td colspan="2"><b>Giá vốn 1 phần</b></td><td class="r"><b><?= money(round($rc)) ?></b></td><td></td></tr>
  </table>
  <?php endif; ?>
  <?php if ($materials): ?>
  <form method="post" class="addline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><input type="hidden" name="action" value="recipe_add">
    <select name="material_id"><?php foreach ($materials as $m) if ($m['active']): ?><option value="<?= $m['id'] ?>"><?= h($m['name']) ?><?= $m['unit'] ? ' (' . h($m['unit']) . ')' : '' ?></option><?php endif; ?></select>
    <input name="qty" inputmode="decimal" placeholder="Số lượng" class="mini" required>
    <button class="btn small">+ Thêm</button></form>
  <?php else: ?>
  <p class="muted">Chưa có <?= h(mb_strtolower($mWord)) ?> nào. <a href="<?= url('products', ['kind' => 'material']) ?>">Thêm <?= h(mb_strtolower($mWord)) ?></a> (VD: thịt bò, sữa, gel sơn...) rồi quay lại đây.</p>
  <?php endif; ?>
</div>
<?php endif; ?>
</details>
<script src="assets/scan.js?v=<?= APP_VERSION ?>"></script>
<script>
(function () {
  var kind = document.getElementById('kind');
  function toggleKind() { document.querySelectorAll('#pform .sellonly').forEach(function (el) { el.hidden = kind.value === 'material'; }); }
  kind.onchange = toggleKind; toggleKind();
  var ispkg = document.getElementById('ispkg');
  if (ispkg) ispkg.onchange = function () { document.getElementById('pkgfields').hidden = !ispkg.checked; };
  var catsel = document.getElementById('catsel'), catnew = document.getElementById('catnew');
  catsel.onchange = function () { catnew.hidden = catsel.value !== '_new'; if (!catnew.hidden) catnew.focus(); };
  document.getElementById('scanbc').onclick = function () { qlqScan(function (c) { document.getElementById('barcode').value = c; }); };
  document.getElementById('barcode').addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
})();
(function () {
  var preview = document.getElementById('preview'), preset = document.getElementById('preset'), photo = document.getElementById('photo');
  var MAX = <?= IMG_MAX_BYTES ?>;
  document.querySelectorAll('.ptab[data-g]').forEach(function (t) {
    t.onclick = function () {
      document.querySelectorAll('.ptab').forEach(function (x) { x.classList.remove('on'); }); t.classList.add('on');
      document.querySelectorAll('.pre').forEach(function (p) { p.hidden = p.dataset.g !== t.dataset.g; });
    };
  });
  document.querySelectorAll('.pre').forEach(function (p) {
    p.onclick = function () {
      document.querySelectorAll('.pre').forEach(function (x) { x.classList.remove('on'); }); p.classList.add('on');
      preset.value = p.dataset.k; photo.value = '';
      preview.innerHTML = '<img src="assets/presets/' + p.dataset.k + '.jpg?v=<?= APP_VERSION ?>" alt="">';
    };
  });
  var no = document.getElementById('noimg');
  if (no) no.onclick = function () { preset.value = '_none'; photo.value = ''; preview.innerHTML = '<span>Chưa có ảnh</span>'; };
  photo.onchange = function () {
    var f = photo.files[0]; if (!f) return;
    if (f.size > MAX) { alert('Ảnh quá lớn (' + (f.size / 1048576).toFixed(1) + ' MB). Tối đa ' + (MAX / 1048576) + ' MB. Hãy chọn ảnh nhỏ hơn hoặc chụp lại.'); photo.value = ''; return; }
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { alert('Chỉ nhận ảnh JPG, PNG hoặc WebP.'); photo.value = ''; return; }
    preset.value = '';
    document.querySelectorAll('.pre').forEach(function (x) { x.classList.remove('on'); });
    var r = new FileReader(); r.onload = function (e) { preview.innerHTML = '<img src="' + e.target.result + '" alt="">'; }; r.readAsDataURL(f);
  };
})();
</script>
<div class="actions">
<?php if ($ind['samples'] && $count < $limit): ?>
<form method="post" class="inline"><?= csrf_field() ?><button class="btn small alt" name="action" value="samples">+ Thêm <?= h(mb_strtolower($ind['item'])) ?> mẫu ngành <?= h($ind['name']) ?></button></form>
<?php endif; ?>
<?php if ($noImg): ?>
<form method="post" class="inline"><?= csrf_field() ?><button class="btn small alt" name="action" value="autoimg">🖼️ Tự gắn ảnh có sẵn cho <?= $noImg ?> mục chưa có ảnh</button></form>
<?php endif; ?>
</div>
<details class="card groups" id="groups" <?= !$groups || isset($_GET['groups']) ? 'open' : '' ?>><summary>Nhóm <?= h(mb_strtolower($ind['item'])) ?> <small class="muted">(<?= count($groups) ?> nhóm · tự đặt tên, sắp thứ tự)</small></summary>
  <p class="muted">Nhóm giúp khách và nhân viên tìm <?= h(mb_strtolower($ind['item'])) ?> nhanh hơn. Thứ tự nhóm ở đây cũng là thứ tự hiện trên <?= $ind['group'] === 'food' ? 'thực đơn QR, ' : '' ?>màn hình bán hàng<?= $isSalon ? ' và trang đặt lịch' : '' ?>.</p>
  <?php if ($groups): ?>
  <div class="glist">
    <?php foreach ($groups as $gi => $g): ?>
    <div class="grow">
      <form method="post" class="grename"><?= csrf_field() ?><input type="hidden" name="gid" value="<?= $g['id'] ?>"><input name="gname" value="<?= h($g['name']) ?>" maxlength="60" required aria-label="Tên nhóm"><button class="btn small alt" name="action" value="group_rename">Lưu tên</button></form>
      <span class="gn muted"><?= (int)$g['n'] ?> mục</span>
      <form method="post" class="inline gmove"><?= csrf_field() ?><input type="hidden" name="gid" value="<?= $g['id'] ?>">
        <button class="btn small alt" name="action" value="group_up" title="Lên trên" aria-label="Lên trên" <?= $gi === 0 ? 'disabled' : '' ?>>↑</button>
        <button class="btn small alt" name="action" value="group_down" title="Xuống dưới" aria-label="Xuống dưới" <?= $gi === count($groups) - 1 ? 'disabled' : '' ?>>↓</button></form>
      <form method="post" class="inline" onsubmit="return confirm('Xóa nhóm &quot;<?= h(addslashes($g['name'])) ?>&quot;?<?= $g['n'] ? '\n' . (int)$g['n'] . ' mục trong nhóm vẫn giữ nguyên, chỉ chuyển sang Chưa có nhóm.' : '' ?>')"><?= csrf_field() ?><input type="hidden" name="gid" value="<?= $g['id'] ?>"><button class="link danger-text" name="action" value="group_del">Xóa</button></form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <p>Tiệm chưa có nhóm nào. Tạo nhóm đầu tiên bên dưới.</p>
  <?php endif; ?>
  <form method="post" class="addline"><?= csrf_field() ?><input type="hidden" name="action" value="group_add">
    <input name="gname" id="gname" maxlength="200" placeholder="Tên nhóm mới, VD: <?= h($ind['categories'][0] ?? 'Đồ uống') ?>" required>
    <button class="btn small">+ Thêm nhóm</button></form>
  <?php if ($suggest): ?>
  <div class="gsuggest"><small class="muted">Gợi ý (bấm để thêm nhanh, không bắt buộc):</small>
    <div class="chips"><?php foreach ($suggest as $sg): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="group_add"><button class="chip" name="gname" value="<?= h($sg) ?>">+ <?= h($sg) ?></button></form><?php endforeach; ?></div>
  </div>
  <?php endif; ?>
</details>
<?php endif; ?>

<table class="tbl">
  <tr><th></th><th>Tên</th><th>Nhóm</th><th class="r">Giá</th><th class="r">Tồn kho</th><?php if ($isSalon): ?><th>Phút</th><?php endif; ?><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['active'] ? '' : 'off' ?>">
    <td class="imgcell"><?= product_thumb($r) ?></td>
    <td><?= h($r['name']) ?><?= $isSalon && $r['is_service'] ? ' <span class="tag">đặt lịch</span>' : '' ?><?= is_package($r) ? ' <span class="tag pkg">' . h(pkg_desc($r)) . '</span>' : '' ?><?= has_kitchen() && !$r['is_material'] ? ' <span class="tag' . ($r['station'] === 'none' ? ' pending' : '') . '">' . ($r['station'] === 'bar' ? '🥤 Pha chế' : ($r['station'] === 'none' ? 'Lấy sẵn' : '🍳 Bếp')) . '</span>' : '' ?><?php if ($r['description']): ?><br><small class="muted"><?= h($r['description']) ?></small><?php endif; ?></td>
    <td><?= h($r['category']) ?></td>
    <td class="r"><?= money($r['price']) ?></td>
    <td class="r"><?= stock_cell($r) ?></td>
    <?php if ($isSalon): ?><td><?= $r['duration_min'] ?: '' ?></td><?php endif; ?>
    <td class="r">
      <?php if ($isOwner): ?>
        <a href="<?= url('products', ['edit' => $r['id']]) ?>">Sửa</a>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
          <button class="link" name="action" value="<?= $r['active'] ? 'delete' : 'restore' ?>"><?= $r['active'] ? 'Ẩn' : 'Hiện' ?></button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<h2><?= h($mWord) ?> <small class="muted">dùng nội bộ, không hiện khi bán</small></h2>
<?php if (!$materials): ?>
<p class="muted">Chưa có. <?= h($mWord) ?> là thứ tiệm mua về để dùng (VD: <?= $ind['group'] === 'food' ? 'thịt bò, bánh phở, sữa, cà phê hạt' : ($ind['group'] === 'beauty' ? 'gel sơn, thuốc nhuộm, tinh dầu, khăn' : 'bao bì, giấy gói, phụ kiện') ?>). Gắn định lượng vào <?= h(mb_strtolower($ind['item'])) ?> để kho tự trừ khi bán.
<?php if ($isOwner): ?><a href="<?= url('products', ['kind' => 'material']) ?>">+ Thêm <?= h(mb_strtolower($mWord)) ?></a><?php endif; ?></p>
<?php else: ?>
<?php if ($isOwner): ?><p><a href="<?= url('products', ['kind' => 'material']) ?>">+ Thêm <?= h(mb_strtolower($mWord)) ?></a></p><?php endif; ?>
<table class="tbl">
  <tr><th>Tên</th><th>Nhóm</th><th class="r">Giá vốn</th><th class="r">Tồn kho</th><th></th></tr>
  <?php foreach ($materials as $r): ?>
  <tr class="<?= $r['active'] ? '' : 'off' ?>">
    <td><?= h($r['name']) ?></td><td><?= h($r['category']) ?></td>
    <td class="r"><?= $isOwner ? money($r['cost']) . ($r['unit'] ? '/' . h($r['unit']) : '') : '' ?></td>
    <td class="r"><?= stock_cell($r) ?></td>
    <td class="r"><?php if ($isOwner): ?><a href="<?= url('products', ['edit' => $r['id']]) ?>">Sửa</a>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <button class="link" name="action" value="<?= $r['active'] ? 'delete' : 'restore' ?>"><?= $r['active'] ? 'Ẩn' : 'Hiện' ?></button></form><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php layout_end();
