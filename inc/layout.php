<?php
/** Font chữ tiếng Việt đẹp (Be Vietnam Pro). Dùng chung cho mọi trang. */
function font_tags(): string
{
    return '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">';
}

function head_tags(string $title): void
{
    ?><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#2d6fae">
<link rel="manifest" href="manifest.php">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml">
<link rel="icon" href="assets/favicon-64.png" type="image/png" sizes="64x64">
<link rel="apple-touch-icon" href="assets/icon-180.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?= h($title) ?></title>
<?= font_tags() ?>
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>">
<script>if ('serviceWorker' in navigator) { navigator.serviceWorker.register('sw.js').catch(function () {}); }</script>
<?php
}

/** Biểu tượng nét mảnh (SVG) cho menu. */
function icon(string $name): string
{
    static $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/><path d="M10 20v-6h4v6"/>',
        'bell' => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'cart' => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.6L22 7H6"/>',
        'receipt' => '<path d="M5 2v20l3-2 2 2 2-2 2 2 2-2 3 2V2l-3 2-2-2-2 2-2-2-2 2z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'box' => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'staff' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68 1.65 1.65 0 0 0 10 3.17V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'shop' => '<path d="M3 9 4.5 4h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v9h14v-9"/><path d="M10 21v-5h4v5"/>',
        'plus' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'log' => '<path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 9.2-9.2M17 6l3 3M15 8l2 2"/>',
        'warehouse' => '<path d="M3 21V8l9-5 9 5v13"/><path d="M7 21v-8h10v8"/><path d="M7 17h10"/>',
        'wallet' => '<path d="M20 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15v13H5a2 2 0 0 1-2-2V5"/><path d="M16 14h.01"/>',
        'cashier' => '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V5h10v6"/><path d="M10 8h4M7 16h.01M12 16h.01M17 16h.01"/>',
        'ticket' => '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M13 6v12" stroke-dasharray="2 2"/>',
        'truck' => '<path d="M1 4h13v12H1zM14 8h4l3 4v4h-7"/><circle cx="5.5" cy="18.5" r="2"/><circle cx="17.5" cy="18.5" r="2"/>',
        'book' => '<path d="M4 4a2 2 0 0 1 2-2h13v18H6a2 2 0 0 0-2 2z"/><path d="M4 20V4M9 7h6M9 11h6"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'chef' => '<path d="M6 13.9A4 4 0 0 1 7 6a5 5 0 0 1 10 0 4 4 0 0 1 1 7.9V20H6z"/><path d="M6 17h12"/>',
        'tool' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'more' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

/** Chữ cái đầu để làm ảnh đại diện. */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $last = $parts ? end($parts) : '?';
    return mb_strtoupper(mb_substr($last, 0, 1));
}

/**
 * Khung giao diện chung (menu bên trái trên máy tính, thanh dưới trên điện thoại).
 * $items: key => [label, icon, href, active(bool), badge(bool)]
 */
