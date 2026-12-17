<?php
require_login();
$shop = current_shop();
$sid = sid();
$money = can_see_money();
$support = is_support_mode();
$today = q(
    "SELECT COUNT(*) n, COALESCE(SUM(total),0) s FROM orders WHERE shop_id = ? AND status = 'paid' AND paid_at >= CURDATE()",
    [$sid]
)->fetch();
$month = q(
    "SELECT COALESCE(SUM(total),0) FROM orders WHERE shop_id = ? AND status = 'paid' AND paid_at >= DATE_FORMAT(NOW(), '%Y-%m-01')",
    [$sid]
)->fetchColumn();
$bookings = q(
    "SELECT b.*, c.name cname, c.phone cphone, p.name pname, u.name sname
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     LEFT JOIN products p ON p.id = b.product_id LEFT JOIN users u ON u.id = b.staff_id
     WHERE b.shop_id = ? AND DATE(b.start_at) = CURDATE() AND b.status <> 'cancelled' ORDER BY b.start_at",
    [$sid]
)->fetchAll();
$pending = (int)q("SELECT COUNT(*) FROM bookings WHERE shop_id = ? AND status = 'pending' AND start_at >= NOW()", [$sid])->fetchColumn();
$ind = industry($shop);
$seats = uses_seats($shop) && $shop['table_count'] > 0;
$word = seat_word($shop);
$openTables = $seats ? open_table_orders($sid) : [];
$bookLink = base_url() . 'book.php?s=' . urlencode($shop['slug']);
$isOwner = current_user()['role'] === 'owner';
$lowStock = !$support ? low_stock_items($sid, 6) : [];
$expSoon = $isOwner && !$support ? expiring_items($sid) : [];
$shiftOn = shift_enabled($shop);
$shiftOpen = !$support && $shiftOn ? open_shift($sid) : null;
$pkgSoon = !$support && feature('packages') ? packages_expiring($sid, 7) : [];
$debtTotal = !$support && $money ? (int)q("SELECT COALESCE(SUM(total - prepaid),0) FROM orders WHERE shop_id = ? AND status = 'debt'", [$sid])->fetchColumn() : 0;
$recDue = !$support && has_records($shop) ? records_due($sid, 1) : [];
$delToday = !$support && has_delivery($shop) ? q("SELECT COUNT(*) n, SUM(due_at < NOW()) late FROM orders WHERE shop_id = ? AND delivery = 'pending' AND status <> 'cancelled' AND due_at < CURDATE() + INTERVAL 1 DAY", [$sid])->fetch() : null;
$needSetup = q('SELECT COUNT(*) FROM products WHERE shop_id = ?', [$sid])->fetchColumn() == 0;

layout_start('Tổng quan');
?>
<h1>Tổng quan hôm nay</h1>
<?php if ($needSetup): ?>
  <div class="card hint">
    <?php
      $steps = [
        '<a href="' . url('products') . '">Thêm ' . h(mb_strtolower($ind['item'])) . '</a> và giá.',
        '<a href="' . url('settings') . '">Cài tài khoản ngân hàng</a> để hóa đơn có mã QR chuyển khoản.',
      ];
      if ($ind['booking']) {
          $steps[] = '<a href="' . url('staff') . '">Thêm ' . h(mb_strtolower($ind['staff_word'])) . '</a> để ' . h(mb_strtolower($ind['customer_word'])) . ' chọn khi đặt lịch.';
          $steps[] = 'Gửi link đặt ' . h(mb_strtolower($ind['booking_word'])) . ' bên dưới cho ' . h(mb_strtolower($ind['customer_word'])) . ' qua Zalo, Facebook.';
      }
      if (!empty($ind['qr'])) $steps[] = '<a href="' . url('qr') . '">In mã QR</a> đặt ở ' . h(mb_strtolower($ind['seat'])) . ' để khách tự chọn ' . h(mb_strtolower($ind['item'])) . '.';
      if (!$ind['booking'] && empty($ind['qr'])) $steps[] = '<a href="' . url('staff') . '">Thêm ' . h(mb_strtolower($ind['staff_word'])) . '</a> để cùng bán hàng (nếu có).';
    ?>
    <b>Bắt đầu trong <?= count($steps) ?> bước:</b>
    <ol>
      <?php foreach ($steps as $st): ?><li><?= $st ?></li><?php endforeach; ?>
    </ol>
  </div>
