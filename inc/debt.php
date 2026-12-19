<?php
/**
 * Công nợ, đặt cọc, đơn giao sau (v1.3).
 * - Ghi nợ: khách lấy hàng trước, trả sau (status = debt). Kho trừ ngay; doanh thu tính khi khách trả đủ.
 * - Đặt cọc / trả dần: mỗi lần thu ghi vào order_payments, orders.prepaid = tổng đã thu.
 * - Đơn giao sau: delivery = pending, có ngày giờ giao, người nhận, địa chỉ, lời nhắn.
 * Tiền thực thu (chốt ca, sổ thu chi) = hóa đơn thu 1 lần + từng lần thu trong order_payments.
 */

function order_status_label(array $o): string
{
    if ($o['status'] === 'paid') return 'Đã thu';
    if ($o['status'] === 'cancelled') return 'Đã hủy';
    if ($o['status'] === 'debt') return 'Ghi nợ' . ((int)$o['prepaid'] > 0 ? ' (đã trả ' . money($o['prepaid']) . ')' : '');
    if (($o['delivery'] ?? 'none') === 'pending') return (int)$o['prepaid'] > 0 ? 'Đã cọc, chờ giao' : 'Chờ giao';
    return (int)($o['prepaid'] ?? 0) > 0 ? 'Đã cọc ' . money($o['prepaid']) : 'Chưa thu';
}

function order_remaining(array $o): int
{
    return max(0, (int)$o['total'] - (int)$o['prepaid']);
}

/** Tên gọi đơn giao sau theo ngành. */
function delivery_word(?array $shop = null): string
{
    $k = industry_key(($shop ?? current_shop())['industry'] ?? '');
    return ['flowers' => 'Đơn đặt hoa', 'furniture' => 'Đơn giao & lắp đặt', 'vehicles' => 'Xe hẹn trả', 'restaurant' => 'Đơn đặt trước',
        'cafe' => 'Đơn đặt trước'][$k] ?? 'Đơn đặt / giao sau';
}

/** Ngành có đơn giao sau (nhóm làm đẹp, gym, phòng khám dùng lịch hẹn nên không cần). */
function has_delivery(?array $shop = null): bool
{
    return industry($shop)['group'] !== 'beauty';
}

/**
 * Thu một khoản tiền cho hóa đơn chưa thu / ghi nợ. Đủ tiền thì hóa đơn thành "Đã thu".
 * @return bool true nếu hóa đơn đã thu đủ
 */
function order_receive(int $oid, int $amount, string $method, string $kind = 'partial'): bool
{
    $o = q('SELECT * FROM orders WHERE id = ?', [$oid])->fetch();
    if (!$o || !in_array($o['status'], ['unpaid', 'debt'], true) || $amount <= 0) {
        return false;
    }
    $method = $method === 'transfer' ? 'transfer' : 'cash';
    $amount = min($amount, order_remaining($o));
    $full = (int)$o['prepaid'] + $amount >= (int)$o['total'];
    q('INSERT INTO order_payments (shop_id, order_id, amount, method, kind, user_name) VALUES (?,?,?,?,?,?)',
        [$o['shop_id'], $oid, $amount, $method, $full ? 'final' : $kind, mb_substr(current_user()['name'] ?? '', 0, 120)]);
    q('UPDATE orders SET prepaid = prepaid + ?, split_pay = 1, updated_at = NOW() WHERE id = ?', [$amount, $oid]);
    if ($full) {
        q("UPDATE orders SET status = 'paid', paid_at = NOW(), payment_method = ? WHERE id = ?", [$method, $oid]);
        q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$oid]);
        order_on_paid($oid);
    }
    log_activity('payment', ($full ? 'Thu đủ ' : ($kind === 'deposit' ? 'Thu cọc ' : 'Thu trước ')) . money($amount) . ' ' . ($method === 'transfer' ? 'chuyển khoản' : 'tiền mặt') . ' cho ' . $o['code']
        . ($full ? '' : ', còn ' . money((int)$o['total'] - (int)$o['prepaid'] - $amount)), $oid);
    return $full;
}

