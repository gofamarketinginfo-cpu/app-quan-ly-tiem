<?php
require_login();
$sid = sid();
$shop = current_shop();

if (isset($_GET['json'])) {
    header('Content-Type: application/json');
    $r = q(
        "SELECT COUNT(*) n, COALESCE(MAX(oi.id),0) last FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.shop_id = ? AND oi.is_new = 1 AND o.status <> 'cancelled'",
        [$sid]
    )->fetch();
    $p = feature('booking') ? (int)q("SELECT COUNT(*) FROM bookings WHERE shop_id = ? AND status = 'pending' AND start_at >= NOW()", [$sid])->fetchColumn() : 0;
    $out = ['new' => (int)$r['n'], 'last' => (int)$r['last'], 'bookings' => $p];
    if (has_kitchen($shop)) {
        // Món đang chờ bếp / pha chế: số món và lúc món mới nhất được gửi vào (để báo ở mọi trang)
        foreach (q("SELECT oi.station, COUNT(*) n, COALESCE(SUM(oi.qty), 0) qty, UNIX_TIMESTAMP(MAX(oi.prep_at)) t, MAX(oi.id) last
                    FROM order_items oi JOIN orders o ON o.id = oi.order_id
                    WHERE o.shop_id = ? AND o.status <> 'cancelled' AND oi.prep = 'wait' AND oi.prep_at >= NOW() - INTERVAL 12 HOUR
                    GROUP BY oi.station", [$sid])->fetchAll() as $k) {
            $out['prep'][$k['station']] = ['n' => (int)$k['n'], 'qty' => (int)$k['qty'], 't' => (int)$k['t'], 'last' => (int)$k['last']];
        }
    }
    echo json_encode($out);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oid = (int)post('id');
    if (q('SELECT 1 FROM orders WHERE id = ? AND shop_id = ?', [$oid, $sid])->fetch()) {
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$oid]);
    }
    redirect(url('live'));
}
$orders = q(
    "SELECT o.*, c.name cname, c.phone cphone,
        (SELECT COUNT(*) FROM order_items WHERE order_id = o.id AND is_new = 1) newcount
     FROM orders o LEFT JOIN customers c ON c.id = o.customer_id
     WHERE o.shop_id = ? AND o.status = 'unpaid'
     ORDER BY newcount > 0 DESC, COALESCE(o.updated_at, o.created_at) DESC",
    [$sid]
)->fetchAll();
$word = seat_word($shop);
layout_start('Đơn gọi');
?>
<h1>Đơn gọi đang phục vụ</h1>
<div class="card hint noprint" id="notifyBox">
  Có đơn gọi mới, app sẽ <b>kêu chuông</b> và hiện thông báo <b>ở bất kỳ trang nào</b> trong app (kể cả khi đang mở tab khác), chỉ cần giữ 1 tab app đang mở. Chọn loại báo cho từng máy ở nút 🔔 góc trên.
  <button class="btn small" id="enableNotify">Bật chuông và thông báo</button>
</div>
<?php if (!$orders): ?><p class="muted">Chưa có đơn nào đang chờ. Trang tự cập nhật khi có đơn mới.</p><?php endif; ?>
<div class="livegrid">
<?php foreach ($orders as $o):
    $items = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll(); ?>
  <div class="card live <?= $o['newcount'] ? 'isnew' : '' ?>">
    <div class="livehead">
      <b><?= $o['table_no'] ? h($word . ' ' . $o['table_no']) : 'Tại quầy' ?></b>
      <span class="muted"><?= h($o['code']) ?> · <?= date('H:i', strtotime($o['updated_at'] ?? $o['created_at'])) ?></span>
      <?php if ($o['newcount']): ?><span class="tag pending"><?= (int)$o['newcount'] ?> mới</span><?php endif; ?>
    </div>
    <?php if ($o['cname']): ?><div class="muted"><?= h($o['cname']) ?> · <?= h($o['cphone']) ?></div><?php endif; ?>
    <?php foreach ($items as $it): ?>
      <div class="line <?= $it['is_new'] ? 'newline' : '' ?>"><span><?= $it['is_new'] ? '🆕 ' : '' ?><?= h($it['name']) ?></span><b>x<?= (int)$it['qty'] ?></b></div>
    <?php endforeach; ?>
    <?php if ($o['note']): ?><p class="note">📝 <?= h($o['note']) ?></p><?php endif; ?>
    <div class="sum"><span>Tạm tính</span><b><?= money($o['total']) ?></b></div>
    <div class="btns">
      <?php if ($o['newcount']): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn small">Đã nhận</button></form><?php endif; ?>
      <a class="btn small alt" href="<?= url('order', ['id' => $o['id']]) ?>">Sửa / Tính tiền</a>
    </div>
  </div>
<?php endforeach; ?>
</div>
<script>
document.getElementById('enableNotify').onclick = function () {
  window.qlqEnableAlerts && window.qlqEnableAlerts();
  this.textContent = 'Đã bật'; this.disabled = true;
};
window.qlqOnNew = function () { location.reload(); };
</script>
<?php layout_end();
