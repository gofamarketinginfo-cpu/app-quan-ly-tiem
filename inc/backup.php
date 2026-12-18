<?php
/**
 * Sao lưu tự động: xuất toàn bộ database ra file .sql, nén zip có mật khẩu (AES-256),
 * giữ 14 ngày trên hosting (ngoài public_html) và gửi 1 bản về email quản trị.
 * Chạy bằng Cron Job: php app/cron/backup.php (mỗi giờ; script tự chỉ sao lưu 1 lần/ngày).
 */

const BACKUP_KEEP_DAYS = 14;
const BACKUP_MAIL_MAX = 20 * 1024 * 1024; // file lớn hơn thì không đính kèm email
const BACKUP_HOUR = 3;                    // giờ Việt Nam chạy sao lưu hằng ngày

/** Thư mục chứa bản sao lưu: ưu tiên nằm ngoài public_html (vd domains/x.com/qlq-backups). */
function backup_dir(): string
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $outside = dirname(dirname(APP_ROOT)) . DIRECTORY_SEPARATOR . 'qlq-backups';
    if ((is_dir($outside) || @mkdir($outside, 0700, true)) && is_writable($outside)) {
        $dir = $outside;
    } else {
        $dir = DATA_DIR . DIRECTORY_SEPARATOR . 'backups';
        ensure_data_dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
    }
    foreach (['.htaccess' => "Require all denied\n", 'index.html' => ''] as $f => $c) {
        if (!is_file($dir . '/' . $f)) {
            @file_put_contents($dir . '/' . $f, $c);
        }
    }
    return $dir;
}