/** Chuyển hóa đơn sang ghi nợ: khách đã lấy hàng, trả sau. */
function order_set_debt(int $oid): void
{
    q("UPDATE orders SET status = 'debt', updated_at = NOW() WHERE id = ? AND status = 'unpaid'", [$oid]);
    q('UPDATE order_items SET is_new = 0 WHERE order_id = ?', [$oid]);
    order_on_paid($oid);
    $o = q('SELECT code, total, prepaid FROM orders WHERE id = ?', [$oid])->fetch();
    log_activity('debt', 'Ghi nợ ' . $o['code'] . ': ' . money(order_remaining($o)), $oid);
}

/**
 * Phần tiền mặt của hóa đơn đã thu (dùng trong SQL trên bảng orders, cho trang Doanh thu và file Excel).
 * Hóa đơn thu nhiều lần (cọc / trả dần / trả nợ) lấy đúng phần trả bằng tiền mặt trong order_payments,
 * không tính cả hóa đơn theo cách trả của lần thu cuối. Phần chuyển khoản = total − phần tiền mặt.
 */
const PAID_CASH_SQL = "(CASE WHEN orders.split_pay = 1 THEN LEAST(orders.total, (SELECT COALESCE(SUM(op.amount), 0) FROM order_payments op WHERE op.order_id = orders.id AND op.method = 'cash'))
    WHEN orders.payment_method = 'cash' THEN orders.total ELSE 0 END)";

/** Tiền thực thu trong khoảng thời gian, theo hình thức. */
function money_in(int $sid, string $from, string $to): array
{
    $a = q("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN payment_method='cash' THEN total END),0) cash, COALESCE(SUM(CASE WHEN payment_method='transfer' THEN total END),0) transfer,
                   COUNT(CASE WHEN payment_method='cash' THEN 1 END) cash_n
            FROM orders WHERE shop_id = ? AND status = 'paid' AND split_pay = 0 AND paid_at >= ? AND paid_at <= ?", [$sid, $from, $to])->fetch();
    $b = q("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN method='cash' THEN amount END),0) cash, COALESCE(SUM(CASE WHEN method='transfer' THEN amount END),0) transfer,
                   COUNT(CASE WHEN method='cash' THEN 1 END) cash_n
            FROM order_payments WHERE shop_id = ? AND created_at >= ? AND created_at <= ?", [$sid, $from, $to])->fetch();
    return ['orders' => (int)$a['n'], 'payments' => (int)$b['n'], 'cash' => (int)$a['cash'] + (int)$b['cash'], 'transfer' => (int)$a['transfer'] + (int)$b['transfer'],
        'cash_n' => (int)$a['cash_n'] + (int)$b['cash_n']];
}

/** Khách đang nợ: [customer_id => tổng nợ]. */
function debt_by_customer(int $sid): array
{
    return q("SELECT c.id, c.name, c.phone, COUNT(o.id) n, SUM(o.total - o.prepaid) owed, MIN(o.created_at) oldest
              FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.shop_id = ? AND o.status = 'debt'
              GROUP BY c.id, c.name, c.phone ORDER BY owed DESC", [$sid])->fetchAll();
}

function customer_debt(int $sid, int $cid): int
{
    return (int)q("SELECT COALESCE(SUM(total - prepaid),0) FROM orders WHERE shop_id = ? AND customer_id = ? AND status = 'debt'", [$sid, $cid])->fetchColumn();
}

/** Khách trả nợ: trừ dần vào các hóa đơn nợ cũ nhất trước. Trả về số tiền đã nhận. */
function debt_collect(int $sid, int $cid, int $amount, string $method): int
{
    $left = $amount;
    foreach (q("SELECT * FROM orders WHERE shop_id = ? AND customer_id = ? AND status = 'debt' ORDER BY created_at, id", [$sid, $cid])->fetchAll() as $o) {
        if ($left <= 0) break;
        $pay = min($left, order_remaining($o));
        order_receive((int)$o['id'], $pay, $method);
        $left -= $pay;
    }
    return $amount - $left;
}
