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
    if ($action === 'restore' && $id) {
        q('UPDATE products SET active = 1 WHERE id = ? AND shop_id = ?', [$id, $sid]);
        flash('Đã hiện lại mục.');
        redirect(url('products'));
    }

    $name = post('name');
    $price = (int)preg_replace('/\D/', '', (string)post('price'));
    $dur = feature('booking') ? max(0, min(600, (int)post('duration_min', 0))) : 0;
    $cat = post('category');
    $desc = mb_substr(post('description'), 0, 250);
    $isService = feature('booking') && post('is_service') === '1' ? 1 : 0;
    $old = $id ? q('SELECT * FROM products WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch() : null;
    if ($name === '') {
        flash('Vui lòng nhập tên.', 'err');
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
        flash($err, 'err');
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
        q('UPDATE products SET name=?, price=?, duration_min=?, category=?, is_service=?, image=?, description=? WHERE id=? AND shop_id=?',
            [$name, $price, $dur, $cat ?: null, $isService, $image, $desc ?: null, $id, $sid]);
        if ((int)$old['price'] !== $price) {
            log_activity('price', '"' . $name . '": ' . money($old['price']) . ' → ' . money($price));
        }
        flash('Đã cập nhật "' . $name . '".');
    } else {
        q('INSERT INTO products (shop_id, name, price, duration_min, category, is_service, image, description) VALUES (?,?,?,?,?,?,?,?)',
            [$sid, $name, $price, $dur, $cat ?: null, $isService, $image, $desc ?: null]);
        log_activity('product', 'Thêm "' . $name . '" giá ' . money($price));
        flash('Đã thêm "' . $name . '".');
    }
    redirect(url('products'));
}

$edit = null;
if (!empty($_GET['edit'])) {
    $edit = q('SELECT * FROM products WHERE id = ? AND shop_id = ?', [(int)$_GET['edit'], $sid])->fetch() ?: null;
}
$rows = q('SELECT * FROM products WHERE shop_id = ? ORDER BY active DESC, category, name', [$sid])->fetchAll();
$noImg = count(array_filter($rows, fn($r) => !$r['image']));
$ind = industry();
$isSalon = $ind['booking'];
$sample = $ind['samples'][0] ?? ['Áo thun', '', 100000, 0];
$title = $ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'];
$myGroups = INDUSTRY_PRESET_GROUPS[industry_key($shop['industry'])] ?? array_keys(PRESET_GROUPS);
$curImg = product_img($edit['image'] ?? null);
$curPreset = str_starts_with((string)($edit['image'] ?? ''), 'preset:') ? substr($edit['image'], 7) : '';

layout_start($title);
?>
<h1><?= h($title) ?> <small class="muted"><?= $count ?>/<?= $limit >= 100000 ? '∞' : $limit ?></small></h1>
<?php if ($isOwner): ?>
<details class="card" <?= $edit || !$rows ? 'open' : '' ?>><summary><?= $edit ? 'Sửa "' . h($edit['name']) . '"' : '+ Thêm ' . h(mb_strtolower($ind['item'])) ?></summary>
<form method="post" enctype="multipart/form-data" class="grid" id="pform">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <label>Tên<input name="name" required value="<?= h($edit['name'] ?? '') ?>" placeholder="VD: <?= h($sample[0]) ?>"></label>
  <label>Giá (đ)<input name="price" inputmode="numeric" value="<?= h($edit['price'] ?? '') ?>" placeholder="100000"></label>
  <label>Nhóm<input name="category" value="<?= h($edit['category'] ?? '') ?>" list="cats" placeholder="VD: <?= h($ind['categories'][0]) ?>"></label>
  <datalist id="cats"><?php foreach ($ind['categories'] as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
  <?php if ($isSalon): ?>
  <label>Thời gian (phút)<input name="duration_min" type="number" min="0" value="<?= h($edit['duration_min'] ?? 30) ?>"></label>
  <label>Loại
    <select name="is_service">
      <option value="1" <?= ($edit['is_service'] ?? 1) ? 'selected' : '' ?>>Dịch vụ (cho phép đặt lịch)</option>
      <option value="0" <?= !($edit['is_service'] ?? 1) ? 'selected' : '' ?>>Sản phẩm bán kèm</option>
    </select>
  </label>
  <?php endif; ?>
  <label class="wide">Mô tả ngắn (khách thấy khi quét QR, đặt lịch)<input name="description" maxlength="250" value="<?= h($edit['description'] ?? '') ?>" placeholder="<?= h($ind['hint']) ?>"></label>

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
          <img src="assets/presets/<?= $k ?>.jpg" alt="" loading="lazy"><span><?= h($label) ?></span></button>
      <?php endforeach; ?>
    </div>
    <?php if (!$edit): ?><p class="muted">Không chọn ảnh: hệ thống tự gắn ảnh có sẵn hợp với tên (nếu tìm được).</p><?php endif; ?>
  </div>
  <div class="wide"><button class="btn"><?= $edit ? 'Lưu' : 'Thêm' ?></button> <?php if ($edit): ?><a href="<?= url('products') ?>">Hủy</a><?php endif; ?></div>
</form>
</details>
<script>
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
      preview.innerHTML = '<img src="assets/presets/' + p.dataset.k + '.jpg" alt="">';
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
<?php endif; ?>

<table class="tbl">
  <tr><th></th><th>Tên</th><th>Nhóm</th><th class="r">Giá</th><?php if ($isSalon): ?><th>Phút</th><?php endif; ?><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['active'] ? '' : 'off' ?>">
    <td class="imgcell"><?= product_thumb($r) ?></td>
    <td><?= h($r['name']) ?><?= $isSalon && $r['is_service'] ? ' <span class="tag">đặt lịch</span>' : '' ?><?php if ($r['description']): ?><br><small class="muted"><?= h($r['description']) ?></small><?php endif; ?></td>
    <td><?= h($r['category']) ?></td>
    <td class="r"><?= money($r['price']) ?></td>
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
<?php layout_end();
