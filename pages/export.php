<?php
/** Xuất dữ liệu của tiệm ra file Excel: hóa đơn, chi tiết món, khách hàng, danh mục, lịch hẹn, nhật ký. */
require_owner();
require APP_ROOT . '/inc/xlsx.php';
$sid = sid();
$shop = current_shop();
$ind = industry($shop);
$sets = [
    'orders' => ['Hóa đơn', 'Mỗi hóa đơn 1 dòng: ngày, khách, tổng tiền, giảm giá, cách trả'],
    'items' => ['Chi tiết ' . mb_strtolower($ind['item']), 'Từng ' . mb_strtolower($ind['item']) . ' đã bán trong mỗi hóa đơn'],
    'customers' => [$ind['customer_word'], 'Danh sách ' . mb_strtolower($ind['customer_word']) . ', số lần mua, tổng chi'],
    'products' => [$ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'], 'Tên, nhóm, giá bán'],
];
if (feature('booking')) {
    $sets['bookings'] = [$ind['booking_word'], 'Các lịch đã đặt trong khoảng ngày'];
}
$sets['log'] = ['Nhật ký hoạt động', 'Ai làm gì, lúc nào'];

$from = (string)($_POST['from'] ?? $_GET['from'] ?? date('Y-m-01'));
$to = (string)($_POST['to'] ?? $_GET['to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pick = array_values(array_intersect(array_keys($sets), (array)($_POST['sets'] ?? [])));
    if (!$pick) {
        flash('Chọn ít nhất một loại dữ liệu để xuất.', 'err');
        redirect(url('export', ['from' => $from, 'to' => $to]));
    }
    @set_time_limit(120);
    $range = [$sid, $from, $to];
    $fmt = fn($d) => $d ? date('d/m/Y H:i', strtotime($d)) : '';
    $status = ['paid' => 'Đã thu', 'unpaid' => 'Chưa thu', 'cancelled' => 'Đã hủy'];
    $sheets = [];
    foreach ($pick as $k) {
        if ($k === 'orders') {
            $rows = q("SELECT o.*, c.name cname, c.phone cphone, u.name uname FROM orders o
                LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN users u ON u.id = o.user_id
                WHERE o.shop_id = ? AND ((o.created_at >= ? AND o.created_at < ? + INTERVAL 1 DAY) OR (o.paid_at >= ? AND o.paid_at < ? + INTERVAL 1 DAY))
                ORDER BY o.id", [$sid, $from, $to, $from, $to])->fetchAll();
            $sheets['Hóa đơn'] = [
                'head' => ['Mã', 'Ngày tạo', 'Ngày thu tiền', 'Trạng thái', 'Khách', 'SĐT khách', seat_word(), 'Nguồn', 'Nhân viên tạo', 'Tạm tính', 'Giảm giá', 'Tổng cộng', 'Thanh toán', 'Ghi chú'],
                'widths' => [10, 17, 17, 11, 20, 13, 8, 10, 16, 12, 11, 12, 13, 30],
                'rows' => array_map(fn($o) => [
                    $o['code'], $fmt($o['created_at']), $o['status'] === 'paid' ? $fmt($o['paid_at']) : '', $status[$o['status']] ?? $o['status'],
                    $o['cname'] ?? 'Khách lẻ', $o['cphone'] ?? '', (string)($o['table_no'] ?? ''), $o['source'] === 'qr' ? 'Khách quét QR' : 'Tại quầy',
                    $o['uname'] ?? '', (int)$o['subtotal'], (int)$o['discount'], (int)$o['total'],
                    $o['payment_method'] === 'transfer' ? 'Chuyển khoản' : 'Tiền mặt', (string)$o['note'],
                ], $rows),
            ];
        } elseif ($k === 'items') {
            $rows = q("SELECT o.code, o.created_at, o.status, i.name, i.qty, i.price, i.amount FROM order_items i JOIN orders o ON o.id = i.order_id
                WHERE o.shop_id = ? AND ((o.created_at >= ? AND o.created_at < ? + INTERVAL 1 DAY) OR (o.paid_at >= ? AND o.paid_at < ? + INTERVAL 1 DAY))
                ORDER BY o.id, i.id", [$sid, $from, $to, $from, $to])->fetchAll();
            $sheets['Chi tiết'] = [
                'head' => ['Mã hóa đơn', 'Ngày', 'Trạng thái HĐ', 'Tên', 'Số lượng', 'Đơn giá', 'Thành tiền'],
                'widths' => [11, 17, 12, 30, 9, 12, 13],
                'rows' => array_map(fn($r) => [$r['code'], $fmt($r['created_at']), $status[$r['status']] ?? $r['status'], $r['name'], (int)$r['qty'], (int)$r['price'], (int)$r['amount']], $rows),
            ];
        } elseif ($k === 'customers') {
            $rows = q("SELECT c.*, COUNT(o.id) visits, COALESCE(SUM(o.total),0) spent, MAX(o.paid_at) last_visit FROM customers c
                LEFT JOIN orders o ON o.customer_id = c.id AND o.status = 'paid' WHERE c.shop_id = ? GROUP BY c.id ORDER BY c.name", [$sid])->fetchAll();
            $sheets[$ind['customer_word']] = [
                'head' => ['Tên', 'Số điện thoại', 'Sinh nhật', 'Ghi chú', 'Ngày thêm', 'Số lần mua', 'Tổng đã chi', 'Lần mua gần nhất'],
                'widths' => [22, 13, 11, 30, 17, 10, 13, 17],
                'rows' => array_map(fn($c) => [$c['name'], $c['phone'], $c['birthday'] ? date('d/m/Y', strtotime($c['birthday'])) : '', (string)$c['note'],
                    $fmt($c['created_at']), (int)$c['visits'], (int)$c['spent'], $fmt($c['last_visit'])], $rows),
            ];
        } elseif ($k === 'products') {
            $rows = q('SELECT * FROM products WHERE shop_id = ? ORDER BY category, name', [$sid])->fetchAll();
            $sheets[$sets['products'][0]] = [
                'head' => ['Tên', 'Nhóm', 'Giá bán', 'Thời lượng (phút)', 'Mô tả', 'Trạng thái'],
                'widths' => [30, 16, 12, 10, 36, 10],
                'rows' => array_map(fn($p) => [$p['name'], (string)$p['category'], (int)$p['price'], (int)$p['duration_min'], (string)$p['description'], $p['active'] ? 'Đang bán' : 'Đã ẩn'], $rows),
            ];
        } elseif ($k === 'bookings') {
            $rows = q("SELECT b.*, c.name cname, c.phone cphone, p.name pname, u.name sname FROM bookings b
                JOIN customers c ON c.id = b.customer_id LEFT JOIN products p ON p.id = b.product_id LEFT JOIN users u ON u.id = b.staff_id
                WHERE b.shop_id = ? AND b.start_at >= ? AND b.start_at < ? + INTERVAL 1 DAY ORDER BY b.start_at", $range)->fetchAll();
            $sheets[$ind['booking_word']] = [
                'head' => ['Ngày giờ', 'Khách', 'SĐT', 'Dịch vụ', $ind['staff_word'], 'Trạng thái', 'Đặt qua', 'Ghi chú'],
                'widths' => [17, 20, 13, 26, 16, 14, 10, 30],
                'rows' => array_map(fn($b) => [$fmt($b['start_at']), $b['cname'], $b['cphone'], (string)$b['pname'], (string)$b['sname'],
                    booking_status_label($b['status']), $b['source'] === 'web' ? 'Online' : 'Tại tiệm', (string)$b['note']], $rows),
            ];
        } elseif ($k === 'log') {
            $rows = q('SELECT * FROM activity_log WHERE shop_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY ORDER BY id', $range)->fetchAll();
            $sheets['Nhật ký'] = [
                'head' => ['Lúc', 'Người làm', 'Hoạt động', 'Chi tiết'],
                'widths' => [17, 22, 18, 60],
                'rows' => array_map(fn($r) => [$fmt($r['created_at']), $r['user_name'], LOG_ACTIONS[$r['action']] ?? $r['action'], (string)$r['detail']], $rows),
            ];
        }
    }
    $tmp = tempnam(sys_get_temp_dir(), 'qlqx');
    if (!$tmp || !xlsx_write($tmp, $sheets)) {
        flash('Máy chủ chưa hỗ trợ tạo file Excel (thiếu ZipArchive). Vui lòng liên hệ hỗ trợ.', 'err');
        redirect(url('export'));
    }
    log_activity('export', 'Xuất Excel ' . date('d/m/Y', strtotime($from)) . ' - ' . date('d/m/Y', strtotime($to)) . ': ' . implode(', ', array_map(fn($k) => $sets[$k][0], $pick)));
    $file = slugify($shop['name']) . '_' . str_replace('-', '', $from) . '-' . str_replace('-', '', $to) . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: private, no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

layout_start('Xuất Excel');
?>
<h1>Xuất dữ liệu ra Excel</h1>
<p class="muted">Dữ liệu là của tiệm bạn. Tải về file Excel để lưu trữ, gửi kế toán, hoặc làm sổ sách kê khai thuế. Chỉ chủ tiệm dùng được chức năng này.</p>
<form method="post" class="card">
  <?= csrf_field() ?>
  <div class="two">
    <label>Từ ngày<input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>Đến ngày<input type="date" name="to" value="<?= h($to) ?>"></label>
  </div>
  <div class="chips" style="margin:4px 0 10px">
    <?php foreach (['Hôm nay' => [date('Y-m-d'), date('Y-m-d')], 'Tháng này' => [date('Y-m-01'), date('Y-m-d')],
        'Tháng trước' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
        'Năm nay' => [date('Y-01-01'), date('Y-m-d')]] as $l => [$f, $t]): ?>
      <a class="chip" href="<?= url('export', ['from' => $f, 'to' => $t]) ?>"><?= h($l) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="label">Chọn dữ liệu cần xuất (mỗi loại là 1 trang trong file Excel)</div>
  <div class="export-list">
    <?php foreach ($sets as $k => [$l, $d]): ?>
      <label><input type="checkbox" name="sets[]" value="<?= $k ?>" <?= $k !== 'log' ? 'checked' : '' ?>><span><?= h($l) ?><small><?= h($d) ?></small></span></label>
    <?php endforeach; ?>
  </div>
  <p class="muted small">Danh sách <?= h(mb_strtolower($ind['customer_word'])) ?> và <?= h(mb_strtolower($sets['products'][0])) ?> xuất toàn bộ, không theo ngày.</p>
  <button class="btn">⬇️ Tải file Excel</button>
</form>
<?php layout_end();
