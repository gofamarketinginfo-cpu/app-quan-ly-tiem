<?php
/**
 * Gói nhiều buổi / thẻ hội viên có hạn dùng (v1.2).
 * Sản phẩm là "gói" khi pkg_sessions > 0 (số buổi) hoặc pkg_days > 0 (số ngày hiệu lực).
 * Gói được tạo cho khách khi hóa đơn ĐÃ THU TIỀN; hủy hóa đơn thì hủy gói.
 */

function pkg_word(?array $shop = null): string
{
    return industry($shop)['pkg_word'] ?? 'Gói / thẻ';
}

function is_package(array $p): bool
{
    return (int)($p['pkg_sessions'] ?? 0) > 0 || (int)($p['pkg_days'] ?? 0) > 0;
}

/** Mô tả ngắn của gói: "10 buổi · 180 ngày" */
function pkg_desc(array $p): string
{
    $s = [];
    if ((int)$p['pkg_sessions'] > 0) $s[] = (int)$p['pkg_sessions'] . ' buổi';
    if ((int)$p['pkg_days'] > 0) $s[] = (int)$p['pkg_days'] % 30 === 0 && (int)$p['pkg_days'] < 360 ? ((int)$p['pkg_days'] / 30) . ' tháng' : (int)$p['pkg_days'] . ' ngày';
    return implode(' · ', $s);
}

/** Gói còn dùng được: chưa hủy, chưa hết hạn, còn buổi (hoặc thẻ không giới hạn buổi). */
function pkg_is_usable(array $k): bool
{
    return $k['status'] === 'active'
        && (!$k['expires_on'] || $k['expires_on'] >= date('Y-m-d'))
        && ((int)$k['sessions_total'] === 0 || (int)$k['sessions_used'] < (int)$k['sessions_total']);
}

function pkg_left(array $k): string
{
    $parts = [];
    if ((int)$k['sessions_total'] > 0) $parts[] = 'còn ' . ((int)$k['sessions_total'] - (int)$k['sessions_used']) . '/' . (int)$k['sessions_total'] . ' buổi';
    if ($k['expires_on']) $parts[] = ($k['expires_on'] < date('Y-m-d') ? 'hết hạn ' : 'hạn ') . date('d/m/Y', strtotime($k['expires_on']));
    return implode(' · ', $parts) ?: 'không giới hạn';
}

