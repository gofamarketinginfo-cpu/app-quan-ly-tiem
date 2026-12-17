<?php
/** Màn hình bếp / quầy pha chế: món đang chờ làm theo bàn, bấm Xong khi ra món, in phiếu bếp. */
$user = require_login();
$sid = sid();
$shop = current_shop();
if (!has_kitchen($shop)) {
    redirect(url('dashboard'));
}
$st = $_GET['st'] ?? 'all';
$st = in_array($st, ['kitchen', 'bar', 'all'], true) ? $st : 'all';
$stSql = $st === 'all' ? '' : ' AND oi.station = ' . db()->quote($st);
$base = "FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.shop_id = ? AND o.status <> 'cancelled' AND oi.prep_at >= NOW() - INTERVAL 12 HOUR";

if (isset($_GET['json'])) {
    header('Content-Type: application/json');
    $r = q("SELECT COUNT(*) n, COALESCE(MAX(oi.id), 0) last, COALESCE(SUM(oi.qty), 0) q $base AND oi.prep = 'wait'$stSql", [$sid])->fetch();
    echo json_encode(['sig' => $r['n'] . '-' . $r['last'] . '-' . $r['q'], 'n' => (int)$r['n']]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    $back = url('kitchen', ['st' => $st]);
    if ($a === 'done' || $a === 'undo') {
        $it = q("SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.id = ? AND o.shop_id = ?", [(int)post('item'), $sid])->fetch();
        if ($it) {
            q($a === 'done' ? "UPDATE order_items SET prep = 'done', done_at = NOW() WHERE id = ? AND prep = 'wait'"
                : "UPDATE order_items SET prep = 'wait', done_at = NULL WHERE id = ? AND prep = 'done'", [$it['id']]);
        }
    } elseif ($a === 'done_order') {
        $o = q('SELECT id FROM orders WHERE id = ? AND shop_id = ?', [(int)post('id'), $sid])->fetch();
        if ($o) {
            q("UPDATE order_items oi SET prep = 'done', done_at = NOW() WHERE oi.order_id = ? AND oi.prep = 'wait'$stSql", [$o['id']]);
        }
    }
    redirect($back);
}

$rows = q("SELECT oi.*, o.code, o.table_no, o.note onote, o.source, o.status ostatus $base AND oi.prep = 'wait'$stSql ORDER BY oi.prep_at, oi.id", [$sid])->fetchAll();
$byOrder = [];
foreach ($rows as $r) {
    $byOrder[$r['order_id']][] = $r;
}
$recent = q("SELECT oi.*, o.code, o.table_no $base AND oi.prep = 'done' AND oi.done_at >= NOW() - INTERVAL 30 MINUTE$stSql ORDER BY oi.done_at DESC LIMIT 30", [$sid])->fetchAll();
$counts = q("SELECT oi.station, COUNT(*) n $base AND oi.prep = 'wait' GROUP BY oi.station", [$sid])->fetchAll(PDO::FETCH_KEY_PAIR);
$word = seat_word($shop);
$now = time();
$sig = count($rows) . '-' . ($rows ? max(array_column($rows, 'id')) : 0) . '-' . array_sum(array_column($rows, 'qty'));
layout_start('Bếp / Pha chế');
?>
<style>@media print{@page{size:80mm auto;margin:3mm}body.print-ticket main > *{display:none!important}body.print-ticket main > .kgrid{display:block!important}body.print-ticket .kcard{display:none}body.print-ticket .kcard.printing{display:block;border:0;box-shadow:none;padding:0;font-size:13px;color:#000}body.print-ticket .kcard .kbtns,body.print-ticket .kcard form{display:none}}</style>
<h1>Bếp / Pha chế</h1>
<div class="tabs noprint">
  <a class="<?= $st === 'all' ? 'on' : '' ?>" href="<?= url('kitchen') ?>">Tất cả (<?= array_sum($counts) ?>)</a>
  <a class="<?= $st === 'kitchen' ? 'on' : '' ?>" href="<?= url('kitchen', ['st' => 'kitchen']) ?>">🍳 Bếp (<?= (int)($counts['kitchen'] ?? 0) ?>)</a>
  <a class="<?= $st === 'bar' ? 'on' : '' ?>" href="<?= url('kitchen', ['st' => 'bar']) ?>">🥤 Pha chế (<?= (int)($counts['bar'] ?? 0) ?>)</a>
</div>
<div class="card hint noprint">Món mới tự hiện ở đây. Chuông và thông báo món mới chạy <b>ở mọi trang</b> trong app (kể cả khi đang mở tab khác); chọn máy này nhận báo Bếp hay Pha chế ở nút 🔔 góc trên. Làm xong bấm <b>Xong</b>, phục vụ sẽ thấy trên hóa đơn. Món đặt là <b>Lấy sẵn</b> trong Thực đơn sẽ không hiện ở đây. <button class="btn small" id="enableNotify">Bật chuông và thông báo</button></div>
<p class="muted kempty"<?= $byOrder ? ' hidden' : '' ?>>Không có món nào đang chờ. 🎉</p>
<div class="kgrid">
<?php foreach ($byOrder as $oid => $items): $first = $items[0]; $mins = (int)floor(($now - strtotime($first['prep_at'])) / 60); ?>
  <div class="card kcard <?= $mins >= 15 ? 'late' : ($mins >= 8 ? 'slow' : '') ?>" id="k<?= $oid ?>">
    <div class="khead">
      <b><?= $first['table_no'] ? h($word . ' ' . $first['table_no']) : ($first['ostatus'] === 'paid' ? 'Mang về' : 'Tại quầy') ?></b>
      <span class="muted"><?= h($first['code']) ?><?= $first['source'] === 'qr' ? ' · QR' : '' ?></span>
      <span class="kmin"><?= $mins ?> phút</span>
    </div>
    <div class="kprint-only">In lúc <?= date('H:i d/m') ?></div>
    <?php foreach ($items as $it): ?>
    <div class="kline">
      <span class="kqty"><?= (int)$it['qty'] ?></span>
      <span class="kname"><?= h($it['name']) ?><?php if ($it['note']): ?><br><small>📝 <?= h($it['note']) ?></small><?php endif; ?><?php if ($st === 'all'): ?> <small class="muted"><?= $it['station'] === 'bar' ? '🥤' : '🍳' ?></small><?php endif; ?></span>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="item" value="<?= $it['id'] ?>"><button class="btn small" name="action" value="done">Xong</button></form>
    </div>
    <?php endforeach; ?>
    <?php if ($first['onote']): ?><p class="note">📝 <?= h($first['onote']) ?></p><?php endif; ?>
    <div class="kbtns">
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $oid ?>"><button class="btn small alt" name="action" value="done_order">Xong cả <?= $first['table_no'] ? mb_strtolower($word) : 'đơn' ?></button></form>
      <button type="button" class="btn small alt" data-print="k<?= $oid ?>">🖨 In phiếu</button>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if ($recent): ?>
<details class="card noprint krecent"><summary>Vừa xong (30 phút gần đây): <?= count($recent) ?> món</summary>
  <?php foreach ($recent as $it): ?>
  <div class="kline done"><span class="kqty"><?= (int)$it['qty'] ?></span><span class="kname"><?= h($it['name']) ?> <small class="muted"><?= $it['table_no'] ? h($word . ' ' . $it['table_no']) : h($it['code']) ?> · <?= date('H:i', strtotime($it['done_at'])) ?></small></span>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="item" value="<?= $it['id'] ?>"><button class="btn small alt" name="action" value="undo">Làm lại</button></form></div>
  <?php endforeach; ?>
</details>
<?php endif; ?>
<script>
(function () {
  // In phiếu (dùng ủy quyền sự kiện vì danh sách được làm mới tự động)
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-print]'); if (!b) return;
    var c = document.getElementById(b.dataset.print);
    c.classList.add('printing'); document.body.classList.add('print-ticket'); window.print();
    setTimeout(function () { c.classList.remove('printing'); document.body.classList.remove('print-ticket'); }, 500);
  });
  var btn = document.getElementById('enableNotify');
  btn.onclick = function () { window.qlqEnableAlerts && window.qlqEnableAlerts(); btn.textContent = 'Đã bật'; btn.disabled = true; };
  var sig = <?= json_encode($sig) ?>, n = <?= count($rows) ?>, url = <?= json_encode(url('kitchen', ['st' => $st])) ?>;
  setInterval(function () {
    if (document.hidden) return;
    fetch(url + '&json=1', {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
      if (d.sig === sig) return;
      // Chuông / thông báo do assets/alerts.js lo (chạy ở mọi trang), ở đây chỉ làm mới danh sách
      sig = d.sig; n = d.n;
      // Làm mới danh sách mà không tải lại trang (giữ chuông đã bật)
      return fetch(url, {credentials: 'same-origin'}).then(function (r) { return r.text(); }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        ['.tabs', '.kgrid', '.kempty', '.krecent'].forEach(function (sel) {
          var a = document.querySelector(sel), b = doc.querySelector(sel);
          if (a && b) a.replaceWith(b); else if (a && !b) a.hidden = true;
          else if (!a && b) document.querySelector('.kgrid').insertAdjacentElement(sel === '.kempty' ? 'beforebegin' : 'afterend', b);
        });
      });
    }).catch(function () {});
  }, 8000);
})();
</script>
<?php layout_end();
