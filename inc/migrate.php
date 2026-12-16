<?php
/**
 * Nâng cấp database. Chạy nhiều lần vẫn an toàn, không xóa dữ liệu.
 * schema.sql = cấu trúc bản 0.1.0; các bước dưới đây nâng lên bản mới nhất.
 */
const SCHEMA_VERSION = 6;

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

    $pdo->prepare("REPLACE INTO settings (k, v) VALUES ('schema_version', ?)")->execute([(string)SCHEMA_VERSION]);
    return $done;
}

function mig_admin_count(PDO $pdo): int
{
    return (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}
