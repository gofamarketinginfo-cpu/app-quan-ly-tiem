<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');
mb_internal_encoding('UTF-8');

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.17.0');
// Ảnh tải lên: dung lượng tối đa và cạnh dài nhất sau khi thu nhỏ
const IMG_MAX_BYTES = 3 * 1024 * 1024;
const IMG_MAX_SIDE = 800;

// Giới hạn gói Free (v1.14.0): đủ cho tiệm nhỏ 1 chủ + vài thợ
const PLAN_LIMITS = [
    'free' => ['users' => 3, 'products' => 200, 'bookings_month' => 1000000, 'report_days' => 90],
    'basic' => ['users' => 1000, 'products' => 100000, 'bookings_month' => 1000000, 'report_days' => 3650],
    'pro'  => ['users' => 1000, 'products' => 100000, 'bookings_month' => 1000000, 'report_days' => 3650],
];
const PLAN_NAMES = ['free' => 'Free', 'basic' => 'Cơ bản', 'pro' => 'Pro'];

function effective_plan(array $shop): string
{
    $plan = $shop['plan'] ?? 'free';
    if ($plan !== 'free' && !empty($shop['plan_expires']) && $shop['plan_expires'] < date('Y-m-d')) {
        return 'free';
    }
    return isset(PLAN_LIMITS[$plan]) ? $plan : 'free';
}

require APP_ROOT . '/inc/paths.php';
$__cfg = config_path();
if ($__cfg === null) {
    header('Location: install.php');
    exit;
}
require $__cfg;
define('CONFIG_FILE', $__cfg);
unset($__cfg);
require APP_ROOT . '/inc/industries.php';
require APP_ROOT . '/inc/presets.php';
require APP_ROOT . '/inc/migrate.php';
require APP_ROOT . '/inc/stock.php';
require APP_ROOT . '/inc/packages.php';
require APP_ROOT . '/inc/debt.php';
require APP_ROOT . '/inc/records.php';
require APP_ROOT . '/inc/fnb.php';

ini_set('display_errors', defined('APP_DEBUG') && APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

/** Trang đang mở bằng https (kể cả khi đi qua CDN / proxy của hosting). */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
}

// Bảo mật chung: luôn dùng https, không cho trang web khác nhúng app vào (chống lừa bấm nút)
if (PHP_SAPI !== 'cli') {
    $__host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $__local = $__host === '' || in_array($__host, ['localhost', '127.0.0.1', '[::1]'], true) || preg_match('/\.(test|localhost)$/', $__host);
    if (!is_https() && !$__local && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) && empty($_COOKIE['qlq_hs'])) {
        // Cookie ngắn hạn chống vòng lặp chuyển trang nếu hosting không báo được https
        setcookie('qlq_hs', '1', ['expires' => time() + 60, 'path' => '/', 'samesite' => 'Lax']);
        header('Location: https://' . $__host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
        exit;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=15552000');
    }
    unset($__host, $__local);
}

session_name('qlq_sess');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => is_https(),
]);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** Cài đặt chung của hệ thống (admin chỉnh trong trang quản trị). */
function setting(string $k, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) {
                $cache[$r['k']] = (string)$r['v'];
            }
        } catch (PDOException $e) {
        }
    }
    return ($cache[$k] ?? '') !== '' ? $cache[$k] : $default;
}

