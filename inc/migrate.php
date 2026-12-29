<?php
/**
 * Nâng cấp database. Chạy nhiều lần vẫn an toàn, không xóa dữ liệu.
 * schema.sql = cấu trúc bản 0.1.0; các bước dưới đây nâng lên bản mới nhất.
 */
const SCHEMA_VERSION = 20;

function mig_column_exists(PDO $pdo, string $table, string $col): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $col]);
    return (bool)$st->fetchColumn();
}

function mig_current_version(PDO $pdo): int
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(60) PRIMARY KEY,
        v TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $v = $pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
    return $v === false ? 1 : (int)$v;
}

/** @return string[] các bước đã chạy */
function run_migrations(PDO $pdo): array
{
    $done = [];
    // Bản 0.1.0
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    $ver = mig_current_version($pdo);

    if ($ver < 2) {
        if (!mig_column_exists($pdo, 'shops', 'industry')) {
            $pdo->exec("ALTER TABLE shops ADD industry VARCHAR(30) NOT NULL DEFAULT 'hair' AFTER type");
            $pdo->exec("UPDATE shops SET industry = CASE type WHEN 'restaurant' THEN 'restaurant' WHEN 'shop' THEN 'retail' ELSE 'hair' END");
        }
        if (!mig_column_exists($pdo, 'shops', 'status')) {
            $pdo->exec("ALTER TABLE shops ADD status ENUM('active','locked') NOT NULL DEFAULT 'active'");
        }
        if (!mig_column_exists($pdo, 'shops', 'onboarded')) {
            // tiệm cũ coi như đã setup xong
            $pdo->exec('ALTER TABLE shops ADD onboarded TINYINT(1) NOT NULL DEFAULT 1');
        }
        if (!mig_column_exists($pdo, 'shops', 'plan_expires')) {
            $pdo->exec('ALTER TABLE shops ADD plan_expires DATE DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'shops', 'table_count')) {
            $pdo->exec('ALTER TABLE shops ADD table_count SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        }
        if (!mig_column_exists($pdo, 'shops', 'admin_note')) {
            $pdo->exec('ALTER TABLE shops ADD admin_note VARCHAR(255) DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'shops', 'last_active_at')) {
            $pdo->exec('ALTER TABLE shops ADD last_active_at DATETIME DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'orders', 'table_no')) {
            $pdo->exec('ALTER TABLE orders ADD table_no VARCHAR(20) DEFAULT NULL AFTER user_id');
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            username VARCHAR(60) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'Nâng database lên phiên bản 2 (ngành nghề, trạng thái tiệm, quản trị).';
    }

    if ($ver < 3) {
        if (!mig_column_exists($pdo, 'orders', 'source')) {
            $pdo->exec("ALTER TABLE orders ADD source ENUM('pos','qr') NOT NULL DEFAULT 'pos' AFTER table_no");
        }
        if (!mig_column_exists($pdo, 'orders', 'updated_at')) {
            $pdo->exec('ALTER TABLE orders ADD updated_at DATETIME DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'order_items', 'is_new')) {
            $pdo->exec('ALTER TABLE order_items ADD is_new TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!mig_column_exists($pdo, 'order_items', 'note')) {
            $pdo->exec('ALTER TABLE order_items ADD note VARCHAR(150) DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'order_items', 'created_at')) {
            $pdo->exec('ALTER TABLE order_items ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
        if (!mig_column_exists($pdo, 'shops', 'qr_enabled')) {
            $pdo->exec('ALTER TABLE shops ADD qr_enabled TINYINT(1) NOT NULL DEFAULT 1');
        }
        $has = $pdo->query("SELECT COUNT(*) FROM settings WHERE k = 'app_secret'")->fetchColumn();
        if (!$has) {
            $pdo->prepare("INSERT INTO settings (k, v) VALUES ('app_secret', ?)")->execute([bin2hex(random_bytes(32))]);
        }
        $done[] = 'Nâng database lên phiên bản 3 (QR gọi món / chọn dịch vụ tại bàn).';
    }

    if ($ver < 4) {
        if (!mig_column_exists($pdo, 'products', 'image')) {
            $pdo->exec('ALTER TABLE products ADD image VARCHAR(255) DEFAULT NULL');
        }
        if (!mig_column_exists($pdo, 'products', 'description')) {
            $pdo->exec('ALTER TABLE products ADD description VARCHAR(255) DEFAULT NULL');
        }
        $done[] = 'Nâng database lên phiên bản 4 (ảnh và mô tả cho dịch vụ / món).';
    }

    if ($ver < 5) {
        // Bỏ ngành Barber: gộp vào Salon tóc (giữ nguyên dịch vụ, khách, hóa đơn, lịch hẹn)
        $pdo->exec("UPDATE shops SET industry = 'hair' WHERE industry = 'barber'");
        $done[] = 'Nâng database lên phiên bản 5 (thêm ngành mới, gộp Barber vào Salon tóc).';
    }

    if ($ver < 6) {
        if (!mig_column_exists($pdo, 'users', 'can_view_revenue')) {
            // Mặc định nhân viên KHÔNG xem được doanh thu; chủ tiệm bật riêng cho từng người nếu muốn
            $pdo->exec('ALTER TABLE users ADD can_view_revenue TINYINT(1) NOT NULL DEFAULT 0');
        }
        $done[] = 'Nâng database lên phiên bản 6 (phân quyền xem doanh thu cho nhân viên).';
    }

    if ($ver < 7) {
        // Doanh thu tính theo giờ thu tiền (không theo giờ tạo đơn)
        if (!mig_column_exists($pdo, 'orders', 'paid_at')) {
            $pdo->exec('ALTER TABLE orders ADD paid_at DATETIME DEFAULT NULL, ADD KEY idx_paid (shop_id, paid_at)');
            $pdo->exec("UPDATE orders SET paid_at = COALESCE(updated_at, created_at) WHERE status IN ('paid','cancelled')");
        }
        // Mã hóa đơn tăng dần theo từng tiệm, không bị trùng khi 2 máy tạo đơn cùng lúc
        if (!mig_column_exists($pdo, 'shops', 'order_seq')) {
            $pdo->exec('ALTER TABLE shops ADD order_seq INT UNSIGNED NOT NULL DEFAULT 0');
            $pdo->exec("UPDATE shops s SET order_seq = (SELECT COALESCE(MAX(CAST(SUBSTRING(o.code, 3) AS UNSIGNED)), 0) FROM orders o WHERE o.shop_id = s.id)");
        }
        // Chống gian lận: giới hạn giảm giá của nhân viên, quyền bớt món; khổ giấy in hóa đơn
        if (!mig_column_exists($pdo, 'shops', 'staff_max_discount')) {
            $pdo->exec('ALTER TABLE shops ADD staff_max_discount TINYINT UNSIGNED NOT NULL DEFAULT 10');
        }
        if (!mig_column_exists($pdo, 'shops', 'staff_can_remove')) {
            $pdo->exec('ALTER TABLE shops ADD staff_can_remove TINYINT(1) NOT NULL DEFAULT 1');
        }
        if (!mig_column_exists($pdo, 'shops', 'paper')) {
            $pdo->exec("ALTER TABLE shops ADD paper VARCHAR(5) NOT NULL DEFAULT 'a6'");
        }
        // Đếm số lần thử (đăng nhập sai, đặt lịch, gọi món) để chặn dò mật khẩu và spam
        $pdo->exec("CREATE TABLE IF NOT EXISTS attempts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(20) NOT NULL,
            k VARCHAR(120) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_kind (kind, k, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Nhật ký hoạt động trong tiệm: ai làm gì, lúc nào
        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED DEFAULT NULL,
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            action VARCHAR(40) NOT NULL,
            detail VARCHAR(255) DEFAULT NULL,
            order_id INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_shop (shop_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Yêu cầu lấy lại mật khẩu của chủ tiệm (quản trị xử lý)
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            status ENUM('pending','done','dismissed') NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            handled_at DATETIME DEFAULT NULL,
            KEY idx_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'Nâng database lên phiên bản 7 (chống dò mật khẩu, nhật ký hoạt động, doanh thu theo giờ thu tiền).';
    }

    if ($ver < 8) {
        // Kho hàng: tồn kho, giá vốn, mã vạch, đơn vị, nguyên liệu / vật tư (không bán)
        $cols = [
            'track_stock' => 'ADD track_stock TINYINT(1) NOT NULL DEFAULT 0',
            'stock' => 'ADD stock DECIMAL(12,3) NOT NULL DEFAULT 0',
            'min_stock' => 'ADD min_stock DECIMAL(12,3) NOT NULL DEFAULT 0',
            'cost' => 'ADD cost INT UNSIGNED NOT NULL DEFAULT 0',
            'barcode' => 'ADD barcode VARCHAR(50) DEFAULT NULL',
            'unit' => 'ADD unit VARCHAR(20) DEFAULT NULL',
            'is_material' => 'ADD is_material TINYINT(1) NOT NULL DEFAULT 0',
        ];
        foreach ($cols as $c => $sql) {
            if (!mig_column_exists($pdo, 'products', $c)) {
                $pdo->exec('ALTER TABLE products ' . $sql);
            }
        }
        if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_barcode'")->fetchColumn()) {
            $pdo->exec('ALTER TABLE products ADD KEY idx_barcode (shop_id, barcode)');
        }
        if (!mig_column_exists($pdo, 'order_items', 'cost')) {
            // Giá vốn 1 đơn vị lúc bán (để tính lãi gộp)
            $pdo->exec('ALTER TABLE order_items ADD cost INT UNSIGNED NOT NULL DEFAULT 0');
        }
        if (!mig_column_exists($pdo, 'orders', 'stock_applied')) {
            // 1 = đã trừ kho cho hóa đơn này (tránh trừ 2 lần)
            $pdo->exec('ALTER TABLE orders ADD stock_applied TINYINT(1) NOT NULL DEFAULT 0');
        }
        // Lịch sử nhập / xuất / kiểm kho
        $pdo->exec("CREATE TABLE IF NOT EXISTS stock_moves (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL,
            kind ENUM('in','sale','return','adjust','use') NOT NULL,
            qty DECIMAL(12,3) NOT NULL,
            cost INT UNSIGNED NOT NULL DEFAULT 0,
            expiry DATE DEFAULT NULL,
            order_id INT UNSIGNED DEFAULT NULL,
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_shop (shop_id, created_at),
            KEY idx_prod (product_id, created_at),
            KEY idx_exp (shop_id, expiry)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Định lượng: 1 món / dịch vụ dùng bao nhiêu nguyên liệu / vật tư
        $pdo->exec("CREATE TABLE IF NOT EXISTS recipes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL,
            material_id INT UNSIGNED NOT NULL,
            qty DECIMAL(12,3) NOT NULL,
            UNIQUE KEY uq_recipe (product_id, material_id),
            KEY idx_shop (shop_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Sổ thu chi (ngoài tiền bán hàng)
        $pdo->exec("CREATE TABLE IF NOT EXISTS cashbook (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            kind ENUM('in','out') NOT NULL,
            category VARCHAR(60) NOT NULL,
            amount INT UNSIGNED NOT NULL,
            method ENUM('cash','transfer') NOT NULL DEFAULT 'cash',
            note VARCHAR(255) DEFAULT NULL,
            user_id INT UNSIGNED DEFAULT NULL,
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            shift_id INT UNSIGNED DEFAULT NULL,
            entry_date DATE NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_shop (shop_id, entry_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Ca làm việc: mở ca, chốt ca, đếm tiền mặt
        $pdo->exec("CREATE TABLE IF NOT EXISTS shifts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            opened_by VARCHAR(120) NOT NULL DEFAULT '',
            closed_by VARCHAR(120) DEFAULT NULL,
            opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            closed_at DATETIME DEFAULT NULL,
            opening_cash INT UNSIGNED NOT NULL DEFAULT 0,
            cash_sales INT NOT NULL DEFAULT 0,
            transfer_sales INT NOT NULL DEFAULT 0,
            cash_in INT NOT NULL DEFAULT 0,
            cash_out INT NOT NULL DEFAULT 0,
            expected_cash INT NOT NULL DEFAULT 0,
            counted_cash INT DEFAULT NULL,
            orders_count INT NOT NULL DEFAULT 0,
            note VARCHAR(255) DEFAULT NULL,
            KEY idx_shop (shop_id, opened_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'Nâng database lên phiên bản 8 (kho hàng, mã vạch, nguyên liệu, sổ thu chi, chốt ca).';
    }

    if ($ver < 9) {
        // Gói nhiều buổi / thẻ hội viên có hạn dùng
        $cols = [
            'pkg_sessions' => 'ADD pkg_sessions SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'pkg_days' => 'ADD pkg_days SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'pkg_service_id' => 'ADD pkg_service_id INT UNSIGNED DEFAULT NULL',
        ];
        foreach ($cols as $c => $sql) {
            if (!mig_column_exists($pdo, 'products', $c)) {
                $pdo->exec('ALTER TABLE products ' . $sql);
            }
        }
        if (!mig_column_exists($pdo, 'orders', 'pkg_issued')) {
            // 1 = đã tạo gói cho khách từ hóa đơn này
            $pdo->exec('ALTER TABLE orders ADD pkg_issued TINYINT(1) NOT NULL DEFAULT 0');
        }
        // Gói khách đã mua
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_packages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            customer_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED DEFAULT NULL,
            name VARCHAR(150) NOT NULL,
            service_id INT UNSIGNED DEFAULT NULL,
            sessions_total SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            sessions_used SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            start_date DATE NOT NULL,
            expires_on DATE DEFAULT NULL,
            order_id INT UNSIGNED DEFAULT NULL,
            status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_shop (shop_id, status, expires_on),
            KEY idx_cus (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Mỗi lần dùng buổi / điểm danh
        $pdo->exec("CREATE TABLE IF NOT EXISTS package_uses (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            package_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED DEFAULT NULL,
            qty SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_pkg (package_id),
            KEY idx_shop (shop_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Gói mẫu cho tiệm đã có sẵn tên gói tháng (gym)
        $pdo->exec("UPDATE products p JOIN shops s ON s.id = p.shop_id SET p.pkg_days = 30 WHERE s.industry = 'gym' AND p.name = 'Gói tập 1 tháng' AND p.pkg_days = 0");
        $pdo->exec("UPDATE products p JOIN shops s ON s.id = p.shop_id SET p.pkg_days = 90 WHERE s.industry = 'gym' AND p.name = 'Gói tập 3 tháng' AND p.pkg_days = 0");
        $done[] = 'Nâng database lên phiên bản 9 (gói liệu trình, thẻ hội viên có hạn dùng).';
    }

    if ($ver < 10) {
        // Công nợ, đặt cọc, đơn giao sau
        $pdo->exec("ALTER TABLE orders MODIFY status ENUM('paid','unpaid','cancelled','debt') NOT NULL DEFAULT 'paid'");
        $alters = [
            ['orders', 'prepaid', 'ADD prepaid INT UNSIGNED NOT NULL DEFAULT 0'],
            ['orders', 'split_pay', 'ADD split_pay TINYINT(1) NOT NULL DEFAULT 0'],
            ['orders', 'due_at', 'ADD due_at DATETIME DEFAULT NULL'],
            ['orders', 'delivery', "ADD delivery ENUM('none','pending','done') NOT NULL DEFAULT 'none'"],
            ['orders', 'recipient', 'ADD recipient VARCHAR(100) DEFAULT NULL'],
            ['orders', 'recipient_phone', 'ADD recipient_phone VARCHAR(20) DEFAULT NULL'],
            ['orders', 'delivery_addr', 'ADD delivery_addr VARCHAR(255) DEFAULT NULL'],
            ['orders', 'card_msg', 'ADD card_msg VARCHAR(255) DEFAULT NULL'],
        ];
        foreach ($alters as [$t, $c, $sql]) {
            if (!mig_column_exists($pdo, $t, $c)) {
                $pdo->exec("ALTER TABLE $t $sql");
            }
        }
        // Các lần thu tiền của đơn có cọc / trả dần / ghi nợ
        $pdo->exec("CREATE TABLE IF NOT EXISTS order_payments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NOT NULL,
            amount INT UNSIGNED NOT NULL,
            method ENUM('cash','transfer') NOT NULL DEFAULT 'cash',
            kind ENUM('deposit','partial','final') NOT NULL DEFAULT 'partial',
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_order (order_id),
            KEY idx_shop (shop_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_delivery'")->fetchColumn()) {
            $pdo->exec('ALTER TABLE orders ADD KEY idx_delivery (shop_id, delivery, due_at)');
        }
        $done[] = 'Nâng database lên phiên bản 10 (công nợ, đặt cọc, đơn giao sau).';
    }

    if ($ver < 11) {
        // Hồ sơ từng lần khách đến: bệnh án, liệu trình, phiếu sửa xe, công thức tóc
        $pdo->exec("CREATE TABLE IF NOT EXISTS visit_records (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            customer_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED DEFAULT NULL,
            ref VARCHAR(30) DEFAULT NULL,
            ref_key VARCHAR(30) DEFAULT NULL,
            data MEDIUMTEXT,
            items TEXT,
            photos TEXT,
            next_date DATE DEFAULT NULL,
            next_done TINYINT(1) NOT NULL DEFAULT 0,
            user_name VARCHAR(120) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            KEY idx_cust (shop_id, customer_id, created_at),
            KEY idx_ref (shop_id, ref_key),
            KEY idx_next (shop_id, next_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'Nâng database lên phiên bản 11 (hồ sơ từng lần khách đến).';
    }

    if ($ver < 12) {
        // Ăn uống: size / topping, màn hình bếp & pha chế, chuyển / gộp / tách bàn
        $alters = [
            ['products', 'options', 'ADD options TEXT DEFAULT NULL'],
            ['products', 'station', "ADD station ENUM('kitchen','bar','none') NOT NULL DEFAULT 'kitchen'"],
            ['order_items', 'prep', "ADD prep ENUM('none','wait','done') DEFAULT NULL"],
            ['order_items', 'station', "ADD station ENUM('kitchen','bar','none') DEFAULT NULL"],
            ['order_items', 'prep_at', 'ADD prep_at DATETIME DEFAULT NULL'],
            ['order_items', 'done_at', 'ADD done_at DATETIME DEFAULT NULL'],
        ];
        foreach ($alters as [$t, $c, $sql]) {
            if (!mig_column_exists($pdo, $t, $c)) {
                $pdo->exec("ALTER TABLE $t $sql");
            }
        }
        // Món cũ không đưa vào màn hình bếp
        $pdo->exec("UPDATE order_items SET prep = 'none' WHERE prep IS NULL");
        // Quán cà phê: mặc định làm ở quầy pha chế; nhà hàng: đồ uống ở pha chế
        $pdo->exec("UPDATE products p JOIN shops s ON s.id = p.shop_id SET p.station = 'bar' WHERE s.industry = 'cafe'");
        $pdo->exec("UPDATE products p JOIN shops s ON s.id = p.shop_id SET p.station = 'bar' WHERE s.industry = 'restaurant' AND (p.category LIKE BINARY '%uống%' OR p.category LIKE BINARY '%Nước%' OR p.category LIKE BINARY '%nước%')");
        if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND INDEX_NAME = 'idx_prep'")->fetchColumn()) {
            $pdo->exec('ALTER TABLE order_items ADD KEY idx_prep (prep, prep_at)');
        }
        $done[] = 'Nâng database lên phiên bản 12 (phiếu bếp, topping, chuyển bàn).';
    }

    if ($ver < 13) {
        // Chủ tiệm tự bật / tắt mục Chốt ca (mặc định bật để tiệm đang dùng không bị ảnh hưởng)
        if (!mig_column_exists($pdo, 'shops', 'shift_enabled')) {
            $pdo->exec('ALTER TABLE shops ADD shift_enabled TINYINT(1) NOT NULL DEFAULT 1');
        }
        $done[] = 'Nâng database lên phiên bản 13 (bật / tắt Chốt ca).';
    }

    if ($ver < 14) {
        // Quán cà phê: bánh mẫu trước đây đặt "lấy sẵn" nên pha chế không thấy khi khách gọi thêm -> chuyển về pha chế
        $pdo->exec("UPDATE products p JOIN shops s ON s.id = p.shop_id SET p.station = 'bar'
                    WHERE s.industry = 'cafe' AND p.station = 'none' AND (p.name = 'Bánh ngọt' OR p.category = 'Bánh')");
        if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_open_table'")->fetchColumn()) {
            $pdo->exec('ALTER TABLE orders ADD KEY idx_open_table (shop_id, status, table_no)');
        }
        $done[] = 'Nâng database lên phiên bản 14 (bánh ở quán cà phê báo pha chế, bàn có khách đến khi thanh toán).';
    }

    if ($ver < 15) {
        // Nhóm món / dịch vụ do chủ tiệm tự tạo, tự đặt thứ tự (lấy sẵn các nhóm tiệm đang dùng)
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_groups (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            name VARCHAR(60) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_group (shop_id, name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("INSERT IGNORE INTO product_groups (shop_id, name, sort_order)
                    SELECT shop_id, TRIM(category), 0 FROM products WHERE TRIM(category) <> '' GROUP BY shop_id, TRIM(category)");
        $done[] = 'Nâng database lên phiên bản 15 (chủ tiệm tự tạo nhóm).';
    }

    if ($ver < 16) {
        // Một lịch hẹn có thể gồm nhiều dịch vụ (product_id giữ dịch vụ đầu tiên cho lịch cũ)
        if (!mig_column_exists($pdo, 'bookings', 'product_ids')) {
            $pdo->exec('ALTER TABLE bookings ADD product_ids VARCHAR(500) DEFAULT NULL AFTER product_id');
        }
        $done[] = 'Nâng database lên phiên bản 16 (đặt lịch nhiều dịch vụ).';
    }

    if ($ver < 17) {
        // Nhập hàng theo thùng: nhớ "1 thùng = bao nhiêu đơn vị" cho từng mặt hàng
        if (!mig_column_exists($pdo, 'products', 'pack_qty')) {
            $pdo->exec('ALTER TABLE products ADD pack_qty DECIMAL(10,3) NOT NULL DEFAULT 0');
        }
        if (!mig_column_exists($pdo, 'products', 'pack_name')) {
            $pdo->exec('ALTER TABLE products ADD pack_name VARCHAR(20) DEFAULT NULL');
        }
        // Máy móc, thiết bị mua 1 lần dùng lâu (không phải hàng tồn kho)
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_id INT UNSIGNED NOT NULL,
            name VARCHAR(120) NOT NULL,
            qty INT UNSIGNED NOT NULL DEFAULT 1,
            price INT UNSIGNED NOT NULL DEFAULT 0,
            bought_at DATE DEFAULT NULL,
            warranty_to DATE DEFAULT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'using',
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_shop (shop_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'Nâng database lên phiên bản 17 (nhập hàng theo thùng, danh sách thiết bị).';
    }

    if ($ver < 18) {
        // Bảo mật v1.10.1: quyền xem hồ sơ khách, đổi mật khẩu thì đăng xuất máy khác, hồ sơ ghi người lập theo id
        if (!mig_column_exists($pdo, 'users', 'can_view_records')) {
            $pdo->exec('ALTER TABLE users ADD can_view_records TINYINT(1) NOT NULL DEFAULT 1');
        }
        if (!mig_column_exists($pdo, 'users', 'pass_ver')) {
            $pdo->exec('ALTER TABLE users ADD pass_ver INT UNSIGNED NOT NULL DEFAULT 0');
        }
        if (!mig_column_exists($pdo, 'visit_records', 'user_id')) {
            $pdo->exec('ALTER TABLE visit_records ADD user_id INT UNSIGNED DEFAULT NULL');
        }
        $done[] = 'Nâng database lên phiên bản 18 (quyền xem hồ sơ khách, đăng xuất máy khác khi đổi mật khẩu).';
    }

    if ($ver < 19) {
        // v1.12.0: đổi tên phần mềm thành GOFAViet (chỉ đổi tên thương hiệu, không đụng dữ liệu tiệm)
        $pdo->exec("REPLACE INTO settings (k, v) VALUES ('brand_name', 'GOFAViet')");
        $done[] = 'Nâng database lên phiên bản 19 (đổi tên phần mềm thành GOFAViet).';
    }

    if ($ver < 20) {
        // v1.17.0: ảnh có sẵn là ảnh chụp thật và tách nhỏ hơn (bún, mì, gỏi cuốn, sinh tố...).
        // Mục đang dùng ảnh có sẵn loại chung thì chuyển sang ảnh đúng món theo tên. Không đụng ảnh tiệm tự tải lên.
        $split = [
            'food-pho' => ['food-bun', 'food-bun-cha', 'food-mi'], 'food-lau' => ['food-canh'],
            'food-goi-salad' => ['food-goi-cuon'], 'food-bo' => ['food-suon'], 'food-tom' => ['food-muc'],
            'drink-ca-phe' => ['drink-ca-phe-sua', 'drink-bac-xiu'], 'drink-tra' => ['drink-tra-da', 'drink-tra-dao'],
            'drink-cocktail' => ['drink-sinh-to'], 'nail-son-mong' => ['nail-dap-bot', 'nail-gel', 'nail-cat-da', 'nail-thao', 'nail-chan'], 'hair-say' => ['hair-sap'],
            'spa-massage' => ['spa-co-vai-gay'], 'spa-thao-moc' => ['spa-goi'], 'groc-gia-vi' => ['groc-dau-an'],
            'cos-xa-phong' => ['cos-dau-goi'], 'flower-bo' => ['flower-ke'], 'furn-ghe' => ['furn-ban-an', 'furn-ghe-lam-viec'],
            'med-chup' => ['med-sieu-am'], 'gym-yoga' => ['gym-pilates'], 'gym-boxing' => ['gym-gang'], 'veh-may' => ['veh-bugi'],
        ];
        if (function_exists('guess_preset')) {
            $up = $pdo->prepare('UPDATE products SET image = ? WHERE id = ?');
            $rows = $pdo->query("SELECT p.id, p.name, p.image, s.industry FROM products p JOIN shops s ON s.id = p.shop_id WHERE p.image LIKE 'preset:%'")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $img = guess_preset((string)$r['name'], (string)$r['industry']);
                if ($img && in_array(substr($img, 7), $split[substr($r['image'], 7)] ?? [], true)) {
                    $up->execute([$img, $r['id']]);
                }
            }
        }
        $done[] = 'Nâng database lên phiên bản 20 (ảnh mẫu đúng món hơn).';
    }

    $pdo->prepare("REPLACE INTO settings (k, v) VALUES ('schema_version', ?)")->execute([(string)SCHEMA_VERSION]);
    return $done;
}

function mig_admin_count(PDO $pdo): int
{
    return (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}
