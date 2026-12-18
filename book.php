<?php
require __DIR__ . '/inc/bootstrap.php';
check_schema();

$slug = (string)($_GET['s'] ?? $_POST['s'] ?? '');
$shop = q('SELECT * FROM shops WHERE slug = ?', [$slug])->fetch();
if (!$shop || !$shop['booking_enabled'] || $shop['status'] !== 'active' || !feature('booking', $shop)) {
    http_response_code(404);
    exit('Không tìm thấy trang đặt lịch.');
}
$sid = (int)$shop['id'];
$place = place_word($shop);
$services = q('SELECT id, name, price, duration_min, image, description FROM products p WHERE shop_id = ? AND active = 1 AND is_service = 1 AND is_material = 0 ORDER BY ' . GROUP_ORDER_SQL, [$sid])->fetchAll();
$staffList = q('SELECT id, name FROM users WHERE shop_id = ? AND active = 1 AND bookable = 1 ORDER BY name', [$sid])->fetchAll();
$serviceById = array_column($services, null, 'id');
$staffIds = array_map('intval', array_column($staffList, 'id'));

/** Lấy danh sách dịch vụ khách chọn ("3,5,7"), chỉ giữ dịch vụ có thật của tiệm, tối đa 10. */
function pick_services(string $raw, array $serviceById): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
    return array_slice(array_values(array_filter($ids, fn($id) => isset($serviceById[$id]))), 0, 10);
}

function services_duration(array $ids, array $serviceById): int
{
    return (int)array_sum(array_map(fn($id) => (int)$serviceById[$id]['duration_min'], $ids));
}

function valid_date(string $d): bool
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d >= date('Y-m-d') && $d <= date('Y-m-d', strtotime('+60 days'));
}

// API lấy khung giờ trống
if (isset($_GET['slots'])) {
    header('Content-Type: application/json; charset=utf-8');
    $date = (string)($_GET['date'] ?? '');
    $ids = pick_services((string)($_GET['products'] ?? $_GET['product'] ?? ''), $serviceById);
    $staff = (int)($_GET['staff'] ?? 0);
    if (!valid_date($date) || !$ids) {
        echo '[]';
        exit;
    }
    echo json_encode(free_slots($shop, $date, services_duration($ids, $serviceById), in_array($staff, $staffIds, true) ? $staff : null));
    exit;
}

