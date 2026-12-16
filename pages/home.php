<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$hotline = setting('hotline');
$zalo = setting('zalo');
$tagline = setting('tagline', 'Phần mềm quản lý bán hàng miễn phí cho cửa hàng, quán ăn, salon, phòng khám, phòng tập');
?><!DOCTYPE html>
<html lang="vi">
<head>
<?php head_tags(brand() . ' · ' . $tagline); ?>
<meta name="description" content="<?= h($tagline) ?>. Bán hàng, đặt lịch online, khách hàng, doanh thu. Dùng ngay trên điện thoại, không cần cài đặt.">
</head>
<body class="home">
<header class="hero">
  <nav class="hnav">
    <span class="logo"><span class="logo-mark">Q</span><?= h(brand()) ?></span>
    <span><a class="login-link" href="<?= url('login') ?>">Đăng nhập</a><a class="btn small" href="<?= url('register') ?>">Đăng ký miễn phí</a></span>
  </nav>
  <div class="hero-grid">
    <div class="hero-in">
      <span class="pill">✨ Miễn phí trọn đời cho tiệm nhỏ</span>
      <h1><?= h($tagline) ?></h1>
      <p>Bán hàng, in hóa đơn có mã QR chuyển khoản, đặt lịch online, khách tự gọi món bằng QR, quản lý khách hàng và doanh thu. Dùng ngay trên điện thoại, không cần cài đặt.</p>
      <div class="hero-cta">
        <a class="btn big" href="<?= url('register') ?>">Tạo tiệm miễn phí trong 1 phút →</a>
        <a class="btn ghost" href="<?= url('login') ?>">Tôi đã có tài khoản</a>
      </div>
      <div class="trust"><span>Không cần thẻ</span><span>Không cài đặt</span><span>Dùng trên mọi điện thoại</span></div>
    </div>
    <div class="mock" aria-hidden="true">
      <div class="mock-top"><span class="brand-ico">💅</span><div><b>Mai Anh Nail</b><small>Tổng quan hôm nay</small></div></div>
      <div class="mock-stats"><div><span>Doanh thu hôm nay</span><b>3.450.000 đ</b></div><div><span>Lịch hẹn</span><b>12</b></div></div>
      <div class="mock-row"><i>💅</i><span>Sơn gel tay · Chị Lan</span><em>150.000 đ</em></div>
      <div class="mock-row"><i>✨</i><span>Đắp bột · Chị Hoa</span><em>300.000 đ</em></div>
      <div class="mock-row"><i>🌸</i><span>Vẽ móng · Chị Ngọc</span><em>120.000 đ</em></div>
      <div class="mock-float"><i>🔔</i><div><b>Bàn 5 vừa gọi món</b><br><span class="muted">2 món · 85.000 đ</span></div></div>
    </div>
  </div>
</header>

