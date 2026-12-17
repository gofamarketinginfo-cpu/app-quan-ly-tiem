<?php
/**
 * Cấu hình ngành nghề. Mỗi ngành quyết định chức năng và cách gọi tên trong trang quản lý.
 *  group         : nhóm ngành (xem INDUSTRY_GROUPS) – dùng để gom nhóm ở trang chủ, trang đăng ký
 *  desc          : mô tả ngắn hiện ở trang chủ / đăng ký
 *  booking       : có lịch hẹn + trang đặt lịch online
 *  tables        : có quản lý bàn khi bán hàng
 *  qr            : khách quét QR tại bàn / ghế để tự gọi món, chọn dịch vụ
 *  item          : tên gọi danh mục (Dịch vụ / Món / Sản phẩm...)
 *  staff_word    : tên gọi người làm (Thợ / Bác sĩ / Huấn luyện viên...)
 *  seat          : tên gọi chỗ ngồi có QR (Bàn / Ghế / Giường)
 *  customer_word : tên gọi khách (Khách hàng / Bệnh nhân / Hội viên)
 *  booking_word  : tên gọi lịch (Lịch hẹn / Lịch khám / Lịch tập / Lịch sửa xe)
 *  hint          : gợi ý ô "Mô tả ngắn" khi thêm dịch vụ / sản phẩm
 *  samples       : [tên, nhóm, giá, số phút, (1 = dịch vụ đặt lịch được / 0 = hàng bán), [số buổi, số ngày hiệu lực, tên dịch vụ được trừ]]
 *  packages      : bán gói nhiều buổi / thẻ hội viên có hạn dùng
 *  pkg_word      : tên gọi gói (Gói liệu trình / Thẻ hội viên...)
 */
const INDUSTRY_GROUPS = [
    'retail' => ['name' => 'Bán lẻ', 'icon' => '🏪'],
    'food' => ['name' => 'Ăn uống', 'icon' => '🍽️'],
    'beauty' => ['name' => 'Sức khỏe & làm đẹp', 'icon' => '💆'],
];

/** Ngành cũ đã gộp vào ngành khác (dữ liệu được chuyển tự động khi nâng cấp). */
const INDUSTRY_ALIASES = ['barber' => 'hair'];