function set_setting(string $k, string $v): void
{
    q('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
}

function brand(): string
{
    return setting('brand_name', 'GOFAViet');
}

/** Logo + tên phần mềm (chữ "Viet" màu vàng như logo). */
function brand_html(): string
{
    $b = brand();
    $name = $b === 'GOFAViet' ? '<span class="wm">GOFA<span class="wm-vi">Viet</span></span>' : h($b);
    return '<img class="logo-mark" src="assets/logo.svg" alt="" width="36" height="36">' . $name;
}

function check_schema(): void
{
    if ((int)setting('schema_version', '1') >= SCHEMA_VERSION) {
        return;
    }
    // Tự nâng cấp database khi có bản code mới (an toàn, chạy nhiều lần không sao)
    $lock = DATA_DIR . '/migrate.lock';
    $fh = ensure_data_dir() ? @fopen($lock, 'c') : false;
    if ($fh && !flock($fh, LOCK_EX | LOCK_NB)) {
        http_response_code(503);
        header('Retry-After: 5');
        exit('<meta charset="utf-8"><meta http-equiv="refresh" content="5"><p style="font-family:sans-serif;padding:20px">Hệ thống đang cập nhật, vui lòng chờ vài giây...</p>');
    }
    try {
        if ((int)db()->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn() < SCHEMA_VERSION) {
            run_migrations(db());
            relocate_old_uploads();
        }
    } catch (Throwable $e) {
        error_log('Migration failed: ' . $e->getMessage());
        http_response_code(500);
        exit('<meta charset="utf-8"><p style="font-family:sans-serif;padding:20px">Không cập nhật được database. Quản trị viên mở <a href="upgrade.php">upgrade.php</a> để xem chi tiết.</p>');
    } finally {
        if ($fh) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n): string
{
    return number_format((int)$n, 0, ',', '.') . ' đ';
}

function url(string $page, array $params = []): string
{
    $params = array_merge(['p' => $page], $params);
    return 'index.php?' . http_build_query($params);
}

function base_url(): string
{
    $scheme = is_https() ? 'https' : 'http';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}

function redirect(string $to): void
{
    // Dữ liệu form giữ lại thuộc về trang sẽ chuyển tới
    if (!empty($GLOBALS['qlq_old_set']) && !empty($_SESSION['old_input'])) {
        $u = parse_url($to);
        parse_str($u['query'] ?? '', $qs);
        $path = $u['path'] ?? '';
        $_SESSION['old_input']['page'] = ($path === '' ? basename($_SERVER['SCRIPT_NAME'] ?? '') : basename($path)) . '|' . (string)($qs['p'] ?? $qs['a'] ?? '');
    }
    header('Location: ' . $to);
    exit;
}

function flash(?string $msg = null, string $type = 'ok', $fields = null)
{
    if ($msg !== null) {
        $_SESSION['flash'][] = [$type, $msg];
        // Báo lỗi khi gửi form: giữ lại những gì đã nhập để trang sau điền lại, chỉ rõ ô sai
        if ($type === 'err' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $_SESSION['old_input'] = form_snapshot($msg, $fields);
            $GLOBALS['qlq_old_set'] = true;
        }
        return null;
    }
    $out = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $out;
}

/** Dữ liệu form vừa gửi (bỏ mật khẩu, mã bảo mật) + ô bị sai. */
function form_snapshot(string $msg = '', $fields = null): array
{
    $data = [];
    $walk = function ($v, string $key) use (&$walk, &$data) {
        if (is_array($v)) {
            if (array_keys($v) === range(0, count($v) - 1) && !array_filter($v, 'is_array')) {
                $data[$key . '[]'] = array_map('strval', $v);
                return;
            }
            foreach ($v as $k => $vv) {
                $walk($vv, $key . '[' . $k . ']');
            }
            return;
        }
        $data[$key] = mb_substr((string)$v, 0, 20000);
    };
    foreach ($_POST as $k => $v) {
        $k = (string)$k;
        if ($k === '_csrf' || $k === '_fi' || $k === 'current' || stripos($k, 'pass') !== false || stripos($k, 'website') !== false) {
            continue;
        }
        $walk($v, $k);
    }
    // $fields: 'ten_o' | ['o1', 'o2'] | ['o1' => 'lỗi riêng của ô 1', ...]
    $names = [];
    $msgs = [];
    foreach ((array)$fields as $k => $v) {
        if (is_string($k)) {
            $names[] = $k;
            $msgs[$k] = (string)$v;
        } else {
            $names[] = (string)$v;
        }
    }
    return [
        'data' => $data,
        'fields' => $names,
        'msgs' => (object)$msgs,
        'msg' => $msg,
        'fi' => isset($_POST['_fi']) ? (int)$_POST['_fi'] : null,
        'page' => basename($_SERVER['SCRIPT_NAME'] ?? '') . '|' . (string)($_GET['p'] ?? $_GET['a'] ?? ''),
    ];
}

/** Trang tự hiện lại form khi lỗi (không chuyển trang): đánh dấu ô sai. */
function form_error(string $msg, $fields = null): void
{
    $GLOBALS['qlq_old'] = form_snapshot($msg, $fields);
}

/** Dữ liệu cần điền lại vào form trên trang này (chỉ dùng 1 lần). */
function old_input(): ?array
{
    static $old = false;
    if ($old !== false) {
        return $old;
    }
    $old = $GLOBALS['qlq_old'] ?? null;
    if (!$old && !empty($_SESSION['old_input'])) {
        $o = $_SESSION['old_input'];
        unset($_SESSION['old_input']);
        $here = basename($_SERVER['SCRIPT_NAME'] ?? '') . '|' . (string)($_GET['p'] ?? $_GET['a'] ?? '');
        $old = ($o['page'] ?? '') === $here ? $o : null;
    }
    return $old ?: null;
}

/** Script điền lại form + tô đỏ ô sai. Gọi trước </body>. */
function form_keep_script(): string
{
    $old = old_input();
    $js = $old ? '<script>window.QLQ_OLD=' . json_encode($old, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' : '';
    return $js . '<script src="assets/form.js?v=' . APP_VERSION . '"></script>';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            http_response_code(413);
            exit('<meta charset="utf-8"><p style="font-family:sans-serif;padding:20px">File gửi lên quá lớn. Ảnh tối đa 3 MB. <a href="javascript:history.back()">Quay lại</a></p>');
        }
        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            http_response_code(400);
            exit('Phiên làm việc đã hết hạn. Vui lòng quay lại và thử lại.');
        }
    }
}

function post(string $key, $default = '')
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function normalize_phone(string $p): string
{
    $p = preg_replace('/\D+/', '', $p);
    if (str_starts_with($p, '84') && strlen($p) >= 11) {
        $p = '0' . substr($p, 2);
    }
    return $p;
}

function valid_phone(string $p): bool
{
    return (bool)preg_match('/^0\d{9,10}$/', $p);
}

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']])->fetch() ?: null;
            // Mật khẩu đã đổi ở nơi khác: phiên đăng nhập bằng mật khẩu cũ tự hết hiệu lực
            if ($u && isset($_SESSION['pv']) && (int)$_SESSION['pv'] !== (int)($u['pass_ver'] ?? 0)) {
                unset($_SESSION['uid'], $_SESSION['pv'], $_SESSION['impersonated_by'], $_SESSION['impersonate_shop']);
                $u = null;
            } elseif ($u && session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['pv'] = (int)($u['pass_ver'] ?? 0);
            }
        }
    }
    return $u;
}

