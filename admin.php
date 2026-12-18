<?php
/** Trang quản trị hệ thống: quản lý các tiệm đăng ký sử dụng. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/backup.php';
check_schema();
csrf_check();

function admin(): ?array
{
    static $a = false;
    if ($a === false) {
        $a = !empty($_SESSION['admin_id']) ? (q('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin_id']])->fetch() ?: null) : null;
    }
    return $a;
}

function aurl(string $a, array $params = []): string
{
    return 'admin.php?' . http_build_query(array_merge(['a' => $a], $params));
}

function admin_start(string $title): void
{
    $a = $_GET['a'] ?? 'home';
    ?><!DOCTYPE html><html lang="vi"><head><?php head_tags($title . ' · Quản trị ' . brand()); ?><meta name="robots" content="noindex"></head><body class="admin <?= admin() ? 'app' : 'auth' ?>">
<?php if (admin()):
    $items = [];
    foreach (['home' => ['Tổng quan', 'home'], 'shops' => ['Danh sách tiệm', 'shop'], 'new' => ['Tạo tiệm mới', 'plus'], 'settings' => ['Cài đặt hệ thống', 'settings']] as $k => [$l, $ic]) {
        $items[$k] = [$l, $ic, aurl($k), $a === $k, false];
    }
    $items['site'] = ['Xem trang chủ', 'external', 'index.php', false, false];
    shell_start('<a class="brand" href="' . aurl('home') . '"><img class="brand-logo" src="assets/logo.svg" alt="" width="40" height="40"><b>Quản trị</b></a>', brand(), $items, [$items['home'], $items['shops'], $items['new']], admin()['name'], aurl('logout'), $items[$a][0] ?? $title, true);
else: ?>
<div class="auth-brand"><a href="index.php"><?= brand_html() ?></a></div>
<?php endif; ?>
<main class="wrap">
<?php foreach (flash() as [$type, $msg]): ?><div class="flash <?= h($type) ?>"><?= h($msg) ?></div><?php endforeach;
}

function admin_end(): void
{
    echo '</main><footer class="foot">' . h(brand()) . ' v' . APP_VERSION . '</footer>' . (!empty($GLOBALS['qlq_shell']) ? '</div></div>' : '') . form_keep_script() . '</body></html>';
}

$a = $_GET['a'] ?? 'home';

// ---------- Đăng nhập ----------
if ($a === 'stop_impersonate') {
    $adminId = $_SESSION['impersonated_by'] ?? null;
    $back = $_SESSION['impersonate_shop'] ?? null;
    unset($_SESSION['uid'], $_SESSION['pv'], $_SESSION['impersonated_by'], $_SESSION['impersonate_shop']);
    if ($adminId) {
        $_SESSION['admin_id'] = $adminId;
    }
    redirect($back ? aurl('shop', ['id' => $back]) : aurl('home'));
}
if ($a === 'logout') {
    unset($_SESSION['admin_id']);
    redirect(aurl('login'));
}
if (!admin()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $uname = strtolower(post('username'));
        if ($wait = login_locked_minutes('admin', $uname)) {
            $err = 'Sai mật khẩu quá nhiều lần. Vui lòng thử lại sau ' . $wait . ' phút.';
        } else {
            $ad = q('SELECT * FROM admins WHERE username = ?', [$uname])->fetch();
            if ($ad && password_verify((string)($_POST['password'] ?? ''), $ad['password_hash'])) {
                attempts_clear('admin', $uname);
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$ad['id'];
                redirect(aurl('home'));
            }
            login_failed('admin', $uname);
            $err = 'Sai tên đăng nhập hoặc mật khẩu.';
            usleep(500000);
        }
    }
    admin_start('Đăng nhập quản trị'); ?>
    <div class="narrow"><h1>Đăng nhập quản trị</h1>
      <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
      <?php if (!q('SELECT COUNT(*) FROM admins')->fetchColumn()): ?><div class="flash err">Chưa có tài khoản quản trị. Mở <a href="upgrade.php">upgrade.php</a> để tạo.</div><?php endif; ?>
      <form method="post" class="card"><?= csrf_field() ?>
        <label>Tên đăng nhập<input name="username" required autocomplete="username"></label>
        <label>Mật khẩu<input name="password" type="password" required autocomplete="current-password"></label>
        <button class="btn full">Đăng nhập</button></form></div>
    <?php admin_end();
    exit;
}

/** Xóa vĩnh viễn một tiệm: hóa đơn, lịch hẹn, khách, danh mục, tài khoản và ảnh tải lên. */
function delete_shop_data(int $id): void
{
    db()->beginTransaction();
    q('DELETE oi FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.shop_id = ?', [$id]);
    foreach (['bookings', 'orders', 'customers', 'products', 'users', 'stock_moves', 'recipes', 'cashbook', 'shifts', 'customer_packages', 'package_uses', 'order_payments', 'visit_records', 'product_groups', 'equipment'] as $t) {
        q("DELETE FROM $t WHERE shop_id = ?", [$id]);
    }
    q('DELETE FROM activity_log WHERE shop_id = ?', [$id]);
    q('DELETE FROM password_requests WHERE shop_id = ?', [$id]);
    q('DELETE FROM shops WHERE id = ?', [$id]);
    db()->commit();
    // Ảnh của tiệm: DATA_DIR/uploads/<id>/ (và thư mục cũ trong code, nếu còn)
    foreach ([DATA_DIR . '/uploads/' . $id, APP_ROOT . '/uploads/' . $id] as $dir) {
        if (is_dir($dir)) {
            foreach (glob($dir . '/*') ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($dir);
        }
    }
}

// ---------- Hành động POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('action');
    $id = (int)post('id', 0);

    if ($act === 'save_shop' && $id) {
        $industry = isset(INDUSTRIES[post('industry')]) ? post('industry') : 'hair';
        $plan = isset(PLAN_LIMITS[post('plan')]) ? post('plan') : 'free';
        $exp = post('plan_expires');
        $exp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) ? $exp : null;
        $slug = slugify(post('slug') ?: post('name'));
        if (q('SELECT 1 FROM shops WHERE slug = ? AND id <> ?', [$slug, $id])->fetch()) {
            flash('Link đặt lịch "' . $slug . '" đã có tiệm khác dùng.', 'err', 'slug');
            redirect(aurl('shop', ['id' => $id]));
        }
        q(
            'UPDATE shops SET name=?, slug=?, industry=?, type=?, phone=?, address=?, plan=?, plan_expires=?, status=?, booking_enabled=?, table_count=?, admin_note=? WHERE id=?',
            [
                post('name'), $slug, $industry, industry_type($industry), normalize_phone(post('phone')) ?: null, post('address') ?: null,
                $plan, $plan === 'free' ? null : $exp, post('status') === 'locked' ? 'locked' : 'active',
                post('booking_enabled') === '1' ? 1 : 0, max(0, min(200, (int)post('table_count'))), post('admin_note') ?: null, $id,
            ]
        );
        flash('Đã lưu thông tin tiệm.');
        redirect(aurl('shop', ['id' => $id]));
    }
    if ($act === 'delete_shop' && $id) {
        $shop = q('SELECT id, name FROM shops WHERE id = ?', [$id])->fetch();
        if (!$shop) {
            flash('Không tìm thấy tiệm.', 'err');
            redirect(aurl('shops'));
        }
        $typed = trim(preg_replace('/\s+/u', ' ', post('confirm_name')));
        $real = trim(preg_replace('/\s+/u', ' ', $shop['name']));
        if (mb_strtolower($typed) !== mb_strtolower($real)) {
            flash('Tên tiệm gõ vào không khớp. Chưa xóa gì.', 'err');
            redirect(aurl('shop', ['id' => $id]));
        }
        if (!password_verify((string)($_POST['admin_password'] ?? ''), admin()['password_hash'])) {
            usleep(500000);
            flash('Mật khẩu quản trị không đúng. Chưa xóa gì.', 'err');
            redirect(aurl('shop', ['id' => $id]));
        }
        // Sao lưu ngay trước khi xóa, để còn đường lấy lại nếu xóa nhầm
        if (backup_ready() === null) {
            run_backup('trước khi xóa tiệm ' . $shop['name']);
        }
        delete_shop_data($id);
        flash('Đã xóa vĩnh viễn tiệm "' . $shop['name'] . '" cùng toàn bộ dữ liệu và ảnh.');
        redirect(aurl('shops'));
    }
    if ($act === 'reset_password' && $id) {
        $uid = (int)post('user_id');
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 6) {
            flash('Mật khẩu cần ít nhất 6 ký tự.', 'err', 'password');
        } else {
            q('UPDATE users SET password_hash = ?, pass_ver = pass_ver + 1 WHERE id = ? AND shop_id = ?', [password_hash($pass, PASSWORD_DEFAULT), $uid, $id]);
            q("UPDATE password_requests SET status = 'done', handled_at = NOW() WHERE user_id = ? AND status = 'pending'", [$uid]);
            $who = q('SELECT * FROM users WHERE id = ? AND shop_id = ?', [$uid, $id])->fetch();
            if ($who) {
                log_activity('password', 'Quản trị hệ thống đặt lại mật khẩu cho ' . $who['name'], null, $id, ['id' => null, 'name' => 'Quản trị hệ thống']);
                attempts_clear('login', $who['phone']);
            }
            flash('Đã đặt lại mật khẩu. Hãy gửi mật khẩu mới cho chủ tiệm qua Zalo và nhắc họ đổi lại trong mục "Tài khoản của tôi".');
        }
        redirect(aurl('shop', ['id' => $id]));
    }
    if ($act === 'dismiss_request') {
        q("UPDATE password_requests SET status = 'dismissed', handled_at = NOW() WHERE id = ?", [(int)post('request_id')]);
        flash('Đã bỏ qua yêu cầu.');
        redirect(aurl('home'));
    }
    if ($act === 'samples' && $id) {
        $s = q('SELECT industry FROM shops WHERE id = ?', [$id])->fetch();
        $n = $s ? seed_samples($id, $s['industry']) : 0;
        flash("Đã thêm $n mục mẫu.");
        redirect(aurl('shop', ['id' => $id]));
    }
    if ($act === 'impersonate' && $id) {
        $owner = q("SELECT id FROM users WHERE shop_id = ? AND role = 'owner' ORDER BY id LIMIT 1", [$id])->fetchColumn();
        if ($owner) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$owner;
            $_SESSION['impersonated_by'] = (int)admin()['id'];
            unset($_SESSION['pv']);
            $_SESSION['impersonate_shop'] = $id;
            log_activity('support', 'Quản trị hệ thống (' . admin()['name'] . ') vào hỗ trợ cài đặt', null, $id, ['id' => null, 'name' => 'Quản trị hệ thống']);
            redirect(url('dashboard'));
        }
        flash('Tiệm không có chủ tiệm.', 'err');
        redirect(aurl('shop', ['id' => $id]));
    }
    if ($act === 'create_shop') {
        $ind = post('industry');
        $phone = normalize_phone(post('phone'));
        $pass = (string)($_POST['password'] ?? '');
        $name = post('name');
        $bad = !isset(INDUSTRIES[$ind]) ? ['Chọn ngành nghề của tiệm.', 'industry']
            : (mb_strlen($name) < 2 ? ['Vui lòng nhập tên tiệm.', 'name']
            : (mb_strlen(post('owner_name')) < 2 ? ['Vui lòng nhập tên chủ tiệm.', 'owner_name']
            : (!valid_phone($phone) ? ['Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).', 'phone']
            : (strlen($pass) < 6 ? ['Mật khẩu cần ít nhất 6 ký tự.', 'password'] : null))));
        if ($bad) {
            flash($bad[0], 'err', $bad[1]);
            redirect(aurl('new'));
        }
        if (q('SELECT 1 FROM users WHERE phone = ?', [$phone])->fetch()) {
            flash('Số điện thoại này đã có tài khoản.', 'err', 'phone');
            redirect(aurl('new'));
        }
        $base = slugify($name);
        $slug = $base;
        $i = 2;
        while (q('SELECT 1 FROM shops WHERE slug = ?', [$slug])->fetch()) {
            $slug = $base . '-' . $i++;
        }
        db()->beginTransaction();
        q(
            'INSERT INTO shops (name, slug, type, industry, phone, address, onboarded, booking_enabled, table_count) VALUES (?,?,?,?,?,?,1,?,?)',
            [$name, $slug, industry_type($ind), $ind, $phone, post('address') ?: null, INDUSTRIES[$ind]['booking'] ? 1 : 0, INDUSTRIES[$ind]['tables'] ? 10 : 0]
        );
        $sid = (int)db()->lastInsertId();
        q(
            "INSERT INTO users (shop_id, name, phone, password_hash, role, bookable) VALUES (?,?,?,?, 'owner', ?)",
            [$sid, post('owner_name'), $phone, password_hash($pass, PASSWORD_DEFAULT), INDUSTRIES[$ind]['booking'] ? 1 : 0]
        );
        db()->commit();
        if (post('samples') === '1') {
            seed_samples($sid, $ind);
        }
        flash('Đã tạo tiệm. Gửi cho chủ tiệm số điện thoại và mật khẩu để đăng nhập.');
        redirect(aurl('shop', ['id' => $sid]));
    }
    if ($act === 'settings') {
        foreach (['support_zalo_group', 'support_zalo_oa'] as $k) {
            $v = trim(post($k));
            if ($v !== '' && !preg_match('~^https://[^\s<>"]+$~i', $v)) {
                flash('Link Zalo phải bắt đầu bằng https:// (VD: https://zalo.me/g/abcxyz).', 'err', $k);
                redirect(aurl('settings') . '#support');
            }
        }
        foreach (['brand_name', 'tagline', 'hotline', 'zalo', 'support_zalo_group', 'support_zalo_oa', 'support_hours'] as $k) {
            set_setting($k, mb_substr(trim(post($k)), 0, 200));
        }
        set_setting('support_note', mb_substr(trim(post('support_note')), 0, 500));
        flash('Đã lưu cài đặt hệ thống.');
        redirect(aurl('settings'));
    }
    if ($act === 'backup_settings') {
        $email = trim(post('backup_email'));
        $pass = (string)($_POST['backup_zip_pass'] ?? '');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Email nhận sao lưu không đúng.', 'err', 'backup_email');
            redirect(aurl('settings') . '#backup');
        }
        if ($pass !== '' && strlen($pass) < 8) {
            flash('Mật khẩu file sao lưu cần ít nhất 8 ký tự.', 'err', 'backup_zip_pass');
            redirect(aurl('settings') . '#backup');
        }
        set_setting('backup_email', mb_substr($email, 0, 200));
        if ($pass !== '') {
            set_setting('backup_zip_pass', $pass);
        }
        // Tên miền gửi email: lấy theo trang đang mở (bỏ "app." / "www.")
        $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $host = preg_replace('/^(app|www)\./', '', $host);
        if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) {
            set_setting('backup_mail_domain', $host);
        }
        flash('Đã lưu cài đặt sao lưu.');
        redirect(aurl('settings') . '#backup');
    }
    if ($act === 'backup_now') {
        $r = run_backup('admin');
        flash($r['msg'], $r['ok'] ? 'ok' : 'err');
        redirect(aurl('settings') . '#backup');
    }
    if ($act === 'my_password') {
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 8) {
            flash('Mật khẩu quản trị cần ít nhất 8 ký tự.', 'err', 'password');
        } else {
            q('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), admin()['id']]);
            flash('Đã đổi mật khẩu.');
        }
        redirect(aurl('settings'));
    }
    if ($act === 'add_admin') {
        $user = strtolower(post('username'));
        $pass = (string)($_POST['password'] ?? '');
        if (post('name') === '') {
            flash('Vui lòng nhập tên.', 'err', 'name');
        } elseif (!preg_match('/^[a-z0-9_.]{3,60}$/', $user)) {
            flash('Tên đăng nhập 3-60 ký tự (chữ a-z không dấu, số).', 'err', 'username');
        } elseif (strlen($pass) < 8) {
            flash('Mật khẩu quản trị cần ít nhất 8 ký tự.', 'err', 'password');
        } elseif (q('SELECT 1 FROM admins WHERE username = ?', [$user])->fetch()) {
            flash('Tên đăng nhập đã tồn tại.', 'err', 'username');
        } else {
            q('INSERT INTO admins (name, username, password_hash) VALUES (?,?,?)', [post('name'), $user, password_hash($pass, PASSWORD_DEFAULT)]);
            flash('Đã thêm quản trị viên.');
        }
        redirect(aurl('settings'));
    }
    redirect(aurl('home'));
}

