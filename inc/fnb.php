<?php
/**
 * Riêng cho ăn uống (v1.5.0): size / topping / ghi chú nhanh cho món, màn hình bếp & quầy pha chế
 * (phiếu bếp), chuyển / gộp / tách bàn.
 */

const STATIONS = ['kitchen' => 'Bếp', 'bar' => 'Pha chế', 'none' => 'Không cần làm (lấy sẵn)'];

function has_kitchen(?array $shop = null): bool
{
    return feature('kitchen', $shop);
}

/** "M, L +5000, XL +10k" -> [["M",0],["L",5000],["XL",10000]] */
function opt_parse(string $s, bool $withPrice = true): array
{
    $out = [];
    foreach (preg_split('/(?<!\d),|,(?!\d)|[;\n]/u', $s) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $price = 0;
        if ($withPrice && preg_match('/^(.*?)\s*\+\s*([\d.,]+)\s*(k|K|đ|d)?$/u', $part, $m)) {
            $part = trim($m[1]);
            $num = (float)str_replace(',', '.', str_replace('.', '', $m[2]));
            if (strtolower($m[3] ?? '') === 'k') {
                $num = (float)str_replace(',', '.', $m[2]) * 1000;
            }
            $price = max(0, min(10000000, (int)round($num)));
        }
        $part = mb_substr($part, 0, 40);
        if ($part !== '') {
            $out[] = $withPrice ? [$part, $price] : $part;
        }
        if (count($out) >= 12) {
            break;
        }
    }
    return $out;
}

function opt_text(array $list): string
{
    return implode(', ', array_map(fn($o) => is_array($o) ? $o[0] . ($o[1] ? ' +' . $o[1] : '') : $o, $list));
}

/** Lựa chọn của món: size (chọn 1), extra (thêm, chọn nhiều), note (ghi chú nhanh, không tính tiền). */
function product_options(array $p): array
{
    $o = json_decode((string)($p['options'] ?? ''), true);
    $o = is_array($o) ? $o : [];
    return ['size' => $o['size'] ?? [], 'extra' => $o['extra'] ?? [], 'note' => $o['note'] ?? []];
}

function has_options(array $p): bool
{
    $o = product_options($p);
    return (bool)($o['size'] || $o['extra'] || $o['note']);
}

/**
 * Áp lựa chọn khách chọn (chỉ số trong danh sách) -> [tên dòng, đơn giá, ghi chú].
 * Giá luôn lấy từ dữ liệu món, không tin giá gửi từ trình duyệt.
 */
function opt_apply(array $p, $sel): array
{
    $o = product_options($p);
    $sel = is_array($sel) ? $sel : [];
    $price = (int)$p['price'];
    $tags = [];
    if ($o['size']) {
        $s = (int)($sel['s'] ?? 0);
        $s = isset($o['size'][$s]) ? $s : 0;
        $tags[] = $o['size'][$s][0];
        $price += (int)$o['size'][$s][1];
    }
    foreach (array_unique(array_map('intval', (array)($sel['e'] ?? []))) as $e) {
        if (isset($o['extra'][$e])) {
            $tags[] = '+ ' . $o['extra'][$e][0];
            $price += (int)$o['extra'][$e][1];
        }
    }
    $notes = [];
    foreach (array_unique(array_map('intval', (array)($sel['n'] ?? []))) as $n) {
        if (isset($o['note'][$n])) {
            $notes[] = $o['note'][$n];
        }
    }
    $free = trim(mb_substr((string)($sel['t'] ?? ''), 0, 80));
    if ($free !== '') {
        $notes[] = $free;
    }
    $name = $p['name'] . ($tags ? ' (' . implode(', ', $tags) . ')' : '');
    return [mb_substr($name, 0, 150), $price, $notes ? mb_substr(implode(', ', $notes), 0, 150) : null];
}

/** Dữ liệu lựa chọn gửi cho JS (POS + menu QR). */
function options_js(array $p): string
{
    return h(json_encode(product_options($p), JSON_UNESCAPED_UNICODE));
}

/** Đưa các dòng mới của hóa đơn vào hàng chờ bếp / pha chế (dòng có prep NULL). */
function kitchen_queue(int $oid): void
{
    $o = q('SELECT o.shop_id, s.industry FROM orders o JOIN shops s ON s.id = o.shop_id WHERE o.id = ?', [$oid])->fetch();
    if (!$o) {
        return;
    }
    if (!has_kitchen(['industry' => $o['industry']])) {
        q("UPDATE order_items SET prep = 'none' WHERE order_id = ? AND prep IS NULL", [$oid]);
        return;
    }
    q("UPDATE order_items oi LEFT JOIN products p ON p.id = oi.product_id
       SET oi.prep = IF(p.id IS NULL OR p.station = 'none', 'none', 'wait'), oi.station = COALESCE(p.station, 'kitchen'), oi.prep_at = NOW()
       WHERE oi.order_id = ? AND oi.prep IS NULL", [$oid]);
}

/** Hóa đơn đang mở khác của bàn (để gộp). */
function other_open_order(int $sid, string $table, int $exceptId): ?array
{
    return q("SELECT * FROM orders WHERE shop_id = ? AND table_no = ? AND status = 'unpaid' AND id <> ? AND created_at >= NOW() - INTERVAL 12 HOUR ORDER BY id DESC LIMIT 1",
        [$sid, $table, $exceptId])->fetch() ?: null;
}

/** Tạo hóa đơn trống chưa thanh toán cho 1 bàn (dùng khi tách bàn). */
function new_open_order(int $sid, ?string $table, ?int $customerId, ?int $userId): int
{
    q("INSERT INTO orders (shop_id, code, customer_id, user_id, table_no, source, subtotal, discount, total, payment_method, status, token, updated_at)
       VALUES (?,?,?,?,?,'pos',0,0,0,'cash','unpaid',?,NOW())",
        [$sid, next_order_code($sid), $customerId, $userId, $table ?: null, bin2hex(random_bytes(16))]);
    return (int)db()->lastInsertId();
}

/** Chuyển $qty phần của 1 dòng sang hóa đơn khác (giữ trạng thái bếp). */
function move_item(array $it, int $toOrder, int $qty): void
{
    $qty = max(0, min((int)$it['qty'], $qty));
    if ($qty <= 0) {
        return;
    }
    if ($qty === (int)$it['qty']) {
        q('UPDATE order_items SET order_id = ? WHERE id = ?', [$toOrder, $it['id']]);
        return;
    }
    $left = (int)$it['qty'] - $qty;
    q('UPDATE order_items SET qty = ?, amount = price * ? WHERE id = ?', [$left, $left, $it['id']]);
    q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount, is_new, note, created_at, cost, prep, station, prep_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$toOrder, $it['product_id'], $it['name'], $it['price'], $qty, (int)$it['price'] * $qty, $it['is_new'], $it['note'], $it['created_at'], $it['cost'], $it['prep'], $it['station'], $it['prep_at']]);
}
