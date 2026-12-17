<?php
require_owner();
$shop = current_shop();
if (!feature('qr')) {
    redirect(url('dashboard'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    q('UPDATE shops SET qr_enabled = ?, table_count = ? WHERE id = ?',
        [post('qr_enabled') === '1' ? 1 : 0, max(0, min(200, (int)post('table_count'))), $shop['id']]);
    flash('Đã lưu.');
    redirect(url('qr'));
}
$ind = industry($shop);
$isFood = $ind['group'] === 'food';
$word = seat_word($shop);
$codes = [['Tại quầy', menu_url($shop, '')]];
for ($i = 1; $i <= (int)$shop['table_count']; $i++) {
    $codes[] = [$word . ' ' . $i, menu_url($shop, (string)$i)];
}
layout_start('Mã QR ' . ($isFood ? 'gọi món' : 'chọn dịch vụ'));
?>
<h1 class="noprint">Mã QR <?= $isFood ? 'gọi món' : 'chọn dịch vụ' ?> tại <?= mb_strtolower($word) ?></h1>
<form method="post" class="card grid noprint">
  <?= csrf_field() ?>
  <label>Cho khách quét QR <?= $isFood ? 'gọi món' : 'chọn dịch vụ' ?>
    <select name="qr_enabled"><option value="1">Bật</option><option value="0" <?= !$shop['qr_enabled'] ? 'selected' : '' ?>>Tắt</option></select></label>
  <label>Số <?= mb_strtolower($word) ?> trong tiệm<input type="number" name="table_count" min="0" max="200" value="<?= (int)$shop['table_count'] ?>"></label>
  <div><button class="btn">Lưu</button></div>
</form>
<div class="noprint">
  <p>Mỗi <?= mb_strtolower($word) ?> có một mã riêng để tiệm biết khách ngồi ở đâu. In trang này ra, cắt và dán lên <?= mb_strtolower($word) ?>.
    Khi khách gửi, <?php if (bookings_merged($shop)): ?>khách hiện ở mục <a href="<?= url('bookings') ?>"><?= h(industry($shop)['booking_word']) ?></a> (chung với khách đặt lịch online)<?php else: ?>đơn hiện ở mục <a href="<?= url('live') ?>">Đơn gọi</a><?php endif; ?> và điện thoại của bạn sẽ kêu chuông.</p>
  <div class="actions"><a class="btn" href="#" onclick="window.print();return false">In mã QR</a>
    <a class="btn alt" target="_blank" href="<?= h($codes[0][1]) ?>">Xem thử menu khách thấy</a></div>
</div>
<div class="qrgrid">
  <?php foreach ($codes as [$label, $link]): ?>
    <div class="qrcard">
      <div class="qrshop"><?= h($shop['name']) ?></div>
      <div class="qrlabel"><?= h($label) ?></div>
      <div class="qrimg" data-url="<?= h($link) ?>"></div>
      <div class="qrhint">Quét mã để <?= $isFood ? 'xem menu và gọi món' : 'chọn dịch vụ' ?></div>
    </div>
  <?php endforeach; ?>
</div>
<script src="assets/qrcode.js"></script>
<script>
document.querySelectorAll('.qrimg').forEach(function (el) {
  var qr = qrcode(0, 'M'); qr.addData(el.dataset.url); qr.make();
  el.innerHTML = qr.createSvgTag({cellSize: 5, margin: 2, scalable: true});
});
</script>
<?php layout_end();