function current_shop(): ?array
{
    static $s = false;
    if ($s === false) {
        $u = current_user();
        $s = $u ? (q('SELECT * FROM shops WHERE id = ?', [$u['shop_id']])->fetch() ?: null) : null;
    }
    return $s;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect(url('login'));
    }
    $shop = current_shop();
    if (($shop['status'] ?? 'active') !== 'active' && empty($_SESSION['impersonated_by'])) {
        $_SESSION = [];
        flash('Tài khoản tiệm đang bị khóa. Vui lòng liên hệ ' . setting('hotline', 'quản trị viên') . '.', 'err');
        redirect(url('login'));
    }
    if (empty($shop['onboarded']) && ($_GET['p'] ?? '') !== 'setup' && $u['role'] === 'owner') {
        redirect(url('setup'));
    }
    return $u;
}

function require_owner(): void
{
    $u = require_login();
    if ($u['role'] !== 'owner') {
        flash('Chỉ chủ quán mới dùng được chức năng này.', 'err');
        redirect(url('dashboard'));
    }
}

/** Quản trị hệ thống đang vào tiệm để hỗ trợ cài đặt (chế độ hỗ trợ). */
function is_support_mode(): bool
{
    return !empty($_SESSION['impersonated_by']);
}

/**
 * Ai được xem doanh thu, báo cáo, tổng tiền: chủ tiệm, hoặc nhân viên được chủ tiệm cho phép.
 * Quản trị hệ thống (chế độ hỗ trợ) không bao giờ xem được.
 */
function can_see_money(): bool
{
    $u = current_user();
    if (!$u || is_support_mode()) {
        return false;
    }
    return $u['role'] === 'owner' || !empty($u['can_view_revenue']);
}

/** Trang chứa doanh thu, hóa đơn, khách hàng: quản trị hệ thống không được vào. */
const SUPPORT_BLOCKED_PAGES = ['orders', 'order', 'report', 'customers', 'customer', 'pos', 'live', 'bookings', 'log', 'export', 'account', 'stock', 'cashbook', 'shift', 'packages', 'debts', 'deliveries', 'records', 'kitchen', 'equipment'];

function sid(): int
{
    return (int)current_shop()['id'];
}

function limit_of(string $key, ?array $shop = null): int
{
    $shop = $shop ?? current_shop();
    return PLAN_LIMITS[effective_plan($shop)][$key];
}

/** Số tháng tối đa mỗi lần xem Doanh thu / Sổ thu chi (mọi gói, mọi ngành). */
const RANGE_MAX_MONTHS = 3;

/**
 * Đọc "từ ngày – đến ngày" (Doanh thu, Sổ thu chi, Xuất Excel).
 * Chọn quá 3 tháng: giữ "đến ngày", lùi "từ ngày" về đúng 3 tháng và báo cho người xem.
 * Trả về [from, to, đã_bị_cắt].
 */
function date_range_from_get(?array $src = null): array
{
    $src = $src ?? $_GET;
    $today = date('Y-m-d');
    $from = (string)($src['from'] ?? date('Y-m-01'));
    $to = (string)($src['to'] ?? $today);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !strtotime($from)) $from = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || !strtotime($to)) $to = $today;
    if ($from > $to) [$from, $to] = [$to, $from];
    $min = date('Y-m-d', strtotime($to . ' -' . RANGE_MAX_MONTHS . ' months'));
    $cut = false;
    if ($from < $min) {
        flash('Chỉ chọn được tối đa ' . RANGE_MAX_MONTHS . ' tháng mỗi lần. App đã đổi thành ' . date('d/m/Y', strtotime($min)) . ' – ' . date('d/m/Y', strtotime($to))
            . '. Muốn xem đoạn trước đó, chọn lại từ ngày đến ngày trong ' . RANGE_MAX_MONTHS . ' tháng.', 'warn');
        $from = $min;
        $cut = true;
    }
    return [$from, $to, $cut];
}

/** Nút chọn nhanh khoảng ngày cho trang Doanh thu / Sổ thu chi. */
function date_range_chips(string $page): string
{
    $lm = strtotime('first day of last month');
    $opts = [
        'Hôm nay' => [date('Y-m-d'), date('Y-m-d')],
        '7 ngày' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
        'Tháng này' => [date('Y-m-01'), date('Y-m-d')],
        'Tháng trước' => [date('Y-m-01', $lm), date('Y-m-t', $lm)],
        '3 tháng gần nhất' => [date('Y-m-d', strtotime('-' . RANGE_MAX_MONTHS . ' months')), date('Y-m-d')],
    ];
    $out = '';
    foreach ($opts as $l => [$f, $t]) {
        $out .= '<a class="chip" href="' . h(url($page, ['from' => $f, 'to' => $t])) . '">' . h($l) . '</a>';
    }
    return $out;
}

function upgrade_note(string $what): string
{
    return 'Tiệm đã dùng tối đa ' . $what . '. Cần thêm, vui lòng nhắn mục Hỗ trợ.';
}

