<?php
/** Menu cho khách quét QR tại bàn / ghế: chọn món hoặc dịch vụ và gửi cho tiệm. */
require __DIR__ . '/inc/bootstrap.php';
check_schema();

$slug = (string)($_GET['s'] ?? '');
$shop = q('SELECT * FROM shops WHERE slug = ?', [$slug])->fetch();
if (!$shop || $shop['status'] !== 'active' || !$shop['qr_enabled'] || !feature('qr', $shop)) {
    http_response_code(404);
    exit('<meta charset="utf-8"><p style="font-family:sans-serif;padding:20px">Menu không tồn tại hoặc tiệm đã tắt chức năng gọi món bằng QR.</p>');
}
$sid = (int)$shop['id'];
$ind = industry($shop);
$isFood = $ind['group'] === 'food';
$table = (string)($_GET['t'] ?? '');
if ($table !== '' && (!preg_match('/^[0-9A-Za-z-]{1,10}$/', $table) || !hash_equals(qr_sig($sid, $table), (string)($_GET['k'] ?? '')))) {
    http_response_code(403);
    exit('<meta charset="utf-8"><p style="font-family:sans-serif;padding:20px">Mã QR không hợp lệ. Vui lòng quét lại mã trên bàn hoặc hỏi nhân viên.</p>');
}
$self = 'menu.php?' . http_build_query(array_filter(['s' => $slug, 't' => $table, 'k' => $_GET['k'] ?? '']));
$place = $table !== '' ? seat_word($shop) . ' ' . $table : 'Tại quầy';
$verb = $isFood ? 'Gọi món' : 'Chọn dịch vụ';

$products = q('SELECT id, name, price, category, duration_min, image, description, options FROM products p WHERE shop_id = ? AND active = 1 AND is_material = 0 ORDER BY ' . GROUP_ORDER_SQL, [$sid])->fetchAll();
$byId = array_column($products, null, 'id');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $_SESSION['qr_count'] = array_filter($_SESSION['qr_count'] ?? [], fn($t) => $t > time() - 3600);
    $items = json_decode((string)post('items'), true);
    $lines = [];
    $keep = [];
    if (is_array($items)) {
        foreach (array_slice($items, 0, 40) as $it) {
            $pid = (int)($it['id'] ?? 0);
            $qty = max(1, min(50, (int)($it['qty'] ?? 1)));
            if (isset($byId[$pid])) {
                [$lname, $lprice, $lnote] = has_options($byId[$pid]) ? opt_apply($byId[$pid], $it['opt'] ?? []) : [$byId[$pid]['name'], (int)$byId[$pid]['price'], null];
                $lines[] = [$pid, $lname, $lprice, $qty, $lnote];
                $keep[] = ['key' => $pid . (empty($it['opt']) ? '' : '#' . rawurlencode(json_encode($it['opt']))), 'id' => $pid, 'qty' => $qty, 'name' => $lname, 'price' => (int)$lprice, 'opt' => $it['opt'] ?? null, 'note' => (string)$lnote];
            }
        }
    }
    $phone = normalize_phone(post('phone'));
    if (post('website') !== '') {
        $error = 'Yêu cầu không hợp lệ.';
    } elseif (count($_SESSION['qr_count']) >= 15 || attempts_count('qr', $sid . '|' . client_ip(), 60) >= 120) {
        $error = 'Bạn đã gửi quá nhiều lần. Vui lòng gọi nhân viên.';
    } elseif ($table === '' && attempts_count('qr_counter', (string)$sid, 60) >= 100) {
        // Link "Tại quầy" không gắn bàn nên không có mã ký: giới hạn tổng số đơn mỗi giờ để chống đơn rác
        $error = 'Tiệm đang nhận quá nhiều đơn qua link này. Vui lòng gọi nhân viên.';
    } elseif (!$lines) {
        $error = 'Bạn chưa chọn ' . ($isFood ? 'món' : 'dịch vụ') . ' nào.';
    } elseif ($phone !== '' && !valid_phone($phone)) {
        $error = 'Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0; có thể để trống).';
        form_error($error, 'phone');
    } else {
        $cid = $phone !== '' ? find_or_create_customer($sid, post('name'), $phone) : null;
        $who = trim(post('name'));
        $note = trim(mb_substr(post('note'), 0, 200));
        if ($who !== '' && !$cid) $note = $who . ($note !== '' ? ': ' . $note : '');
        $o = add_to_table_order($sid, $table, $lines, 'qr', $cid, $note !== '' ? $note : null, true);
        $_SESSION['qr_count'][] = time();
        attempt_add('qr', $sid . '|' . client_ip());
        if ($table === '') {
            attempt_add('qr_counter', (string)$sid);
        }
        $_SESSION['qr_orders'][$sid] = $o['token'];
        redirect($self . '&ok=1');
    }
}