function shell_start(string $brandHtml, string $brandSub, array $items, array $bottom, string $userName, string $logoutHref, string $pageTitle, bool $dark = false, array $userMenu = [], string $userSub = '', array $groups = [], string $helpHref = ''): void
{
    // Nhóm mục menu: nhóm chỉ còn 1 mục thì hiện thẳng mục đó, không cần nhóm
    $groupOf = [];
    foreach ($groups as $g => [, , $keys]) {
        $keys = array_values(array_filter($keys, fn($k) => isset($items[$k])));
        if (count($keys) > 1) {
            foreach ($keys as $k) {
                $groupOf[$k] = $g;
            }
            $groups[$g][2] = $keys;
        }
    }
    $link = function (string $k, array $it): void {
        [$label, $ico, $href, $on, $badge] = $it;
        ?><a href="<?= h($href) ?>" class="<?= $on ? 'on' : '' ?>"<?= $k === 'site' ? ' target="_blank"' : '' ?>><?= icon($ico) ?><span><?= h($label) ?></span><?php if ($badge): ?><span class="badge" data-live-badge hidden></span><?php endif; ?></a><?php
    };
    $GLOBALS['qlq_shell'] = true;
    ?>
<div class="shell<?= $dark ? ' is-admin' : '' ?>">
  <aside class="side" id="side">
    <div class="side-brand"><?= $brandHtml ?><small><?= h($brandSub) ?></small></div>
    <nav class="menu">
      <?php // Mục dùng hằng ngày hiện thẳng, các mục còn lại gom vào nhóm bấm để mở
      foreach ($items as $k => $it) {
          if (!isset($groupOf[$k])) { $link($k, $it); }
      }
      foreach ($groups as $g => [$gLabel, $gIco, $gKeys]):
          if (!in_array($g, $groupOf, true)) { continue; }
          $gOn = false;
          foreach ($gKeys as $gk) { $gOn = $gOn || $items[$gk][3]; } ?>
        <details class="mgrp<?= $gOn ? ' has-on' : '' ?>" data-g="<?= h($g) ?>"<?= $gOn ? ' open' : '' ?>>
          <summary><?= icon($gIco) ?><span><?= h($gLabel) ?></span><i class="mgrp-car" aria-hidden="true"></i></summary>
          <div class="mgrp-items"><?php foreach ($gKeys as $gk) { $link($gk, $items[$gk]); } ?></div>
        </details>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <span class="avatar"><?= h(initials($userName)) ?></span>
      <span class="side-name"><?= h($userName) ?></span>
      <a class="side-out" href="<?= h($logoutHref) ?>" title="Đăng xuất"><?= icon('logout') ?></a>
    </div>
  </aside>
  <div class="scrim" id="scrim"></div>
  <div class="main-col">
    <header class="top">
      <button type="button" class="hamb" id="hamb" aria-label="Mở menu"><?= icon('menu') ?></button>
      <span class="top-title"><?= h($pageTitle) ?></span>
      <?php if ($helpHref !== ''): ?><a class="top-help" href="<?= h($helpHref) ?>" title="Hỗ trợ: nhắn Zalo, gọi hotline"><?= icon('help') ?><span>Hỗ trợ</span></a><?php endif; ?>
      <div class="who-wrap">
        <button type="button" class="who" id="who" aria-haspopup="true" aria-expanded="false" title="Tài khoản, cài đặt"><span class="who-name"><?= h($userName) ?></span><span class="avatar sm"><?= h(initials($userName)) ?></span><span class="who-caret" aria-hidden="true">▾</span></button>
        <div class="user-menu" id="user-menu" hidden>
          <div class="um-head"><span class="avatar"><?= h(initials($userName)) ?></span><span><b><?= h($userName) ?></b><?php if ($userSub !== ''): ?><small><?= h($userSub) ?></small><?php endif; ?></span></div>
          <?php foreach ($userMenu as [$label, $ico, $href, $on]): ?>
            <a href="<?= h($href) ?>" class="<?= $on ? 'on' : '' ?>"><?= icon($ico) ?><span><?= h($label) ?></span></a>
          <?php endforeach; ?>
          <a href="<?= h($logoutHref) ?>" class="um-out"><?= icon('logout') ?><span>Đăng xuất</span></a>
        </div>
      </div>
    </header>
    <?php if ($bottom): ?>
    <nav class="bnav">
      <?php foreach ($bottom as [$label, $ico, $href, $on, $badge]): ?>
        <a href="<?= h($href) ?>" class="<?= $on ? 'on' : '' ?>"><?= icon($ico) ?><span><?= h($label) ?></span><?php if ($badge): ?><span class="badge" data-live-badge hidden></span><?php endif; ?></a>
      <?php endforeach; ?>
      <button type="button" class="bmore" onclick="document.body.classList.add('side-open')"><?= icon('more') ?><span>Thêm</span></button>
    </nav>
    <?php endif; ?>
    <script>
    (function () {
      var b = document.body;
      // Nhớ nhóm menu nào đang mở
      var ks = 'qlq-menu-open', open = {};
      try { open = JSON.parse(localStorage.getItem(ks) || '{}'); } catch (e) {}
      document.querySelectorAll('.mgrp').forEach(function (d) {
        if (open[d.dataset.g]) d.open = true;
        d.addEventListener('toggle', function () {
          if (d.classList.contains('has-on')) return;
          open[d.dataset.g] = d.open ? 1 : 0;
          try { localStorage.setItem(ks, JSON.stringify(open)); } catch (e) {}
        });
      });
      document.getElementById('hamb').onclick = function () { b.classList.add('side-open'); };
      document.getElementById('scrim').onclick = function () { b.classList.remove('side-open'); };
      var who = document.getElementById('who'), um = document.getElementById('user-menu');
      who.onclick = function (e) { e.stopPropagation(); um.hidden = !um.hidden; who.setAttribute('aria-expanded', !um.hidden); };
      document.addEventListener('click', function (e) { if (!um.hidden && !um.contains(e.target)) { um.hidden = true; who.setAttribute('aria-expanded', 'false'); } });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') um.hidden = true; });
    })();
    </script>
<?php
}