/** Danh sách bản sao lưu, mới nhất trước: [[name, size, mtime], ...] */
function backup_files(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/gofaviet-db-*.zip') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => (int)filesize($f), 'mtime' => (int)filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

function backup_ready(): ?string
{
    if (!class_exists('ZipArchive') || !defined('ZipArchive::EM_AES_256')) {
        return 'Hosting chưa bật tiện ích nén zip có mật khẩu (PHP zip).';
    }
    if (strlen(setting('backup_zip_pass')) < 8) {
        return 'Chưa đặt mật khẩu file sao lưu (ít nhất 8 ký tự).';
    }
    return null;
}

/** Có nên chạy sao lưu hằng ngày lúc này không (Cron gọi mỗi giờ). */
function backup_due(): bool
{
    $last = (int)setting('backup_last_ok', '0');
    $age = time() - $last;
    if ($age < 20 * 3600) {
        return false;
    }
    // Chạy lúc 3 giờ sáng; nếu đã lỡ (hosting tắt cron, lỗi...) quá 26 giờ thì chạy bù ngay
    return (int)date('G') === BACKUP_HOUR || $age > 26 * 3600;
}

/** Ghi toàn bộ database ra file .sql (nhập lại được bằng phpMyAdmin > Import). */
function backup_dump_sql(string $file): int
{
    $fh = fopen($file, 'wb');
    if (!$fh) {
        throw new RuntimeException('Không tạo được file tạm để sao lưu.');
    }
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    fwrite($fh, "-- " . brand() . " sao lưu database " . DB_NAME . " lúc " . date('Y-m-d H:i:s') . " (giờ VN)\n"
        . "-- Khôi phục: phpMyAdmin > chọn database > Import > chọn file này > Import\n\n"
        . "SET NAMES utf8mb4;\nSET time_zone = '+07:00';\nSET FOREIGN_KEY_CHECKS = 0;\n"
        . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    $rowsTotal = 0;
    foreach ($tables as [$t]) {
        $qt = '`' . str_replace('`', '``', $t) . '`';
        $create = $pdo->query('SHOW CREATE TABLE ' . $qt)->fetch(PDO::FETCH_NUM)[1];
        fwrite($fh, "DROP TABLE IF EXISTS $qt;\n$create;\n\n");
        $st = $pdo->query('SELECT * FROM ' . $qt);
        $batch = [];
        $cols = null;
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            if ($cols === null) {
                $cols = '(' . implode(',', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row))) . ')';
            }
            $vals = [];
            foreach ($row as $v) {
                $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            }
            $batch[] = '(' . implode(',', $vals) . ')';
            $rowsTotal++;
            if (count($batch) >= 200) {
                fwrite($fh, "INSERT INTO $qt $cols VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        $st->closeCursor();
        if ($batch) {
            fwrite($fh, "INSERT INTO $qt $cols VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        fwrite($fh, "\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n-- Hết file: " . count($tables) . " bảng, $rowsTotal dòng\n");
    fclose($fh);
    return $rowsTotal;
}

/** Gửi email kèm file (dùng hàm mail() của hosting). */
function backup_send_mail(string $to, string $subject, string $body, ?string $attach = null): bool
{
    $host = setting('backup_mail_domain', 'gofabooking.com');
    $from = 'no-reply@' . $host;
    $b = 'b' . bin2hex(random_bytes(12));
    $headers = 'From: =?UTF-8?B?' . base64_encode(brand()) . "?= <$from>\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: multipart/mixed; boundary=\"$b\"";
    $msg = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body)) . "\r\n";
    if ($attach !== null) {
        $name = basename($attach);
        $msg .= "--$b\r\nContent-Type: application/zip; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n"
            . chunk_split(base64_encode((string)file_get_contents($attach))) . "\r\n";
    }
    $msg .= "--$b--\r\n";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers, '-f' . $from);
}

/**
 * Chạy 1 lần sao lưu. Trả về ['ok' => bool, 'msg' => string].
 * Không bao giờ gửi file chưa đặt mật khẩu ra ngoài.
 */
function run_backup(string $by = 'cron'): array
{
    @set_time_limit(600);
    $lock = fopen(backup_dir() . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return ['ok' => false, 'msg' => 'Đang có 1 lần sao lưu khác chạy.'];
    }
    $tmp = null;
    try {
        if ($err = backup_ready()) {
            throw new RuntimeException($err);
        }
        $stamp = date('Y-m-d-Hi');
        $sqlName = 'gofaviet-db-' . $stamp . '.sql';
        $tmp = backup_dir() . '/' . $sqlName;
        $rows = backup_dump_sql($tmp);
        $zipFile = backup_dir() . '/gofaviet-db-' . $stamp . '.zip';
        $z = new ZipArchive();
        if ($z->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file zip.');
        }
        $z->setPassword(setting('backup_zip_pass'));
        $z->addFile($tmp, $sqlName);
        $z->setEncryptionName($sqlName, ZipArchive::EM_AES_256);
        if (!$z->close()) {
            throw new RuntimeException('Không nén được file sao lưu.');
        }
        @unlink($tmp);
        $tmp = null;
        // Xóa bản cũ hơn 14 ngày
        foreach (backup_files() as $f) {
            if ($f['mtime'] < time() - BACKUP_KEEP_DAYS * 86400) {
                @unlink(backup_dir() . '/' . $f['name']);
            }
        }
        $size = (int)filesize($zipFile);
        $sizeTxt = number_format($size / 1024, 0, ',', '.') . ' KB';
        $msg = "Đã sao lưu $rows dòng dữ liệu ($sizeTxt).";
        $to = setting('backup_email');
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $shops = (int)q('SELECT COUNT(*) FROM shops')->fetchColumn();
            $body = "Bản sao lưu database " . brand() . " lúc " . date('H:i d/m/Y') . " (giờ Việt Nam).\n\n"
                . "- Số tiệm: $shops\n- Số dòng dữ liệu: $rows\n- Dung lượng: $sizeTxt\n\n"
                . "File zip có mật khẩu (mật khẩu bạn đặt trong Quản trị > Cài đặt hệ thống). "
                . "Mở bằng 7-Zip (miễn phí, 7-zip.org) trên máy tính Windows.\n"
                . "Khôi phục: giải nén lấy file .sql, vào phpMyAdmin > chọn database > Import > chọn file .sql > Import.\n\n"
                . "Đừng chuyển tiếp email này cho người khác.\n";
            $attach = $size <= BACKUP_MAIL_MAX ? $zipFile : null;
            if ($attach === null) {
                $body .= "\nFile lớn hơn 20 MB nên không đính kèm. Tải trong trang Quản trị > Cài đặt hệ thống > Sao lưu tự động.\n";
            }
            $sent = backup_send_mail($to, brand() . ' sao lưu ' . date('d/m/Y'), $body, $attach);
            $msg .= $sent ? ' Đã gửi email tới ' . $to . '.' : ' Gửi email KHÔNG thành công, file vẫn lưu trên hosting.';
        } else {
            $msg .= ' Chưa nhập email nhận nên chỉ lưu trên hosting.';
        }
        set_setting('backup_last_ok', (string)time());
        set_setting('backup_last_msg', $msg . ($by === 'cron' ? '' : ' (bấm tay)'));
        return ['ok' => true, 'msg' => $msg];
    } catch (Throwable $e) {
        if ($tmp && is_file($tmp)) {
            @unlink($tmp);
        }
        $msg = 'Sao lưu lỗi: ' . $e->getMessage();
        try {
            set_setting('backup_last_err', date('H:i d/m/Y') . ' · ' . $msg);
            set_setting('backup_last_err_at', (string)time());
            $to = setting('backup_email');
            if ($by === 'cron' && $to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                backup_send_mail($to, brand() . ' sao lưu LỖI ' . date('d/m/Y'), $msg . "\n\nVào Quản trị > Cài đặt hệ thống > Sao lưu tự động để xem, hoặc nhắn người hỗ trợ kỹ thuật.\n");
            }
        } catch (Throwable $e2) {
        }
        return ['ok' => false, 'msg' => $msg];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