function industry_type(string $industry): string
{
    $g = INDUSTRIES[industry_key($industry)]['group'];
    return ['beauty' => 'salon', 'food' => 'restaurant', 'retail' => 'shop'][$g];
}

/** Nhóm món / dịch vụ của tiệm, theo thứ tự chủ tiệm sắp. */
function shop_groups(int $shopId): array
{
    return q('SELECT g.id, g.name, g.sort_order, (SELECT COUNT(*) FROM products p WHERE p.shop_id = g.shop_id AND p.category = g.name AND p.active = 1) AS n
              FROM product_groups g WHERE g.shop_id = ? ORDER BY g.sort_order, g.name', [$shopId])->fetchAll();
}

/** Tạo nhóm nếu chưa có (xếp cuối danh sách). Trả về tên đã chuẩn hóa. */
function group_ensure(int $shopId, string $name): string
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 60);
    if ($name !== '') {
        $max = (int)q('SELECT COALESCE(MAX(sort_order), 0) FROM product_groups WHERE shop_id = ?', [$shopId])->fetchColumn();
        q('INSERT IGNORE INTO product_groups (shop_id, name, sort_order) VALUES (?,?,?)', [$shopId, $name, $max + 1]);
    }
    return $name;
}

/** ORDER BY sản phẩm theo thứ tự nhóm chủ tiệm đã sắp (dùng với bảng products p). */
const GROUP_ORDER_SQL = '(SELECT g.sort_order FROM product_groups g WHERE g.shop_id = p.shop_id AND g.name = p.category) IS NULL, (SELECT g.sort_order FROM product_groups g WHERE g.shop_id = p.shop_id AND g.name = p.category), p.category, p.name';

/** Thêm danh mục mẫu theo ngành (bỏ qua mục đã có cùng tên). */
function seed_samples(int $shopId, string $industry): int
{
    $n = 0;
    $industry = industry_key($industry);
    $booking = !empty(INDUSTRIES[$industry]['booking']);
    foreach (INDUSTRIES[$industry]['samples'] as $row) {
        [$name, $cat, $price, $dur] = $row;
        $cat = group_ensure($shopId, (string)$cat);
        $isService = $booking && ($row[4] ?? 1) ? 1 : 0;
        if (q('SELECT 1 FROM products WHERE shop_id = ? AND name = ?', [$shopId, $name])->fetch()) {
            continue;
        }
        q('INSERT INTO products (shop_id, name, category, price, duration_min, is_service, image) VALUES (?,?,?,?,?,?,?)',
            [$shopId, $name, $cat, $price, $dur, $isService, guess_preset($name, $industry)]);
        $newId = (int)db()->lastInsertId();
        $n++;
        // Ăn uống: size / topping / ghi chú nhanh / nơi làm (bếp, pha chế)
        if (!empty(INDUSTRIES[$industry]['kitchen'])) {
            [$sz, $ex, $nt, $st] = INDUSTRIES[$industry]['sample_opts'][$name] ?? ['', '', '', INDUSTRIES[$industry]['station_default'] ?? 'kitchen'];
            $opts = ['size' => opt_parse($sz), 'extra' => opt_parse($ex), 'note' => opt_parse($nt, false)];
            q('UPDATE products SET options = ?, station = ? WHERE id = ?', [$sz . $ex . $nt !== '' ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null, $st, $newId]);
        }
        // Gói nhiều buổi / thẻ có hạn: [số buổi, số ngày, tên dịch vụ được trừ]
        if (!empty($row[5]) && !empty(INDUSTRIES[$industry]['packages'])) {
            [$ses, $days, $svc] = $row[5];
            $svcId = $svc !== '' ? q('SELECT id FROM products WHERE shop_id = ? AND name = ? LIMIT 1', [$shopId, $svc])->fetchColumn() : null;
            q('UPDATE products SET pkg_sessions = ?, pkg_days = ?, pkg_service_id = ? WHERE id = ?', [$ses, $days, $svcId ?: null, $newId]);
        }
    }
    return $n;
}

function booking_status_label(string $s): string
{
    return ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'done' => 'Hoàn thành', 'cancelled' => 'Đã hủy'][$s] ?? $s;
}

/** Các dịch vụ của một lịch hẹn (lịch cũ chỉ có product_id). */
function booking_ids(array $b): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($b['product_ids'] ?? ''))))));
    if (!$ids && !empty($b['product_id'])) {
        $ids = [(int)$b['product_id']];
    }
    return $ids;
}

/** Gắn tên tất cả dịch vụ đã chọn vào $row['pname'] (cách nhau bằng dấu phẩy). */
function bookings_with_services(array $rows, int $shopId): array
{
    $all = [];
    foreach ($rows as $r) {
        $all = array_merge($all, booking_ids($r));
    }
    $names = [];
    if ($all) {
        $all = array_values(array_unique($all));
        $in = implode(',', array_fill(0, count($all), '?'));
        foreach (q("SELECT id, name FROM products WHERE shop_id = ? AND id IN ($in)", array_merge([$shopId], $all))->fetchAll() as $p) {
            $names[(int)$p['id']] = $p['name'];
        }
    }
    foreach ($rows as &$r) {
        $list = array_values(array_filter(array_map(fn($id) => $names[$id] ?? null, booking_ids($r))));
        $r['pname'] = $list ? implode(', ', $list) : null;
    }
    unset($r);
    return $rows;
}

