<?php
/** Hỗ trợ: chủ tiệm bấm nhắn Zalo hỗ trợ. Số Zalo do quản trị nhập trong admin.php > Cài đặt hệ thống. */
$u = require_login();
require_owner();
if (is_support_mode()) {
    redirect(url('dashboard'));
}
$zalo = setting('zalo');
$hours = setting('support_hours');
layout_start('Hỗ trợ');
?>
<h1>Hỗ trợ</h1>
<?php if ($zalo === ''): ?>
  <div class="card"><p>Kênh hỗ trợ đang được cập nhật. Vui lòng quay lại sau.</p></div>
<?php else: ?>
  <a class="card support-ch support-one" target="_blank" rel="noopener" href="<?= h(zalo_link($zalo)) ?>">
    <i class="sc-ico zalo">Zalo</i><span><b>Nhắn Zalo hỗ trợ</b><small>Cần giúp gì cứ nhắn, miễn phí. Gửi kèm tên tiệm và ảnh chụp màn hình nếu có.<?php if ($hours !== ''): ?><br>Giờ hỗ trợ: <?= h($hours) ?><?php endif; ?></small></span><em>→</em></a>
<?php endif; ?>
<?php layout_end();
