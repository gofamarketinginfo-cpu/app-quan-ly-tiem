<?php
/** Chính sách bảo mật (trang công khai). */
$hotline = setting('hotline');
$zalo = setting('zalo');
$contact = trim(($hotline ? 'hotline ' . $hotline : '') . ($hotline && $zalo ? ' hoặc ' : '') . ($zalo ? 'Zalo ' . $zalo : '')) ?: 'chúng tôi qua thông tin trên trang chủ';
layout_start('Chính sách bảo mật', false);
?>
<div class="narrow wide-ok legal">
  <p><a href="index.php">← Trang chủ</a> · <a href="<?= url('terms') ?>">Điều khoản sử dụng</a></p>
  <h1>Chính sách bảo mật</h1>
  <p class="muted">Cập nhật ngày 16/12/2026</p>

  <div class="card hint">
    <b>Tóm tắt:</b> Dữ liệu bán hàng, doanh thu và khách hàng là của chủ tiệm.
    <?= h(brand()) ?> không bán, không cho thuê, không chia sẻ dữ liệu của tiệm cho bất kỳ ai, và không dùng để cạnh tranh với tiệm.
    Trang quản trị của chúng tôi được thiết kế để <b>không hiển thị doanh thu, hóa đơn hay khách hàng</b> của tiệm.
  </div>

  <div class="card">
  <h2>1. Ai chịu trách nhiệm về dữ liệu</h2>
  <p><?= h(brand()) ?> (gọi là "chúng tôi") cung cấp phần mềm quản lý bán hàng trên web. Với dữ liệu khách hàng của tiệm
    (tên, số điện thoại, lịch hẹn, lịch sử mua), <b>chủ tiệm là bên quyết định</b> thu thập và sử dụng; chúng tôi chỉ là
    <b>bên xử lý dữ liệu</b> theo yêu cầu của chủ tiệm, đúng tinh thần Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15 và
    Nghị định 356/2025/NĐ-CP (thay thế Nghị định 13/2023/NĐ-CP).</p>

  <h2>2. Chúng tôi lưu những dữ liệu gì</h2>
  <ul>
    <li><b>Tài khoản:</b> tên tiệm, ngành, địa chỉ, tên và số điện thoại chủ tiệm, nhân viên. Mật khẩu được mã hóa một chiều, không ai đọc được, kể cả chúng tôi.</li>
    <li><b>Dữ liệu kinh doanh của tiệm:</b> danh mục dịch vụ / món, giá, hóa đơn, doanh thu, lịch hẹn, thông tin khách của tiệm, tài khoản ngân hàng để tạo mã QR.</li>
    <li><b>Dữ liệu kỹ thuật:</b> thời điểm đăng nhập gần nhất, để biết tiệm còn hoạt động và hỗ trợ khi có sự cố.</li>
  </ul>

  <h2>3. Chúng tôi dùng dữ liệu để làm gì</h2>
  <ul>
    <li>Chỉ để phần mềm chạy cho chính tiệm của bạn: bán hàng, in hóa đơn, đặt lịch, báo cáo.</li>
    <li>Liên hệ với chủ tiệm về tài khoản, gói sử dụng, hỗ trợ kỹ thuật.</li>
    <li>Chúng tôi <b>không</b> dùng dữ liệu của tiệm để quảng cáo, không bán, không cho thuê, không chia sẻ cho bên thứ ba,
      không gửi tin nhắn cho khách của tiệm khi chủ tiệm chưa yêu cầu.</li>
  </ul>

  <h2>4. Ai xem được doanh thu của tiệm</h2>
  <ul>
    <li><b>Chủ tiệm:</b> xem được toàn bộ.</li>
    <li><b>Nhân viên:</b> chỉ bán hàng và xem hóa đơn trong ngày. Không xem được doanh thu, báo cáo, trừ khi chủ tiệm cho phép từng người.</li>
    <li><b>Quản trị viên của <?= h(brand()) ?>:</b> trang quản trị chỉ hiện tên tiệm, ngành, gói, trạng thái, số điện thoại liên hệ.
      Khi chủ tiệm cần hỗ trợ cài đặt, quản trị viên vào ở "chế độ hỗ trợ": chỉ chỉnh được danh mục, nhân viên, cài đặt;
      doanh thu, hóa đơn, khách hàng và lịch hẹn bị ẩn.</li>
    <li>Kỹ thuật viên chỉ truy cập trực tiếp cơ sở dữ liệu khi cần sửa lỗi, sao lưu, khôi phục, hoặc khi chủ tiệm yêu cầu, và không sao chép dữ liệu ra ngoài cho mục đích khác.</li>
  </ul>

  <h2>5. Lưu trữ và bảo vệ</h2>
  <ul>
    <li>Dữ liệu lưu trên máy chủ thuê của nhà cung cấp hosting, truy cập qua kết nối mã hóa HTTPS.</li>
    <li>Dữ liệu mỗi tiệm được tách riêng: tiệm này không xem được dữ liệu của tiệm khác.</li>
    <li>Link hóa đơn gửi khách và mã QR gọi món có mã ngẫu nhiên, không đoán được.</li>
    <li>Nếu xảy ra sự cố rò rỉ dữ liệu, chúng tôi sẽ báo cho chủ tiệm và cơ quan có thẩm quyền theo quy định.</li>
  </ul>

  <h2>6. Quyền của chủ tiệm</h2>
  <ul>
    <li>Xem, sửa dữ liệu của tiệm bất cứ lúc nào trong phần mềm.</li>
    <li>Tự tải bản sao dữ liệu của tiệm ra file Excel bất cứ lúc nào (mục <b>Xuất Excel</b>, mỗi lần tối đa 3 tháng), hoặc yêu cầu chúng tôi gửi bản sao toàn bộ dữ liệu.</li>
    <li>Yêu cầu <b>xóa vĩnh viễn</b> tài khoản và toàn bộ dữ liệu. Chúng tôi xóa trong vòng 7 ngày làm việc và xác nhận lại.</li>
    <li>Khách của tiệm muốn xem, sửa hoặc xóa thông tin của mình xin liên hệ trực tiếp với tiệm. Chúng tôi sẽ hỗ trợ tiệm thực hiện.</li>
  </ul>

  <h2>7. Thời gian lưu</h2>
  <p>Dữ liệu được lưu trong thời gian tiệm còn dùng dịch vụ, hoặc đến khi chủ tiệm yêu cầu xóa.
    Một số thông tin có thể được giữ lâu hơn nếu pháp luật yêu cầu.</p>

  <h2>8. Liên hệ</h2>
  <p>Mọi câu hỏi hoặc yêu cầu về dữ liệu, xin liên hệ <?= h($contact) ?>.</p>
  <?php if ($hotline || $zalo): ?><p>
    <?php if ($hotline): ?><a class="btn alt small" href="tel:<?= h($hotline) ?>">Gọi <?= h($hotline) ?></a><?php endif; ?>
    <?php if ($zalo): ?><a class="btn alt small" target="_blank" href="<?= h(zalo_link($zalo)) ?>">Nhắn Zalo</a><?php endif; ?>
  </p><?php endif; ?>
  </div>
</div>
<?php layout_end();