$error = '';
$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = post('name');
    $phone = normalize_phone(post('phone'));
    $ids = pick_services((string)post('product_ids'), $serviceById);
    $staff = (int)post('staff_id', 0);
    $staff = in_array($staff, $staffIds, true) ? $staff : null;
    $date = post('date');
    $time = post('time');
    $_SESSION['book_count'] = array_filter($_SESSION['book_count'] ?? [], fn($t) => $t > time() - 3600);

    if (post('website') !== '') {
        $error = 'Yêu cầu không hợp lệ.'; // bẫy bot
    } elseif (count($_SESSION['book_count']) >= 5 || attempts_count('book', $sid . '|' . client_ip(), 60) >= 5) {
        $error = 'Bạn đã đặt quá nhiều lịch. Vui lòng gọi trực tiếp cho ' . $place . '.';
    } elseif (valid_phone($phone) && (int)q(
        "SELECT COUNT(*) FROM bookings b JOIN customers c ON c.id = b.customer_id
         WHERE b.shop_id = ? AND c.phone = ? AND b.status = 'pending' AND b.start_at >= NOW()", [$sid, $phone])->fetchColumn() >= 3) {
        $error = 'Số điện thoại này đang có 3 lịch chờ xác nhận. Vui lòng chờ ' . $place . ' xác nhận hoặc gọi trực tiếp cho ' . $place . '.';
    } elseif (mb_strlen($name) < 2) {
        $error = 'Vui lòng nhập họ tên.';
        $errField = 'name';
    } elseif (!valid_phone($phone)) {
        $error = 'Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).';
        $errField = 'phone';
    } elseif (!$ids || !valid_date($date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
        $error = 'Vui lòng chọn dịch vụ, ngày và giờ.';
        $errField = valid_date($date) ? null : 'date';
    } elseif (bookings_this_month($sid) >= limit_of('bookings_month', $shop)) {
        $error = mb_convert_case(mb_substr($place, 0, 1), MB_CASE_UPPER) . mb_substr($place, 1) . ' tạm thời không nhận thêm lịch online. Vui lòng gọi trực tiếp cho ' . $place . '.';
    } else {
        $dur = max((int)$shop['slot_minutes'], services_duration($ids, $serviceById));
        if (!in_array($time, free_slots($shop, $date, $dur, $staff), true)) {
            $error = 'Khung giờ này vừa có người đặt. Vui lòng chọn giờ khác. Thông tin bạn nhập vẫn được giữ nguyên.';
        } else {
            $start = $date . ' ' . $time . ':00';
            $end = date('Y-m-d H:i:s', strtotime($start) + $dur * 60);
            if (!$staff && $staffIds) {
                $staff = pick_free_staff($sid, $start, $end);
            }
            $cid = find_or_create_customer($sid, $name, $phone);
            q(
                "INSERT INTO bookings (shop_id, customer_id, staff_id, product_id, product_ids, start_at, end_at, status, source, note)
                 VALUES (?,?,?,?,?,?,?, 'pending', 'web', ?)",
                [$sid, $cid, $staff, $ids[0], implode(',', $ids), $start, $end, mb_substr(post('note'), 0, 250) ?: null]
            );
            $_SESSION['book_count'][] = time();
            attempt_add('book', $sid . '|' . client_ip());
            // Nhớ tên + SĐT để khách bấm "Đặt lịch khác" không phải gõ lại
            $_SESSION['book_who'] = ['name' => $name, 'phone' => $phone];
            $done = ['service' => implode(', ', array_map(fn($id) => $serviceById[$id]['name'], $ids)), 'when' => date('H:i d/m/Y', strtotime($start))];
        }
    }
}
?><!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-180.png"><title>Đặt lịch · <?= h($shop['name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>"></head>
<body class="book-page">
<header class="bhead">
  <div class="bicon"><?= industry($shop)['icon'] ?></div>
  <h1><?= h($shop['name']) ?></h1>
  <p>Đặt <?= h(mb_strtolower(industry($shop)['booking_word'])) ?> online<?php if ($shop['address']): ?> · <?= h($shop['address']) ?><?php endif; ?></p>
</header>
<main class="wrap narrow">

<?php if ($done): ?>
  <div class="card c">
    <div class="done-ico">✓</div>
    <h2>Đặt lịch thành công!</h2>
    <p><b><?= h($done['service']) ?></b> lúc <b><?= h($done['when']) ?></b></p>
    <p class="muted"><?= h(mb_convert_case(mb_substr($place, 0, 1), MB_CASE_UPPER) . mb_substr($place, 1)) ?> sẽ liên hệ để xác nhận.<?php if ($shop['phone']): ?> Cần đổi lịch vui lòng gọi <?= h($shop['phone']) ?>.<?php endif; ?></p>
    <div class="done-btns">
      <a class="btn" href="book.php?s=<?= h(rawurlencode($slug)) ?>">+ Đặt lịch khác</a>
      <?php if ($shop['phone']): ?><a class="btn alt" href="<?= h(zalo_link($shop['phone'])) ?>">Nhắn Zalo cho <?= h($place) ?></a><?php endif; ?>
    </div>
  </div>
<?php elseif (!$services): ?>
  <div class="card c"><p><?= h(mb_convert_case(mb_substr($place, 0, 1), MB_CASE_UPPER) . mb_substr($place, 1)) ?> chưa mở đặt lịch online. Vui lòng gọi <?= h($shop['phone']) ?>.</p></div>
<?php else: ?>
  <?php if ($error): form_error($error, $errField ?? null); ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <form method="post" class="card" id="bf">
    <?= csrf_field() ?>
    <input type="hidden" name="s" value="<?= h($slug) ?>">
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
    <?php $picked = $error ? pick_services((string)post('product_ids'), $serviceById) : []; ?>
    <div class="label">Chọn dịch vụ <span class="muted">(chọn được nhiều)</span></div>
    <input type="hidden" name="product_ids" id="product" value="<?= h(implode(',', $picked)) ?>">
    <div class="svclist">
      <?php foreach ($services as $s): ?>
        <button type="button" class="svc <?= in_array((int)$s['id'], $picked, true) ? 'on' : '' ?>" data-id="<?= $s['id'] ?>" data-price="<?= (int)$s['price'] ?>" data-min="<?= (int)$s['duration_min'] ?>" aria-pressed="<?= in_array((int)$s['id'], $picked, true) ? 'true' : 'false' ?>">
          <span class="svc-check" aria-hidden="true">✓</span>
          <?= product_thumb($s, 'mimg') ?>
          <span class="minfo"><b><?= h($s['name']) ?></b><?php if ($s['description']): ?><small><?= h($s['description']) ?></small><?php endif; ?>
            <span><?= money($s['price']) ?><?= $s['duration_min'] ? ' · ' . (int)$s['duration_min'] . ' phút' : '' ?></span></span>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="svc-sum" id="svcsum" hidden></div>
    <?php if (count($staffList) > 1): ?>
    <label><?= h(industry($shop)['staff_word']) ?>
      <select name="staff_id" id="staff"><option value="0">Bất kỳ</option>
        <?php foreach ($staffList as $s): ?><option value="<?= $s['id'] ?>"><?= h($s['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label>Ngày<input type="date" name="date" id="date" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= h(post('date') ?: date('Y-m-d')) ?>"></label>
    <div class="label">Chọn giờ</div>
    <div id="slots" class="slots"><span class="muted">Chọn dịch vụ để xem giờ trống.</span></div>
    <input type="hidden" name="time" id="time" required>
    <?php $who = $_SESSION['book_who'] ?? []; ?>
    <label>Họ tên<input name="name" required value="<?= h(post('name') ?: ($who['name'] ?? '')) ?>"></label>
    <label>Số điện thoại<input name="phone" inputmode="tel" required value="<?= h(post('phone') ?: ($who['phone'] ?? '')) ?>"></label>
    <label>Ghi chú<input name="note" value="<?= h(post('note')) ?>"></label>
    <button class="btn full">Đặt lịch</button>
  </form>
  <script>
  (function () {
    var p = document.getElementById('product'), d = document.getElementById('date'), st = document.getElementById('staff'),
        box = document.getElementById('slots'), t = document.getElementById('time'), keepT = <?= json_encode($error ? post('time') : '') ?>;
    function load() {
      t.value = '';
      if (!p.value || !d.value) { box.innerHTML = '<span class="muted">Chọn dịch vụ để xem giờ trống.</span>'; return; }
      box.innerHTML = '<span class="muted">Đang tải...</span>';
      var u = 'book.php?s=<?= rawurlencode($slug) ?>&slots=1&products=' + encodeURIComponent(p.value) + '&date=' + d.value + '&staff=' + (st ? st.value : 0);
      fetch(u).then(function (r) { return r.json(); }).then(function (list) {
        if (!list.length) { box.innerHTML = '<span class="muted">Hết giờ trống ngày này, vui lòng chọn ngày khác.</span>'; return; }
        box.innerHTML = '';
        list.forEach(function (h) {
          var b = document.createElement('button'); b.type = 'button'; b.textContent = h; b.className = 'slot';
          b.onclick = function () { box.querySelectorAll('.slot').forEach(function (x) { x.classList.remove('on'); }); b.classList.add('on'); t.value = h; };
          box.appendChild(b);
          if (keepT && h === keepT) { b.classList.add('on'); t.value = h; } // giữ giờ đã chọn khi báo lỗi
        });
      });
    }
    var sum = document.getElementById('svcsum');
    function money(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' đ'; }
    function sync() {
      var on = Array.prototype.slice.call(document.querySelectorAll('.svc.on'));
      p.value = on.map(function (x) { return x.dataset.id; }).join(',');
      var price = 0, min = 0;
      on.forEach(function (x) { price += +x.dataset.price; min += +x.dataset.min; });
      sum.hidden = !on.length;
      sum.textContent = 'Đã chọn ' + on.length + ' dịch vụ · ' + money(price) + (min ? ' · khoảng ' + min + ' phút' : '');
    }
    document.querySelectorAll('.svc').forEach(function (b) {
      b.onclick = function () {
        if (!b.classList.contains('on') && document.querySelectorAll('.svc.on').length >= 10) { alert('Chọn tối đa 10 dịch vụ.'); return; }
        b.classList.toggle('on'); b.setAttribute('aria-pressed', b.classList.contains('on')); sync(); load();
      };
    });
    sync();
    d.onchange = load; if (st) st.onchange = load;
    document.getElementById('bf').onsubmit = function (e) { if (!p.value) { e.preventDefault(); alert('Vui lòng chọn dịch vụ.'); return; } if (!t.value) { e.preventDefault(); alert('Vui lòng chọn giờ hẹn.'); } };
    load();
  })();
  </script>
<?php endif; ?>
<p class="poweredby"><a href="index.php" target="_blank"><img src="assets/logo.svg" alt="" width="16" height="16">Phần mềm <?= h(brand()) ?></a></p>
</main><?= form_keep_script() ?></body></html>