const INDUSTRIES = [
    // ---------------- Bán lẻ ----------------
    'retail' => [
        'name' => 'Tạp hóa & Bán lẻ', 'icon' => '🛒', 'group' => 'retail',
        'desc' => 'Tạp hóa, siêu thị mini, thời trang và cửa hàng khác',
        'booking' => false, 'tables' => false, 'qr' => false,
        'item' => 'Sản phẩm', 'staff_word' => 'Nhân viên', 'seat' => 'Quầy',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Thùng 30 gói, hạn dùng 6 tháng',
        'categories' => ['Thực phẩm khô', 'Đồ uống', 'Bánh kẹo', 'Gia vị', 'Hóa phẩm', 'Thời trang', 'Khác'],
        'samples' => [
            ['Mì gói (thùng 30 gói)', 'Thực phẩm khô', 110000, 0], ['Gạo thơm 5kg', 'Thực phẩm khô', 120000, 0],
            ['Dầu ăn 1 lít', 'Gia vị', 55000, 0], ['Nước suối 500ml', 'Đồ uống', 6000, 0],
            ['Bánh quy hộp', 'Bánh kẹo', 45000, 0], ['Bột giặt 3kg', 'Hóa phẩm', 135000, 0],
            ['Trứng gà (vỉ 10 quả)', 'Thực phẩm khô', 35000, 0],
        ],
    ],
    'cosmetics' => [
        'name' => 'Mỹ phẩm', 'icon' => '💄', 'group' => 'retail',
        'desc' => 'Shop mỹ phẩm, chăm sóc da, nước hoa',
        'booking' => false, 'tables' => false, 'qr' => false,
        'item' => 'Sản phẩm', 'staff_word' => 'Tư vấn viên', 'seat' => 'Quầy',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Dung tích 150ml, dành cho da dầu mụn',
        'categories' => ['Chăm sóc da', 'Trang điểm', 'Chăm sóc tóc', 'Chăm sóc cơ thể', 'Nước hoa'],
        'samples' => [
            ['Sữa rửa mặt 150ml', 'Chăm sóc da', 180000, 0], ['Kem chống nắng 50ml', 'Chăm sóc da', 320000, 0],
            ['Nước tẩy trang 400ml', 'Chăm sóc da', 250000, 0], ['Son môi', 'Trang điểm', 290000, 0],
            ['Dầu gội thảo dược', 'Chăm sóc tóc', 150000, 0], ['Sữa tắm 500ml', 'Chăm sóc cơ thể', 165000, 0],
            ['Nước hoa 50ml', 'Nước hoa', 850000, 0],
        ],
    ],
    'flowers' => [
        'name' => 'Hoa & Quà tặng', 'icon' => '💐', 'group' => 'retail',
        'desc' => 'Shop hoa tươi, quà tặng, gấu bông, thiệp',
        'booking' => false, 'tables' => false, 'qr' => false,
        'item' => 'Sản phẩm', 'staff_word' => 'Nhân viên', 'seat' => 'Quầy',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: 20 bông hồng đỏ, giấy gói Hàn Quốc',
        'categories' => ['Hoa bó', 'Lẵng - Kệ hoa', 'Hoa chậu', 'Quà tặng', 'Thiệp - Gói quà'],
        'samples' => [
            ['Bó hoa hồng 20 bông', 'Hoa bó', 450000, 0], ['Bó hoa hướng dương', 'Hoa bó', 350000, 0],
            ['Kệ hoa khai trương', 'Lẵng - Kệ hoa', 1200000, 0], ['Chậu lan hồ điệp', 'Hoa chậu', 650000, 0],
            ['Gấu bông 60cm', 'Quà tặng', 250000, 0], ['Thiệp chúc mừng', 'Thiệp - Gói quà', 20000, 0],
            ['Gói quà', 'Thiệp - Gói quà', 30000, 0],
        ],
    ],
    'vehicles' => [
        'name' => 'Xe & Máy móc', 'icon' => '🛵', 'group' => 'retail',
        'desc' => 'Sửa xe, phụ tùng, cửa hàng xe, máy móc',
        'booking' => true, 'tables' => false, 'qr' => false,
        'item' => 'Dịch vụ & Phụ tùng', 'staff_word' => 'Thợ', 'seat' => 'Cầu nâng',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch sửa xe',
        'hint' => 'VD: Thay nhớt + kiểm tra phanh, bugi miễn phí',
        'categories' => ['Bảo dưỡng', 'Sửa chữa', 'Rửa xe', 'Phụ tùng', 'Dầu nhớt', 'Lốp xe'],
        'samples' => [
            ['Thay nhớt xe số', 'Bảo dưỡng', 90000, 15, 1], ['Bảo dưỡng tổng quát', 'Bảo dưỡng', 250000, 60, 1],
            ['Rửa xe máy', 'Rửa xe', 30000, 20, 1], ['Vá lốp', 'Sửa chữa', 30000, 15, 1],
            ['Nhớt xe máy 1 lít', 'Dầu nhớt', 120000, 0, 0], ['Lốp xe máy', 'Lốp xe', 350000, 0, 0],
            ['Bugi', 'Phụ tùng', 60000, 0, 0],
        ],
    ],
    'furniture' => [
        'name' => 'Nội thất & Gia dụng', 'icon' => '🛋️', 'group' => 'retail',
        'desc' => 'Bàn ghế, giường tủ, sofa, đồ gia dụng',
        'booking' => false, 'tables' => false, 'qr' => false,
        'item' => 'Sản phẩm', 'staff_word' => 'Nhân viên', 'seat' => 'Quầy',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Gỗ sồi, 1m6 x 2m, bảo hành 2 năm',
        'categories' => ['Phòng khách', 'Phòng ngủ', 'Bàn ghế', 'Đèn - Trang trí', 'Gia dụng bếp'],
        'samples' => [
            ['Sofa văng 3 chỗ', 'Phòng khách', 6500000, 0], ['Giường gỗ 1m6', 'Phòng ngủ', 5500000, 0],
            ['Tủ quần áo 3 cánh', 'Phòng ngủ', 4800000, 0], ['Bộ bàn ăn 4 ghế', 'Bàn ghế', 4200000, 0],
            ['Ghế làm việc', 'Bàn ghế', 1200000, 0], ['Đèn ngủ', 'Đèn - Trang trí', 350000, 0],
            ['Bộ nồi inox', 'Gia dụng bếp', 890000, 0],
        ],
    ],

    // ---------------- Ăn uống ----------------
    'restaurant' => [
        'name' => 'Nhà hàng / Quán ăn', 'icon' => '🍜', 'group' => 'food',
        'desc' => 'Quản lý bàn, khách quét QR gọi món',
        'booking' => false, 'tables' => true, 'qr' => true,
        'item' => 'Món', 'staff_word' => 'Nhân viên', 'seat' => 'Bàn',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Nước dùng hầm xương 12 tiếng, bánh phở tươi',
        'categories' => ['Món chính', 'Món phụ', 'Lẩu - Nướng', 'Đồ uống', 'Tráng miệng'],
        'samples' => [
            ['Phở bò', 'Món chính', 50000, 0], ['Cơm sườn', 'Món chính', 45000, 0],
            ['Gỏi cuốn (2 cuốn)', 'Món phụ', 30000, 0], ['Lẩu thái', 'Lẩu - Nướng', 250000, 0],
            ['Trà đá', 'Đồ uống', 5000, 0], ['Nước ngọt', 'Đồ uống', 15000, 0],
            ['Chè', 'Tráng miệng', 20000, 0],
        ],
        'kitchen' => true,
        // Lựa chọn mẫu: [size, thêm (topping), ghi chú nhanh, nơi làm]
        'sample_opts' => [
            'Phở bò' => ['Tô thường, Tô đặc biệt +15000', 'Thêm thịt +15000, Thêm bánh +5000, Trứng trần +5000', 'Không hành, Ít bánh, Nhiều nước', 'kitchen'],
            'Cơm sườn' => ['', 'Thêm trứng +6000, Thêm chả +8000, Thêm cơm +5000', 'Ít cơm, Không mỡ hành', 'kitchen'],
            'Lẩu thái' => ['Nồi nhỏ, Nồi lớn +100000', '', 'Ít cay, Cay vừa, Cay nhiều', 'kitchen'],
            'Trà đá' => ['', '', '', 'bar'],
            'Nước ngọt' => ['', '', '', 'none'],
        ],
    ],
    'cafe' => [
        'name' => 'Cà phê / Trà sữa', 'icon' => '☕', 'group' => 'food',
        'desc' => 'Bán tại quầy, mang đi, QR gọi đồ tại bàn',
        'booking' => false, 'tables' => true, 'qr' => true,
        'item' => 'Món', 'staff_word' => 'Nhân viên', 'seat' => 'Bàn',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Cà phê Robusta rang mộc, ít ngọt',
        'categories' => ['Cà phê', 'Trà', 'Trà sữa', 'Đá xay - Sinh tố', 'Bánh'],
        'samples' => [
            ['Cà phê đen', 'Cà phê', 20000, 0], ['Cà phê sữa', 'Cà phê', 25000, 0],
            ['Bạc xỉu', 'Cà phê', 30000, 0], ['Trà đào', 'Trà', 35000, 0],
            ['Trà sữa trân châu', 'Trà sữa', 35000, 0], ['Sinh tố bơ', 'Đá xay - Sinh tố', 40000, 0],
            ['Bánh ngọt', 'Bánh', 30000, 0],
        ],
        'kitchen' => true, 'station_default' => 'bar',
        'sample_opts' => [
            'Cà phê đen' => ['', '', 'Ít đá, Không đá, Ít đường, Không đường, Nóng', 'bar'],
            'Cà phê sữa' => ['', 'Thêm shot +10000', 'Ít đá, Không đá, Ít sữa, Nóng', 'bar'],
            'Bạc xỉu' => ['', '', 'Ít đá, Ít ngọt, Nóng', 'bar'],
            'Trà đào' => ['M, L +7000', 'Thêm đào +10000, Thạch +5000', 'Ít đá, Ít đường', 'bar'],
            'Trà sữa trân châu' => ['M, L +7000', 'Trân châu đen +5000, Trân châu trắng +7000, Pudding +8000, Kem cheese +10000', '50% đường, 70% đường, 100% đường, Ít đá, Không đá', 'bar'],
            'Sinh tố bơ' => ['M, L +8000', 'Thêm sữa chua +8000', 'Ít ngọt, Không sữa đặc', 'bar'],
            'Bánh ngọt' => ['', '', '', 'bar'],
        ],
    ],

    // ---------------- Sức khỏe & làm đẹp ----------------
    'hair' => [
        'name' => 'Salon tóc', 'icon' => '💇', 'group' => 'beauty',
        'desc' => 'Tóc nam, nữ, barber. Đặt lịch theo thợ',
        'booking' => true, 'tables' => false, 'qr' => true,
        'item' => 'Dịch vụ', 'staff_word' => 'Thợ', 'seat' => 'Ghế',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Gồm gội, cắt, sấy tạo kiểu',
        'categories' => ['Cắt', 'Gội', 'Uốn - Duỗi', 'Nhuộm', 'Phục hồi', 'Cạo - Barber', 'Sản phẩm tóc', 'Thẻ - Gói'],
        'samples' => [
            ['Cắt tóc nam', 'Cắt', 80000, 30], ['Cắt tóc nữ', 'Cắt', 150000, 45],
            ['Gội sấy', 'Gội', 50000, 30], ['Uốn tóc', 'Uốn - Duỗi', 500000, 120],
            ['Nhuộm tóc', 'Nhuộm', 400000, 90], ['Hấp phục hồi', 'Phục hồi', 200000, 45],
            ['Cạo mặt, ráy tai', 'Cạo - Barber', 40000, 20], ['Sáp vuốt tóc', 'Sản phẩm tóc', 150000, 0, 0],
            ['Thẻ gội sấy 10 lần', 'Thẻ - Gói', 400000, 0, 0, [10, 180, 'Gội sấy']],
        ],
        'packages' => true, 'pkg_word' => 'Thẻ / gói dịch vụ',
    ],
    'nail' => [
        'name' => 'Nail & Mi', 'icon' => '💅', 'group' => 'beauty',
        'desc' => 'Làm móng, nối mi, phun xăm. Đặt lịch online',
        'booking' => true, 'tables' => false, 'qr' => true,
        'item' => 'Dịch vụ', 'staff_word' => 'Thợ', 'seat' => 'Ghế',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: Gồm cắt da, sơn gel, dưỡng móng',
        'categories' => ['Tay', 'Chân', 'Gel', 'Đắp bột', 'Vẽ - Đính đá', 'Mi', 'Phun xăm', 'Thẻ - Gói'],
        'samples' => [
            ['Cắt da, sơn thường tay', 'Tay', 60000, 30], ['Sơn gel tay', 'Gel', 150000, 45],
            ['Sơn gel chân', 'Gel', 150000, 45], ['Đắp bột', 'Đắp bột', 300000, 90],
            ['Vẽ móng (1 ngón)', 'Vẽ - Đính đá', 15000, 10], ['Tháo gel', 'Gel', 30000, 15],
            ['Nối mi classic', 'Mi', 250000, 90], ['Phun môi', 'Phun xăm', 1500000, 120],
            ['Gói sơn gel tay 5 lần', 'Thẻ - Gói', 650000, 0, 0, [5, 180, 'Sơn gel tay']],
        ],
        'packages' => true, 'pkg_word' => 'Thẻ / gói dịch vụ',
    ],
    'spa' => [
        'name' => 'Spa & Massage', 'icon' => '🌿', 'group' => 'beauty',
        'desc' => 'Chăm sóc da, massage, gội dưỡng sinh. Đặt lịch theo giường',
        'booking' => true, 'tables' => false, 'qr' => true,
        'item' => 'Dịch vụ', 'staff_word' => 'Kỹ thuật viên', 'seat' => 'Giường',
        'customer_word' => 'Khách hàng', 'booking_word' => 'Lịch hẹn',
        'hint' => 'VD: 60 phút, tinh dầu sả chanh, đá nóng',
        'categories' => ['Chăm sóc da', 'Massage', 'Gội đầu dưỡng sinh', 'Tắm trắng', 'Triệt lông', 'Liệu trình'],
        'samples' => [
            ['Chăm sóc da cơ bản', 'Chăm sóc da', 250000, 60], ['Massage body 60 phút', 'Massage', 300000, 60],
            ['Massage cổ vai gáy', 'Massage', 150000, 30], ['Gội đầu dưỡng sinh', 'Gội đầu dưỡng sinh', 120000, 45],
            ['Massage đá nóng', 'Massage', 400000, 90], ['Tắm trắng', 'Tắm trắng', 500000, 90],
            ['Xông hơi thảo mộc', 'Liệu trình', 100000, 30],
            ['Liệu trình chăm sóc da 10 buổi', 'Liệu trình', 2000000, 0, 0, [10, 365, 'Chăm sóc da cơ bản']],
            ['Thẻ massage body 5 buổi', 'Liệu trình', 1350000, 0, 0, [5, 180, 'Massage body 60 phút']],
        ],
        'packages' => true, 'pkg_word' => 'Gói liệu trình',
    ],
    'clinic' => [
        'name' => 'Phòng khám', 'icon' => '🩺', 'group' => 'beauty',
        'desc' => 'Phòng khám, nha khoa, thẩm mỹ. Bệnh nhân đặt lịch khám',
        'booking' => true, 'tables' => false, 'qr' => false,
        'item' => 'Dịch vụ khám', 'staff_word' => 'Bác sĩ', 'seat' => 'Phòng',
        'customer_word' => 'Bệnh nhân', 'booking_word' => 'Lịch khám',
        'hint' => 'VD: Khám, tư vấn và kê đơn, chưa gồm xét nghiệm',
        'categories' => ['Khám bệnh', 'Xét nghiệm', 'Chẩn đoán hình ảnh', 'Thủ thuật', 'Nha khoa', 'Thuốc'],
        'samples' => [
            ['Khám tổng quát', 'Khám bệnh', 150000, 20], ['Khám chuyên khoa', 'Khám bệnh', 200000, 20],
            ['Tái khám', 'Khám bệnh', 100000, 15], ['Xét nghiệm máu', 'Xét nghiệm', 250000, 15],
            ['Siêu âm', 'Chẩn đoán hình ảnh', 200000, 20], ['Lấy cao răng', 'Nha khoa', 300000, 30],
            ['Tiêm, truyền dịch', 'Thủ thuật', 150000, 45], ['Thuốc hạ sốt (vỉ)', 'Thuốc', 20000, 0, 0],
            ['Gói lấy cao răng 2 lần / năm', 'Nha khoa', 500000, 0, 0, [2, 365, 'Lấy cao răng']],
        ],
        'packages' => true, 'pkg_word' => 'Gói khám / liệu trình',
    ],
    'gym' => [
        'name' => 'Gym, Yoga & Pilates', 'icon' => '🧘', 'group' => 'beauty',
        'desc' => 'Phòng tập, lớp yoga, PT cá nhân. Hội viên đặt lịch tập',
        'booking' => true, 'tables' => false, 'qr' => false,
        'item' => 'Gói tập', 'staff_word' => 'Huấn luyện viên', 'seat' => 'Phòng tập',
        'customer_word' => 'Hội viên', 'booking_word' => 'Lịch tập',
        'hint' => 'VD: Tập không giới hạn, có tủ đồ và nước uống',
        'categories' => ['Vé lẻ', 'Gói tháng', 'PT cá nhân', 'Lớp Yoga - Pilates', 'Đồ uống - Phụ kiện'],
        'samples' => [
            ['Vé tập 1 buổi', 'Vé lẻ', 50000, 0, 0], ['Gói tập 1 tháng', 'Gói tháng', 450000, 0, 0, [0, 30, '']],
            ['Gói tập 3 tháng', 'Gói tháng', 1200000, 0, 0, [0, 90, '']], ['PT cá nhân 1 buổi', 'PT cá nhân', 300000, 60],
            ['Gói PT 10 buổi', 'PT cá nhân', 2800000, 0, 0, [10, 90, 'PT cá nhân 1 buổi']],
            ['Lớp Yoga 1 buổi', 'Lớp Yoga - Pilates', 120000, 60], ['Lớp Pilates 1 buổi', 'Lớp Yoga - Pilates', 200000, 60],
            ['Nước điện giải', 'Đồ uống - Phụ kiện', 15000, 0, 0], ['Găng tay tập', 'Đồ uống - Phụ kiện', 150000, 0, 0],
        ],
        'packages' => true, 'pkg_word' => 'Thẻ hội viên',
    ],
];

