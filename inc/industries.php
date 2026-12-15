<?php
/**
 * Cấu hình ngành nghề. Mỗi ngành quyết định chức năng nào hiện trong trang quản lý.
 *  booking : có lịch hẹn + trang đặt lịch online
 *  tables  : có quản lý bàn khi bán hàng
 *  item    : tên gọi danh mục (Dịch vụ / Món / Sản phẩm)
 */
const INDUSTRIES = [
    'hair' => [
        'name' => 'Salon tóc', 'icon' => '💇', 'group' => 'beauty',
        'booking' => true, 'tables' => false, 'item' => 'Dịch vụ', 'staff_word' => 'Thợ', 'seat' => 'Ghế', 'qr' => true,
        'categories' => ['Cắt', 'Gội', 'Uốn - Duỗi', 'Nhuộm', 'Phục hồi'],
        'samples' => [
            ['Cắt tóc nam', 'Cắt', 80000, 30], ['Cắt tóc nữ', 'Cắt', 150000, 45],
            ['Gội sấy', 'Gội', 50000, 30], ['Uốn tóc', 'Uốn - Duỗi', 500000, 120],
            ['Nhuộm tóc', 'Nhuộm', 400000, 90], ['Hấp phục hồi', 'Phục hồi', 200000, 45],
        ],
    ],
    'nail' => [
        'name' => 'Tiệm nail', 'icon' => '💅', 'group' => 'beauty',
        'booking' => true, 'tables' => false, 'item' => 'Dịch vụ', 'staff_word' => 'Thợ', 'seat' => 'Ghế', 'qr' => true,
        'categories' => ['Tay', 'Chân', 'Gel', 'Đắp bột', 'Vẽ - Đính đá'],
        'samples' => [
            ['Cắt da, sơn thường tay', 'Tay', 60000, 30], ['Sơn gel tay', 'Gel', 150000, 45],
            ['Sơn gel chân', 'Gel', 150000, 45], ['Đắp bột', 'Đắp bột', 300000, 90],
            ['Vẽ móng (1 ngón)', 'Vẽ - Đính đá', 15000, 10], ['Tháo gel', 'Gel', 30000, 15],
        ],
    ],
    'spa' => [
        'name' => 'Spa / Massage', 'icon' => '🌿', 'group' => 'beauty',
        'booking' => true, 'tables' => false, 'item' => 'Dịch vụ', 'staff_word' => 'Kỹ thuật viên', 'seat' => 'Giường', 'qr' => true,
        'categories' => ['Chăm sóc da', 'Massage', 'Gội đầu dưỡng sinh', 'Triệt lông'],
        'samples' => [
            ['Chăm sóc da cơ bản', 'Chăm sóc da', 250000, 60], ['Massage body 60 phút', 'Massage', 300000, 60],
            ['Massage cổ vai gáy', 'Massage', 150000, 30], ['Gội đầu dưỡng sinh', 'Gội đầu dưỡng sinh', 120000, 45],
        ],
    ],
    'barber' => [
        'name' => 'Barber shop', 'icon' => '💈', 'group' => 'beauty',
        'booking' => true, 'tables' => false, 'item' => 'Dịch vụ', 'staff_word' => 'Barber', 'seat' => 'Ghế', 'qr' => true,
        'categories' => ['Cắt', 'Cạo', 'Combo'],
        'samples' => [
            ['Cắt tóc', 'Cắt', 70000, 30], ['Cạo mặt', 'Cạo', 30000, 15],
            ['Combo cắt + gội + cạo', 'Combo', 120000, 45],
        ],
    ],
    'restaurant' => [
        'name' => 'Nhà hàng / Quán ăn', 'icon' => '🍜', 'group' => 'food',
        'booking' => false, 'tables' => true, 'item' => 'Món', 'staff_word' => 'Nhân viên', 'seat' => 'Bàn', 'qr' => true,
        'categories' => ['Món chính', 'Món phụ', 'Đồ uống', 'Tráng miệng'],
        'samples' => [
            ['Phở bò', 'Món chính', 50000, 0], ['Cơm sườn', 'Món chính', 45000, 0],
            ['Gỏi cuốn (2 cuốn)', 'Món phụ', 30000, 0], ['Trà đá', 'Đồ uống', 5000, 0],
            ['Nước ngọt', 'Đồ uống', 15000, 0],
        ],
    ],
    'cafe' => [
        'name' => 'Cà phê / Trà sữa', 'icon' => '☕', 'group' => 'food',
        'booking' => false, 'tables' => true, 'item' => 'Món', 'staff_word' => 'Nhân viên', 'seat' => 'Bàn', 'qr' => true,
        'categories' => ['Cà phê', 'Trà', 'Trà sữa', 'Đá xay', 'Bánh'],
        'samples' => [
            ['Cà phê đen', 'Cà phê', 20000, 0], ['Cà phê sữa', 'Cà phê', 25000, 0],
            ['Bạc xỉu', 'Cà phê', 30000, 0], ['Trà đào', 'Trà', 35000, 0],
            ['Trà sữa trân châu', 'Trà sữa', 35000, 0],
        ],
    ],
    'retail' => [
        'name' => 'Cửa hàng bán lẻ', 'icon' => '🛍️', 'group' => 'retail',
        'booking' => false, 'tables' => false, 'item' => 'Sản phẩm', 'staff_word' => 'Nhân viên', 'seat' => 'Quầy', 'qr' => false,
        'categories' => ['Hàng chính'],
        'samples' => [],
    ],
];

function industry(?array $shop = null): array
{
    $shop = $shop ?? current_shop();
    return INDUSTRIES[$shop['industry'] ?? ''] ?? INDUSTRIES['hair'];
}

function feature(string $f, ?array $shop = null): bool
{
    return !empty(industry($shop)[$f]);
}
