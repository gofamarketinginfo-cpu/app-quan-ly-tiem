<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$hotline = setting('hotline');
$zalo = setting('zalo');
$fl = PLAN_LIMITS['free'];
$freeItems = [
    ['🧾', 'Bán hàng, in hóa đơn', 'Không giới hạn hóa đơn. In máy in nhiệt 80mm, 58mm hoặc A6, gửi link hóa đơn qua Zalo.'],
    ['📱', 'QR chuyển khoản trên hóa đơn', 'Mã VietQR đúng số tiền, khách quét là chuyển, không nhầm lẫn.'],
    ['📅', 'Đặt lịch online', $fl['bookings_month'] >= 100000 ? 'Không giới hạn lịch hẹn. Khách tự chọn dịch vụ, người làm, giờ trống.' : $fl['bookings_month'] . ' lịch hẹn mỗi tháng. Khách tự chọn dịch vụ, người làm, giờ trống.'],
    ['🍽️', 'Gọi món bằng QR tại bàn', 'Khách quét mã, tự gọi món. Màn hình bếp / pha chế nhận món ngay.'],
    ['👥', 'Khách hàng, công nợ, thẻ liệu trình', 'Lưu khách theo số điện thoại, lịch sử mua, ghi nợ, gói buổi / thẻ thành viên.'],
    ['📦', 'Kho hàng', 'Nhập hàng theo thùng, quét mã vạch, cảnh báo sắp hết, xem hàng đã dùng.'],
    ['💰', 'Doanh thu, sổ thu chi, chốt ca', 'Tự chọn từ ngày đến ngày (tối đa 3 tháng mỗi lần) để xem doanh thu, tiền mặt / chuyển khoản, lãi gộp, sổ thu chi. Đối chiếu tiền cuối ca.'],
    ['🧑‍🤝‍🧑', 'Nhân viên và phân quyền', 'Đến ' . $fl['users'] . ' tài khoản. Nhân viên chỉ bán hàng, doanh thu chỉ chủ tiệm xem.'],
    ['🗂️', number_format($fl['products'], 0, ',', '.') . ' dịch vụ / món / sản phẩm', 'Có sẵn danh sách mẫu theo ngành, chỉ cần sửa giá cho đúng tiệm.'],
    ['📊', 'Xuất Excel, nhật ký, sao lưu', 'Tải doanh thu, hóa đơn, sổ thu chi, khách hàng về máy (mỗi lần tối đa 3 tháng). Dữ liệu được sao lưu tự động mỗi đêm.'],
    ['💬', 'Hỗ trợ miễn phí qua Zalo', 'Bấm nút Hỗ trợ trong app để nhắn Zalo, được trả lời nhanh.'],
];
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
    <span class="logo"><?= brand_html() ?></span>
    <span class="hnav-r"><?php if ($zalo): ?><a class="hnav-zalo" href="<?= h(zalo_link($zalo)) ?>" target="_blank" rel="noopener" title="Nhắn Zalo hỗ trợ"><i>Zalo</i><span>Hỗ trợ</span></a><?php endif; ?><a class="login-link guide-link" href="<?= url('guide') ?>">Hướng dẫn</a><a class="login-link" href="<?= url('login') ?>">Đăng nhập</a><a class="btn small" href="<?= url('register') ?>">Đăng ký miễn phí</a></span>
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
    <div class="sec-head"><span class="kicker">Tính năng nổi bật</span><h2>Bán hàng nhanh, khách hài lòng</h2><p>Đủ để vận hành tiệm hằng ngày, không tốn đồng nào.</p></div>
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
    <div class="sec-head"><span class="kicker">Bắt đầu</span><h2>3 bước là dùng được</h2><p>Mỗi ngành có bản <a href="<?= url('guide') ?>">hướng dẫn sử dụng</a> riêng, đọc khoảng 5 phút.</p></div>
    <div class="steps">
      <div class="step"><b>Đăng ký</b><p>Chọn ngành, nhập tên tiệm và số điện thoại.</p></div>
      <div class="step"><b>Thêm dịch vụ / món</b><p>Dùng danh sách mẫu có sẵn, sửa giá cho đúng tiệm.</p></div>
      <div class="step"><b>Bán hàng</b><p>Tạo hóa đơn, nhận lịch hẹn, nhận đơn gọi món ngay.</p></div>
    </div>
  </section>

  <section class="sec" id="huong-dan">
    <div class="sec-head"><span class="kicker">Hướng dẫn sử dụng</span><h2>Hướng dẫn riêng cho từng ngành</h2><p>Từng bước từ lúc tạo tiệm, thêm dịch vụ / món, đến công việc hằng ngày và cuối tháng.</p></div>
    <div class="guide-chips">
      <?php foreach (INDUSTRIES as $k => $it): ?><a href="<?= url('guide', ['nganh' => $k]) ?>"><i><?= $it['icon'] ?></i><?= h($it['name']) ?></a><?php endforeach; ?>
    </div>
  </section>

  <section class="sec" id="mien-phi">
    <div class="sec-head"><span class="kicker">Gói miễn phí</span><h2>Gói miễn phí gồm những gì?</h2><p>Đủ để quản lý trọn vẹn một tiệm nhỏ (1 cửa hàng, chưa gồm chi nhánh). Không giới hạn thời gian, không cần thẻ ngân hàng.</p></div>
    <div class="free-list">
      <?php foreach ($freeItems as [$fi, $ft, $fd]): ?>
        <div class="free-item"><i><?= $fi ?></i><span><b><?= h($ft) ?></b><small><?= h($fd) ?></small></span></div>
      <?php endforeach; ?>
    </div>
    <p class="free-note"><a class="btn big" href="<?= url('register') ?>">Tạo tiệm miễn phí →</a></p>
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
  · <a href="<?= url('guide') ?>">Hướng dẫn sử dụng</a> · <a href="<?= url('privacy') ?>">Chính sách bảo mật</a> · <a href="<?= url('terms') ?>">Điều khoản sử dụng</a>
</footer>
<script>
var deferred;
window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; document.getElementById('installBtn').hidden = false; });
document.getElementById('installBtn').onclick = function () { if (deferred) { deferred.prompt(); deferred = null; this.hidden = true; } };
</script>
</body>
</html>