function industry_key(?string $k): string
{
    $k = INDUSTRY_ALIASES[$k ?? ''] ?? ($k ?? '');
    return isset(INDUSTRIES[$k]) ? $k : 'hair';
}

function industry(?array $shop = null): array
{
    $shop = $shop ?? current_shop();
    return INDUSTRIES[industry_key($shop['industry'] ?? '')];
}

function feature(string $f, ?array $shop = null): bool
{
    return !empty(industry($shop)[$f]);
}

/**
 * Ngành làm đẹp có cả đặt lịch và QR (Salon tóc, Nail, Spa...): không có mục "Đơn gọi" riêng.
 * Khách quét QR tại quầy / ghế hay đặt lịch online đều hiện chung ở mục Lịch hẹn (v1.7.0).
 */
function bookings_merged(?array $shop = null): bool
{
    $i = industry($shop);
    return $i['group'] === 'beauty' && !empty($i['booking']) && !empty($i['qr']);
}

/** Ngành theo nhóm: group => [key => ngành]. */
function industries_by_group(): array
{
    $out = array_fill_keys(array_keys(INDUSTRY_GROUPS), []);
    foreach (INDUSTRIES as $k => $it) {
        $out[$it['group']][$k] = $it;
    }
    return $out;
}

/** <option> chọn ngành, gom theo nhóm. */
function industry_options(?string $selected = null, bool $withAll = false): string
{
    $html = $withAll ? '<option value="">Mọi ngành</option>' : '';
    $selected = $selected === null || $selected === '' ? $selected : industry_key($selected);
    foreach (industries_by_group() as $g => $list) {
        $html .= '<optgroup label="' . h(INDUSTRY_GROUPS[$g]['name']) . '">';
        foreach ($list as $k => $it) {
            $html .= '<option value="' . $k . '"' . ($selected === $k ? ' selected' : '') . '>' . $it['icon'] . ' ' . h($it['name']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}