/** Các gói còn dùng được của 1 khách. */
function customer_packages(int $sid, int $cid, bool $usableOnly = true): array
{
    $rows = q('SELECT k.*, s.name service_name FROM customer_packages k LEFT JOIN products s ON s.id = k.service_id
               WHERE k.shop_id = ? AND k.customer_id = ? ORDER BY k.status, k.expires_on IS NULL, k.expires_on, k.id DESC', [$sid, $cid])->fetchAll();
    return $usableOnly ? array_values(array_filter($rows, 'pkg_is_usable')) : $rows;
}

/** Tạo gói cho khách từ hóa đơn đã thu tiền. Thẻ theo thời gian mua lại = gia hạn nối tiếp. */
function packages_issue_order(int $orderId): void
{
    $o = q('SELECT id, shop_id, code, customer_id, pkg_issued FROM orders WHERE id = ?', [$orderId])->fetch();
    if (!$o || $o['pkg_issued'] || !$o['customer_id']) {
        return;
    }
    $sid = (int)$o['shop_id'];
    $items = q('SELECT oi.qty, p.id pid, p.name, p.pkg_sessions, p.pkg_days, p.pkg_service_id FROM order_items oi
                JOIN products p ON p.id = oi.product_id AND p.shop_id = ? WHERE oi.order_id = ? AND (p.pkg_sessions > 0 OR p.pkg_days > 0)', [$sid, $orderId])->fetchAll();
    foreach ($items as $it) {
        for ($i = 0; $i < (int)$it['qty']; $i++) {
            $days = (int)$it['pkg_days'];
            $start = date('Y-m-d');
            if ((int)$it['pkg_sessions'] === 0 && $days > 0) {
                // Thẻ thời gian: nếu đang còn hạn thẻ cùng loại thì nối tiếp ngày hết hạn
                $cur = q("SELECT MAX(expires_on) FROM customer_packages WHERE shop_id = ? AND customer_id = ? AND product_id = ? AND status = 'active' AND expires_on >= CURDATE()",
                    [$sid, $o['customer_id'], $it['pid']])->fetchColumn();
                if ($cur) {
                    $start = date('Y-m-d', strtotime($cur . ' +1 day'));
                }
            }
            $exp = $days > 0 ? date('Y-m-d', strtotime($start . ' +' . ($days - 1) . ' day')) : null;
            q('INSERT INTO customer_packages (shop_id, customer_id, product_id, name, service_id, sessions_total, start_date, expires_on, order_id) VALUES (?,?,?,?,?,?,?,?,?)',
                [$sid, $o['customer_id'], $it['pid'], $it['name'], $it['pkg_service_id'], (int)$it['pkg_sessions'], $start, $exp, $orderId]);
        }
        log_activity('package', 'Bán ' . $it['qty'] . ' x ' . $it['name'] . ' (' . $o['code'] . ')', $orderId);
    }
    q('UPDATE orders SET pkg_issued = 1 WHERE id = ?', [$orderId]);
}

/** Hủy hóa đơn: hủy gói đã tạo từ hóa đơn, trả lại các buổi đã trừ trong hóa đơn. */
function packages_cancel_order(int $orderId): void
{
    q("UPDATE customer_packages SET status = 'cancelled', note = CONCAT_WS(' | ', note, 'Hủy theo hóa đơn') WHERE order_id = ?", [$orderId]);
    foreach (q('SELECT id, package_id, qty FROM package_uses WHERE order_id = ?', [$orderId])->fetchAll() as $u) {
        q('UPDATE customer_packages SET sessions_used = GREATEST(0, sessions_used - ?) WHERE id = ?', [$u['qty'], $u['package_id']]);
        q('DELETE FROM package_uses WHERE id = ?', [$u['id']]);
    }
    q('UPDATE orders SET pkg_issued = 0 WHERE id = ?', [$orderId]);
}

/**
 * Trừ buổi (qty >= 1) hoặc điểm danh thẻ thời gian (qty = 0).
 * @return string|null lỗi, null nếu thành công
 */
function package_use(int $sid, int $pkgId, int $qty, ?int $orderId = null, ?string $note = null): ?string
{
    $k = q('SELECT * FROM customer_packages WHERE id = ? AND shop_id = ? FOR UPDATE', [$pkgId, $sid])->fetch();
    if (!$k) return 'Không tìm thấy gói.';
    if ($k['status'] !== 'active') return 'Gói đã hủy.';
    if ($k['expires_on'] && $k['expires_on'] < date('Y-m-d')) return 'Gói "' . $k['name'] . '" đã hết hạn ngày ' . date('d/m/Y', strtotime($k['expires_on'])) . '.';
    if ($k['start_date'] > date('Y-m-d')) return 'Thẻ "' . $k['name'] . '" bắt đầu từ ' . date('d/m/Y', strtotime($k['start_date'])) . '. Thẻ cũ vẫn còn hạn.';
    if ((int)$k['sessions_total'] > 0 && (int)$k['sessions_used'] + $qty > (int)$k['sessions_total']) return 'Gói "' . $k['name'] . '" không còn đủ buổi.';
    if ($qty > 0) {
        q('UPDATE customer_packages SET sessions_used = sessions_used + ? WHERE id = ?', [$qty, $pkgId]);
    }
    $u = current_user();
    q('INSERT INTO package_uses (shop_id, package_id, order_id, qty, user_name, note) VALUES (?,?,?,?,?,?)',
        [$sid, $pkgId, $orderId, $qty, mb_substr($u['name'] ?? '', 0, 120), $note ? mb_substr($note, 0, 255) : null]);
    return null;
}

/** Thẻ / gói sắp hết hạn hoặc sắp hết buổi (để nhắc khách gia hạn). */
function packages_expiring(int $sid, int $days = 7): array
{
    return q("SELECT k.*, c.name cname, c.phone cphone FROM customer_packages k JOIN customers c ON c.id = k.customer_id
              WHERE k.shop_id = ? AND k.status = 'active'
                AND ((k.expires_on BETWEEN CURDATE() - INTERVAL 3 DAY AND CURDATE() + INTERVAL ? DAY)
                  OR (k.sessions_total > 0 AND k.sessions_total - k.sessions_used <= 1 AND (k.expires_on IS NULL OR k.expires_on >= CURDATE())))
                AND NOT EXISTS (SELECT 1 FROM customer_packages k2 WHERE k2.customer_id = k.customer_id AND k2.product_id = k.product_id AND k2.id > k.id AND k2.status = 'active')
              ORDER BY k.expires_on IS NULL, k.expires_on LIMIT 50", [$sid, $days])->fetchAll();
}

/** Việc cần làm khi hóa đơn được thu tiền / bị hủy (kho + gói). */
function order_on_paid(int $orderId): void
{
    stock_apply_order($orderId);
    packages_issue_order($orderId);
}

function order_on_cancel(int $orderId): void
{
    stock_apply_order($orderId, 1);
    packages_cancel_order($orderId);
}

/* ---------- v1.9.0: Nhập tay gói / thẻ khách đã đăng ký + hiện hạn còn lại ở mục Khách / Hội viên ---------- */

/** Số ngày còn lại tới hết hạn (âm = đã hết hạn), null = không có hạn. */
function pkg_days_left(array $k): ?int
{
    if (empty($k['expires_on'])) {
        return null;
    }
    return (int)floor((strtotime($k['expires_on']) - strtotime(date('Y-m-d'))) / 86400);
}

/**
 * Trạng thái để tô màu: [lớp css, chữ ngắn].
 * ok = còn hạn, soon = sắp hết (<= 7 ngày hoặc còn <= 1 buổi), end = hết hạn / hết buổi, off = đã hủy, future = thẻ nối tiếp chưa tới ngày.
 */
function pkg_state(array $k): array
{
    if ($k['status'] === 'cancelled') {
        return ['off', 'Đã hủy'];
    }
    $d = pkg_days_left($k);
    $total = (int)$k['sessions_total'];
    $left = $total - (int)$k['sessions_used'];
    if ($d !== null && $d < 0) {
        return ['end', 'Hết hạn ' . (-$d) . ' ngày'];
    }
    if ($total > 0 && $left <= 0) {
        return ['end', 'Hết buổi'];
    }
    if (!empty($k['start_date']) && $k['start_date'] > date('Y-m-d')) {
        return ['future', 'Dùng từ ' . date('d/m/Y', strtotime($k['start_date']))];
    }
    $parts = [];
    if ($total > 0) $parts[] = 'còn ' . $left . '/' . $total . ' buổi';
    if ($d !== null) $parts[] = $d === 0 ? 'hết hạn hôm nay' : 'còn ' . $d . ' ngày';
    $soon = ($d !== null && $d <= 7) || ($total > 0 && $left <= 1);
    return [$soon ? 'soon' : 'ok', ucfirst(implode(' · ', $parts) ?: 'không giới hạn')];
}

/** Các loại gói / thẻ tiệm đang bán (sản phẩm có số buổi hoặc số ngày). */
function pkg_products(int $sid): array
{
    return q('SELECT id, name, price, pkg_sessions, pkg_days, pkg_service_id FROM products WHERE shop_id = ? AND active = 1 AND (pkg_sessions > 0 OR pkg_days > 0) ORDER BY name', [$sid])->fetchAll();
}

/** Ai được sửa / hủy gói của khách, nhập thẻ cũ không tạo hóa đơn, tự điền tên + giá: chỉ chủ tiệm. */
function can_edit_packages(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'owner' && !is_support_mode();
}

/** Ai được đăng ký gói cho khách ở mục Khách / Hội viên: chủ tiệm + nhân viên (nhân viên: gói có sẵn, đúng giá, có hóa đơn). */
function can_add_packages(): bool
{
    return current_user() && !is_support_mode();
}

const PKG_PAY = [
    'cash' => 'Đã thu tiền mặt',
    'transfer' => 'Đã thu chuyển khoản (QR)',
    'debt' => 'Ghi nợ, khách trả sau',
    'none' => 'Không tạo hóa đơn (thẻ cũ, đã thu tiền trước khi dùng app)',
];

/**
 * Đọc ô "gói / thẻ đã đăng ký" từ form (tiền tố pk_). Không chọn gì => [null, null].
 * @return array [dữ liệu|null, [ô sai => lỗi]|null]
 */
function pkg_form_read(int $sid, bool $required = false): array
{
    $owner = can_edit_packages();
    $pick = (string)($_POST['pk_product'] ?? '');
    if ($pick === 'custom' && !$owner) {
        return [null, ['pk_product' => 'Nhân viên chỉ chọn được gói có sẵn. Muốn tự điền, nhờ chủ tiệm.']];
    }
    if ($pick === '') {
        return [null, $required ? ['pk_product' => 'Chọn gói / thẻ hoặc "Tự điền".'] : null];
    }
    $name = trim((string)($_POST['pk_name'] ?? ''));
    $listPrice = 0;
    $pid = null;
    $service = null;
    if ($pick !== 'custom') {
        $p = q('SELECT * FROM products WHERE id = ? AND shop_id = ?', [(int)$pick, $sid])->fetch();
        if (!$p) {
            return [null, ['pk_product' => 'Không tìm thấy gói này.']];
        }
        $pid = (int)$p['id'];
        $listPrice = (int)$p['price'];
        $service = $p['pkg_service_id'] ?: null;
        if ($name === '') $name = $p['name'];
    }
    if ($name === '') {
        return [null, ['pk_name' => 'Nhập tên gói / thẻ.']];
    }
    $start = (string)($_POST['pk_start'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
        return [null, ['pk_start' => 'Chọn ngày đăng ký.']];
    }
    $exp = (string)($_POST['pk_expires'] ?? '');
    if ($exp !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) {
        return [null, ['pk_expires' => 'Ngày hết hạn chưa đúng.']];
    }
    if ($exp !== '' && $exp < $start) {
        return [null, ['pk_expires' => 'Ngày hết hạn phải sau ngày đăng ký.']];
    }
    $total = max(0, min(9999, (int)($_POST['pk_sessions'] ?? 0)));
    $used = max(0, min($total, (int)($_POST['pk_used'] ?? 0)));
    if ($exp === '' && $total === 0) {
        return [null, ['pk_expires' => 'Nhập ngày hết hạn hoặc số buổi.']];
    }
    $pay = null;
    $price = 0;
    if (array_key_exists('pk_pay', $_POST)) {
        $pay = (string)$_POST['pk_pay'];
        if (!isset(PKG_PAY[$pay]) || ($pay === 'none' && !$owner)) {
            return [null, ['pk_pay' => 'Chọn cách thu tiền.']];
        }
        $price = $owner ? (int)preg_replace('/\D/', '', (string)($_POST['pk_price'] ?? '')) : $listPrice;
        if ($pay !== 'none' && $price <= 0) {
            return [null, ['pk_price' => 'Nhập giá gói / thẻ để tạo hóa đơn (hoặc chọn "Không tạo hóa đơn").']];
        }
        if ($pay === 'none') {
            $price = 0;
        }
    }
    return [[
        'pay' => $pay, 'price' => min($price, 2000000000),
        'product_id' => $pid, 'service_id' => $service, 'name' => mb_substr($name, 0, 150),
        'start_date' => $start, 'expires_on' => $exp ?: null, 'sessions_total' => $total, 'sessions_used' => $used,
        'note' => mb_substr(trim((string)($_POST['pk_note'] ?? '')), 0, 200) ?: null,
    ], null];
}

/**
 * Đăng ký gói cho khách ở mục Khách / Hội viên.
 * Có giá + đã thu / ghi nợ => tạo hóa đơn (tính doanh thu, sổ thu chi, chốt ca, in / QR được), gói gắn với hóa đơn:
 * hủy hóa đơn thì hủy gói. Hóa đơn đánh dấu pkg_issued = 1 trước khi thu tiền nên không tạo gói lần 2.
 * @return int|null id hóa đơn (nếu có)
 */
function pkg_manual_add(int $sid, int $cid, array $d): ?int
{
    $oid = null;
    $pay = $d['pay'] ?? 'none';
    if ($pay !== 'none' && $d['price'] > 0) {
        $u = current_user();
        db()->beginTransaction();
        $code = next_order_code($sid);
        $paid = $pay !== 'debt';
        q('INSERT INTO orders (shop_id, code, customer_id, user_id, table_no, subtotal, discount, total, payment_method, status, note, token, pkg_issued, paid_at)
           VALUES (?,?,?,?,NULL,?,0,?,?,?,?,?,1,' . ($paid ? 'NOW()' : 'NULL') . ')',
            [$sid, $code, $cid, $u['id'] ?? null, $d['price'], $d['price'], $pay === 'transfer' ? 'transfer' : 'cash', $paid ? 'paid' : 'unpaid',
             mb_substr('Đăng ký ' . $d['name'], 0, 255), bin2hex(random_bytes(16))]);
        $oid = (int)db()->lastInsertId();
        $line = $d['name'] . ' (' . date('d/m/Y', strtotime($d['start_date'])) . ($d['expires_on'] ? ' - ' . date('d/m/Y', strtotime($d['expires_on'])) : '') . ')';
        q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount, is_new) VALUES (?,?,?,?,1,?,0)',
            [$oid, $d['product_id'], mb_substr($line, 0, 150), $d['price'], $d['price']]);
        db()->commit();
        log_activity('order_new', 'Tạo ' . $code . ' (đăng ký gói): ' . money($d['price']), $oid);
    }
    q('INSERT INTO customer_packages (shop_id, customer_id, product_id, name, service_id, sessions_total, sessions_used, start_date, expires_on, order_id, note) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$sid, $cid, $d['product_id'], $d['name'], $d['service_id'], $d['sessions_total'], $d['sessions_used'], $d['start_date'], $d['expires_on'], $oid, $d['note'] ?? null]);
    log_activity('package', ($oid ? 'Đăng ký' : 'Nhập tay') . ' "' . $d['name'] . '" cho khách #' . $cid . ' (' . date('d/m/Y', strtotime($d['start_date'])) . ($d['expires_on'] ? ' → ' . date('d/m/Y', strtotime($d['expires_on'])) : '') . ')', $oid);
    if ($oid && $pay === 'debt') {
        order_set_debt($oid);
    } elseif ($oid) {
        order_on_paid($oid);
        log_activity('order_paid', 'Thu ' . money($d['price']) . ' ' . ($pay === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $code, $oid);
    }
    return $oid;
}

/** Ô nhập gói / thẻ (chọn từ danh sách hoặc tự điền), tự tính ngày hết hạn. $k = gói đang sửa. */
function pkg_form_fields(array $products, string $word, ?array $k = null): string
{
    $today = date('Y-m-d');
    $sel = $k ? ($k['product_id'] ? (string)$k['product_id'] : 'custom') : '';
    $o = '<option value="">— Không có —</option>';
    if ($k) $o = '';
    foreach ($products as $p) {
        $o .= '<option value="' . (int)$p['id'] . '" data-price="' . (int)$p['price'] . '" data-days="' . (int)$p['pkg_days'] . '" data-sessions="' . (int)$p['pkg_sessions'] . '"'
            . ($sel === (string)$p['id'] ? ' selected' : '') . '>' . h($p['name'] . ' (' . pkg_desc($p) . ')') . '</option>';
    }
    if ($k && $k['product_id'] && !array_filter($products, fn($p) => (int)$p['id'] === (int)$k['product_id'])) {
        $o .= '<option value="' . (int)$k['product_id'] . '" selected>' . h($k['name']) . '</option>';
    }
    $owner = can_edit_packages();
    if ($owner || $k) {
        $o .= '<option value="custom"' . ($sel === 'custom' ? ' selected' : '') . '>✎ Tự điền tên gói / thẻ khác</option>';
    }
    $payHtml = '';
    if (!$k) {
        $po = '';
        foreach (PKG_PAY as $pk => $pl) {
            if ($pk === 'none' && !$owner) continue;
            $po .= '<option value="' . $pk . '">' . h($pl) . '</option>';
        }
        $payHtml = '<label>Giá (đ)<input name="pk_price" inputmode="numeric" data-pk-price' . ($owner ? '' : ' readonly') . ' placeholder="VD: 1200000"></label>'
            . '<label class="pkpay">Thu tiền<select name="pk_pay" data-pk-pay>' . $po . '</select></label>';
    }
    $v = fn($f, $def = '') => h((string)($k[$f] ?? $def));
    return '<div class="pkform wide" data-today="' . $today . '">'
        . '<label>' . h($word) . '<select name="pk_product" data-pk-pick>' . $o . '</select></label>'
        . '<div class="pkmore"' . ($k ? '' : ' hidden') . '>'
        . '<label class="pkname"' . ($sel === 'custom' ? '' : ' hidden') . '>Tên gói / thẻ<input name="pk_name" value="' . $v('name') . '" placeholder="VD: Thẻ tập 6 tháng"></label>'
        . '<label>Ngày đăng ký<input type="date" name="pk_start" value="' . $v('start_date', $today) . '" data-pk-start></label>'
        . '<label>Thời hạn<span class="inrow"><input type="number" min="0" max="3650" class="mini" data-pk-dur placeholder="Số"><select data-pk-unit class="mini"><option value="30">tháng</option><option value="1">ngày</option><option value="365">năm</option></select></span></label>'
        . '<label>Ngày hết hạn<input type="date" name="pk_expires" value="' . $v('expires_on') . '" data-pk-exp></label>'
        . '<label>Tổng số buổi <small class="muted">(0 = không tính buổi)</small><input type="number" min="0" max="9999" name="pk_sessions" value="' . $v('sessions_total', '0') . '" data-pk-ses></label>'
        . '<label>Đã dùng (buổi)<input type="number" min="0" max="9999" name="pk_used" value="' . $v('sessions_used', '0') . '"></label>'
        . $payHtml
        . '<p class="muted small wide pk-left" data-pk-left></p>'
        . '</div></div>';
}