// Đơn hiện tại của khách (để xem lại món đã gọi)
$myOrder = null;
$tok = $_SESSION['qr_orders'][$sid] ?? '';
if ($tok) {
    $myOrder = q("SELECT * FROM orders WHERE token = ? AND shop_id = ? AND status = 'unpaid'", [$tok, $sid])->fetch() ?: null;
}
if (!$myOrder && $table !== '') {
    $myOrder = open_order_for_table($sid, $table);
}
$myItems = $myOrder ? q('SELECT name, qty, amount FROM order_items WHERE order_id = ? ORDER BY id', [$myOrder['id']])->fetchAll() : [];

$cats = [];
foreach ($products as $p) {
    $cats[$p['category'] ?: 'Khác'][] = $p;
}
?><!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><meta name="theme-color" content="#2d5f8f">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-180.png"><title><?= h($verb) ?> · <?= h($shop['name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>"></head>
<body class="menu-page">
<header class="mhead">
  <div><b><?= h($shop['name']) ?></b><span><?= h($place) ?></span></div>
</header>
<main class="wrap narrow">
<?php if (!empty($_GET['ok'])): ?>
  <div class="flash ok"><b>Đã gửi cho tiệm!</b> <?= $isFood ? 'Món của bạn đang được chuẩn bị.' : 'Nhân viên sẽ đến phục vụ bạn ngay.' ?></div>
<?php endif; ?>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>

<?php if ($error && empty($GLOBALS['qlq_old'])) form_error($error); ?>
<?php if ($myItems): ?>
  <details class="card" <?= !empty($_GET['ok']) ? 'open' : '' ?>><summary><?= $isFood ? 'Món đã gọi' : 'Dịch vụ đã chọn' ?> · <?= money($myOrder['total']) ?></summary>
    <table class="tbl"><?php foreach ($myItems as $it): ?><tr><td><?= h($it['name']) ?></td><td class="r">x<?= (int)$it['qty'] ?></td><td class="r"><?= money($it['amount']) ?></td></tr><?php endforeach; ?></table>
    <a href="invoice.php?t=<?= h($myOrder['token']) ?>" target="_blank">Xem hóa đơn tạm tính</a>
  </details>
<?php endif; ?>

<?php if (!$products): ?>
  <p class="muted">Tiệm chưa có <?= $isFood ? 'thực đơn' : 'danh sách dịch vụ' ?>. Vui lòng gọi nhân viên.</p>
<?php endif; ?>
<?php foreach ($cats as $cat => $list): ?>
  <h2 class="mcat"><?= h($cat) ?></h2>
  <div class="mlist">
  <?php foreach ($list as $p): ?>
    <div class="mitem" data-id="<?= $p['id'] ?>" data-name="<?= h($p['name']) ?>" data-price="<?= (int)$p['price'] ?>"<?= has_options($p) ? ' data-opts="' . options_js($p) . '"' : '' ?>>
      <?= product_thumb($p, 'mimg') ?>
      <div class="minfo"><b><?= h($p['name']) ?></b><?php if ($p['description']): ?><small><?= h($p['description']) ?></small><?php endif; ?><span><?= money($p['price']) ?><?= !$isFood && $p['duration_min'] ? ' · ' . (int)$p['duration_min'] . ' phút' : '' ?></span></div>
      <div class="qty"><button type="button" class="minus" hidden>−</button><i hidden>0</i><button type="button" class="plus">+</button></div>
    </div>
  <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<form method="post" id="sendForm" class="card" hidden>
  <?= csrf_field() ?>
  <input type="hidden" name="items" id="items">
  <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
  <h3><?= $isFood ? 'Xác nhận gọi món' : 'Xác nhận dịch vụ' ?></h3>
  <div id="summary"></div>
  <label>Tên của bạn (không bắt buộc)<input name="name" autocomplete="name"></label>
  <label>Số điện thoại (không bắt buộc, để tích lũy ưu đãi)<input name="phone" inputmode="tel" autocomplete="tel"></label>
  <label>Ghi chú<input name="note" placeholder="<?= $isFood ? 'VD: ít cay, không hành' : 'VD: màu sơn hồng nhạt' ?>"></label>
  <button class="btn full"><?= $isFood ? 'Gửi gọi món' : 'Gửi yêu cầu' ?></button>
  <button type="button" class="btn alt full" id="back" style="margin-top:8px">Chọn thêm</button>