function find_or_create_customer(int $shopId, string $name, string $phone): int
{
    $c = q('SELECT id, name FROM customers WHERE shop_id = ? AND phone = ?', [$shopId, $phone])->fetch();
    if ($c) {
        if ($name !== '' && $c['name'] === 'Khách lẻ') {
            q('UPDATE customers SET name = ? WHERE id = ?', [$name, $c['id']]);
        }
        return (int)$c['id'];
    }
    q('INSERT INTO customers (shop_id, name, phone) VALUES (?, ?, ?)', [$shopId, $name !== '' ? $name : 'Khách lẻ', $phone]);
    return (int)db()->lastInsertId();
}

function bookings_this_month(int $shopId): int
{
    return (int)q(
        "SELECT COUNT(*) FROM bookings WHERE shop_id = ? AND status <> 'cancelled'
         AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')",
        [$shopId]
    )->fetchColumn();
}

/** Trả về danh sách khung giờ trống (H:i) trong ngày cho một dịch vụ/nhân viên. */
function free_slots(array $shop, string $date, int $duration, ?int $staffId): array
{
    $slot = max(10, (int)$shop['slot_minutes']);
    $duration = max($slot, $duration);
    $open = strtotime($date . ' ' . $shop['open_time']);
    $close = strtotime($date . ' ' . $shop['close_time']);
    if (!$open || !$close) {
        return [];
    }
    $capacity = max(1, (int)q(
        'SELECT COUNT(*) FROM users WHERE shop_id = ? AND active = 1 AND bookable = 1',
        [$shop['id']]
    )->fetchColumn());

    $rows = q(
        "SELECT staff_id, start_at, end_at FROM bookings
         WHERE shop_id = ? AND status IN ('pending','confirmed') AND DATE(start_at) = ?",
        [$shop['id'], $date]
    )->fetchAll();

    $out = [];
    $now = time();
    for ($t = $open; $t + $duration * 60 <= $close; $t += $slot * 60) {
        if ($t <= $now + 15 * 60) {
            continue;
        }
        $end = $t + $duration * 60;
        $overlap = 0;
        $staffBusy = false;
        foreach ($rows as $r) {
            if (strtotime($r['start_at']) < $end && strtotime($r['end_at']) > $t) {
                $overlap++;
                if ($staffId && (int)$r['staff_id'] === $staffId) {
                    $staffBusy = true;
                }
            }
        }
        if ($overlap < $capacity && !$staffBusy) {
            $out[] = date('H:i', $t);
        }
    }
    return $out;
}

/** Chọn nhân viên rảnh cho khung giờ (khi khách chọn "bất kỳ"). */
function pick_free_staff(int $shopId, string $start, string $end): ?int
{
    $ids = q('SELECT id FROM users WHERE shop_id = ? AND active = 1 AND bookable = 1 ORDER BY id', [$shopId])
        ->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $busy = q(
            "SELECT COUNT(*) FROM bookings WHERE shop_id = ? AND staff_id = ? AND status IN ('pending','confirmed')
             AND start_at < ? AND end_at > ?",
            [$shopId, $id, $end, $start]
        )->fetchColumn();
        if (!$busy) {
            return (int)$id;
        }
    }
    return null;
}

const BANKS = [
    '970436' => 'Vietcombank', '970415' => 'VietinBank', '970418' => 'BIDV', '970405' => 'Agribank',
    '970407' => 'Techcombank', '970422' => 'MB Bank', '970416' => 'ACB', '970432' => 'VPBank',
    '970423' => 'TPBank', '970403' => 'Sacombank', '970441' => 'VIB', '970437' => 'HDBank',
    '970443' => 'SHB', '970448' => 'OCB', '970426' => 'MSB', '970440' => 'SeABank',
    '970431' => 'Eximbank', '970449' => 'LPBank', '970428' => 'Nam A Bank', '970409' => 'Bac A Bank',
];

function vietqr_url(array $shop, int $amount, string $info): ?string
{
    if (empty($shop['bank_bin']) || empty($shop['bank_account'])) {
        return null;
    }
    return 'https://img.vietqr.io/image/' . rawurlencode($shop['bank_bin']) . '-' . rawurlencode($shop['bank_account'])
        . '-compact2.png?' . http_build_query([
            'amount' => $amount,
            'addInfo' => $info,
            'accountName' => $shop['bank_holder'] ?? '',
        ]);
}

/** Nội dung mã VietQR (chuẩn EMVCo/NAPAS) để tự vẽ QR, không cần dịch vụ ngoài. */
function vietqr_payload(array $shop, int $amount = 0, string $info = ''): ?string
{
    if (empty($shop['bank_bin']) || empty($shop['bank_account'])) {
        return null;
    }
    $f = function (string $id, string $v): string {
        return $id . str_pad((string)strlen($v), 2, '0', STR_PAD_LEFT) . $v;
    };
    $acc = preg_replace('/[^0-9A-Za-z]/', '', (string)$shop['bank_account']);
    $bank = $f('00', (string)$shop['bank_bin']) . $f('01', $acc);
    $s = $f('00', '01') . $f('01', $amount > 0 ? '12' : '11')
        . $f('38', $f('00', 'A000000727') . $f('01', $bank) . $f('02', 'QRIBFTTA'))
        . $f('53', '704');
    if ($amount > 0) {
        $s .= $f('54', (string)$amount);
    }
    $s .= $f('58', 'VN');
    $info = substr(preg_replace('/[^0-9A-Za-z ]/', '', $info), 0, 25);
    if ($info !== '') {
        $s .= $f('62', $f('08', $info));
    }
    $s .= '6304';
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $crc ^= ord($s[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
        }
    }
    return $s . sprintf('%04X', $crc);
}