<main class="wrap">
  <section class="sec">
    <div class="sec-head"><span class="kicker">Dành cho mọi tiệm nhỏ</span><h2>Chọn ngành của bạn</h2><p>Mỗi ngành có sẵn chức năng và dịch vụ mẫu phù hợp, bắt đầu dùng ngay.</p></div>
    <div class="indgroups">
      <?php foreach (industries_by_group() as $g => $list): ?>
        <div class="indgroup">
          <div class="indgroup-head"><i><?= INDUSTRY_GROUPS[$g]['icon'] ?></i><h3><?= h(INDUSTRY_GROUPS[$g]['name']) ?></h3></div>
          <?php foreach ($list as $k => $it): ?>
            <a class="indrow" href="<?= url('register', ['nganh' => $k]) ?>"><i><?= $it['icon'] ?></i><span><b><?= h($it['name']) ?></b><small><?= h($it['desc']) ?></small></span><em>→</em></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="sec">
    <div class="sec-head"><span class="kicker">Tính năng</span><h2>Có gì trong gói Free?</h2><p>Đủ để vận hành tiệm hằng ngày, không tốn đồng nào.</p></div>
    <div class="features">
      <div class="card"><div class="fi">🧾</div><b>Bán hàng nhanh</b><p>Bấm chọn dịch vụ, món, tính tiền, giảm giá. Hóa đơn in được hoặc gửi link qua Zalo.</p></div>
      <div class="card"><div class="fi">📱</div><b>QR chuyển khoản</b><p>Hóa đơn tự hiện mã VietQR đúng số tiền, khách quét là chuyển, không nhầm lẫn.</p></div>
      <div class="card"><div class="fi">📅</div><b>Đặt lịch online</b><p>Salon, spa, phòng khám, phòng tập, tiệm sửa xe có link đặt lịch riêng. Khách tự chọn dịch vụ, người làm, giờ trống.</p></div>
      <div class="card"><div class="fi">🍽️</div><b>Gọi món bằng QR</b><p>Mỗi bàn có mã QR riêng. Khách quét, tự chọn món, tiệm nhận đơn ngay trên điện thoại.</p></div>
      <div class="card"><div class="fi">👥</div><b>Khách hàng</b><p>Lưu khách theo số điện thoại, xem lịch sử, bấm một nút để nhắn Zalo.</p></div>
      <div class="card"><div class="fi">📊</div><b>Doanh thu</b><p>Xem doanh thu theo ngày, tiền mặt và chuyển khoản, món bán chạy.</p></div>
    </div>
  </section>

  <section class="sec">
    <div class="sec-head"><span class="kicker">Bảo mật</span><h2>Doanh thu của tiệm, chỉ chủ tiệm biết</h2><p>Dữ liệu là của bạn. Chúng tôi không bán, không chia sẻ, không xem doanh thu của tiệm.</p></div>
    <div class="privacy-band">
      <div class="card"><div class="fi">🔒</div><b>Quản trị không xem được doanh thu</b><p>Trang quản trị của chúng tôi chỉ thấy tên tiệm và gói. Không thấy số tiền, hóa đơn hay khách hàng.</p></div>
      <div class="card"><div class="fi">👤</div><b>Nhân viên chỉ bán hàng</b><p>Nhân viên tạo hóa đơn, thu tiền. Doanh thu và báo cáo chỉ chủ tiệm xem, trừ khi bạn cho phép.</p></div>
      <div class="card"><div class="fi">🗂️</div><b>Dữ liệu thuộc về bạn</b><p>Yêu cầu bản sao hoặc xóa vĩnh viễn bất cứ lúc nào. <a href="<?= url('privacy') ?>">Xem chính sách bảo mật</a>.</p></div>
    </div>
  </section>

  <section class="sec">
    <div class="sec-head"><span class="kicker">Bắt đầu</span><h2>3 bước là dùng được</h2></div>
    <div class="steps">
      <div class="step"><b>Đăng ký</b><p>Chọn ngành, nhập tên tiệm và số điện thoại.</p></div>
      <div class="step"><b>Thêm dịch vụ / món</b><p>Dùng danh sách mẫu có sẵn, sửa giá cho đúng tiệm.</p></div>
      <div class="step"><b>Bán hàng</b><p>Tạo hóa đơn, nhận lịch hẹn, nhận đơn gọi món ngay.</p></div>
    </div>
  </section>

  <section class="sec">
    <div class="sec-head"><span class="kicker">Bảng giá</span><h2>Bắt đầu miễn phí, nâng cấp khi cần</h2></div>
    <div class="pricing">
      <div class="card featured"><h3>Free</h3><div class="price">0 đ</div>
        <ul><li>1 chi nhánh, 3 người dùng</li><li>100 dịch vụ / món</li><li>300 lịch hẹn mỗi tháng</li><li>Doanh thu 30 ngày</li></ul>
        <a class="btn full" href="<?= url('register') ?>">Dùng miễn phí</a></div>
      <div class="card"><h3>Cơ bản</h3><div class="price"><?= h(setting('price_basic', '99.000')) ?> đ<small>/tháng</small></div>
        <ul><li>Không giới hạn nhân viên, dịch vụ, lịch hẹn</li><li>Báo cáo toàn bộ lịch sử</li><li>Tích điểm khách hàng (sắp có)</li></ul></div>
      <div class="card"><h3>Pro</h3><div class="price"><?= h(setting('price_pro', '199.000')) ?> đ<small>/tháng</small></div>
        <ul><li>Mọi thứ trong gói Cơ bản</li><li>Tự động nhắc lịch qua Zalo (sắp có)</li><li>Nhiều chi nhánh (sắp có)</li></ul></div>
    </div>
  </section>

  <div class="card c install-tip">
    <b>📲 Dùng như app trên điện thoại</b>
    <p>Mở trang này bằng Chrome (Android) hoặc Safari (iPhone), chọn <b>"Thêm vào màn hình chính"</b>. Biểu tượng tiệm sẽ nằm trên màn hình như một app.</p>
    <button class="btn alt" id="installBtn" hidden>Cài app lên điện thoại</button>
  </div>
</main>
<footer class="foot">
  <?= h(brand()) ?>
  <?php if ($hotline): ?> · Hotline: <a href="tel:<?= h($hotline) ?>"><?= h($hotline) ?></a><?php endif; ?>
  <?php if ($zalo): ?> · <a href="<?= h(zalo_link($zalo)) ?>" target="_blank">Zalo hỗ trợ</a><?php endif; ?>
  · <a href="<?= url('privacy') ?>">Chính sách bảo mật</a> · <a href="<?= url('terms') ?>">Điều khoản sử dụng</a>
</footer>
<script>
var deferred;
window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; document.getElementById('installBtn').hidden = false; });
document.getElementById('installBtn').onclick = function () { if (deferred) { deferred.prompt(); deferred = null; this.hidden = true; } };
</script>
</body>
</html>
