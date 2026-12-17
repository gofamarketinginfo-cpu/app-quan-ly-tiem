<?php
/** Gói liệu trình / thẻ hội viên: khách đã mua, trừ buổi, điểm danh, sắp hết hạn. */
$user = require_login();
$sid = sid();
$isOwner = $user['role'] === 'owner';

if (isset($_GET['json'])) {
    header('Content-Type: application/json');
    $phone = normalize_phone((string)($_GET['phone'] ?? ''));
    $c = $phone !== '' && feature('packages') ? q('SELECT id, name FROM customers WHERE shop_id = ? AND phone = ?', [$sid, $phone])->fetch() : null;
    $list = $c ? customer_packages($sid, (int)$c['id']) : [];
    $list = array_values(array_filter($list, fn($k) => $k['start_date'] <= date('Y-m-d')));
    echo json_encode(['name' => $c['name'] ?? '', 'word' => pkg_word(), 'packages' => array_map(fn($k) => [
        'id' => (int)$k['id'], 'name' => $k['name'], 'left' => pkg_left($k), 'service' => $k['service_name'],
        'sessions_total' => (int)$k['sessions_total'], 'sessions_used' => (int)$k['sessions_used'],
    ], $list)], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!feature('packages')) {
    redirect(url('dashboard'));
}
$word = pkg_word();
$ind = industry();
$phone = normalize_phone((string)($_GET['phone'] ?? $_POST['phone'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $k = q('SELECT k.*, c.phone cphone FROM customer_packages k JOIN customers c ON c.id = k.customer_id WHERE k.id = ? AND k.shop_id = ?', [(int)post('id'), $sid])->fetch();
    $back = url('packages', $phone ? ['phone' => $phone] : []);
    if (!$k) {
        redirect($back);
    }
    if ($a === 'use' || $a === 'checkin') {
        $qty = $a === 'checkin' ? 0 : 1;
        db()->beginTransaction();
        $err = package_use($sid, (int)$k['id'], $qty, null, $a === 'checkin' ? 'Điểm danh' : (post('note') ?: null));
        db()->commit();
        if ($err) {
            flash($err, 'err');
        } else {
            log_activity('package', ($qty ? 'Trừ 1 buổi' : 'Điểm danh') . ' "' . $k['name'] . '" của ' . $k['cphone']);
            $k2 = q('SELECT * FROM customer_packages WHERE id = ?', [$k['id']])->fetch();
            flash(($qty ? 'Đã trừ 1 buổi. ' : 'Đã điểm danh. ') . ucfirst(pkg_left($k2)) . '.');
        }
    } elseif ($a === 'extend' && $isOwner) {
        $days = max(1, min(3650, (int)post('days')));
        $base = $k['expires_on'] && $k['expires_on'] >= date('Y-m-d') ? $k['expires_on'] : date('Y-m-d');
        q('UPDATE customer_packages SET expires_on = ? WHERE id = ?', [date('Y-m-d', strtotime($base . ' +' . $days . ' day')), $k['id']]);
        log_activity('package', 'Gia hạn "' . $k['name'] . '" của ' . $k['cphone'] . ' thêm ' . $days . ' ngày');
        flash('Đã gia hạn thêm ' . $days . ' ngày.');
    } elseif ($a === 'cancel' && $isOwner) {
        q("UPDATE customer_packages SET status = 'cancelled', note = CONCAT_WS(' | ', note, ?) WHERE id = ?", ['Chủ tiệm hủy ' . date('d/m/Y'), $k['id']]);
        log_activity('package', 'Hủy "' . $k['name'] . '" của ' . $k['cphone']);
        flash('Đã hủy gói.');
    }
    redirect($back);
}

$customer = $phone !== '' ? q('SELECT * FROM customers WHERE shop_id = ? AND phone = ?', [$sid, $phone])->fetch() : null;
$mine = $customer ? customer_packages($sid, (int)$customer['id'], false) : [];
$tab = $_GET['tab'] ?? 'active';
$where = [
    'active' => "k.status = 'active' AND (k.expires_on IS NULL OR k.expires_on >= CURDATE()) AND (k.sessions_total = 0 OR k.sessions_used < k.sessions_total)",
    'ended' => "(k.status = 'cancelled' OR k.expires_on < CURDATE() OR (k.sessions_total > 0 AND k.sessions_used >= k.sessions_total))",
][$tab] ?? null;
$list = $where ? q("SELECT k.*, c.name cname, c.phone cphone, (SELECT MAX(u.created_at) FROM package_uses u WHERE u.package_id = k.id) last_use
    FROM customer_packages k JOIN customers c ON c.id = k.customer_id WHERE k.shop_id = ? AND $where ORDER BY k.expires_on IS NULL, k.expires_on, k.id DESC LIMIT 300", [$sid])->fetchAll()
    : packages_expiring($sid, 7);
$soon = count(packages_expiring($sid, 7));
$pkgProducts = q('SELECT id, name, price, pkg_sessions, pkg_days FROM products WHERE shop_id = ? AND active = 1 AND (pkg_sessions > 0 OR pkg_days > 0) ORDER BY name', [$sid])->fetchAll();
$shop = current_shop();
layout_start($word);
?>
<h1><?= h($word) ?></h1>
<form method="get" class="card checkin"><input type="hidden" name="p" value="packages">
  <label><?= $ind['customer_word'] === 'Hội viên' ? 'Điểm danh / tra thẻ' : 'Tra gói của ' . h(mb_strtolower($ind['customer_word'])) ?>
    <span class="inrow"><input name="phone" inputmode="tel" placeholder="Số điện thoại" value="<?= h($phone) ?>" autofocus><button class="btn">Tìm</button></span></label>
</form>

<?php if ($phone !== ''): ?>
  <?php if (!$customer): ?><div class="flash err">Không có <?= h(mb_strtolower($ind['customer_word'])) ?> với số <?= h($phone) ?>.</div>
  <?php else: ?>
  <div class="card">
    <h2 style="margin-top:0"><a href="<?= url('customer', ['id' => $customer['id']]) ?>"><?= h($customer['name']) ?></a> <small class="muted"><?= h($customer['phone']) ?></small></h2>
    <?php if (!$mine): ?><p class="muted">Chưa mua <?= h(mb_strtolower($word)) ?> nào. <a href="<?= url('pos') ?>">Bán gói</a></p><?php endif; ?>
    <?php foreach ($mine as $k): $ok = pkg_is_usable($k) && $k['start_date'] <= date('Y-m-d'); ?>
    <div class="pkgcard <?= $ok || ($k['status'] === 'active' && $k['start_date'] > date('Y-m-d')) ? '' : 'off' ?>">
      <div><b><?= h($k['name']) ?></b><?= $k['service_name'] ? ' <small class="muted">· ' . h($k['service_name']) . '</small>' : '' ?>
        <?php $future = $k['status'] === 'active' && $k['start_date'] > date('Y-m-d'); ?>
        <br><span class="<?= $ok ? 'num-in' : ($future ? 'muted' : 'num-out') ?>"><?= $k['status'] === 'cancelled' ? 'Đã hủy' : ($future ? 'Nối tiếp thẻ cũ: dùng từ ' . date('d/m/Y', strtotime($k['start_date'])) . ' đến ' . date('d/m/Y', strtotime($k['expires_on'])) : h(ucfirst(pkg_left($k)))) ?></span>
        <?php if ((int)$k['sessions_total'] > 0): ?><div class="meter"><span style="width:<?= round((int)$k['sessions_used'] / (int)$k['sessions_total'] * 100) ?>%"></span></div><?php endif; ?>
      </div>
      <div class="pkgact">
        <?php if ($ok): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $k['id'] ?>"><input type="hidden" name="phone" value="<?= h($phone) ?>">
          <?php if ((int)$k['sessions_total'] > 0): ?><button class="btn" name="action" value="use" onclick="return confirm('Trừ 1 buổi của gói này?')">Trừ 1 buổi</button>
          <?php else: ?><button class="btn" name="action" value="checkin">✓ Điểm danh</button><?php endif; ?>
        </form>
        <?php endif; ?>
        <?php if ($isOwner && $k['status'] === 'active'): ?>
        <details class="mini-menu"><summary>⋯</summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $k['id'] ?>"><input type="hidden" name="phone" value="<?= h($phone) ?>">
            <span class="inrow"><input name="days" type="number" min="1" value="30" class="mini"><button class="btn small alt" name="action" value="extend">Gia hạn (ngày)</button></span>
            <button class="link danger-text" name="action" value="cancel" onclick="return confirm('Hủy gói này? Khách sẽ không dùng được nữa.')">Hủy gói</button></form>
        </details>
        <?php endif; ?>
      </div>
    </div>
    <?php
      $uses = q('SELECT * FROM package_uses WHERE package_id = ? ORDER BY id DESC LIMIT 5', [$k['id']])->fetchAll();
      if ($uses): ?><p class="muted small pkguses">Gần đây: <?= implode(' · ', array_map(fn($u) => date('d/m H:i', strtotime($u['created_at'])) . ((int)$u['qty'] ? '' : ' (điểm danh)'), $uses)) ?></p><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>

<div class="tabs">
  <a class="<?= $tab === 'active' ? 'on' : '' ?>" href="<?= url('packages', ['tab' => 'active']) ?>">Đang dùng</a>
  <a class="<?= $tab === 'soon' ? 'on' : '' ?>" href="<?= url('packages', ['tab' => 'soon']) ?>">Sắp hết (<?= $soon ?>)</a>
  <a class="<?= $tab === 'ended' ? 'on' : '' ?>" href="<?= url('packages', ['tab' => 'ended']) ?>">Đã hết / đã hủy</a>
</div>
<?php if ($tab === 'soon'): ?><p class="muted">Thẻ hết hạn trong 7 ngày tới (hoặc vừa hết), gói chỉ còn 1 buổi. Bấm Zalo để nhắc khách gia hạn.</p><?php endif; ?>
<table class="tbl">
  <tr><th><?= h($ind['customer_word']) ?></th><th>Gói</th><th>Ngày đăng ký</th><th>Còn lại</th><th>Dùng gần nhất</th><th></th></tr>
  <?php foreach ($list as $k): ?>
  <tr><td><a href="<?= url('packages', ['phone' => $k['cphone']]) ?>"><?= h($k['cname']) ?></a><br><small class="muted"><?= h($k['cphone']) ?></small></td>
    <td><?= h($k['name']) ?></td><td><?= date('d/m/Y', strtotime($k['start_date'])) ?></td><td><?php $st = pkg_state($k); ?><span class="tag <?= $st[0] ?>"><?= h($st[1]) ?></span><?= $k['expires_on'] ? '<br><small class="muted">hạn ' . date('d/m/Y', strtotime($k['expires_on'])) . '</small>' : '' ?></td>
    <td><?= !empty($k['last_use']) ? date('d/m/Y', strtotime($k['last_use'])) : '' ?></td>
    <td class="r"><?php if ($tab === 'soon'): ?><a class="btn small alt" target="_blank" href="<?= h(zalo_link($k['cphone'])) ?>">Nhắn Zalo</a><?php endif; ?></td></tr>
  <?php endforeach; ?>
</table>
<?php if (!$list): ?><p class="muted">Chưa có.</p><?php endif; ?>

<?php if ($isOwner): ?>
<h2>Các loại <?= h(mb_strtolower($word)) ?> đang bán</h2>
<?php if (!$pkgProducts): ?><p class="muted">Chưa có. Vào <a href="<?= url('products', ['pkg' => 1]) ?>"><?= h($ind['item']) ?></a>, thêm mục mới và tích "Đây là <?= h(mb_strtolower($word)) ?>" (VD: 10 buổi trong 6 tháng, hoặc thẻ 1 tháng).</p>
<?php else: ?><div class="chips"><?php foreach ($pkgProducts as $p): ?><a class="chip" href="<?= url('products', ['edit' => $p['id']]) ?>"><?= h($p['name']) ?> · <?= money($p['price']) ?> · <?= h(pkg_desc($p)) ?></a><?php endforeach; ?></div>
<p class="muted">Bán gói ở trang Bán hàng như bán dịch vụ thường (cần SĐT khách). Khi khách đến dùng, nhập SĐT ở Bán hàng rồi bấm "Trừ 1 buổi", hoặc tra SĐT ở trang này.</p><?php endif; ?>
<?php endif; ?>
<?php layout_end();