function zalo_link(string $phone): string
{
    return 'https://zalo.me/' . rawurlencode($phone);
}

function slugify(string $s): string
{
    $map = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
    ];
    $s = mb_strtolower($s);
    foreach ($map as $ascii => $chars) {
        $s = str_replace(mb_str_split($chars), $ascii, $s);
    }
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 60) ?: 'quan';
}

// ---------- Bàn / ghế và QR gọi món (v0.3) ----------
function uses_seats(?array $shop = null): bool
{
    return feature('tables', $shop) || feature('qr', $shop);
}

/** Tên gọi nơi kinh doanh theo ngành, dùng ở trang khách xem (VD: "phòng khám", "tiệm"). */
function place_word(?array $shop = null): string
{
    $k = (string)(($shop ?? current_shop())['industry'] ?? '');
    $k = INDUSTRY_ALIASES[$k] ?? $k;
    return [
        'clinic' => 'phòng khám', 'gym' => 'phòng tập', 'hair' => 'tiệm', 'nail' => 'tiệm', 'spa' => 'tiệm',
        'vehicles' => 'tiệm', 'restaurant' => 'quán', 'cafe' => 'quán',
    ][$k] ?? 'cửa hàng';
}

function seat_word(?array $shop = null): string
{
    return industry($shop)['seat'] ?? 'Bàn';
}

function qr_sig(int $shopId, string $table): string
{
    return substr(hash_hmac('sha256', $shopId . '|' . $table, setting('app_secret', DB_PASS)), 0, 12);
}

function menu_url(array $shop, string $table): string
{
    $q = ['s' => $shop['slug']];
    if ($table !== '') {
        $q['t'] = $table;
        $q['k'] = qr_sig((int)$shop['id'], $table);
    }
    return base_url() . 'menu.php?' . http_build_query($q);
}

function next_order_code(int $sid): string
{
    // Bộ đếm riêng của tiệm, tăng nguyên tử: 2 máy tạo đơn cùng lúc vẫn ra 2 mã khác nhau
    q('UPDATE shops SET order_seq = LAST_INSERT_ID(order_seq + 1) WHERE id = ?', [$sid]);
    $n = (int)db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return 'HD' . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
}

// ---------- Bảo mật & nhật ký (v1.0) ----------
function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Số lần đã thử (kind + khóa) trong N phút gần nhất. */
function attempts_count(string $kind, string $k, int $minutes): int
{
    return (int)q('SELECT COUNT(*) FROM attempts WHERE kind = ? AND k = ? AND created_at >= NOW() - INTERVAL ? MINUTE',
        [$kind, $k, $minutes])->fetchColumn();
}

function attempt_add(string $kind, string $k): void
{
    q('INSERT INTO attempts (kind, k) VALUES (?, ?)', [$kind, mb_substr($k, 0, 120)]);
    if (random_int(1, 50) === 1) {
        q('DELETE FROM attempts WHERE created_at < NOW() - INTERVAL 2 DAY');
    }
}

function attempts_clear(string $kind, string $k): void
{
    q('DELETE FROM attempts WHERE kind = ? AND k = ?', [$kind, $k]);
}

/** Số phút còn bị khóa đăng nhập (0 = không khóa). Sai 5 lần / 1 tài khoản hoặc 30 lần / 1 mạng trong 15 phút. */
function login_locked_minutes(string $kind, string $account): int
{
    $byAcc = attempts_count($kind, $account, 15) >= LOGIN_MAX_FAILS;
    $byIp = attempts_count($kind . '_ip', client_ip(), 15) >= LOGIN_MAX_FAILS_IP;
    if (!$byAcc && !$byIp) {
        return 0;
    }
    $first = q('SELECT MIN(created_at) FROM (SELECT created_at FROM attempts WHERE kind = ? AND k = ? AND created_at >= NOW() - INTERVAL 15 MINUTE ORDER BY created_at DESC LIMIT ' . ($byAcc ? LOGIN_MAX_FAILS : LOGIN_MAX_FAILS_IP) . ') t',
        $byAcc ? [$kind, $account] : [$kind . '_ip', client_ip()])->fetchColumn();
    $left = $first ? (int)ceil((strtotime($first) + 15 * 60 - time()) / 60) : 15;
    return max(1, min(15, $left));
}

function login_failed(string $kind, string $account): void
{
    attempt_add($kind, $account);
    attempt_add($kind . '_ip', client_ip());
}

const PAPER_SIZES = ['a6' => 'A6 (máy in văn phòng, 105 × 148 mm)', '80' => 'Giấy cuộn 80mm (máy in nhiệt K80)', '58' => 'Giấy cuộn 58mm (máy in nhiệt K58)'];
const LOGIN_MAX_FAILS = 5;
const LOGIN_MAX_FAILS_IP = 30;

