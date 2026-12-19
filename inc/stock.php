<?php
/**
 * Kho hàng (v1.1): tồn kho, giá vốn, nguyên liệu / vật tư, sổ thu chi, chốt ca.
 * Tồn kho chỉ trừ khi hóa đơn ĐÃ THU TIỀN; hủy hóa đơn đã thu thì cộng trả lại.
 */

const STOCK_KINDS = ['in' => 'Nhập hàng', 'sale' => 'Bán', 'return' => 'Trả lại (hủy HĐ)', 'adjust' => 'Kiểm kho', 'use' => 'Xuất dùng / hỏng'];
const CASH_IN_CATS = ['Thu khác', 'Khách trả nợ', 'Góp vốn', 'Bán phế liệu'];
const CASH_OUT_CATS = ['Nhập hàng', 'Tiền mặt bằng', 'Lương nhân viên', 'Điện, nước, internet', 'Sửa chữa', 'Mua thiết bị', 'Quảng cáo', 'Ăn uống, lặt vặt', 'Chi khác'];

/** Số lượng gọn: 5, 2.5, 0.25 */
function qty_fmt($n): string
{
    $s = number_format((float)$n, 3, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

/** Đọc số lượng người dùng gõ (chấp nhận dấu phẩy thập phân: 0,5). */
function qty_parse($v): float
{
    $v = str_replace([' ', ','], ['', '.'], trim((string)$v));
    return is_numeric($v) ? round((float)$v, 3) : 0.0;
}

/** Tên gọi nguyên liệu / vật tư theo ngành. */
function material_word(?array $shop = null): string
{
    $g = industry($shop)['group'];
    return $g === 'food' ? 'Nguyên liệu' : ($g === 'beauty' ? 'Vật tư' : 'Nguyên vật liệu');
}

/** Ngành bán lẻ: sản phẩm mới mặc định theo dõi tồn kho. */
function stock_default_on(?array $shop = null): bool
{
    return industry($shop)['group'] === 'retail' || industry_key(($shop ?? current_shop())['industry'] ?? '') === 'clinic';
}

/** Ghi 1 dòng lịch sử kho và cập nhật tồn. $qty dương = vào kho, âm = ra kho. */
function stock_move(int $shopId, int $productId, string $kind, float $qty, int $cost = 0, ?string $expiry = null, ?int $orderId = null, ?string $note = null): void
{
    $u = current_user();
    $who = is_support_mode() ? 'Quản trị hỗ trợ' : ($u['name'] ?? '');
    q('INSERT INTO stock_moves (shop_id, product_id, kind, qty, cost, expiry, order_id, user_name, note) VALUES (?,?,?,?,?,?,?,?,?)',
        [$shopId, $productId, $kind, $qty, $cost, $expiry, $orderId, mb_substr($who, 0, 120), $note ? mb_substr($note, 0, 255) : null]);
    q('UPDATE products SET stock = stock + ? WHERE id = ? AND shop_id = ?', [$qty, $productId, $shopId]);
}

/**
 * Trừ kho khi hóa đơn đã thu tiền ($sign = -1), hoặc trả lại kho khi hủy ($sign = +1).
 * Chạy nhiều lần cũng không trừ 2 lần (cờ orders.stock_applied).
 */
function stock_apply_order(int $orderId, int $sign = -1): void
{
    $o = q('SELECT id, shop_id, code, stock_applied FROM orders WHERE id = ?', [$orderId])->fetch();
    if (!$o || ($sign < 0 && $o['stock_applied']) || ($sign > 0 && !$o['stock_applied'])) {
        return;
    }
    $sid = (int)$o['shop_id'];
    $items = q(
        'SELECT oi.id, oi.qty, p.id pid, p.track_stock, p.cost FROM order_items oi
         JOIN products p ON p.id = oi.product_id AND p.shop_id = ? WHERE oi.order_id = ?',
        [$sid, $orderId]
    )->fetchAll();
    $kind = $sign < 0 ? 'sale' : 'return';
    foreach ($items as $it) {
        $unitCost = (int)$it['cost'];
        if ($it['track_stock']) {
            stock_move($sid, (int)$it['pid'], $kind, $sign * (float)$it['qty'], (int)$it['cost'], null, $orderId, $o['code']);
        }
        // Định lượng: trừ nguyên liệu / vật tư của món
        $recipe = q('SELECT r.material_id, r.qty, m.cost, m.track_stock FROM recipes r JOIN products m ON m.id = r.material_id AND m.shop_id = ? WHERE r.product_id = ?',
            [$sid, $it['pid']])->fetchAll();
        if ($recipe) {
            $unitCost = 0;
            foreach ($recipe as $r) {
                $unitCost += (int)round((float)$r['qty'] * (int)$r['cost']);
                if ($r['track_stock']) {
                    stock_move($sid, (int)$r['material_id'], $kind, $sign * (float)$r['qty'] * (float)$it['qty'], (int)$r['cost'], null, $orderId, $o['code']);
                }
            }
            if ($it['cost'] > 0 && $it['track_stock']) {
                $unitCost += (int)$it['cost'];
            }
        }
        if ($sign < 0) {
            q('UPDATE order_items SET cost = ? WHERE id = ?', [$unitCost, $it['id']]);
        }
    }
    q('UPDATE orders SET stock_applied = ? WHERE id = ?', [$sign < 0 ? 1 : 0, $orderId]);
}

/** Số mặt hàng sắp hết (tồn <= mức tối thiểu). */
function low_stock_items(int $sid, int $limit = 50): array
{
    return q('SELECT id, name, stock, min_stock, unit FROM products WHERE shop_id = ? AND active = 1 AND track_stock = 1 AND stock <= min_stock
              ORDER BY (stock - min_stock), name LIMIT ' . (int)$limit, [$sid])->fetchAll();
}

/** Lô hàng còn tồn có hạn dùng trong $days ngày tới (hoặc đã hết hạn). */
function expiring_items(int $sid, int $days = 30): array
{
    return q(
        "SELECT p.id, p.name, p.stock, p.unit, MIN(m.expiry) expiry FROM stock_moves m JOIN products p ON p.id = m.product_id
         WHERE m.shop_id = ? AND m.kind = 'in' AND m.expiry IS NOT NULL AND m.expiry <= CURDATE() + INTERVAL ? DAY
           AND m.created_at >= NOW() - INTERVAL 2 YEAR AND p.active = 1 AND p.track_stock = 1 AND p.stock > 0
         GROUP BY p.id, p.name, p.stock, p.unit ORDER BY expiry LIMIT 50",
        [$sid, $days]
    )->fetchAll();
}

/** Tiệm có dùng mục Chốt ca không (chủ tiệm bật / tắt trong Cài đặt). */
function shift_enabled(?array $shop = null): bool
{
    $shop = $shop ?? current_shop();
    return !$shop || !isset($shop['shift_enabled']) || (int)$shop['shift_enabled'] === 1;
}

/** Ca đang mở của tiệm (mỗi tiệm 1 ca tại một thời điểm). */
function open_shift(int $sid): ?array
{
    return q('SELECT * FROM shifts WHERE shop_id = ? AND closed_at IS NULL ORDER BY id DESC LIMIT 1', [$sid])->fetch() ?: null;
}

/** Số liệu tiền trong một khoảng thời gian (dùng cho chốt ca). */
function shift_totals(int $sid, string $from, ?string $to = null): array
{
    $to = $to ?? date('Y-m-d H:i:s');
    $s = money_in($sid, $from, $to);
    $s['n'] = $s['orders'] + $s['payments'];
    $c = q("SELECT COALESCE(SUM(CASE WHEN kind='in' THEN amount END),0) cin, COALESCE(SUM(CASE WHEN kind='out' THEN amount END),0) cout
            FROM cashbook WHERE shop_id = ? AND method = 'cash' AND created_at >= ? AND created_at <= ?", [$sid, $from, $to])->fetch();
    return ['orders' => (int)$s['n'], 'cash' => (int)$s['cash'], 'transfer' => (int)$s['transfer'], 'cash_in' => (int)$c['cin'], 'cash_out' => (int)$c['cout'],
        'cash_n' => $s['cash_n'], 'transfer_n' => (int)$s['n'] - $s['cash_n']];
}

/** Thêm 1 khoản thu / chi. */
function cash_add(int $sid, string $kind, string $cat, int $amount, string $method, ?string $note, ?string $date = null): int
{
    $u = current_user();
    $shift = open_shift($sid);
    q('INSERT INTO cashbook (shop_id, kind, category, amount, method, note, user_id, user_name, shift_id, entry_date) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$sid, $kind === 'in' ? 'in' : 'out', mb_substr($cat, 0, 60), $amount, $method === 'transfer' ? 'transfer' : 'cash',
         $note ? mb_substr($note, 0, 255) : null, $u['id'] ?? null, mb_substr($u['name'] ?? '', 0, 120), $shift['id'] ?? null, $date ?: date('Y-m-d')]);
    $id = (int)db()->lastInsertId();
    log_activity('cash', ($kind === 'in' ? 'Thu ' : 'Chi ') . money($amount) . ' · ' . $cat . ($note ? ' · ' . $note : ''));
    return $id;
}

/** Ô hiển thị tồn kho trong bảng (đỏ khi sắp hết). */
function stock_cell(array $p): string
{
    if (empty($p['track_stock'])) {
        return '<span class="muted">—</span>';
    }
    $low = (float)$p['stock'] <= (float)$p['min_stock'];
    return '<span class="' . ($low ? 'stock-low' : '') . '">' . qty_fmt($p['stock']) . ($p['unit'] ? ' ' . h($p['unit']) : '') . '</span>';
}