<?php endif; ?>
<?php if (!$support): ?>
<div class="stats">
  <?php if ($money): ?>
  <div class="stat"><span>Doanh thu hôm nay</span><b><?= money($today['s']) ?></b></div>
  <div class="stat"><span>Hóa đơn hôm nay</span><b><?= (int)$today['n'] ?></b></div>
  <div class="stat"><span>Doanh thu tháng này</span><b><?= money($month) ?></b></div>
  <?php else: ?>
  <div class="stat"><span>Hóa đơn hôm nay</span><b><?= (int)$today['n'] ?></b></div>
  <?php endif; ?>
  <?php if ($debtTotal): ?><a class="stat" href="<?= url('debts') ?>"><span>Khách đang nợ</span><b class="num-out"><?= money($debtTotal) ?></b></a><?php endif; ?>
  <?php if ($recDue): ?><a class="stat warn" href="<?= url('records', ['tab' => 'next']) ?>"><span><?= h(record_type($shop)['next']) ?>: cần nhắc khách</span><b><?= count($recDue) ?></b></a><?php endif; ?>
  <?php if ($delToday && (int)$delToday['n']): ?><a class="stat warn" href="<?= url('deliveries') ?>"><span><?= h(delivery_word($shop)) ?> cần giao hôm nay<?= (int)$delToday['late'] ? ' (' . (int)$delToday['late'] . ' quá giờ)' : '' ?></span><b><?= (int)$delToday['n'] ?></b></a><?php endif; ?>
  <?php if ($ind['booking']): ?><div class="stat"><span>Lịch chờ xác nhận</span><b><?= $pending ?></b></div><?php endif; ?>
  <?php if ($seats): ?><div class="stat"><span><?= h($word) ?> đang có khách</span><b><?= count($openTables) ?>/<?= (int)$shop['table_count'] ?></b></div><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($support): ?>
<div class="card hint">🔒 <b>Chế độ hỗ trợ cài đặt.</b> Doanh thu, hóa đơn, khách hàng và lịch hẹn của tiệm được ẩn với quản trị viên. Bạn chỉ chỉnh được danh mục, nhân viên và cài đặt.</div>
<?php else: ?>
<div class="actions">
  <a class="btn" href="<?= url('pos') ?>">+ Tạo hóa đơn</a>
  <?php if ($ind['booking']): ?><a class="btn alt" href="<?= url('bookings', ['new' => 1]) ?>">+ Thêm <?= h(mb_strtolower($ind['booking_word'])) ?></a><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($lowStock || $expSoon): ?>
<div class="card warnbox">
  <?php if ($lowStock): ?><b>📦 Sắp hết hàng:</b> <?= implode(', ', array_map(fn($p) => h($p['name']) . ' (còn ' . qty_fmt($p['stock']) . ')', $lowStock)) ?>.
  <?php if ($isOwner): ?><a href="<?= url('stock', ['tab' => 'in']) ?>">Nhập hàng</a><?php endif; ?><br><?php endif; ?>
  <?php if ($expSoon): ?><b>⏰ Sắp hết hạn:</b> <?= implode(', ', array_map(fn($e) => h($e['name']) . ' (' . date('d/m', strtotime($e['expiry'])) . ')', array_slice($expSoon, 0, 6))) ?>.
  <a href="<?= url('stock') ?>">Xem kho</a><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($pkgSoon): ?>