function layout_start(string $title, bool $nav = true): void
{
    $u = current_user();
    $shop = $u ? current_shop() : null;
    $active = $_GET['p'] ?? 'dashboard';
    $withShell = $nav && $u && $shop;
    ?><!DOCTYPE html>
<html lang="vi">
<head>
<?php head_tags($title . ' · ' . ($shop['name'] ?? brand())); ?>
</head>
<body class="<?= $withShell ? 'app' : 'auth' ?>">
<?php if (!empty($_SESSION['impersonated_by'])): ?>
  <div class="impersonate">🔒 Chế độ hỗ trợ cài đặt: bạn chỉ chỉnh được danh mục, nhân viên, cài đặt. Doanh thu, hóa đơn và khách hàng của tiệm được ẩn. <a href="admin.php?a=stop_impersonate">Quay lại trang quản trị</a></div>
<?php endif; ?>
<?php if ($withShell):
    $ind = industry($shop);
    $defs = ['dashboard' => ['Tổng quan', 'home']];
    $merged = bookings_merged($shop);
    if (!empty($ind['qr']) && !$merged) {
        $defs['live'] = ['Đơn gọi', 'bell'];
    }
    $defs += ['pos' => ['Bán hàng', 'cart']];
    if (!empty($ind['kitchen'])) {
        $defs['kitchen'] = ['Bếp / Pha chế', 'chef'];
    }
    $defs['orders'] = ['Hóa đơn', 'receipt'];
    if (has_delivery($shop)) {
        $defs['deliveries'] = [delivery_word($shop), 'truck'];
    }
    if (shift_enabled($shop)) {
        $defs['shift'] = ['Chốt ca', 'cashier'];
    }
    if ($ind['booking']) {
        $defs['bookings'] = [$ind['booking_word'], 'calendar'];
    }
    $defs['customers'] = [$ind['customer_word'], 'users'];
    if (has_records($shop) && can_view_records()) {
        $defs['records'] = [record_type($shop)['word'], 'file'];
    }
    $defs['debts'] = ['Công nợ', 'book'];
    if (!empty($ind['packages'])) {
        $defs['packages'] = [pkg_word($shop), 'ticket'];
    }
    $defs['products'] = [$ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'], 'box'];
    $defs['stock'] = ['Kho hàng', 'warehouse'];
    if (can_see_money()) {
        $defs['report'] = ['Doanh thu', 'chart'];
        $defs['cashbook'] = ['Sổ thu chi', 'wallet'];
    }
    if (is_support_mode()) {
        // Chế độ hỗ trợ: ẩn mọi trang có doanh thu, hóa đơn, khách hàng
        $defs = array_diff_key($defs, array_flip(SUPPORT_BLOCKED_PAGES));
    }
    if ($u['role'] === 'owner') {
        if (!empty($ind['qr'])) {
            $defs['qr'] = ['Mã QR', 'qr'];
        }
        if (!is_support_mode()) {
            $defs['equipment'] = ['Thiết bị', 'tool'];
        }
        $defs['staff'] = [$ind['staff_word'] === 'Nhân viên' ? 'Nhân viên' : $ind['staff_word'] . ' / Nhân viên', 'staff'];
        if (!is_support_mode()) {
            $defs['export'] = ['Xuất Excel', 'download'];
        }
    }
    // Menu khi bấm vào tên / ảnh đại diện góc phải (cho gọn thanh bên trái)
    $menuDefs = [];
    if ($u['role'] === 'owner' && !is_support_mode()) {
        $menuDefs['log'] = ['Nhật ký hoạt động', 'log'];
    }
    if ($u['role'] === 'owner') {
        $menuDefs['settings'] = ['Cài đặt tiệm', 'settings'];
    }
    if (!is_support_mode()) {
        $menuDefs['account'] = ['Tài khoản của tôi', 'key'];
    }
    $menuDefs['guide'] = ['Hướng dẫn sử dụng', 'book'];
    if ($u['role'] === 'owner' && !is_support_mode()) {
        $menuDefs['support'] = ['Hỗ trợ', 'help'];
    }
    $items = [];
    foreach ($defs as $k => [$label, $ico]) {
        $items[$k] = [$label, $ico, url($k), $active === $k, $k === ($merged ? 'bookings' : 'live')];
    }
    $userMenu = [];
    foreach ($menuDefs as $k => [$label, $ico]) {
        $userMenu[$k] = [$label, $ico, $k === 'guide' ? url('guide', ['nganh' => industry_key($shop['industry'] ?? '')]) : url($k), $active === $k];
    }
    $bottomKeys = is_support_mode() ? ['dashboard', 'products', 'staff', 'qr']
        : ['dashboard', 'pos', !empty($ind['qr']) && !$merged ? 'live' : 'orders', $ind['booking'] ? 'bookings' : (can_see_money() ? 'report' : 'customers')];
    $bottom = [];
    foreach (array_unique($bottomKeys) as $k) {
        if (isset($items[$k])) {
            $bottom[] = $items[$k];
        }
    }
    $sub = $ind['name'] . ' · Gói ' . PLAN_NAMES[effective_plan($shop)];
    $groups = [
        'cust' => ['Chăm sóc khách', 'users', ['customers', 'records', 'packages', 'debts']],
        'goods' => ['Hàng hóa & kho', 'box', ['products', 'stock', 'equipment']],
        'money' => ['Tiền & báo cáo', 'chart', ['report', 'cashbook', 'shift', 'export']],
        'manage' => ['Quản lý tiệm', 'settings', ['staff', 'qr']],
    ];
    shell_start('<a class="brand" href="' . url('dashboard') . '"><span class="brand-ico">' . $ind['icon'] . '</span><b>' . h($shop['name']) . '</b></a>',
        $sub, $items, $bottom, $u['name'], url('logout'), $items[$active][0] ?? $userMenu[$active][0] ?? $title, false,
        $userMenu, (is_support_mode() ? 'Quản trị hỗ trợ' : ($u['role'] === 'owner' ? 'Chủ tiệm' : 'Nhân viên')) . ' · ' . $shop['name'], $groups,
        $u['role'] === 'owner' && !is_support_mode() ? url('support') : '');
    if ((!empty($ind['qr']) || has_kitchen($shop) || $ind['booking']) && !is_support_mode()): ?>
<script id="qlq-alerts" data-shop="<?= (int)$shop['id'] ?>" data-qr="<?= !empty($ind['qr']) ? 1 : 0 ?>" data-kitchen="<?= has_kitchen($shop) ? 1 : 0 ?>" data-book="<?= $ind['booking'] ? 1 : 0 ?>" data-merged="<?= $merged ? 1 : 0 ?>" data-bw="<?= h($ind['booking_word']) ?>" data-page="<?= h($active) ?>"></script>
<script src="assets/alerts.js?v=<?= APP_VERSION ?>" defer></script>
<?php endif; ?>
<?php elseif (!$nav): ?>
<div class="auth-brand"><a href="index.php"><?= brand_html() ?></a></div>
<?php endif; ?>
<main class="wrap">
<?php foreach (flash() as [$type, $msg]): ?>
  <div class="flash <?= h($type) ?>"><?= h($msg) ?></div>
<?php endforeach;
}

function layout_end(): void
{
    $u = current_user();
    $shop = $u ? current_shop() : null;
    ?>
</main>
<footer class="foot"><?= h(brand()) ?> v<?= APP_VERSION ?><?php if ($shop): ?> · Gói <?= h(PLAN_NAMES[effective_plan($shop)]) ?><?php endif; ?>
  · <a href="<?= url('privacy') ?>">Chính sách bảo mật</a> · <a href="<?= url('terms') ?>">Điều khoản sử dụng</a></footer>
<?php if (!empty($GLOBALS['qlq_shell'])): ?>
  </div>
</div>
<?php endif; ?>
<?= form_keep_script() ?>
</body>
</html>
<?php
}
