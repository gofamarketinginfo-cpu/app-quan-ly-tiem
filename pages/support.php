<?php
/** Hỗ trợ: chủ tiệm nhắn Zalo, vào nhóm Zalo, gọi hotline. Link do quản trị nhập trong admin.php > Cài đặt hệ thống. */
$u = require_login();
require_owner();
if (is_support_mode()) {
    redirect(url('dashboard'));
}
$shop = current_shop();
$hotline = setting('hotline');
$zalo = setting('zalo');
$group = setting('support_zalo_group');
$oa = setting('support_zalo_oa');
$hours = setting('support_hours');
$note = setting('support_note');
$ind = industry($shop);
// Thông tin gửi kèm để bên hỗ trợ tìm đúng tiệm nhanh (không có doanh thu, khách hàng)
$info = 'Tiệm: ' . $shop['name'] . ' (mã ' . (int)$shop['id'] . ")\n"
    . 'Ngành: ' . $ind['name'] . "\n"
    . 'SĐT chủ tiệm: ' . $u['phone'] . "\n"
    . 'Phiên bản: ' . APP_VERSION . "\n"
    . 'Cần hỗ trợ: ';
$faq = [
    ['Cài app lên điện thoại thế nào?', 'Mở trang bằng Chrome (Android) hoặc Safari (iPhone), bấm menu chia sẻ rồi chọn <b>"Thêm vào màn hình chính"</b>. Biểu tượng tiệm sẽ nằm trên màn hình như một app.'],
    ['Thêm mã QR chuyển khoản vào hóa đơn?', 'Vào <a href="' . url('settings') . '">Cài đặt tiệm</a>, mục <b>Tài khoản nhận chuyển khoản</b>, chọn ngân hàng, nhập số tài khoản và tên chủ tài khoản. Hóa đơn sẽ tự hiện mã QR đúng số tiền.'],
    ['Đổi khổ giấy in hóa đơn?', 'Vào <a href="' . url('settings') . '">Cài đặt tiệm</a>, mục <b>In hóa đơn</b>, chọn khổ giấy (máy in nhiệt 80mm, 58mm hoặc A6). Khi in nhớ tắt "Đầu trang và chân trang" trong hộp thoại in.'],
    ['Nhân viên quên mật khẩu?', 'Vào <a href="' . url('staff') . '">Nhân viên</a>, ở dòng tên nhân viên nhập mật khẩu mới rồi bấm <b>Đổi MK</b>.'],
    ['Cho nhân viên xem doanh thu?', 'Mặc định chỉ chủ tiệm xem doanh thu. Muốn cho nhân viên nào xem, vào <a href="' . url('staff') . '">Nhân viên</a> và bật cột <b>Xem doanh thu</b> cho người đó.'],
    ['Muốn đổi ngành nghề của tiệm?', 'Ngành nghề chỉ bên hỗ trợ đổi được, để không làm lệch dữ liệu. Nhắn Zalo cho chúng tôi kèm thông tin tiệm bên dưới.'],
    ['Dữ liệu của tiệm có an toàn không?', 'Dữ liệu được sao lưu tự động mỗi đêm. Bên hỗ trợ không xem được doanh thu, hóa đơn hay khách hàng của tiệm. Xem thêm <a href="' . url('privacy') . '">chính sách bảo mật</a>.'],
];
layout_start('Hỗ trợ');
?>
<h1>Hỗ trợ</h1>
<p class="muted">Cần giúp gì cứ nhắn cho chúng tôi, miễn phí.<?php if ($hours !== ''): ?> Giờ hỗ trợ: <b><?= h($hours) ?></b>.<?php endif; ?></p>
<?php if ($note !== ''): ?><div class="flash warn"><?= nl2br(h($note)) ?></div><?php endif; ?>

<?php if ($zalo === '' && $group === '' && $oa === '' && $hotline === ''): ?>
  <div class="card"><p>Kênh hỗ trợ đang được cập nhật. Vui lòng quay lại sau.</p></div>
<?php else: ?>
<div class="support-grid">
  <?php if ($zalo !== ''): ?>
  <a class="card support-ch" target="_blank" rel="noopener" href="<?= h(zalo_link($zalo)) ?>">
    <i class="sc-ico zalo">Zalo</i><span><b>Nhắn Zalo hỗ trợ</b><small>Trả lời nhanh nhất. Gửi kèm ảnh chụp màn hình nếu có.</small></span><em>→</em></a>
  <?php endif; ?>
  <?php if ($group !== ''): ?>
  <a class="card support-ch" target="_blank" rel="noopener" href="<?= h($group) ?>">
    <i class="sc-ico grp">👥</i><span><b>Vào nhóm Zalo chủ tiệm</b><small>Hỏi đáp, mẹo dùng, thông báo tính năng mới.</small></span><em>→</em></a>
  <?php endif; ?>
  <?php if ($oa !== ''): ?>
  <a class="card support-ch" target="_blank" rel="noopener" href="<?= h($oa) ?>">
    <i class="sc-ico oa">📢</i><span><b>Quan tâm Zalo OA <?= h(brand()) ?></b><small>Nhận tin cập nhật và hướng dẫn mới.</small></span><em>→</em></a>
  <?php endif; ?>
  <?php if ($hotline !== ''): ?>
  <a class="card support-ch" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $hotline)) ?>">
    <i class="sc-ico tel">📞</i><span><b>Gọi hotline <?= h($hotline) ?></b><small>Khi cần gấp, ví dụ không bán hàng được.</small></span><em>→</em></a>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <h3 style="margin-top:0">Thông tin tiệm để gửi kèm</h3>
  <p class="muted small">Bấm sao chép rồi dán vào tin nhắn Zalo, bên hỗ trợ sẽ tìm đúng tiệm của bạn ngay. Không có doanh thu hay thông tin khách hàng.</p>
  <textarea id="supInfo" rows="5" readonly><?= h($info) ?></textarea>
  <p style="margin:10px 0 0"><button type="button" class="btn alt" id="supCopy">Sao chép thông tin</button>
    <?php if ($zalo !== ''): ?> <a class="btn" target="_blank" rel="noopener" href="<?= h(zalo_link($zalo)) ?>">Mở Zalo hỗ trợ</a><?php endif; ?></p>
</div>

<h2>Câu hỏi thường gặp</h2>
<div class="faq">
  <?php foreach ($faq as [$q, $a]): ?>
  <details class="card"><summary><?= h($q) ?></summary><p><?= $a ?></p></details>
  <?php endforeach; ?>
</div>
<script>
document.getElementById('supCopy').addEventListener('click', function () {
  var t = document.getElementById('supInfo'), b = this;
  var done = function () { b.textContent = 'Đã sao chép ✓'; setTimeout(function () { b.textContent = 'Sao chép thông tin'; }, 2000); };
  if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value).then(done, function () { t.select(); document.execCommand('copy'); done(); }); }
  else { t.select(); document.execCommand('copy'); done(); }
});
</script>
<?php layout_end();
