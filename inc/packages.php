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
