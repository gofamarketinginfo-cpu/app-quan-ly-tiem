<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$hotline = setting('hotline');
$zalo = setting('zalo');
$tagline = setting('tagline', 'Phần mềm quản lý miễn phí cho tiệm nail, salon tóc, spa, nhà hàng, quán cà phê');
?><!DOCTYPE html>
<html lang="vi">
<head>
<?php head_tags(brand() . ' · ' . $tagline); ?>
<meta name="description" content="<?= h($tagline) ?>. Bán hàng, đặt lịch online, khách hàng, doanh thu. Dùng ngay trên điện thoại, không cần cài đặt.">
</head>
<body class="home">
<header class="hero">
  <nav class="hnav">
    <b class="logo"><?= h(brand()) ?></b>
    <span><a href="<?= url('login') ?>">Đăng nhập</a> <a class="btn small" href="<?= url('register') ?>">Đăng ký miễn phí</a></span>
  </nav>
  <div class="hero-in">
    <h1><?= h($tagline) ?></h1>
    <p>Bán hàng, in hóa đơn có mã QR chuyển khoản, đặt lịch online, quản lý khách hàng và doanh thu. Dùng ngay trên điện thoại, không cần cài đặt, <b>miễn phí trọn đời</b> cho tiệm nhỏ.</p>
    <a class="btn big" href="<?= url('register') ?>">Tạo tiệm miễn phí trong 1 phút</a>
  </div>
</header>

<main class="wrap">
  <h2 class="c">Chọn ngành của bạn</h2>
  <div class="industries">
    <?php foreach (INDUSTRIES as $k => $it): ?>
      <a class="ind" href="<?= url('register', ['nganh' => $k]) ?>"><span><i><?= $it['icon'] ?></i><?= h($it['name']) ?></span></a>
    <?php endforeach; ?>
  </div>

  <h2 class="c">Có gì trong gói Free?</h2>
  <div class="features">
    <div class="card"><b>🧾 Bán hàng nhanh</b><p>Bấm chọn dịch vụ, món, tính tiền, giảm giá. Hóa đơn in được hoặc gửi link qua Zalo.</p></div>
    <div class="card"><b>📱 QR chuyển khoản</b><p>Hóa đơn tự hiện mã VietQR đúng số tiền, khách quét là chuyển, không nhầm lẫn.</p></div>
    <div class="card"><b>📅 Đặt lịch online</b><p>Tiệm nail, tóc, spa có link đặt lịch riêng. Khách tự chọn dịch vụ, thợ, giờ trống.</p></div>
    <div class="card"><b>🍽️ Quản lý bàn</b><p>Nhà hàng, quán cà phê chọn bàn khi gọi món, theo dõi bàn đang phục vụ.</p></div>
    <div class="card"><b>👥 Khách hàng</b><p>Lưu khách theo số điện thoại, xem lịch sử, bấm một nút để nhắn Zalo.</p></div>
    <div class="card"><b>📊 Doanh thu</b><p>Xem doanh thu theo ngày, tiền mặt và chuyển khoản, món bán chạy.</p></div>
  </div>

  <h2 class="c">Bảng giá</h2>
  <div class="pricing">
    <div class="card"><h3>Free</h3><div class="price">0 đ</div>
      <ul><li>1 chi nhánh, 3 người dùng</li><li>100 dịch vụ / món</li><li>300 lịch hẹn mỗi tháng</li><li>Doanh thu 30 ngày</li></ul>
      <a class="btn full" href="<?= url('register') ?>">Dùng miễn phí</a></div>
    <div class="card"><h3>Cơ bản</h3><div class="price"><?= h(setting('price_basic', '99.000')) ?> đ<small>/tháng</small></div>
      <ul><li>Không giới hạn nhân viên, dịch vụ, lịch hẹn</li><li>Báo cáo toàn bộ lịch sử</li><li>Tích điểm khách hàng (sắp có)</li></ul></div>
    <div class="card"><h3>Pro</h3><div class="price"><?= h(setting('price_pro', '199.000')) ?> đ<small>/tháng</small></div>
      <ul><li>Mọi thứ trong gói Cơ bản</li><li>Tự động nhắc lịch qua Zalo (sắp có)</li><li>Nhiều chi nhánh (sắp có)</li></ul></div>
  </div>

  <div class="card c install-tip">
    <b>Dùng như app trên điện thoại</b>
    <p>Mở trang này bằng Chrome (Android) hoặc Safari (iPhone), chọn <b>"Thêm vào màn hình chính"</b>. Biểu tượng tiệm sẽ nằm trên màn hình như một app.</p>
    <button class="btn alt" id="installBtn" hidden>Cài app lên điện thoại</button>
  </div>
</main>
<footer class="foot">
  <?= h(brand()) ?>
  <?php if ($hotline): ?> · Hotline: <a href="tel:<?= h($hotline) ?>"><?= h($hotline) ?></a><?php endif; ?>
  <?php if ($zalo): ?> · <a href="<?= h(zalo_link($zalo)) ?>" target="_blank">Zalo hỗ trợ</a><?php endif; ?>
</footer>
<script>
var deferred;
window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; document.getElementById('installBtn').hidden = false; });
document.getElementById('installBtn').onclick = function () { if (deferred) { deferred.prompt(); deferred = null; this.hidden = true; } };
</script>
</body>
</html>
