<?php
function head_tags(string $title): void
{
    ?><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b6bcb">
<link rel="manifest" href="manifest.php">
<link rel="icon" href="assets/icon-192.png">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?= h($title) ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>">
<script>if ('serviceWorker' in navigator) { navigator.serviceWorker.register('sw.js').catch(function () {}); }</script>
<?php
}

function layout_start(string $title, bool $nav = true): void
{
    $u = current_user();
    $shop = $u ? current_shop() : null;
    $active = $_GET['p'] ?? 'dashboard';
    ?><!DOCTYPE html>
<html lang="vi">
<head>
<?php head_tags($title . ' · ' . ($shop['name'] ?? brand())); ?>
</head>
<body>
<?php if (!empty($_SESSION['impersonated_by'])): ?>
  <div class="impersonate">Bạn đang xem tiệm này với quyền quản trị. <a href="admin.php?a=stop_impersonate">Quay lại trang quản trị</a></div>
<?php endif; ?>
<?php if ($nav && $u && $shop): $ind = industry($shop); ?>
<header class="top">
  <a class="brand" href="<?= url('dashboard') ?>"><?= $ind['icon'] ?> <?= h($shop['name']) ?></a>
  <span class="who"><?= h($u['name']) ?> · <a href="<?= url('logout') ?>">Đăng xuất</a></span>
</header>
<nav class="menu">
  <?php
  $items = ['dashboard' => 'Tổng quan'];
  if (!empty($ind['qr'])) {
      $items['live'] = 'Đơn gọi';
  }
  $items += ['pos' => 'Bán hàng', 'orders' => 'Hóa đơn'];
  if ($ind['booking']) {
      $items['bookings'] = 'Lịch hẹn';
  }
  $items['customers'] = 'Khách hàng';
  $items['products'] = $ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'];
  $items['report'] = 'Doanh thu';
  if ($u['role'] === 'owner') {
      if (!empty($ind['qr'])) {
          $items['qr'] = 'Mã QR';
      }
      $items['staff'] = $ind['staff_word'] === 'Nhân viên' ? 'Nhân viên' : $ind['staff_word'] . ' / Nhân viên';
      $items['settings'] = 'Cài đặt';
  }
  foreach ($items as $k => $label): ?>
    <a href="<?= url($k) ?>" class="<?= $active === $k ? 'on' : '' ?>"><?= h($label) ?><?php if ($k === 'live'): ?> <span class="badge" id="liveBadge" hidden></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
<?php if (!empty($ind['qr'])): ?>
<script>
(function () {
  var ctx = null, KEY = 'qlq_last_<?= (int)$shop['id'] ?>';
  window.qlqUnlockSound = function () { try { ctx = ctx || new (window.AudioContext || window.webkitAudioContext)(); ctx.resume(); } catch (e) {} };
  document.addEventListener('click', window.qlqUnlockSound, {once: true});
  function beep() {
    if (!ctx) return;
    [0, 0.25, 0.5].forEach(function (t) {
      var o = ctx.createOscillator(), g = ctx.createGain();
      o.frequency.value = 880; o.connect(g); g.connect(ctx.destination);
      g.gain.setValueAtTime(0.3, ctx.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + t + 0.2);
      o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.2);
    });
  }
  function poll() {
    fetch('index.php?p=live&json=1', {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
      var b = document.getElementById('liveBadge');
      if (b) { b.hidden = !d.new; b.textContent = d.new; }
      document.title = (d.new ? '(' + d.new + ') ' : '') + document.title.replace(/^\(\d+\) /, '');
      var last = parseInt(localStorage.getItem(KEY) || '0', 10);
      if (d.last > last) {
        localStorage.setItem(KEY, d.last);
        if (last > 0 && d.new > 0) {
          beep();
          if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('Có đơn gọi mới', {body: d.new + ' món/dịch vụ đang chờ', icon: 'assets/icon-192.png'});
          }
          if (window.qlqOnNew) window.qlqOnNew();
        }
      }
    }).catch(function () {});
  }
  poll(); setInterval(poll, 10000);
})();
</script>
<?php endif; ?>
<?php endif; ?>
<main class="wrap">
<?php foreach (flash() as [$type, $msg]): ?>
  <div class="flash <?= h($type) ?>"><?= h($msg) ?></div>
<?php endforeach;
}

function layout_end(): void
{
    $shop = current_user() ? current_shop() : null;
    ?>
</main>
<footer class="foot"><?= h(brand()) ?> v<?= APP_VERSION ?><?php if ($shop): ?> · Gói <?= h(PLAN_NAMES[effective_plan($shop)]) ?><?php endif; ?></footer>
</body>
</html>
<?php
}
