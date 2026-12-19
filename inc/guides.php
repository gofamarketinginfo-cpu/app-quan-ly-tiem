<?php
/**
 * Hướng dẫn sử dụng theo từng ngành (v1.15.0). Trang công khai: index.php?p=guide&nganh=<key>.
 * Phần chung (đăng ký, cài đặt, cuối ngày) tự đổi từ ngữ theo ngành; phần việc hằng ngày,
 * tính năng riêng và mẹo được viết riêng cho mỗi ngành.
 * Nội dung là HTML tĩnh do chúng tôi viết (được phép dùng <b>, <i>).
 */

const GUIDES = [
    // ---------------- Bán lẻ ----------------
    'retail' => [
        'for' => 'Tạp hóa, siêu thị mini, cửa hàng thời trang, văn phòng phẩm và các cửa hàng bán lẻ khác.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Sản phẩm</b>. Bấm <b>{MAU}</b> để có sẵn mì gói, gạo, dầu ăn, nước suối..., rồi sửa tên và giá cho đúng.',
            'Với hàng có mã vạch: bấm nút 📷 ở ô <b>Mã vạch</b> và đưa camera vào mã trên bao bì, hoặc gõ mã bằng tay.',
            'Bật <b>Theo dõi tồn kho</b>, ghi <b>Giá vốn / giá nhập</b> và ô <b>Báo sắp hết khi còn</b> (VD: 5) để app nhắc khi sắp hết hàng.',
        ],
        'daily' => [
            'Mở <b>Bán hàng</b>. Bấm <b>📷 Quét</b> để quét mã vạch từng món, hoặc gõ tên để tìm. Bấm nhiều lần để tăng số lượng.',
            'Chọn cách trả: <b>Tiền mặt</b>, <b>Chuyển khoản (QR)</b> hoặc <b>Ghi nợ</b> khi khách quen lấy hàng trả sau.',
            'Bấm <b>Lưu hóa đơn</b>. Hóa đơn có mã QR đúng số tiền, khách quét là chuyển. In ra hoặc gửi link qua Zalo.',
            'Hàng về: vào <b>Kho hàng → + Nhập hàng</b>, chọn sản phẩm, nhập theo thùng (VD: 2 thùng x 24 chai), app tự cộng tồn kho.',
        ],
        'special' => [
            ['📷', 'Quét mã vạch bằng điện thoại', 'Không cần mua máy quét. Camera điện thoại đọc được mã vạch trên bao bì.'],
            ['📦', 'Kho hàng và cảnh báo sắp hết', 'Tồn kho tự trừ khi bán. Trang Tổng quan báo món nào sắp hết để nhập kịp.'],
            ['📒', 'Ghi nợ khách quen', 'Mục <b>Công nợ</b> cho biết ai đang nợ bao nhiêu, thu từng phần, bấm Nhắn Zalo nhắc nợ.'],
            ['🚚', 'Đơn đặt / giao sau', 'Khách đặt hàng giao sau: ghi người nhận, địa chỉ, giờ giao, tiền cọc. Xem ở mục <b>Đơn đặt / giao sau</b>.'],
            ['✅', 'Kiểm kho', 'Cuối tháng vào <b>Kho hàng → Kiểm kho</b>, đếm thực tế và nhập số, app tự ghi chênh lệch.'],
        ],
        'tips' => [
            'Hàng bán lẻ từ thùng (VD: mì gói lẻ): tạo 2 sản phẩm "Mì gói (gói)" và "Mì gói (thùng 30 gói)" để bán được cả hai kiểu.',
            'Xem <b>Doanh thu</b> để biết lãi gộp: app lấy giá bán trừ giá vốn bạn đã nhập.',
        ],
    ],
    'cosmetics' => [
        'for' => 'Shop mỹ phẩm, chăm sóc da, nước hoa, thực phẩm chức năng làm đẹp.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Sản phẩm</b>, bấm <b>{MAU}</b> (sữa rửa mặt, kem chống nắng, son...) rồi sửa lại theo hàng của shop.',
            'Ghi ở ô <b>Mô tả ngắn</b> dung tích và loại da phù hợp (VD: 150ml, cho da dầu mụn) để tư vấn viên tra nhanh.',
            'Quét <b>Mã vạch</b> trên hộp bằng nút 📷, bật <b>Theo dõi tồn kho</b> và ghi giá vốn.',
            'Gắn ảnh sản phẩm: bấm <b>Tải ảnh từ máy / điện thoại</b> để khách nhìn đúng mẫu.',
        ],
        'daily' => [
            'Khách hỏi mua: mở <b>Bán hàng</b>, quét mã hộp sản phẩm hoặc gõ tên để tìm.',
            'Nhập số điện thoại khách để lưu lịch sử mua. Lần sau khách quay lại, bạn biết khách đã dùng sản phẩm gì.',
            'Giảm giá khi cần, chọn Tiền mặt hoặc Chuyển khoản (QR), bấm <b>Lưu hóa đơn</b>.',
            'Đơn online (Facebook, Zalo): tạo hóa đơn, bật giao sau, ghi địa chỉ và tiền cọc nếu khách chuyển trước.',
        ],
        'special' => [
            ['👥', 'Lịch sử mua của từng khách', 'Vào <b>Chăm sóc khách → Khách hàng</b>, chọn khách để xem đã mua gì, bao giờ, và bấm nhắn Zalo tư vấn.'],
            ['📷', 'Quét mã vạch hộp sản phẩm', 'Không cần máy quét, dùng camera điện thoại.'],
            ['📦', 'Tồn kho từng sản phẩm', 'Biết còn bao nhiêu hộp, cảnh báo khi sắp hết.'],
            ['🚚', 'Đơn giao sau', 'Theo dõi đơn ship cho khách online, tiền cọc, địa chỉ giao.'],
            ['🔒', 'Giới hạn giảm giá của nhân viên', 'Trong <b>Cài đặt tiệm</b>, đặt nhân viên chỉ được giảm tối đa bao nhiêu %, tránh thất thoát.'],
        ],
        'tips' => [
            'Trước khi khách hết sản phẩm (VD: kem 50ml dùng khoảng 2 tháng), mở lịch sử khách và nhắn Zalo hỏi thăm, khách dễ quay lại mua.',
            'Tạo nhóm <b>Combo</b> trong Sản phẩm cho các bộ quà tặng (sữa rửa mặt + toner) để bán nhanh dịp lễ.',
        ],
    ],
    'flowers' => [
        'for' => 'Shop hoa tươi, hoa sự kiện, quà tặng, gấu bông, thiệp.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Sản phẩm</b>, bấm <b>{MAU}</b> (bó hoa hồng, kệ khai trương, lan hồ điệp, gấu bông...).',
            'Chụp ảnh từng mẫu hoa của shop và bấm <b>Tải ảnh từ máy / điện thoại</b>, khách chọn mẫu dễ hơn.',
            'Ghi ở <b>Mô tả ngắn</b> số bông, loại giấy gói (VD: 20 bông hồng đỏ, giấy gói Hàn Quốc).',
            'Hoa lẻ theo bông, giấy gói, ruy băng: thêm vào <b>Kho hàng</b> làm nguyên liệu để biết còn bao nhiêu.',
        ],
        'daily' => [
            'Khách mua tại shop: mở <b>Bán hàng</b>, chọn mẫu hoa, thêm thiệp hoặc gói quà, thu tiền và in hóa đơn.',
            'Khách đặt hoa giao sau (sinh nhật, khai trương): khi tạo hóa đơn, bật <b>hẹn ngày giao / đặt cọc</b>, ghi <b>Người nhận</b>, <b>SĐT người nhận</b>, <b>Địa chỉ giao</b>, <b>Lời nhắn trên thiệp</b> và <b>Tiền cọc</b>.',
            'Mỗi sáng mở mục <b>Đơn đặt hoa</b> để xem hôm nay phải làm và giao những đơn nào, theo giờ.',
            'Giao xong: bấm thu phần tiền còn lại, đơn chuyển sang Đã thu.',
        ],
        'special' => [
            ['💐', 'Đơn đặt hoa', 'Danh sách đơn giao theo ngày giờ, có người nhận, địa chỉ, lời thiệp. Không sót đơn ngày lễ.'],
            ['💵', 'Tiền cọc', 'Ghi khách đã cọc bao nhiêu, còn lại bao nhiêu. Doanh thu chỉ tính khi thu đủ.'],
            ['🖼️', 'Ảnh mẫu hoa', 'Mỗi mẫu có ảnh, nhân viên mới cũng biết đúng mẫu khách chọn.'],
            ['📒', 'Công nợ', 'Khách công ty đặt kệ hoa khai trương trả sau: ghi nợ và nhắc nợ qua Zalo.'],
        ],
        'tips' => [
            'Trước 14/2, 8/3, 20/10, 20/11: nhận đơn sớm bằng giao sau có cọc, rồi xem mục Đơn đặt hoa theo từng ngày để chuẩn bị đủ hoa.',
            'In hóa đơn kèm lời nhắn trên thiệp để người cắm hoa viết đúng nội dung.',
        ],
    ],
    'vehicles' => [
        'for' => 'Tiệm sửa xe máy, ô tô, rửa xe, cửa hàng phụ tùng, dầu nhớt, máy móc.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Dịch vụ &amp; Phụ tùng</b>, bấm <b>{MAU}</b>: thay nhớt, bảo dưỡng, rửa xe, vá lốp, nhớt, lốp, bugi.',
            'Dịch vụ (thay nhớt, rửa xe) ghi số phút làm để khách đặt lịch đúng khung giờ.',
            'Phụ tùng, dầu nhớt: bật <b>Theo dõi tồn kho</b>, quét mã vạch nếu có, ghi giá vốn.',
            'Trong <b>Cài đặt tiệm → Đặt lịch online</b>: ghi giờ mở cửa, giờ đóng cửa, bật <b>Cho khách đặt lịch online</b>.',
        ],
        'daily' => [
            'Khách đặt lịch qua link: lịch hiện ở mục <b>Lịch sửa xe</b>. Bấm <b>Xác nhận</b> để giữ chỗ.',
            'Xe vào tiệm: vào <b>Chăm sóc khách → Phiếu sửa xe</b>, bấm <b>Lập phiếu sửa</b>, ghi <b>Biển số xe</b>, loại xe, số km, tình trạng khách báo.',
            'Sửa xong: ghi việc đã làm, phụ tùng đã thay, và <b>Hẹn bảo dưỡng lần sau</b>. Bấm <b>In</b> nếu cần đưa phiếu cho khách.',
            'Tính tiền ở <b>Bán hàng</b>: chọn dịch vụ và phụ tùng, kho tự trừ phụ tùng khi thu tiền.',
            'Xe để lại tiệm: tạo hóa đơn giao sau, xe hiện ở mục <b>Xe hẹn trả</b> với giờ hẹn trả cho khách.',
        ],
        'special' => [
            ['📋', 'Phiếu sửa xe theo biển số', 'Gõ biển số là thấy các lần sửa trước: thay gì, ở bao nhiêu km.'],
            ['🔔', 'Nhắc bảo dưỡng', 'Phiếu có ngày hẹn bảo dưỡng tiếp. Đến hạn, bấm Nhắn Zalo mời khách quay lại.'],
            ['📅', 'Lịch sửa xe online', 'Khách tự đặt giờ qua link, tiệm đỡ phải nghe điện thoại.'],
            ['🛵', 'Xe hẹn trả', 'Danh sách xe đang để lại tiệm, giờ hẹn trả, tiền khách đã đưa trước.'],
            ['📦', 'Kho phụ tùng', 'Nhập theo thùng, tự trừ khi bán, báo khi sắp hết nhớt, bugi.'],
        ],
        'tips' => [
            'Lấy <b>Link đặt lịch online</b> trong Cài đặt tiệm, gắn vào Zalo, Facebook, Google Maps của tiệm để khách quen tự đặt lần sau.',
            'Ghi số km bảo dưỡng tiếp (VD: 14500) để lần sau khách đến là biết đã tới hạn hay chưa.',
        ],
    ],
    'furniture' => [
        'for' => 'Cửa hàng nội thất, bàn ghế, giường tủ, sofa, đèn trang trí, đồ gia dụng.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Sản phẩm</b>, bấm <b>{MAU}</b> (sofa, giường, tủ, bộ bàn ăn...) và sửa theo hàng của cửa hàng.',
            'Ghi ở <b>Mô tả ngắn</b> chất liệu, kích thước, bảo hành (VD: Gỗ sồi, 1m6 x 2m, bảo hành 2 năm).',
            'Gắn ảnh thật của từng mẫu để nhân viên và khách nhìn đúng.',
            'Bật <b>Theo dõi tồn kho</b> cho hàng có sẵn trong kho, ghi giá vốn để biết lãi.',
        ],
        'daily' => [
            'Khách chốt mua: mở <b>Bán hàng</b>, chọn sản phẩm, nhập số điện thoại khách.',
            'Hàng giao và lắp sau: bật <b>hẹn ngày giao / đặt cọc</b>, ghi ngày giao, địa chỉ, người nhận và <b>Tiền cọc</b> khách đã trả.',
            'Mỗi ngày mở mục <b>Đơn giao &amp; lắp đặt</b> để xếp xe và thợ đi giao.',
            'Giao xong thu phần còn lại. Khách trả góp nhiều lần: thu từng lần ở mục <b>Công nợ</b>.',
        ],
        'special' => [
            ['🚚', 'Đơn giao &amp; lắp đặt', 'Lịch giao theo ngày, địa chỉ, người nhận, tiền cọc, tiền còn lại.'],
            ['💵', 'Đặt cọc và trả nhiều lần', 'Mỗi lần khách trả được ghi lại, biết rõ còn bao nhiêu.'],
            ['📦', 'Kho hàng', 'Biết còn bao nhiêu bộ, hàng nào bán chạy, hàng nào tồn lâu.'],
            ['📊', 'Lãi gộp', 'Doanh thu trừ giá vốn từng món, biết mặt hàng nào lời nhiều.'],
        ],
        'tips' => [
            'Ghi số bảo hành vào ô ghi chú của hóa đơn, sau này khách báo hỏng chỉ cần tìm theo số điện thoại.',
            'Hàng đặt đóng theo yêu cầu: tạo sản phẩm "Đặt đóng theo yêu cầu" giá 0, sửa giá khi tính tiền.',
        ],
    ],

    // ---------------- Ăn uống ----------------
    'restaurant' => [
        'for' => 'Nhà hàng, quán ăn, quán lẩu nướng, quán nhậu, cơm văn phòng.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Thực đơn</b>, bấm <b>{MAU}</b> (phở, cơm sườn, lẩu thái, trà đá...) rồi sửa tên, giá cho đúng quán.',
            'Bấm <b>🖼️ Tự gắn ảnh có sẵn</b> để có ảnh minh họa ngay, hoặc tải ảnh thật của món.',
            'Trong từng món: thêm <b>Size</b> (Tô thường, Tô đặc biệt +15000), <b>Thêm / topping</b> (Thêm thịt +15000) và <b>Ghi chú nhanh</b> (Không hành, Ít cay).',
            'Chọn ô <b>Làm ở</b> cho mỗi món: bếp, quầy pha chế, hoặc không cần làm (nước ngọt lấy sẵn).',
            'Vào <b>Quản lý tiệm → Mã QR</b>, nhập số bàn, bấm <b>In mã QR</b> và dán lên từng bàn.',
        ],
        'daily' => [
            'Khách ngồi vào bàn, quét mã QR trên bàn, tự chọn món và gửi. Điện thoại tiệm kêu báo, đơn hiện ở mục <b>Đơn gọi</b>.',
            'Bấm <b>Đã nhận</b>. Món tự chuyển sang màn hình <b>Bếp / Pha chế</b>; bếp làm xong bấm <b>Xong</b>, nhân viên bưng ra.',
            'Khách gọi thêm hoặc nhân viên ghi order: mở <b>Bán hàng</b>, chọn bàn, thêm món.',
            'Khách đổi bàn, ngồi chung, tách hóa đơn: mở hóa đơn của bàn, dùng <b>Chuyển / gộp bàn</b> hoặc <b>✂️ Tách món</b> sang bàn khác, hóa đơn riêng.',
            'Tính tiền: mở hóa đơn bàn, bấm thu tiền, khách quét QR chuyển khoản trên hóa đơn.',
        ],
        'special' => [
            ['📱', 'Khách quét QR tự gọi món', 'Không cần chạy order. Khách xem menu có ảnh, chọn size, thêm topping, ghi chú.'],
            ['👨‍🍳', 'Màn hình Bếp / Pha chế', 'Bếp thấy món theo thứ tự, ghi chú rõ ràng, in phiếu bếp được. Đồ uống sang quầy pha chế riêng.'],
            ['🪑', 'Chuyển, gộp, tách bàn', 'Xử lý nhanh khi khách đổi chỗ hoặc muốn trả riêng.'],
            ['🥩', 'Định lượng nguyên liệu', 'Khai báo 1 tô phở dùng bao nhiêu thịt, bánh. Bán ra là kho nguyên liệu tự trừ, biết khi nào cần nhập.'],
            ['📞', 'Đơn đặt trước', 'Khách đặt bàn, đặt tiệc, đặt món mang về theo giờ: ghi giờ, tiền cọc, xem ở mục <b>Đơn đặt trước</b>.'],
        ],
        'tips' => [
            'Mở mục Bếp / Pha chế trên một máy tính bảng hoặc điện thoại cũ đặt ở bếp, không cần máy in bếp.',
            'Bật âm thanh và để màn hình sáng trên máy thu ngân để không bỏ sót đơn gọi.',
            'Bấm <b>Xem thử menu khách thấy</b> trong mục Mã QR để kiểm tra trước khi in mã.',
        ],
    ],
    'cafe' => [
        'for' => 'Quán cà phê, trà sữa, nước ép, sinh tố, tiệm bánh nhỏ.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Thực đơn</b>, bấm <b>{MAU}</b> (cà phê đen, bạc xỉu, trà đào, trà sữa trân châu...).',
            'Trong từng món, thêm <b>Size</b> (M, L +7000), <b>Thêm / topping</b> (Trân châu đen +5000, Kem cheese +10000) và <b>Ghi chú nhanh</b> (50% đường, Ít đá, Nóng).',
            'Ô <b>Làm ở</b>: đồ uống chọn quầy pha chế; bánh lấy sẵn chọn không cần làm.',
            'Nguyên liệu (cà phê hạt, sữa đặc, trân châu): thêm vào <b>Kho hàng</b> làm nguyên liệu và khai báo định lượng cho từng ly.',
            'Vào <b>Quản lý tiệm → Mã QR</b>, in mã QR dán lên bàn.',
        ],
        'daily' => [
            'Khách gọi tại quầy: mở <b>Bán hàng</b>, bấm món, chọn size, topping, đường đá. Thu tiền ngay.',
            'Khách ngồi bàn: khách quét QR trên bàn, tự gọi. Đơn hiện ở <b>Đơn gọi</b>, bấm <b>Đã nhận</b>.',
            'Quầy pha chế mở mục <b>Bếp / Pha chế</b>, thấy từng ly với ghi chú, làm xong bấm <b>Xong</b>.',
            'Khách đặt mang đi giờ cố định (VD: 20 ly cho văn phòng lúc 9h): tạo đơn giao sau, xem ở <b>Đơn đặt trước</b>.',
        ],
        'special' => [
            ['🧋', 'Size, topping, % đường, đá', 'Khách chọn đúng ý, pha chế thấy rõ, không ghi nhầm.'],
            ['📱', 'QR gọi đồ tại bàn', 'Khách tự gọi, không phải xếp hàng ở quầy giờ đông.'],
            ['☕', 'Màn hình pha chế', 'Ly nào gọi trước làm trước, in phiếu dán ly được.'],
            ['🥛', 'Định lượng nguyên liệu', 'Mỗi ly trừ bao nhiêu gram cà phê, ml sữa. Biết khi nào hết trân châu.'],
            ['🕐', 'Chốt ca', 'Đổi ca, nhân viên đếm tiền két và chốt ca, chủ quán xem chênh lệch.'],
        ],
        'tips' => [
            'Giờ cao điểm, để một nhân viên chỉ đứng mục Bán hàng tại quầy, một người chỉ nhìn màn hình Pha chế.',
            'Đặt topping hay bán lên đầu danh sách để bấm nhanh hơn.',
        ],
    ],

    // ---------------- Sức khỏe & làm đẹp ----------------
    'hair' => [
        'for' => 'Salon tóc nam, tóc nữ, barber shop, gội đầu.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Dịch vụ</b>, bấm <b>{MAU}</b> (cắt nam, cắt nữ, gội sấy, uốn, nhuộm, hấp phục hồi, cạo mặt...).',
            'Sửa giá và <b>số phút</b> của từng dịch vụ cho đúng, để lịch hẹn không bị chồng giờ.',
            'Thêm sản phẩm bán kèm (sáp, dầu gội) và thẻ gói (VD: Thẻ gội sấy 10 lần).',
            'Trong <b>Cài đặt tiệm → Đặt lịch online</b>, ghi giờ mở cửa, đóng cửa, bật cho khách đặt lịch.',
        ],
        'daily' => [
            'Gửi link đặt lịch cho khách qua Zalo, Facebook. Khách chọn dịch vụ, thợ, giờ trống.',
            'Lịch mới hiện ở mục <b>Lịch hẹn</b>, điện thoại kêu báo. Bấm <b>Xác nhận</b>.',
            'Khách vãng lai ngồi ghế có thể quét mã QR trên ghế để chọn dịch vụ, đơn cũng hiện ở <b>Lịch hẹn</b>.',
            'Làm xong bấm <b>Tính tiền</b> trên lịch hẹn, thêm sản phẩm bán kèm nếu có, thu tiền.',
            'Nhuộm, uốn: vào <b>Chăm sóc khách → Công thức tóc</b>, bấm <b>Ghi công thức</b> để lưu số thuốc, tỉ lệ oxy, thời gian ủ.',
        ],
        'special' => [
            ['📅', 'Đặt lịch theo thợ', 'Khách thấy giờ trống của từng thợ, tự đặt. Tiệm đỡ nghe máy, đỡ quên lịch.'],
            ['🧪', 'Công thức tóc', 'Lưu màu thuốc, tỉ lệ, ảnh trước/sau. Lần sau khách quay lại, thợ nào cũng làm đúng màu cũ.'],
            ['🎟️', 'Thẻ / gói dịch vụ', 'Bán thẻ gội 10 lần, mỗi lần khách đến bấm <b>Trừ 1 buổi</b>. Khách biết còn mấy lần.'],
            ['💺', 'QR tại ghế', 'Khách tự chọn dịch vụ khi đang chờ, thợ không phải hỏi lại.'],
            ['🔔', 'Hẹn lần sau', 'Ghi ngày hẹn cắt lại, đến hạn bấm Nhắn Zalo mời khách.'],
        ],
        'tips' => [
            'Gắn <b>Link đặt lịch online</b> (trong Cài đặt tiệm) vào Zalo, Facebook, Google Maps của tiệm, khách cắt xong đặt luôn lần sau.',
            'Thợ không xem được doanh thu của tiệm, chỉ chủ tiệm xem, trừ khi bạn cho phép trong mục Thợ / Nhân viên.',
        ],
    ],
    'nail' => [
        'for' => 'Tiệm nail, nối mi, phun xăm thẩm mỹ, làm móng tại nhà.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Dịch vụ</b>, bấm <b>{MAU}</b> (sơn gel, đắp bột, vẽ móng, tháo gel, nối mi, phun môi...).',
            'Sửa giá và <b>số phút</b> cho đúng. Dịch vụ tính theo ngón (vẽ móng) để giá 1 ngón, khi tính tiền tăng số lượng.',
            'Chụp ảnh mẫu móng đẹp của tiệm và gắn vào dịch vụ để khách chọn trên link đặt lịch.',
            'Bật đặt lịch online trong <b>Cài đặt tiệm → Đặt lịch online</b>.',
        ],
        'daily' => [
            'Khách đặt lịch qua link, chọn dịch vụ, thợ, giờ. Lịch hiện ở mục <b>Lịch hẹn</b>, bấm <b>Xác nhận</b>.',
            'Khách vãng lai ngồi ghế quét mã QR trên bàn làm móng để chọn dịch vụ, thợ không phải đọc bảng giá.',
            'Làm xong bấm <b>Tính tiền</b>: thêm vẽ móng, đính đá theo số ngón, giảm giá nếu có.',
            'Khách có gói: khi tính tiền app hiện gói của khách, bấm <b>Trừ 1 buổi</b>.',
        ],
        'special' => [
            ['📅', 'Đặt lịch online theo thợ', 'Không trùng giờ, không quên lịch. Điện thoại báo khi có lịch mới.'],
            ['🎟️', 'Gói sơn gel nhiều lần', 'Bán gói 5 lần có hạn dùng, tự trừ khi khách đến, nhắc khi sắp hết hạn.'],
            ['💺', 'QR tại ghế', 'Khách tự chọn dịch vụ, ảnh mẫu, tiệm nhận ngay ở mục Lịch hẹn.'],
            ['👥', 'Lịch sử khách', 'Biết khách hay làm gì, thợ nào, lần gần nhất bao giờ. Bấm Nhắn Zalo hẹn lại.'],
            ['📦', 'Kho sơn, gel', 'Ghi sơn, gel, mi làm hàng kho để biết khi nào cần mua thêm.'],
        ],
        'tips' => [
            'Móng gel thường bền 3 tuần: xem lịch sử khách và nhắn Zalo hẹn làm lại đúng lúc.',
            'Gửi link hóa đơn qua Zalo thay vì in, đỡ tốn giấy.',
        ],
    ],
    'spa' => [
        'for' => 'Spa chăm sóc da, massage, gội đầu dưỡng sinh, tắm trắng, triệt lông.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Dịch vụ</b>, bấm <b>{MAU}</b> (chăm sóc da, massage body, cổ vai gáy, gội dưỡng sinh...).',
            'Ghi đúng <b>số phút</b> mỗi dịch vụ (60, 90 phút) để lịch giường không bị trùng.',
            'Tạo <b>Gói liệu trình</b> (VD: Chăm sóc da 10 buổi, <b>Hiệu lực</b> 365 ngày) và chọn <b>Mỗi buổi dùng cho</b> dịch vụ nào.',
            'Vào <b>Quản lý tiệm → Mã QR</b>, in mã dán ở từng giường.',
        ],
        'daily' => [
            'Khách đặt lịch online hoặc gọi điện: lịch hiện ở mục <b>Lịch hẹn</b>, bấm <b>Xác nhận</b>.',
            'Khách đến làm liệu trình: tính tiền như bình thường, app hiện gói của khách, bấm <b>Trừ 1 buổi</b>.',
            'Sau mỗi buổi: vào <b>Chăm sóc khách → Hồ sơ liệu trình</b>, bấm <b>Ghi hồ sơ</b>, ghi tình trạng da, sản phẩm đã dùng, phản ứng, chụp ảnh trước/sau.',
            'Ghi <b>Hẹn buổi sau</b> để nhắc khách đúng lịch liệu trình.',
        ],
        'special' => [
            ['🎟️', 'Gói liệu trình', 'Bán gói 10 buổi, mỗi buổi tự trừ. Xem khách nào còn mấy buổi, gói nào sắp hết hạn.'],
            ['📷', 'Hồ sơ liệu trình có ảnh trước / sau', 'Theo dõi tiến triển da, cho khách xem kết quả, tăng niềm tin.'],
            ['🛏️', 'Đặt lịch theo giường và kỹ thuật viên', 'Không trùng giờ giường, khách tự đặt online.'],
            ['🔔', 'Nhắc buổi sau', 'Đến ngày hẹn, bấm Nhắn Zalo nhắc khách đi đúng liệu trình.'],
            ['🔒', 'Quyền xem hồ sơ', 'Chỉ chủ tiệm và nhân viên được cho phép mới xem được hồ sơ khách.'],
        ],
        'tips' => [
            'Mở mục Gói liệu trình → tab <b>Sắp hết</b> mỗi tuần để mời khách gia hạn gói.',
            'In hồ sơ liệu trình đưa khách mang về, ghi rõ cách chăm sóc tại nhà.',
        ],
    ],
    'clinic' => [
        'for' => 'Phòng khám đa khoa, chuyên khoa, nha khoa, phòng khám thẩm mỹ, phòng tiêm.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Dịch vụ khám</b>, bấm <b>{MAU}</b> (khám tổng quát, chuyên khoa, tái khám, xét nghiệm, siêu âm, lấy cao răng...).',
            'Ghi số phút khám mỗi dịch vụ để chia lịch khám hợp lý.',
            'Thuốc, vật tư: thêm vào danh mục và bật <b>Theo dõi tồn kho</b>.',
            'Bật đặt lịch khám online trong <b>Cài đặt tiệm → Đặt lịch online</b>.',
        ],
        'daily' => [
            'Bệnh nhân đặt lịch qua link: lịch hiện ở mục <b>Lịch khám</b>, bấm <b>Xác nhận</b>.',
            'Bệnh nhân đến: vào <b>Chăm sóc khách → Bệnh án</b>, bấm <b>Ghi bệnh án</b>, ghi huyết áp, nhiệt độ, cân nặng, triệu chứng, chẩn đoán, lời dặn.',
            'Kê <b>Đơn thuốc</b>: thêm từng dòng thuốc, số lượng, cách dùng. Bấm <b>In</b> để in đơn thuốc đưa bệnh nhân.',
            'Ghi <b>Hẹn tái khám</b>. Đến ngày, bấm Nhắn Zalo nhắc bệnh nhân.',
            'Thu tiền ở <b>Bán hàng</b> hoặc bấm <b>Tính tiền</b> trên lịch khám.',
        ],
        'special' => [
            ['📋', 'Bệnh án và đơn thuốc', 'Lưu theo từng lần khám, xem lại các lần trước. In đơn thuốc ngay.'],
            ['🩻', 'Ảnh phim, kết quả xét nghiệm', 'Chụp và đính kèm vào bệnh án, không lo thất lạc giấy.'],
            ['📅', 'Lịch khám online', 'Bệnh nhân chọn bác sĩ và giờ, phòng khám đỡ đông, đỡ chờ.'],
            ['🔔', 'Hẹn tái khám', 'Danh sách bệnh nhân cần tái khám, bấm Nhắn Zalo nhắc.'],
            ['🔒', 'Bảo mật bệnh án', 'Chỉ bác sĩ chủ phòng khám và nhân viên được cho phép mới xem bệnh án.'],
        ],
        'tips' => [
            'Nhân viên lễ tân chỉ cần quyền bán hàng và lịch khám, không cần quyền xem bệnh án.',
            'Gói điều trị nhiều lần (VD: lấy cao răng 2 lần/năm): bán gói, mỗi lần đến bấm Trừ 1 buổi.',
        ],
    ],
    'gym' => [
        'for' => 'Phòng tập gym, yoga, pilates, võ thuật, PT cá nhân.',
        'add' => [
            'Vào <b>Hàng hóa &amp; kho → Gói tập</b>, bấm <b>{MAU}</b> (vé 1 buổi, gói 1 tháng, 3 tháng, PT 10 buổi, lớp yoga...).',
            'Gói tháng: ô <b>Số buổi</b> để 0, ô <b>Hiệu lực (ngày)</b> ghi 30 hoặc 90. Gói PT: ghi <b>Số buổi</b> và chọn <b>Mỗi buổi dùng cho</b>.',
            'Thêm nước, phụ kiện bán kèm, bật <b>Theo dõi tồn kho</b>.',
            'Bật đặt lịch tập online trong <b>Cài đặt tiệm → Đặt lịch online</b> cho lớp và PT.',
        ],
        'daily' => [
            'Hội viên mới: mở <b>Bán hàng</b>, nhập số điện thoại, bán <b>Gói tập 1 tháng</b>. Thẻ hội viên tự tạo với ngày hết hạn khi thu tiền.',
            'Hội viên đến tập: vào <b>Chăm sóc khách → Thẻ hội viên</b>, gõ số điện thoại, bấm <b>✓ Điểm danh</b> (gói tháng) hoặc <b>Trừ 1 buổi</b> (gói PT).',
            'Hội viên đặt buổi PT, lớp yoga qua link: lịch hiện ở mục <b>Lịch tập</b>.',
            'Mỗi tuần xem tab <b>Sắp hết</b> trong Thẻ hội viên, bấm <b>Nhắn Zalo</b> mời gia hạn.',
            'Gia hạn: bán gói mới, hoặc bấm <b>Gia hạn (ngày)</b> khi tặng thêm ngày.',
        ],
        'special' => [
            ['🎫', 'Thẻ hội viên có hạn dùng', 'Biết ai còn hạn, ai hết hạn, ai sắp hết. Không cần thẻ giấy.'],
            ['✅', 'Điểm danh', 'Gõ số điện thoại, bấm Điểm danh. Xem hội viên đi tập đều hay bỏ tập.'],
            ['🏋️', 'Gói PT nhiều buổi', 'Mỗi buổi tự trừ, hội viên và HLV đều biết còn mấy buổi.'],
            ['📅', 'Lịch tập online', 'Hội viên đặt buổi PT, lớp yoga với HLV, không trùng giờ.'],
            ['🔔', 'Nhắc gia hạn qua Zalo', 'Tab Sắp hết cho danh sách hội viên cần mời gia hạn.'],
        ],
        'tips' => [
            'Đặt một điện thoại hoặc máy tính bảng ở quầy lễ tân, mở sẵn trang Thẻ hội viên để điểm danh nhanh.',
            'Tặng thêm ngày khi phòng tập nghỉ lễ: dùng nút Gia hạn (ngày) cho từng hội viên.',
        ],
    ],
];

