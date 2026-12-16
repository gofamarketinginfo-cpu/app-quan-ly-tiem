<?php
/** @var array $o */
$shopRow = q('SELECT * FROM shops WHERE id = ?', [$o['shop_id']])->fetch();
$itemsRows = q('SELECT * FROM order_items WHERE order_id = ?', [$o['id']])->fetchAll();
$cust = $o['customer_id'] ? q('SELECT name, phone FROM customers WHERE id = ?', [$o['customer_id']])->fetch() : null;
// Mã QR chuyển khoản: in trên mọi hóa đơn (trừ hóa đơn đã hủy) khi tiệm đã nhập tài khoản ngân hàng.
// Chưa thanh toán hoặc trả bằng chuyển khoản: mã có sẵn số tiền + mã hóa đơn. Đã trả tiền mặt: mã chỉ có tài khoản.
$owing = in_array($o['status'], ['unpaid', 'debt'], true);
$qrWithAmount = $owing || $o['payment_method'] === 'transfer';
$qrAmount = $owing ? order_remaining($o) : (int)$o['total'];
$qr = $o['status'] !== 'cancelled'
    ? vietqr_payload($shopRow, $qrWithAmount ? $qrAmount : 0, $qrWithAmount ? $o['code'] : '') : null;
?>
<?php $paper = in_array($shopRow['paper'] ?? 'a6', ['a6', '80', '58'], true) ? ($shopRow['paper'] ?? 'a6') : 'a6'; ?>
<?php if ($paper === 'a6'): ?><style>@page{size:105mm 148mm;margin:5mm}</style>
<?php else: ?><style>@page{margin:0}</style><?php endif; ?>
<div class="invoice card paper-<?= $paper ?>">
  <div class="c">
    <h2><?= h($shopRow['name']) ?></h2>
    <?php if ($shopRow['address']): ?><div><?= h($shopRow['address']) ?></div><?php endif; ?>
    <?php if ($shopRow['phone']): ?><div>ĐT: <?= h($shopRow['phone']) ?></div><?php endif; ?>
    <h3>HÓA ĐƠN <?= h($o['code']) ?></h3>
    <div class="muted"><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></div>
    <?php if ($o['status'] === 'cancelled'): ?><div class="tag cancelled">ĐÃ HỦY</div><?php endif; ?>
  </div>
  <?php if (!empty($o['table_no'])): ?><p><?= h(seat_word($shopRow)) ?>: <b><?= h($o['table_no']) ?></b></p><?php endif; ?>
  <?php if ($cust): ?><p>Khách: <b><?= h($cust['name']) ?></b> · <?= h($cust['phone']) ?></p><?php endif; ?>
  <table class="tbl">
    <tr><th>Tên</th><th class="r">SL</th><th class="r col-price">Đơn giá</th><th class="r">Thành tiền</th></tr>
    <?php foreach ($itemsRows as $it): ?>
      <tr><td><?= h($it['name']) ?></td><td class="r"><?= (int)$it['qty'] ?></td><td class="r col-price"><?= money($it['price']) ?></td><td class="r"><?= money($it['amount']) ?></td></tr>
    <?php endforeach; ?>
    <tr><td colspan="3">Tạm tính</td><td class="r"><?= money($o['subtotal']) ?></td></tr>
    <?php if ($o['discount']): ?><tr><td colspan="3">Giảm giá</td><td class="r">-<?= money($o['discount']) ?></td></tr><?php endif; ?>
    <tr class="total"><td colspan="3">TỔNG CỘNG</td><td class="r"><?= money($o['total']) ?></td></tr>
    <?php if ($owing && (int)$o['prepaid'] > 0): ?>
    <tr><td colspan="3">Đã trả trước / đặt cọc</td><td class="r">-<?= money($o['prepaid']) ?></td></tr>
    <tr class="total"><td colspan="3"><?= $o['status'] === 'debt' ? 'CÒN NỢ' : 'CÒN PHẢI TRẢ' ?></td><td class="r"><?= money(order_remaining($o)) ?></td></tr>
    <?php elseif ($o['status'] === 'debt'): ?><tr class="total"><td colspan="3">CÒN NỢ</td><td class="r"><?= money($o['total']) ?></td></tr><?php endif; ?>
  </table>
  <?php if (($o['delivery'] ?? 'none') !== 'none'): ?>
  <div class="inv-del">
    <b><?= h(delivery_word($shopRow)) ?>:</b> <?= $o['due_at'] ? date('H:i d/m/Y', strtotime($o['due_at'])) : '' ?>
    <?php if ($o['recipient'] || $o['recipient_phone']): ?><br>Người nhận: <?= h(trim($o['recipient'] . ' ' . $o['recipient_phone'])) ?><?php endif; ?>
    <?php if ($o['delivery_addr']): ?><br>Địa chỉ: <?= h($o['delivery_addr']) ?><?php endif; ?>
    <?php if ($o['card_msg']): ?><br>Lời nhắn: <i>“<?= h($o['card_msg']) ?>”</i><?php endif; ?>
  </div>
  <?php endif; ?>
  <p>Thanh toán: <?= $o['payment_method'] === 'transfer' ? 'Chuyển khoản' : 'Tiền mặt' ?> ·
    <b><?= $o['status'] === 'paid' ? 'Đã thanh toán' : ($o['status'] === 'unpaid' && !(int)$o['prepaid'] ? 'Chưa thanh toán' : h(order_status_label($o))) ?></b></p>
  <?php if ($qr): ?>
    <div class="c inv-qr">
      <div class="inv-qr-title"><?= $owing ? 'QUÉT MÃ ĐỂ THANH TOÁN ' . money($qrAmount) : 'MÃ QR CHUYỂN KHOẢN CỦA TIỆM' ?></div>
      <div class="qr inv-qr-img" data-payload="<?= h($qr) ?>"></div>
      <div><b><?= h(BANKS[$shopRow['bank_bin']] ?? '') ?></b> · <b><?= h($shopRow['bank_account']) ?></b></div>
      <?php if ($shopRow['bank_holder']): ?><div><?= h($shopRow['bank_holder']) ?></div><?php endif; ?>
      <div class="muted">Quét mã bằng app ngân hàng bất kỳ để chuyển khoản</div>
    </div>
    <script src="assets/qrcode.js?v=<?= APP_VERSION ?>"></script>
    <script>document.querySelectorAll('.inv-qr-img').forEach(function (el) {
      var q = qrcode(0, 'M'); q.addData(el.dataset.payload); q.make();
      el.innerHTML = q.createSvgTag({cellSize: 5, margin: 2, scalable: true});
    });</script>
  <?php endif; ?>
  <?php if ($o['note']): ?><p class="muted">Ghi chú: <?= h($o['note']) ?></p><?php endif; ?>
  <p class="c muted">Cảm ơn quý khách!</p>
</div>
