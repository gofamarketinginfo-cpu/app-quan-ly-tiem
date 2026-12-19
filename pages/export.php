<?php
/** Xuất dữ liệu của tiệm ra file Excel: doanh thu, hóa đơn, chi tiết món, khách hàng, danh mục, lịch hẹn, nhật ký. */
require_owner();
require APP_ROOT . '/inc/xlsx.php';
$sid = sid();
$shop = current_shop();
$ind = industry($shop);
$sets = [
    'revenue' => ['Doanh thu', 'Doanh thu từng ngày (tiền mặt, chuyển khoản, giá vốn, lãi gộp) và doanh thu theo từng ' . mb_strtolower($ind['item'])],
    'orders' => ['Hóa đơn', 'Mỗi hóa đơn 1 dòng: ngày, khách, tổng tiền, giảm giá, cách trả'],
    'items' => ['Chi tiết ' . mb_strtolower($ind['item']), 'Từng ' . mb_strtolower($ind['item']) . ' đã bán trong mỗi hóa đơn'],
    'customers' => [$ind['customer_word'], 'Danh sách ' . mb_strtolower($ind['customer_word']) . ', số lần mua, tổng chi'],
    'products' => [$ind['item'] === 'Món' ? 'Thực đơn' : $ind['item'], 'Tên, nhóm, giá bán'],
];
if (feature('booking')) {
    $sets['bookings'] = [$ind['booking_word'], 'Các lịch đã đặt trong khoảng ngày'];
}
$sets['stock'] = ['Tồn kho', 'Tồn kho hiện tại, giá vốn, giá trị tồn (không theo ngày)'];
$sets['stockmoves'] = ['Nhập xuất kho', 'Lịch sử nhập hàng, bán, kiểm kho, xuất hủy'];
$sets['cashbook'] = ['Sổ thu chi', 'Tiền bán hàng mỗi ngày + các khoản thu, chi khác'];
$sets['log'] = ['Nhật ký hoạt động', 'Ai làm gì, lúc nào'];