/** Hướng dẫn đầy đủ của một ngành: các phần theo thứ tự, mỗi phần [tiêu đề, kiểu, nội dung]. */
function guide_sections(string $key): array
{
    $key = industry_key($key);
    $ind = INDUSTRIES[$key];
    $g = GUIDES[$key];
    $item = mb_strtolower($ind['item'] === 'Món' ? 'món' : $ind['item']);
    $staff = mb_strtolower($ind['staff_word']);
    $cust = mb_strtolower($ind['customer_word']);

    $start = [
        'Vào trang chủ, bấm <b>Đăng ký miễn phí</b>. Chọn ngành <b>' . h($ind['name']) . '</b>, nhập tên tiệm, số điện thoại và mật khẩu.',
        'App tự tạo sẵn danh sách ' . h($item) . ' mẫu của ngành, bạn chỉ cần sửa lại cho đúng tiệm.',
        'Dùng trên điện thoại như một app: mở bằng Chrome (Android) hoặc Safari (iPhone), chọn <b>Thêm vào màn hình chính</b>.',
    ];
    $settings = [
        'Bấm vào tên của bạn ở góc trên, chọn <b>Cài đặt tiệm</b>. Điền tên, số điện thoại, địa chỉ tiệm.',
        'Ở phần <b>Tài khoản nhận chuyển khoản</b>: chọn ngân hàng, nhập số tài khoản và tên chủ tài khoản. Từ đây mọi hóa đơn có mã QR đúng số tiền. Bấm <b>Tải ảnh QR</b> hoặc <b>In mã QR</b> để dán ở quầy.',
        'Ở phần <b>In hóa đơn</b>: chọn khổ giấy theo máy in (80mm, 58mm hoặc A6). Không có máy in thì gửi link hóa đơn qua Zalo.',
        'Thêm ' . h($staff) . ' ở <b>Quản lý tiệm → ' . h($ind['staff_word'] === 'Nhân viên' ? 'Nhân viên' : $ind['staff_word'] . ' / Nhân viên') . '</b>.' . ($ind['booking'] ? ' Khách đặt lịch online sẽ chọn được ' . h($staff) . ' mình muốn.' : '') . ' Mỗi người có tài khoản riêng, chỉ bán hàng; doanh thu chỉ chủ tiệm xem.',
        'Ở phần <b>Quyền của nhân viên</b>: giới hạn mức giảm giá tối đa và quyền bớt / xóa món, để chống thất thoát.',
    ];
    $end = [
        'Nếu dùng <b>Chốt ca</b>: đầu ca bấm <b>Mở ca</b> và nhập tiền lẻ có sẵn; cuối ca đếm tiền két và bấm <b>Chốt ca</b>. App so với tiền đã bán và báo chênh lệch.',
        'Tiền chi trong ngày (mua đá, tiền điện, ứng lương): ghi ở <b>Tiền &amp; báo cáo → Sổ thu chi</b>.',
        'Xem <b>Doanh thu</b>: chọn từ ngày đến ngày (tối đa 3 tháng mỗi lần), xem tiền mặt và chuyển khoản, ' . h($item) . ' bán chạy, lãi gộp.',
        'Cuối tháng bấm <b>Xuất Excel</b> để lưu doanh thu, hóa đơn, sổ thu chi về máy (mỗi lần tối đa 3 tháng, cả năm thì xuất mỗi quý 1 file). Dữ liệu cũng được sao lưu tự động mỗi đêm.',
    ];

    return [
        ['Bước 1. Tạo tiệm', 'steps', $start],
        ['Bước 2. Cài đặt tiệm', 'steps', $settings],
        ['Bước 3. Thêm ' . $item, 'steps', str_replace('{MAU}', '+ Thêm ' . h($item) . ' mẫu ngành ' . h($ind['name']), $g['add'])],
        ['Công việc hằng ngày', 'steps', $g['daily']],
        ['Tính năng dành riêng cho ' . $ind['name'], 'cards', $g['special']],
        ['Cuối ngày, cuối tháng', 'steps', $end],
        ['Mẹo hay', 'tips', $g['tips']],
    ];
}