<div class="card warnbox"><b>🎫 <?= h(pkg_word()) ?> sắp hết (<?= count($pkgSoon) ?>):</b>
  <?= implode(', ', array_map(fn($k) => h($k['cname']) . ' · ' . h($k['name']) . ' (' . h(pkg_left($k)) . ')', array_slice($pkgSoon, 0, 5))) ?>.
  <a href="<?= url('packages', ['tab' => 'soon']) ?>">Nhắc khách gia hạn</a></div>
<?php endif; ?>
<?php if (!$support && $shiftOn): ?>
<p class="muted"><?= $shiftOpen ? '🟢 Ca đang mở từ ' . date('H:i', strtotime($shiftOpen['opened_at'])) . ' (' . h($shiftOpen['opened_by']) . '). <a href="' . url('shift') . '">Chốt ca</a>' : '⚪ Chưa mở ca. <a href="' . url('shift') . '">Mở ca</a> để cuối ngày đối chiếu tiền mặt.' ?></p>
<?php endif; ?>

<?php if ($seats && !$support):
    $byTable = [];
    foreach ($openTables as $t) { $byTable[$t['table_no']][] = $t; } ?>
<h2>Sơ đồ <?= h(mb_strtolower($word)) ?></h2>
<div class="tables">
  <?php for ($i = 1; $i <= (int)$shop['table_count']; $i++): $k = (string)$i; $busy = $byTable[$k] ?? []; ?>
    <a class="tbl-box <?= $busy ? 'busy' : '' ?>" href="<?= $busy ? url('order', ['id' => end($busy)['id']]) : url('pos', ['table' => $k]) ?>">
      <b><?= h($word) ?> <?= $i ?></b>
      <span><?= $busy ? money(array_sum(array_column($busy, 'total'))) : 'Trống' ?></span>
      <?php if ($busy): $since = strtotime($busy[0]['created_at']); ?><small>Từ <?= date(date('Y-m-d', $since) === date('Y-m-d') ? 'H:i' : 'H:i d/m', $since) ?></small><?php endif; ?>
    </a>
  <?php endfor; ?>
</div>
<p class="muted">Bấm <?= h(mb_strtolower($word)) ?> trống để tạo đơn. Bấm <?= h(mb_strtolower($word)) ?> có khách để xem, sửa đơn và thu tiền. <?= h($word) ?> chỉ trống lại khi hóa đơn đã thu tiền, ghi nợ, hủy hoặc chuyển sang <?= h(mb_strtolower($word)) ?> khác.</p>
<?php endif; ?>

<?php if ($ind['booking'] && $shop['booking_enabled']): ?>
<div class="card">
  <b>Link đặt lịch online của quán</b>
  <div class="copy"><input readonly value="<?= h($bookLink) ?>" onclick="this.select()"><a class="btn small" target="_blank" href="<?= h($bookLink) ?>">Mở</a></div>
  <p class="muted">Gửi link này cho khách hoặc gắn vào Zalo OA, Facebook, Google Maps.</p>
</div>
<?php endif; ?>

<?php if ($ind['booking'] && !$support): ?>
<h2><?= h($ind['booking_word']) ?> hôm nay (<?= count($bookings) ?>)</h2>
<?php if (!$bookings): ?><p class="muted">Chưa có <?= h(mb_strtolower($ind['booking_word'])) ?> nào hôm nay.</p><?php endif; ?>
<div class="list">
<?php foreach ($bookings as $b): ?>
  <div class="row">
    <b><?= date('H:i', strtotime($b['start_at'])) ?></b>
    <span><?= h($b['cname']) ?> · <?= h($b['pname'] ?? '') ?><?= $b['sname'] ? ' · ' . h($b['sname']) : '' ?></span>
    <span class="tag <?= h($b['status']) ?>"><?= h(booking_status_label($b['status'])) ?></span>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php layout_end();