const LOG_ACTIONS = [
    'login' => 'Đăng nhập', 'order_new' => 'Tạo hóa đơn', 'order_paid' => 'Thu tiền', 'discount' => 'Giảm giá',
    'item_remove' => 'Bớt / xóa món', 'order_cancel' => 'Hủy hóa đơn', 'price' => 'Đổi giá', 'product' => 'Danh mục',
    'staff' => 'Nhân viên', 'bank' => 'Tài khoản ngân hàng', 'settings' => 'Cài đặt', 'password' => 'Mật khẩu',
    'export' => 'Xuất dữ liệu', 'support' => 'Quản trị hỗ trợ', 'stock' => 'Kho hàng', 'cash' => 'Thu chi', 'shift' => 'Ca làm việc', 'package' => 'Gói / thẻ', 'debt' => 'Công nợ', 'payment' => 'Thu cọc / thu nợ', 'delivery' => 'Giao hàng', 'record' => 'Hồ sơ khách', 'table' => 'Chuyển / gộp / tách bàn',
];

/** Ghi nhật ký hoạt động của tiệm (ai làm gì, lúc nào). Không bao giờ làm hỏng thao tác chính. */
function log_activity(string $action, string $detail = '', ?int $orderId = null, ?int $shopId = null, ?array $user = null): void
{
    try {
        $user = $user ?? current_user();
        $shopId = $shopId ?? ($user ? (int)$user['shop_id'] : 0);
        if (!$shopId) {
            return;
        }
        $name = $user['name'] ?? '';
        if (is_support_mode()) {
            $name = 'Quản trị hệ thống (hỗ trợ)';
        }
        q('INSERT INTO activity_log (shop_id, user_id, user_name, action, detail, order_id) VALUES (?,?,?,?,?,?)',
            [$shopId, is_support_mode() ? null : ($user['id'] ?? null), mb_substr($name, 0, 120), $action, mb_substr($detail, 0, 255) ?: null, $orderId]);
    } catch (Throwable $e) {
        error_log('log_activity: ' . $e->getMessage());
    }
}

/** Mức giảm giá tối đa (đồng) người đang đăng nhập được phép cho một hóa đơn. */
function max_discount_for(int $subtotal): int
{
    $u = current_user();
    if (!$u || $u['role'] === 'owner') {
        return $subtotal;
    }
    $pct = (int)(current_shop()['staff_max_discount'] ?? 0);
    return (int)floor($subtotal * min(100, $pct) / 100);
}

/** Nhân viên có được bớt / xóa món trong hóa đơn chưa thu tiền không. */
function can_remove_items(): bool
{
    $u = current_user();
    return $u && ($u['role'] === 'owner' || !empty(current_shop()['staff_can_remove']));
}

/** Tính lại tạm tính, tổng tiền từ các dòng món. */
function recalc_order(int $oid): void
{
    $sub = (int)q('SELECT COALESCE(SUM(amount),0) FROM order_items WHERE order_id = ?', [$oid])->fetchColumn();
    q('UPDATE orders SET subtotal = ?, discount = LEAST(discount, ?), total = ? - LEAST(discount, ?), updated_at = NOW() WHERE id = ?',
        [$sub, $sub, $sub, $sub, $oid]);
}

/**
 * Đơn chưa thanh toán đang mở của một bàn.
 * Bàn có khách cho tới khi hóa đơn được thu tiền, ghi nợ, hủy hoặc chuyển / gộp sang bàn khác (không tự trống theo giờ).
 */
function open_order_for_table(int $sid, string $table): ?array
{
    if ($table === '') {
        return null;
    }
    return q(
        "SELECT * FROM orders WHERE shop_id = ? AND table_no = ? AND status = 'unpaid' ORDER BY id DESC LIMIT 1",
        [$sid, $table]
    )->fetch() ?: null;
}

/** Các hóa đơn đang mở có gắn bàn (bàn đang có khách). */
function open_table_orders(int $sid, int $exceptId = 0): array
{
    return q(
        "SELECT id, table_no, total, created_at FROM orders WHERE shop_id = ? AND status = 'unpaid' AND table_no IS NOT NULL AND id <> ? ORDER BY created_at",
        [$sid, $exceptId]
    )->fetchAll();
}

/**
 * Thêm món vào đơn đang mở của bàn, hoặc tạo đơn mới.
 * $lines: [[product_id, name, price, qty, note], ...]
 */
