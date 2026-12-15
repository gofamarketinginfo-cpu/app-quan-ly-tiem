<?php
/**
 * Thư mục dữ liệu riêng (config.php + ảnh tải lên) nằm NGOÀI thư mục code,
 * để khi deploy từ GitHub hay giải nén bản mới cũng không làm mất dữ liệu.
 * Mặc định: thư mục "qlq-data" nằm cạnh thư mục app (vd public_html/qlq-data).
 */
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
if (!defined('DATA_DIR')) {
    define('DATA_DIR', dirname(APP_ROOT) . DIRECTORY_SEPARATOR . 'qlq-data');
}

/** Tạo thư mục dữ liệu (chặn truy cập từ web). */
function ensure_data_dir(): bool
{
    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0755, true)) {
        return false;
    }
    if (!is_file(DATA_DIR . '/.htaccess')) {
        @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
    }
    if (!is_file(DATA_DIR . '/index.html')) {
        @file_put_contents(DATA_DIR . '/index.html', '');
    }
    return is_writable(DATA_DIR);
}

/** Đường dẫn file config đang dùng (ưu tiên thư mục dữ liệu), hoặc null nếu chưa cài. */
function config_path(): ?string
{
    if (is_file(DATA_DIR . '/config.php')) {
        return DATA_DIR . '/config.php';
    }
    if (is_file(APP_ROOT . '/config.php')) {
        // Bản cũ: chép config sang thư mục dữ liệu để lần deploy sau không bị mất
        if (ensure_data_dir() && @copy(APP_ROOT . '/config.php', DATA_DIR . '/config.php')) {
            relocate_old_uploads();
            return DATA_DIR . '/config.php';
        }
        return APP_ROOT . '/config.php';
    }
    return null;
}

/** Chuyển ảnh tải lên ở bản cũ (app/uploads/<shop>/*.jpg) sang thư mục dữ liệu. */
function relocate_old_uploads(): void
{
    $old = APP_ROOT . '/uploads';
    if (!is_dir($old) || !ensure_data_dir()) {
        return;
    }
    foreach (glob($old . '/*/*.jpg') ?: [] as $f) {
        $shop = basename(dirname($f));
        if (!ctype_digit($shop)) {
            continue;
        }
        $dir = DATA_DIR . '/uploads/' . $shop;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_file($dir . '/' . basename($f))) {
            @copy($f, $dir . '/' . basename($f));
        }
    }
}
