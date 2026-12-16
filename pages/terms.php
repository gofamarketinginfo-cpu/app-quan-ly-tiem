<?php
/** Điều khoản sử dụng (trang công khai). */
$hotline = setting('hotline');
$zalo = setting('zalo');
$contact = trim(($hotline ? 'hotline ' . $hotline : '') . ($hotline && $zalo ? ' hoặc ' : '') . ($zalo ? 'Zalo ' . $zalo : '')) ?: 'chúng tôi qua thông tin trên trang chủ';
layout_start('Điều khoản sử dụng', false);
?>
<div class="narrow wide-ok legal">
  <p><a href="index.php">← Trang chủ</a> · <a href="<?= url('privacy') ?>">Chính sách bảo mật</a></p>
  <h1>Điều khoản sử dụng</h1>
  <p class="muted">Cập nhật ngày 16/12/2026</p>
  <div class="card">
  <h2>1. Dịch vụ</h2>
  <p><?= h(brand()) ?> là phần mềm quản lý bán hàng, đặt lịch, gọi món trên web dành cho tiệm nhỏ.
    Gói Free miễn phí với giới hạn ghi trên trang chủ. Gói trả phí mở thêm tính năng, thu theo tháng.</p>

  <h2>2. Tài khoản</h2>
  <ul>
    <li>Chủ tiệm đăng ký bằng số điện thoại thật và chịu trách nhiệm giữ mật khẩu của mình và của nhân viên.</li>
    <li>Chủ tiệm tự quyết định nhân viên nào được dùng phần mềm và được xem doanh thu.</li>
    <li>Không dùng phần mềm cho hoạt động trái pháp luật, không cố truy cập dữ liệu của tiệm khác.</li>
  </ul>

  <h2>3. Dữ liệu thuộc về chủ tiệm</h2>
  <ul>
    <li>Mọi dữ liệu bán hàng, doanh thu, khách hàng mà tiệm nhập vào là <b>tài sản của chủ tiệm</b>.</li>
    <li>Chúng tôi không bán, không chia sẻ, không dùng dữ liệu này để cạnh tranh với tiệm. Chi tiết xem <a href="<?= url('privacy') ?>">Chính sách bảo mật</a>.</li>
    <li>Khi thu thập số điện thoại, thông tin của khách, tiệm cần cho khách biết mục đích (VD: lưu lịch hẹn, tích điểm, nhắn Zalo chăm sóc) theo quy định bảo vệ dữ liệu cá nhân.</li>
  </ul>

  <h2>4. Gói trả phí</h2>
  <ul>
    <li>Giá gói ghi trên trang chủ. Khi hết hạn mà chưa gia hạn, tiệm tự chuyển về gói Free, <b>dữ liệu vẫn giữ nguyên</b>.</li>
    <li>Thay đổi giá (nếu có) được báo trước ít nhất 30 ngày.</li>
  </ul>

  <h2>5. Ngừng sử dụng</h2>
  <ul>
    <li>Chủ tiệm có thể ngừng dùng bất cứ lúc nào, yêu cầu bản sao dữ liệu hoặc yêu cầu xóa vĩnh viễn.</li>
    <li>Chúng tôi có thể khóa tài khoản vi phạm điều khoản, sau khi đã báo cho chủ tiệm (trừ trường hợp khẩn cấp hoặc theo yêu cầu của cơ quan nhà nước).</li>
  </ul>

  <h2>6. Giới hạn trách nhiệm</h2>
  <p>Chúng tôi cố gắng để phần mềm chạy ổn định và sao lưu dữ liệu thường xuyên, nhưng không bảo đảm phần mềm không bao giờ gián đoạn.
    Chủ tiệm nên định kỳ kiểm tra số liệu. Chúng tôi không chịu trách nhiệm về nội dung, giá cả do tiệm tự nhập.</p>

  <h2>7. Thay đổi điều khoản</h2>
  <p>Khi điều khoản thay đổi, chúng tôi cập nhật ngày ở đầu trang và thông báo cho chủ tiệm nếu thay đổi quan trọng.</p>

  <h2>8. Liên hệ</h2>
  <p>Xin liên hệ <?= h($contact) ?>.</p>
  </div>
</div>
<?php layout_end();