// Giống Doanh thu / Sổ thu chi: tối đa 3 tháng mỗi lần
[$from, $to, $cut] = date_range_from_get($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pick = array_values(array_intersect(array_keys($sets), (array)($_POST['sets'] ?? [])));
    if (!$pick) {
        flash('Chọn ít nhất một loại dữ liệu để xuất.', 'err');
        redirect(url('export', ['from' => $from, 'to' => $to]));
    }
    if ($cut) {
        // Quá 3 tháng: không tải file, quay lại trang để chủ tiệm xem khoảng ngày đã đổi rồi bấm tải lại
        redirect(url('export', ['from' => $from, 'to' => $to]));
    }
    @set_time_limit(120);
    $range = [$sid, $from, $to];
    $fmt = fn($d) => $d ? date('d/m/Y H:i', strtotime($d)) : '';
    $status = ['paid' => 'Đã thu', 'unpaid' => 'Chưa thu', 'cancelled' => 'Đã hủy', 'debt' => 'Ghi nợ'];
    $sheets = [];
    foreach ($pick as $k) {
        if ($k === 'revenue') {
            // Giống trang Doanh thu: hóa đơn đã thu đủ tiền, tính theo ngày thu tiền
            $days = q("SELECT d, SUM(n) n, SUM(s) s, SUM(cash) cash, SUM(transfer) transfer, SUM(disc) disc, SUM(cogs) cogs FROM (
                SELECT DATE(paid_at) d, COUNT(*) n, SUM(total) s, SUM(CASE WHEN payment_method='cash' THEN total ELSE 0 END) cash,
                       SUM(CASE WHEN payment_method='transfer' THEN total ELSE 0 END) transfer, SUM(discount) disc, 0 cogs
                FROM orders WHERE shop_id = ? AND status = 'paid' AND paid_at >= ? AND paid_at < ? + INTERVAL 1 DAY GROUP BY DATE(paid_at)
                UNION ALL
                SELECT DATE(o.paid_at) d, 0, 0, 0, 0, 0, SUM(i.cost * i.qty) FROM order_items i JOIN orders o ON o.id = i.order_id
                WHERE o.shop_id = ? AND o.status = 'paid' AND o.paid_at >= ? AND o.paid_at < ? + INTERVAL 1 DAY GROUP BY DATE(o.paid_at)
                ) x GROUP BY d ORDER BY d", [$sid, $from, $to, $sid, $from, $to])->fetchAll();
            $rows = array_map(fn($r) => [date('d/m/Y', strtotime($r['d'])), (int)$r['n'], (int)$r['cash'], (int)$r['transfer'], (int)$r['disc'],
                (int)$r['s'], (int)$r['cogs'], (int)$r['s'] - (int)$r['cogs']], $days);
            if ($rows) {
                $sum = fn($i) => array_sum(array_column($rows, $i));
                $rows[] = ['TỔNG CỘNG', $sum(1), $sum(2), $sum(3), $sum(4), $sum(5), $sum(6), $sum(7)];
            }
            $sheets['Doanh thu theo ngày'] = [
                'head' => ['Ngày', 'Số hóa đơn', 'Tiền mặt', 'Chuyển khoản', 'Đã giảm giá', 'Doanh thu', 'Giá vốn', 'Lãi gộp'],
                'widths' => [12, 11, 14, 14, 12, 15, 14, 15],
                'rows' => $rows,
            ];
            $items = q("SELECT i.name, SUM(i.qty) qty, SUM(i.amount) amount, SUM(i.cost * i.qty) cogs FROM order_items i JOIN orders o ON o.id = i.order_id
                WHERE o.shop_id = ? AND o.status = 'paid' AND o.paid_at >= ? AND o.paid_at < ? + INTERVAL 1 DAY
                GROUP BY i.name ORDER BY amount DESC", [$sid, $from, $to])->fetchAll();
            $nm = 'Doanh thu từng ' . mb_strtolower($ind['item']);
            $sheets[mb_strlen($nm) > 31 ? 'Doanh thu từng mục' : $nm] = [
                'head' => ['Tên', 'Số lượng', 'Doanh thu', 'Giá vốn', 'Lãi gộp'],
                'widths' => [32, 10, 15, 14, 15],
                'rows' => array_map(fn($r) => [$r['name'], (float)$r['qty'], (int)$r['amount'], (int)$r['cogs'], (int)$r['amount'] - (int)$r['cogs']], $items),
            ];
        } elseif ($k === 'orders') {
            $rows = q("SELECT o.*, c.name cname, c.phone cphone, u.name uname FROM orders o
                LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN users u ON u.id = o.user_id
                WHERE o.shop_id = ? AND ((o.created_at >= ? AND o.created_at < ? + INTERVAL 1 DAY) OR (o.paid_at >= ? AND o.paid_at < ? + INTERVAL 1 DAY))
                ORDER BY o.id", [$sid, $from, $to, $from, $to])->fetchAll();
            $sheets['Hóa đơn'] = [
                'head' => ['Mã', 'Ngày tạo', 'Ngày thu tiền', 'Trạng thái', 'Khách', 'SĐT khách', seat_word(), 'Nguồn', 'Nhân viên tạo', 'Tạm tính', 'Giảm giá', 'Tổng cộng', 'Đã thu trước / cọc', 'Còn nợ', 'Thanh toán', 'Ghi chú'],
                'widths' => [10, 17, 17, 11, 20, 13, 8, 10, 16, 12, 11, 12, 12, 12, 13, 30],
                'rows' => array_map(fn($o) => [
                    $o['code'], $fmt($o['created_at']), $o['status'] === 'paid' ? $fmt($o['paid_at']) : '', $status[$o['status']] ?? $o['status'],
                    $o['cname'] ?? 'Khách lẻ', $o['cphone'] ?? '', (string)($o['table_no'] ?? ''), $o['source'] === 'qr' ? 'Khách quét QR' : 'Tại quầy',
                    $o['uname'] ?? '', (int)$o['subtotal'], (int)$o['discount'], (int)$o['total'], (int)$o['prepaid'], $o['status'] === 'debt' ? order_remaining($o) : 0,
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
            $rows = q("SELECT b.*, c.name cname, c.phone cphone, u.name sname FROM bookings b
                JOIN customers c ON c.id = b.customer_id LEFT JOIN users u ON u.id = b.staff_id
                WHERE b.shop_id = ? AND b.start_at >= ? AND b.start_at < ? + INTERVAL 1 DAY ORDER BY b.start_at", $range)->fetchAll();
            $rows = bookings_with_services($rows, $sid);
            $sheets[$ind['booking_word']] = [
                'head' => ['Ngày giờ', 'Khách', 'SĐT', 'Dịch vụ', $ind['staff_word'], 'Trạng thái', 'Đặt qua', 'Ghi chú'],
                'widths' => [17, 20, 13, 26, 16, 14, 10, 30],
                'rows' => array_map(fn($b) => [$fmt($b['start_at']), $b['cname'], $b['cphone'], (string)$b['pname'], (string)$b['sname'],
                    booking_status_label($b['status']), $b['source'] === 'web' ? 'Online' : 'Tại tiệm', (string)$b['note']], $rows),
            ];
        } elseif ($k === 'stock') {
            $rows = q('SELECT * FROM products WHERE shop_id = ? AND track_stock = 1 ORDER BY is_material, category, name', [$sid])->fetchAll();
            $sheets['Tồn kho'] = [
                'head' => ['Tên', 'Loại', 'Nhóm', 'Mã vạch', 'Đơn vị', 'Tồn kho', 'Tồn tối thiểu', 'Giá vốn', 'Giá trị tồn', 'Giá bán'],
                'widths' => [30, 14, 16, 16, 9, 10, 10, 12, 14, 12],
                'rows' => array_map(fn($p) => [$p['name'], $p['is_material'] ? material_word() : 'Hàng bán', (string)$p['category'], (string)$p['barcode'], (string)$p['unit'],
                    (float)$p['stock'], (float)$p['min_stock'], (int)$p['cost'], (int)round(max(0, (float)$p['stock']) * (int)$p['cost']), (int)$p['price']], $rows),
            ];
        } elseif ($k === 'stockmoves') {
            $rows = q('SELECT m.*, p.name, p.unit FROM stock_moves m JOIN products p ON p.id = m.product_id
                WHERE m.shop_id = ? AND m.created_at >= ? AND m.created_at < ? + INTERVAL 1 DAY ORDER BY m.id', $range)->fetchAll();
            $sheets['Nhập xuất kho'] = [
                'head' => ['Lúc', 'Mặt hàng', 'Loại', 'Số lượng', 'Đơn vị', 'Giá nhập / vốn', 'Hạn dùng', 'Ghi chú', 'Người làm'],
                'widths' => [17, 30, 16, 10, 8, 13, 11, 30, 18],
                'rows' => array_map(fn($m) => [$fmt($m['created_at']), $m['name'], STOCK_KINDS[$m['kind']] ?? $m['kind'], (float)$m['qty'], (string)$m['unit'],
                    (int)$m['cost'], $m['expiry'] ? date('d/m/Y', strtotime($m['expiry'])) : '', (string)$m['note'], $m['user_name']], $rows),
            ];
        } elseif ($k === 'cashbook') {
            $sales = q("SELECT d, SUM(n) n, SUM(s) s, SUM(cash) cash FROM (
                SELECT DATE(paid_at) d, COUNT(*) n, SUM(total) s, SUM(CASE WHEN payment_method='cash' THEN total ELSE 0 END) cash
                FROM orders WHERE shop_id = ? AND status = 'paid' AND split_pay = 0 AND paid_at >= ? AND paid_at < ? + INTERVAL 1 DAY GROUP BY DATE(paid_at)
                UNION ALL
                SELECT DATE(created_at) d, COUNT(*) n, SUM(amount) s, SUM(CASE WHEN method='cash' THEN amount ELSE 0 END) cash
                FROM order_payments WHERE shop_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY GROUP BY DATE(created_at)
                ) x GROUP BY d", [$sid, $from, $to, $sid, $from, $to])->fetchAll();
            $lines = [];
            foreach ($sales as $s) {
                $lines[] = [$s['d'], 0, date('d/m/Y', strtotime($s['d'])), 'Thu', 'Bán hàng (' . $s['n'] . ' lần thu)', (int)$s['s'], 0,
                    'TM ' . (int)$s['cash'] . ' / CK ' . ((int)$s['s'] - (int)$s['cash']), ''];
            }
            foreach (q('SELECT * FROM cashbook WHERE shop_id = ? AND entry_date BETWEEN ? AND ? ORDER BY entry_date, id', $range)->fetchAll() as $e) {
                $lines[] = [$e['entry_date'], (int)$e['id'], date('d/m/Y', strtotime($e['entry_date'])), $e['kind'] === 'in' ? 'Thu' : 'Chi', $e['category'],
                    $e['kind'] === 'in' ? (int)$e['amount'] : 0, $e['kind'] === 'out' ? (int)$e['amount'] : 0,
                    ($e['method'] === 'cash' ? 'Tiền mặt' : 'Chuyển khoản') . ($e['note'] ? ' · ' . $e['note'] : ''), $e['user_name']];
            }
            usort($lines, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $sheets['Sổ thu chi'] = [
                'head' => ['Ngày', 'Thu / Chi', 'Khoản', 'Số tiền thu', 'Số tiền chi', 'Ghi chú', 'Người ghi'],
                'widths' => [11, 9, 26, 14, 14, 36, 18],
                'rows' => array_map(fn($l) => array_slice($l, 2), $lines),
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
        '3 tháng gần nhất' => [date('Y-m-d', strtotime('-' . RANGE_MAX_MONTHS . ' months')), date('Y-m-d')]] as $l => [$f, $t]): ?>
      <a class="chip" href="<?= url('export', ['from' => $f, 'to' => $t]) ?>"><?= h($l) ?></a>
    <?php endforeach; ?>
  </div>
  <p class="muted small">Mỗi lần xuất tối đa <?= RANGE_MAX_MONTHS ?> tháng. Cần cả năm thì xuất 4 lần (mỗi quý 1 file).</p>
  <div class="label">Chọn dữ liệu cần xuất (mỗi loại là 1 trang trong file Excel)</div>
  <div class="export-list">
    <?php foreach ($sets as $k => [$l, $d]): ?>
      <label><input type="checkbox" name="sets[]" value="<?= $k ?>" <?= !in_array($k, ['log', 'stockmoves'], true) ? 'checked' : '' ?>><span><?= h($l) ?><small><?= h($d) ?></small></span></label>
    <?php endforeach; ?>
  </div>
  <p class="muted small">Danh sách <?= h(mb_strtolower($ind['customer_word'])) ?>, <?= h(mb_strtolower($sets['products'][0])) ?> và tồn kho xuất toàn bộ, không theo ngày.</p>
  <button class="btn">⬇️ Tải file Excel</button>
</form>
<?php layout_end();