function add_to_table_order(int $sid, string $table, array $lines, string $source, ?int $customerId, ?string $note, bool $markNew): array
{
    db()->beginTransaction();
    $o = $table !== '' ? open_order_for_table($sid, $table) : null;
    if (!$o) {
        q(
            "INSERT INTO orders (shop_id, code, customer_id, table_no, source, subtotal, discount, total, payment_method, status, note, token, updated_at)
             VALUES (?,?,?,?,?,0,0,0,'cash','unpaid',?,?,NOW())",
            [$sid, next_order_code($sid), $customerId, $table !== '' ? $table : null, $source, $note, bin2hex(random_bytes(16))]
        );
        $oid = (int)db()->lastInsertId();
    } else {
        $oid = (int)$o['id'];
        if ($customerId && !$o['customer_id']) {
            q('UPDATE orders SET customer_id = ? WHERE id = ?', [$customerId, $oid]);
        }
        if ($note) {
            q('UPDATE orders SET note = CONCAT_WS(" | ", note, ?) WHERE id = ?', [$note, $oid]);
        }
    }
    foreach ($lines as [$pid, $name, $price, $qty, $itemNote]) {
        q('INSERT INTO order_items (order_id, product_id, name, price, qty, amount, is_new, note) VALUES (?,?,?,?,?,?,?,?)',
            [$oid, $pid, $name, $price, $qty, $price * $qty, $markNew ? 1 : 0, $itemNote ?: null]);
    }
    recalc_order($oid);
    kitchen_queue($oid);
    db()->commit();
    return q('SELECT * FROM orders WHERE id = ?', [$oid])->fetch();
}

// ---------- Ảnh dịch vụ / món (v0.4) ----------
/** Đường dẫn ảnh để hiển thị, hoặc null nếu chưa có ảnh. */
function product_img(?string $image): ?string
{
    if (!$image) {
        return null;
    }
    if (str_starts_with($image, 'preset:')) {
        $k = substr($image, 7);
        return isset(PRESETS[$k]) ? 'assets/presets/' . $k . '.jpg?v=' . APP_VERSION : null;
    }
    return preg_match('#^uploads/(\d+)/([a-f0-9]{20})\.jpg$#', $image, $m) ? 'img.php?f=' . $m[1] . '/' . $m[2] : null;
}

/** Tìm ảnh có sẵn phù hợp theo tên dịch vụ / món. */
function guess_preset(string $name, string $industry): ?string
{
    $n = mb_strtolower($name);
    $keys = PRESET_KEYWORDS;
    uksort($keys, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $groups = INDUSTRY_PRESET_GROUPS[industry_key($industry)] ?? [];
    $fallback = null;
    foreach ($keys as $kw => $preset) {
        if (preg_match('/(^|[^\p{L}])' . preg_quote($kw, '/') . '($|[^\p{L}])/u', $n)) {
            $g = explode('-', $preset)[0];
            if (in_array($g, $groups, true)) {
                return 'preset:' . $preset;
            }
            $fallback = $fallback ?? 'preset:' . $preset;
        }
    }
    return $fallback;
}

function delete_upload(?string $image): void
{
    if ($image && !str_starts_with($image, 'preset:') && product_img($image)) {
        @unlink(DATA_DIR . '/' . $image);
        @unlink(APP_ROOT . '/' . $image);
    }
}

/**
 * Lưu ảnh tải lên: chỉ JPG/PNG/WebP, tối đa IMG_MAX_BYTES, thu nhỏ còn IMG_MAX_SIDE px, lưu thành JPG.
 * Trả về [đường dẫn, null] hoặc [null, thông báo lỗi].
 */
function save_upload(array $file, int $shopId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > IMG_MAX_BYTES) {
        return [null, 'Ảnh quá lớn. Tối đa ' . (IMG_MAX_BYTES / 1024 / 1024) . ' MB.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Tải ảnh lên không thành công, vui lòng thử lại.'];
    }
    if (!function_exists('imagecreatetruecolor')) {
        return [null, 'Máy chủ chưa bật thư viện xử lý ảnh (GD). Vui lòng dùng ảnh có sẵn.'];
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng'];
    if (defined('IMAGETYPE_WEBP') && function_exists('imagecreatefromwebp')) {
        $types[IMAGETYPE_WEBP] = 'imagecreatefromwebp';
    }
    if (!$info || !isset($types[$info[2]])) {
        return [null, 'Chỉ nhận ảnh JPG, PNG hoặc WebP.'];
    }
    [$w, $h] = $info;
    if ($w < 50 || $h < 50 || $w * $h > 40000000) {
        return [null, 'Kích thước ảnh không phù hợp (tối thiểu 50px, tối đa 40 megapixel).'];
    }
    $src = @$types[$info[2]]($file['tmp_name']);
    if (!$src) {
        return [null, 'Không đọc được ảnh, vui lòng chọn ảnh khác.'];
    }
    $scale = min(1, IMG_MAX_SIDE / max($w, $h));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // nền trắng cho ảnh PNG trong suốt
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dir = DATA_DIR . '/uploads/' . $shopId;
    ensure_data_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return [null, 'Không tạo được thư mục lưu ảnh. Kiểm tra quyền ghi thư mục uploads.'];
    }
    $rel = 'uploads/' . $shopId . '/' . bin2hex(random_bytes(10)) . '.jpg';
    $ok = imagejpeg($dst, DATA_DIR . '/' . $rel, 82);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok ? [$rel, null] : [null, 'Không lưu được ảnh.'];
}

/** Ảnh dạng thẻ <img>, hoặc ô màu có chữ cái đầu khi chưa có ảnh. */
function product_thumb(array $p, string $class = 'thumb'): string
{
    $src = product_img($p['image'] ?? null);
    if ($src) {
        return '<img class="' . $class . '" src="' . h($src) . '" alt="" loading="lazy">';
    }
    return '<span class="' . $class . ' noimg">' . h(mb_strtoupper(mb_substr($p['name'], 0, 1))) . '</span>';
}