</form>
<p class="poweredby"><a href="index.php" target="_blank"><img src="assets/logo.svg" alt="" width="16" height="16">Phần mềm <?= h(brand()) ?></a></p>
</main>
<div class="cartbar" id="cartbar" hidden>
  <span id="cartinfo"></span>
  <button class="btn" id="review"><?= h($verb) ?> →</button>
</div>
<script src="assets/options.js?v=<?= APP_VERSION ?>"></script>
<script>
(function () {
  // cart: key -> {id, qty, name, price, opt, note}; món có size/topping: mỗi kiểu chọn là 1 dòng
  var cart = {}, order = [], fmt = function (n) { return n.toLocaleString('vi-VN') + ' đ'; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  function update() {
    var n = 0, sum = 0, rows = '', per = {};
    order.forEach(function (k) {
      var c = cart[k]; if (!c || !c.qty) return;
      per[c.id] = (per[c.id] || 0) + c.qty; n += c.qty; sum += c.qty * c.price;
      rows += '<div class="line"><span>' + esc(c.name) + (c.note ? '<br><small class="muted">📝 ' + esc(c.note) + '</small>' : '') + '</span><span>x' + c.qty + '</span><b>' + fmt(c.qty * c.price) + '</b></div>';
    });
    document.querySelectorAll('.mitem').forEach(function (el) {
      var q = per[el.dataset.id] || 0;
      el.querySelector('i').textContent = q;
      el.querySelector('i').hidden = el.querySelector('.minus').hidden = !q;
      el.classList.toggle('on', q > 0);
    });
    document.getElementById('cartbar').hidden = !n || !document.getElementById('sendForm').hidden;
    document.getElementById('cartinfo').innerHTML = '<b>' + n + '</b> mục · <b>' + fmt(sum) + '</b>';
    document.getElementById('summary').innerHTML = rows + '<div class="sum big"><span>Tạm tính</span><b>' + fmt(sum) + '</b></div>';
    document.getElementById('items').value = JSON.stringify(order.filter(function (k) { return cart[k] && cart[k].qty > 0; }).map(function (k) {
      var c = cart[k]; return c.opt ? {id: c.id, qty: c.qty, opt: c.opt} : {id: c.id, qty: c.qty};
    }));
  }
  function put(key, id, name, price, opt, note) {
    if (!cart[key]) { cart[key] = {id: id, qty: 0, name: name, price: price, opt: opt, note: note}; }
    order = order.filter(function (k) { return k !== key; }); order.push(key);
    cart[key].qty++; update();
  }
  document.querySelectorAll('.mitem').forEach(function (el) {
    var id = +el.dataset.id;
    el.querySelector('.plus').onclick = function () {
      if (el.dataset.opts && window.qlqOptions) {
        qlqOptions(JSON.parse(el.dataset.opts), el.dataset.name, +el.dataset.price, function (r) {
          put(id + '#' + encodeURIComponent(JSON.stringify(r.sel)), id, r.label, r.price, r.sel, r.note);
        });
        return;
      }
      put(String(id), id, el.dataset.name, +el.dataset.price, null, '');
    };
    el.querySelector('.minus').onclick = function () {
      for (var i = order.length - 1; i >= 0; i--) {
        var c = cart[order[i]];
        if (c && c.id === id && c.qty > 0) { c.qty--; if (!c.qty) { delete cart[order[i]]; order.splice(i, 1); } break; }
      }
      update();
    };
  });
  document.getElementById('review').onclick = function () {
    document.getElementById('sendForm').hidden = false; update();
    document.getElementById('sendForm').scrollIntoView({behavior: 'smooth'});
  };
  <?php if ($error && !empty($keep)): ?>
  // Báo lỗi: giữ nguyên các món đã chọn và thông tin đã nhập
  <?= json_encode($keep, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>.forEach(function (r) {
    cart[r.key] = {id: r.id, qty: r.qty, name: r.name, price: r.price, opt: r.opt, note: r.note}; order.push(r.key);
  });
  document.getElementById('sendForm').hidden = false;
  <?php endif; ?>
  document.getElementById('back').onclick = function () { document.getElementById('sendForm').hidden = true; update(); window.scrollTo(0, 0); };
  update();
})();
</script>
<?= form_keep_script() ?></body></html>