// ---------- Tải bản sao lưu ----------
if ($a === 'backup_dl') {
    $name = basename((string)($_GET['f'] ?? ''));
    $file = backup_dir() . '/' . $name;
    if (!preg_match('/^gofaviet-db-[0-9-]+\.zip$/', $name) || !is_file($file)) {
        flash('Không tìm thấy file sao lưu.', 'err');
        redirect(aurl('settings') . '#backup');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

/** Cảnh báo khi sao lưu tự động chưa cài hoặc đã ngừng chạy. */
function backup_warning(): string
{
    $last = (int)setting('backup_last_ok', '0');
    if (backup_ready() !== null) {
        return 'Sao lưu tự động chưa cài đặt.';
    }
    if ($last === 0) {
        return 'Sao lưu tự động chưa chạy lần nào. Kiểm tra Cron Job trong hPanel.';
    }
    if ($last < time() - 2 * 86400) {
        return 'Sao lưu tự động đã ngừng ' . floor((time() - $last) / 86400) . ' ngày. Kiểm tra Cron Job trong hPanel.';
    }
    return '';
}

// ---------- Trang ----------
if ($a === 'home') {
    $total = (int)q('SELECT COUNT(*) FROM shops')->fetchColumn();
    $week = (int)q('SELECT COUNT(*) FROM shops WHERE created_at >= NOW() - INTERVAL 7 DAY')->fetchColumn();
    $active7 = (int)q('SELECT COUNT(*) FROM shops WHERE last_active_at >= NOW() - INTERVAL 7 DAY')->fetchColumn();
    $paid = (int)q("SELECT COUNT(*) FROM shops WHERE plan <> 'free' AND (plan_expires IS NULL OR plan_expires >= CURDATE())")->fetchColumn();
    $byInd = q('SELECT industry, COUNT(*) n FROM shops GROUP BY industry ORDER BY n DESC')->fetchAll();
    $expiring = q("SELECT id, name, plan, plan_expires FROM shops WHERE plan <> 'free' AND plan_expires BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY ORDER BY plan_expires")->fetchAll();
    $recent = q('SELECT s.*, u.name owner FROM shops s LEFT JOIN users u ON u.shop_id = s.id AND u.role = \'owner\' ORDER BY s.id DESC LIMIT 10')->fetchAll();
    $resets = q("SELECT r.id, r.created_at, r.shop_id, s.name shop, u.name, u.phone FROM password_requests r
        JOIN shops s ON s.id = r.shop_id JOIN users u ON u.id = r.user_id WHERE r.status = 'pending' ORDER BY r.id DESC LIMIT 50")->fetchAll();
    admin_start('Tổng quan'); ?>
    <h1>Tổng quan hệ thống</h1>
    <?php if ($bw = backup_warning()): ?><div class="flash err">⚠️ <?= h($bw) ?> <a href="<?= h(aurl('settings')) ?>#backup">Xem cài đặt sao lưu</a></div><?php endif; ?>
    <?php if ($resets): ?>
    <div class="card reset-box">
      <h3 style="margin-top:0">🔑 Chủ tiệm cần lấy lại mật khẩu (<?= count($resets) ?>)</h3>
      <p class="muted small">Gọi hoặc nhắn Zalo đúng số điện thoại đăng ký để xác minh là chủ tiệm, rồi bấm "Đặt mật khẩu mới" và gửi mật khẩu cho họ.</p>
      <table class="tbl">
        <?php foreach ($resets as $r): ?>
        <tr><td><b><?= h($r['name']) ?></b><br><span class="muted"><?= h($r['shop']) ?></span></td>
          <td><?= h($r['phone']) ?><br><a target="_blank" href="<?= h(zalo_link($r['phone'])) ?>">Nhắn Zalo</a></td>
          <td class="muted"><?= date('H:i d/m', strtotime($r['created_at'])) ?></td>
          <td class="r"><a class="btn small" href="<?= aurl('shop', ['id' => $r['shop_id']]) ?>#tai-khoan">Đặt mật khẩu mới</a>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= $r['id'] ?>"><button class="link" name="action" value="dismiss_request">Bỏ qua</button></form></td></tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php endif; ?>
    <div class="stats">
      <div class="stat"><span>Tổng số tiệm</span><b><?= $total ?></b></div>
      <div class="stat"><span>Đăng ký 7 ngày qua</span><b><?= $week ?></b></div>
      <div class="stat"><span>Hoạt động 7 ngày qua</span><b><?= $active7 ?></b></div>
      <div class="stat"><span>Đang dùng gói trả phí</span><b><?= $paid ?></b></div>
    </div>
    <h2>Theo ngành</h2>
    <div class="chips"><?php foreach ($byInd as $r): ?><a class="chip" href="<?= aurl('shops', ['industry' => $r['industry']]) ?>"><?= INDUSTRIES[$r['industry']]['icon'] ?? '' ?> <?= h(INDUSTRIES[$r['industry']]['name'] ?? $r['industry']) ?>: <b><?= $r['n'] ?></b></a><?php endforeach; ?></div>
    <?php if ($expiring): ?>
      <h2>Gói sắp hết hạn (7 ngày tới)</h2>
      <table class="tbl"><?php foreach ($expiring as $r): ?><tr><td><a href="<?= aurl('shop', ['id' => $r['id']]) ?>"><?= h($r['name']) ?></a></td><td><?= h(PLAN_NAMES[$r['plan']] ?? $r['plan']) ?></td><td><?= date('d/m/Y', strtotime($r['plan_expires'])) ?></td></tr><?php endforeach; ?></table>
    <?php endif; ?>
    <h2>Tiệm mới đăng ký</h2>
    <?php include_shop_table($recent); ?>
    <?php admin_end();
    exit;
}

function include_shop_table(array $rows): void
{ ?>
    <table class="tbl">
      <tr><th>Tiệm</th><th>Ngành</th><th>Chủ tiệm</th><th>Gói</th><th>Trạng thái</th><th>Đăng ký</th><th>Hoạt động</th></tr>
      <?php foreach ($rows as $r): ?>
      <tr class="<?= $r['status'] === 'locked' ? 'off' : '' ?>">
        <td><a href="<?= aurl('shop', ['id' => $r['id']]) ?>"><b><?= h($r['name']) ?></b></a></td>
        <td><?= INDUSTRIES[$r['industry']]['icon'] ?? '' ?> <?= h(INDUSTRIES[$r['industry']]['name'] ?? $r['industry']) ?></td>
        <td><?= h($r['owner'] ?? '') ?><br><span class="muted"><?= h($r['phone']) ?></span></td>
        <td><?= h(PLAN_NAMES[effective_plan($r)]) ?></td>
        <td><span class="tag <?= $r['status'] === 'locked' ? 'cancelled' : 'paid' ?>"><?= $r['status'] === 'locked' ? 'Đã khóa' : 'Hoạt động' ?></span><?= !$r['onboarded'] ? ' <span class="tag pending">chưa setup</span>' : '' ?></td>
        <td><?= date('d/m/Y', strtotime($r['created_at'])) ?></td>
        <td><?= $r['last_active_at'] ? date('d/m/Y', strtotime($r['last_active_at'])) : '' ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
<?php }

if ($a === 'shops') {
    $where = [];
    $params = [];
    $s = trim((string)($_GET['s'] ?? ''));
    if ($s !== '') {
        $where[] = '(s.name LIKE ? OR s.phone LIKE ? OR u.phone LIKE ?)';
        array_push($params, "%$s%", "%$s%", "%$s%");
    }
    foreach (['industry', 'plan', 'status'] as $f) {
        if (!empty($_GET[$f]) && is_string($_GET[$f])) {
            $where[] = "s.$f = ?";
            $params[] = $_GET[$f];
        }
    }
    $rows = q(
        "SELECT s.*, u.name owner FROM shops s LEFT JOIN users u ON u.shop_id = s.id AND u.role = 'owner'
         " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY s.id ORDER BY s.id DESC LIMIT 500',
        $params
    )->fetchAll();
    admin_start('Danh sách tiệm'); ?>
    <h1>Danh sách tiệm (<?= count($rows) ?>)</h1>
    <form class="filter wrapf"><input type="hidden" name="a" value="shops">
      <input name="s" value="<?= h($s) ?>" placeholder="Tên tiệm hoặc SĐT">
      <select name="industry"><?= industry_options($_GET['industry'] ?? '', true) ?></select>
      <select name="plan"><option value="">Mọi gói</option><?php foreach (PLAN_NAMES as $k => $n): ?><option value="<?= $k ?>" <?= ($_GET['plan'] ?? '') === $k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select>
      <select name="status"><option value="">Mọi trạng thái</option><option value="active" <?= ($_GET['status'] ?? '') === 'active' ? 'selected' : '' ?>>Hoạt động</option><option value="locked" <?= ($_GET['status'] ?? '') === 'locked' ? 'selected' : '' ?>>Đã khóa</option></select>
      <button class="btn small">Lọc</button></form>
    <?php include_shop_table($rows); ?>
    <?php admin_end();
    exit;
}

if ($a === 'shop') {
    $id = (int)($_GET['id'] ?? 0);
    $shop = q('SELECT * FROM shops WHERE id = ?', [$id])->fetch();
    if (!$shop) {
        flash('Không tìm thấy tiệm.', 'err');
        redirect(aurl('shops'));
    }
    $users = q('SELECT * FROM users WHERE shop_id = ? ORDER BY role, id', [$id])->fetchAll();
    // Bảo mật: trang quản trị KHÔNG đọc doanh thu, hóa đơn, khách hàng của tiệm. Chỉ số liệu cài đặt.
    $productCount = (int)q('SELECT COUNT(*) FROM products WHERE shop_id = ?', [$id])->fetchColumn();
    admin_start($shop['name']); ?>
    <p><a href="<?= aurl('shops') ?>">← Danh sách tiệm</a></p>
    <h1><?= INDUSTRIES[$shop['industry']]['icon'] ?? '' ?> <?= h($shop['name']) ?></h1>
    <div class="actions">
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn" name="action" value="impersonate" title="Chỉ chỉnh danh mục, nhân viên, cài đặt. Không xem được doanh thu, hóa đơn, khách hàng.">🔒 Vào hỗ trợ cài đặt</button></form>
      <?php if (feature('booking', $shop)): ?><a class="btn alt" target="_blank" href="book.php?s=<?= h(urlencode($shop['slug'])) ?>">Trang đặt lịch ↗</a><?php endif; ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn alt" name="action" value="samples">Thêm danh mục mẫu</button></form>
    </div>
    <div class="stats">
      <div class="stat"><span>Gói</span><b><?= h(PLAN_NAMES[effective_plan($shop)]) ?></b></div>
      <div class="stat"><span>Tài khoản</span><b><?= count($users) ?></b></div>
      <div class="stat"><span>Dịch vụ/món</span><b><?= $productCount ?></b></div>
      <div class="stat"><span>Hoạt động gần nhất</span><b><?= $shop['last_active_at'] ? date('d/m/Y', strtotime($shop['last_active_at'])) : 'Chưa' ?></b></div>
    </div>
    <p class="muted">🔒 Doanh thu, hóa đơn và khách hàng là dữ liệu riêng của tiệm. Trang quản trị không hiển thị các số liệu này.</p>
    <form method="post" class="card grid"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="save_shop">
      <h3>Thông tin tiệm</h3>
      <label>Tên tiệm<input name="name" required value="<?= h($shop['name']) ?>"></label>
      <label>Ngành<select name="industry"><?= industry_options($shop['industry']) ?></select></label>
      <label>Số điện thoại<input name="phone" value="<?= h($shop['phone']) ?>"></label>
      <label>Link đặt lịch (book.php?s=...)<input name="slug" value="<?= h($shop['slug']) ?>"></label>
      <label class="wide">Địa chỉ<input name="address" value="<?= h($shop['address']) ?>"></label>
      <label>Đặt lịch online<select name="booking_enabled"><option value="1" <?= $shop['booking_enabled'] ? 'selected' : '' ?>>Bật</option><option value="0" <?= !$shop['booking_enabled'] ? 'selected' : '' ?>>Tắt</option></select></label>
      <label>Số bàn<input type="number" name="table_count" min="0" max="200" value="<?= (int)$shop['table_count'] ?>"></label>
      <h3>Gói sử dụng</h3>
      <label>Gói<select name="plan"><?php foreach (PLAN_NAMES as $k => $n): ?><option value="<?= $k ?>" <?= $shop['plan'] === $k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
      <label>Hết hạn (gói trả phí)<input type="date" name="plan_expires" value="<?= h($shop['plan_expires']) ?>"></label>
      <label>Trạng thái<select name="status"><option value="active">Hoạt động</option><option value="locked" <?= $shop['status'] === 'locked' ? 'selected' : '' ?>>Khóa (tiệm không đăng nhập được)</option></select></label>
      <label class="wide">Ghi chú nội bộ<input name="admin_note" value="<?= h($shop['admin_note']) ?>" placeholder="VD: đã thu tiền gói 3 tháng qua chuyển khoản"></label>
      <div class="wide"><button class="btn">Lưu thay đổi</button> <span class="muted">Đăng ký ngày <?= date('d/m/Y', strtotime($shop['created_at'])) ?></span></div>
    </form>
    <h2 id="tai-khoan">Tài khoản trong tiệm</h2>
    <table class="tbl"><tr><th>Tên</th><th>SĐT đăng nhập</th><th>Vai trò</th><th>Đặt lại mật khẩu</th></tr>
      <?php foreach ($users as $u): ?>
      <tr class="<?= $u['active'] ? '' : 'off' ?>"><td><?= h($u['name']) ?></td><td><?= h($u['phone']) ?></td><td><?= $u['role'] === 'owner' ? 'Chủ tiệm' : 'Nhân viên' ?></td>
        <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
          <input name="password" class="mini" placeholder="Mật khẩu mới" minlength="6" required><button class="link" name="action" value="reset_password">Đặt lại</button></form></td></tr>
      <?php endforeach; ?>
    </table>
    <details class="card danger-zone">
      <summary>🗑️ Xóa tiệm này</summary>
      <p>Dùng khi chủ tiệm không muốn dùng nữa và yêu cầu xóa dữ liệu. <b>Xóa vĩnh viễn, không khôi phục được:</b>
        toàn bộ hóa đơn, doanh thu, lịch hẹn, khách hàng, danh mục, ảnh, và tài khoản đăng nhập của chủ tiệm, nhân viên.</p>
      <p class="muted">Nếu chỉ muốn tạm ngưng, hãy đổi Trạng thái sang "Khóa" ở trên (dữ liệu giữ nguyên, mở lại được).</p>
      <form method="post" class="grid" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="delete_shop">
        <label>Gõ đúng tên tiệm: <b><?= h($shop['name']) ?></b><input name="confirm_name" required autocomplete="off"></label>
        <label>Mật khẩu quản trị của bạn<input name="admin_password" type="password" required autocomplete="current-password"></label>
        <div class="wide"><button class="btn danger">Xóa vĩnh viễn tiệm này</button></div>
      </form>
    </details>
    <?php admin_end();
    exit;
}

if ($a === 'new') {
    admin_start('Tạo tiệm'); ?>
    <h1>Tạo tiệm cho khách</h1>
    <p class="muted">Dùng khi bạn setup giúp chủ tiệm. Chủ tiệm đăng nhập bằng số điện thoại và mật khẩu bạn đặt.</p>
    <form method="post" class="card grid"><?= csrf_field() ?><input type="hidden" name="action" value="create_shop">
      <label>Ngành<select name="industry"><?= industry_options() ?></select></label>
      <label>Tên tiệm<input name="name" required></label>
      <label>Tên chủ tiệm<input name="owner_name" required></label>
      <label>SĐT chủ tiệm (đăng nhập)<input name="phone" inputmode="tel" required></label>
      <label>Mật khẩu ban đầu<input name="password" required minlength="6"></label>
      <label>Địa chỉ<input name="address"></label>
      <label class="check wide"><input type="checkbox" name="samples" value="1" checked> Thêm danh mục mẫu theo ngành</label>
      <div><button class="btn">Tạo tiệm</button></div>
    </form>
    <?php admin_end();
    exit;
}

if ($a === 'settings') {
    $admins = q('SELECT name, username, created_at FROM admins ORDER BY id')->fetchAll();
    $safe = str_starts_with(CONFIG_FILE, DATA_DIR);
    admin_start('Cài đặt hệ thống'); ?>
    <h1>Cài đặt hệ thống</h1>
    <div class="card">
      <h3 style="margin-top:0">Tình trạng hệ thống</h3>
      <table class="tbl">
        <tr><td>Phiên bản</td><td><b><?= APP_VERSION ?></b> · database <?= h(setting('schema_version')) ?></td></tr>
        <tr><td>File cấu hình</td><td><?= $safe ? '<span class="tag paid">An toàn</span> nằm ngoài thư mục code' : '<span class="tag cancelled">Chưa an toàn</span> đang nằm trong thư mục code, deploy có thể làm mất' ?><br><small class="muted"><?= h(CONFIG_FILE) ?></small></td></tr>
        <tr><td>Thư mục dữ liệu (ảnh)</td><td><?= is_writable(DATA_DIR) ? '<span class="tag paid">Ghi được</span>' : '<span class="tag cancelled">Không ghi được</span>' ?><br><small class="muted"><?= h(DATA_DIR) ?></small></td></tr>
        <tr><td>Xử lý ảnh (GD)</td><td><?= function_exists('imagecreatetruecolor') ? '<span class="tag paid">Có</span>' : '<span class="tag cancelled">Chưa bật</span>' ?></td></tr>
      </table>
    </div>
    <form method="post" class="card grid"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
      <h3>Thương hiệu (hiện trên trang chủ)</h3>
      <label>Tên thương hiệu<input name="brand_name" value="<?= h(setting('brand_name')) ?>" placeholder="GOFAViet"></label>
      <label class="wide">Khẩu hiệu<input name="tagline" value="<?= h(setting('tagline')) ?>" placeholder="Phần mềm quản lý bán hàng miễn phí cho cửa hàng, quán ăn, salon, phòng khám, phòng tập"></label>
      <h3 class="wide" id="support">Kênh hỗ trợ chủ tiệm (trang "Hỗ trợ" trong app)</h3>
      <label>Hotline hỗ trợ<input name="hotline" value="<?= h(setting('hotline')) ?>" placeholder="0901 234 567"></label>
      <label>SĐT Zalo hỗ trợ<input name="zalo" value="<?= h(setting('zalo')) ?>" placeholder="0901234567"></label>
      <label>Link nhóm Zalo chủ tiệm<input name="support_zalo_group" value="<?= h(setting('support_zalo_group')) ?>" placeholder="https://zalo.me/g/abcxyz"></label>
      <label>Link Zalo OA<input name="support_zalo_oa" value="<?= h(setting('support_zalo_oa')) ?>" placeholder="https://zalo.me/1234567890"></label>
      <label>Giờ hỗ trợ<input name="support_hours" value="<?= h(setting('support_hours')) ?>" placeholder="8:00 - 21:00 hằng ngày"></label>
      <label class="wide">Thông báo cho chủ tiệm (để trống nếu không có)<textarea name="support_note" rows="2" placeholder="VD: Tối nay 23h bảo trì 15 phút."><?= h(setting('support_note')) ?></textarea></label>
      <p class="wide muted small" style="margin:0">Mục nào để trống thì không hiện. Lấy link nhóm Zalo: mở nhóm trên Zalo, bấm Tùy chọn > Link tham gia nhóm > Sao chép.</p>
      <div class="wide"><button class="btn">Lưu</button></div>
    </form>
    <?php
    $bFiles = backup_files();
    $bErr = backup_ready();
    $bLast = (int)setting('backup_last_ok', '0');
    $bErrAt = (int)setting('backup_last_err_at', '0');
    $cronCmd = '/usr/bin/php ' . APP_ROOT . '/cron/backup.php';
    ?>
    <div class="card" id="backup">
      <h3 style="margin-top:0">Sao lưu tự động</h3>
      <p class="muted small">Mỗi đêm khoảng 3 giờ, hệ thống tự xuất toàn bộ database, nén zip có mật khẩu, giữ <?= BACKUP_KEEP_DAYS ?> bản gần nhất trên hosting và gửi 1 bản về email. Mở file bằng <b>7-Zip</b> với mật khẩu bên dưới. Ảnh các tiệm không gửi qua email (quá nặng), vẫn có trong bản sao lưu hằng tuần của Hostinger.</p>
      <table class="tbl">
        <tr><td>Tình trạng</td><td><?php if ($bErr): ?><span class="tag cancelled">Chưa sẵn sàng</span> <?= h($bErr) ?><?php elseif ($bLast && $bLast > time() - 2 * 86400): ?><span class="tag paid">Đang chạy</span><?php elseif ($bLast): ?><span class="tag cancelled">Đã ngừng</span> kiểm tra Cron Job<?php else: ?><span class="tag pending">Chờ lần chạy đầu</span> cài Cron Job theo hướng dẫn bên dưới<?php endif; ?></td></tr>
        <tr><td>Lần gần nhất</td><td><?= $bLast ? date('H:i d/m/Y', $bLast) . '<br><small class="muted">' . h(setting('backup_last_msg')) . '</small>' : 'Chưa có' ?></td></tr>
        <?php if ($bErrAt > $bLast): ?><tr><td>Lỗi gần nhất</td><td><span class="tag cancelled">Lỗi</span> <?= h(setting('backup_last_err')) ?></td></tr><?php endif; ?>
        <tr><td>Nơi lưu trên hosting</td><td><small class="muted"><?= h(backup_dir()) ?></small></td></tr>
      </table>
      <form method="post" class="grid" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="backup_settings">
        <label>Email nhận bản sao lưu<input name="backup_email" type="email" value="<?= h(setting('backup_email')) ?>" placeholder="ban@gmail.com"></label>
        <label>Mật khẩu file zip <?= setting('backup_zip_pass') !== '' ? '<small class="muted">(đã đặt, để trống nếu giữ nguyên)</small>' : '' ?><input name="backup_zip_pass" type="password" minlength="8" autocomplete="new-password" placeholder="Ít nhất 8 ký tự"></label>
        <p class="wide small muted" style="margin:0">Ghi mật khẩu này ra giấy hoặc trình quản lý mật khẩu. Quên mật khẩu thì không mở được các file đã gửi.</p>
        <div class="wide"><button class="btn">Lưu cài đặt sao lưu</button></div>
      </form>
      <form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="backup_now"><button class="btn ghost" <?= $bErr ? 'disabled' : '' ?>>Sao lưu ngay và gửi email</button></form>
      <details style="margin-top:12px"><summary><b>Cách cài Cron Job trong hPanel (làm 1 lần)</b></summary>
        <ol class="small">
          <li>hPanel &gt; <b>Websites</b> &gt; <b>Manage site</b> &gt; thanh bên trái tìm <b>Cron Jobs</b>.</li>
          <li>Chọn loại <b>Custom</b>. Ô lệnh dán đúng dòng này:<br><code style="user-select:all;word-break:break-all"><?= h($cronCmd) ?></code></li>
          <li>Chọn chạy <b>mỗi giờ</b> (phút 0, các ô còn lại để *), bấm <b>Save</b>.</li>
          <li>Hệ thống tự sao lưu 1 lần/ngày lúc khoảng 3 giờ sáng. Sáng hôm sau quay lại trang này, phần Tình trạng phải là "Đang chạy".</li>
        </ol>
      </details>
      <?php if ($bFiles): ?>
      <h4>Các bản đang lưu trên hosting</h4>
      <table class="tbl"><?php foreach ($bFiles as $f): ?><tr><td><?= date('H:i d/m/Y', $f['mtime']) ?></td><td><?= number_format($f['size'] / 1024, 0, ',', '.') ?> KB</td><td><a href="<?= h(aurl('backup_dl', ['f' => $f['name']])) ?>">Tải về</a></td></tr><?php endforeach; ?></table>
      <?php endif; ?>
    </div>
    <div class="grid2">
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="my_password">
        <h3>Đổi mật khẩu của bạn</h3><label>Mật khẩu mới<input name="password" type="password" minlength="8" required></label><button class="btn">Đổi mật khẩu</button></form>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="add_admin">
        <h3>Thêm quản trị viên</h3>
        <label>Tên<input name="name" required></label><label>Tên đăng nhập<input name="username" required></label>
        <label>Mật khẩu<input name="password" type="password" minlength="8" required></label><button class="btn">Thêm</button></form>
    </div>
    <h2>Quản trị viên</h2>
    <table class="tbl"><?php foreach ($admins as $ad): ?><tr><td><?= h($ad['name']) ?></td><td><?= h($ad['username']) ?></td><td><?= date('d/m/Y', strtotime($ad['created_at'])) ?></td></tr><?php endforeach; ?></table>
    <?php admin_end();
    exit;
}

redirect(aurl('home'));
