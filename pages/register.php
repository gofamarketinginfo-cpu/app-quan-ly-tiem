<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$errors = [];
$ind = post('industry') ?: (string)($_GET['nganh'] ?? '');
$ind = INDUSTRY_ALIASES[$ind] ?? $ind;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shopName = post('shop_name');
    $owner = post('owner_name');
    $phone = normalize_phone(post('phone'));
    $pass = (string)($_POST['password'] ?? '');

    if (!isset(INDUSTRIES[$ind])) $errors['industry'] = 'Vui lòng chọn ngành nghề của tiệm.';
    if (mb_strlen($shopName) < 2) $errors['shop_name'] = 'Vui lòng nhập tên tiệm.';
    if (mb_strlen($owner) < 2) $errors['owner_name'] = 'Vui lòng nhập tên chủ tiệm.';
    if (!valid_phone($phone)) $errors['phone'] = 'Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).';
    if (strlen($pass) < 6) $errors['password'] = 'Mật khẩu cần ít nhất 6 ký tự.';
    if (!$errors && attempts_count('register_ip', client_ip(), 60) >= 3) {
        // Chống bot tạo tiệm rác: mỗi mạng tối đa 3 tiệm mới mỗi giờ
        $errors['shop_name'] = 'Mạng của bạn vừa đăng ký nhiều tiệm. Vui lòng thử lại sau 1 giờ hoặc liên hệ hỗ trợ.';
    }
    if (!$errors && q('SELECT 1 FROM users WHERE phone = ?', [$phone])->fetch()) {
        $errors['phone'] = 'Số điện thoại này đã được đăng ký. Hãy đăng nhập.';
    }
    if ($errors) {
        // Giữ nguyên thông tin đã nhập, chỉ rõ ô sai (mật khẩu vì an toàn phải nhập lại)
        form_error(reset($errors), $errors);
    }

    if (!$errors) {
        $base = slugify($shopName);
        $slug = $base;
        $i = 2;
        while (q('SELECT 1 FROM shops WHERE slug = ?', [$slug])->fetch()) {
            $slug = $base . '-' . $i++;
        }
        db()->beginTransaction();
        q(
            'INSERT INTO shops (name, slug, type, industry, phone, onboarded, booking_enabled, table_count, last_active_at) VALUES (?,?,?,?,?,0,?,?,NOW())',
            [$shopName, $slug, industry_type($ind), $ind, $phone, INDUSTRIES[$ind]['booking'] ? 1 : 0, INDUSTRIES[$ind]['tables'] ? 10 : 0]
        );
        $shopId = (int)db()->lastInsertId();
        q(
            "INSERT INTO users (shop_id, name, phone, password_hash, role, bookable) VALUES (?, ?, ?, ?, 'owner', ?)",
            [$shopId, $owner, $phone, password_hash($pass, PASSWORD_DEFAULT), INDUSTRIES[$ind]['booking'] ? 1 : 0]
        );
        $uid = (int)db()->lastInsertId();
        db()->commit();
        attempt_add('register_ip', client_ip());
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['pv'] = 0;
        redirect(url('setup'));
    }
}
layout_start('Đăng ký', false);
?>
<div class="narrow wide-ok">
  <p><a href="index.php">← Trang chủ</a></p>
  <h1>Đăng ký tiệm miễn phí</h1>
  <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
  <form method="post" class="card">
    <?= csrf_field() ?>
    <div class="label">1. Tiệm của bạn kinh doanh ngành gì?</div>
    <?php foreach (industries_by_group() as $g => $list): ?>
    <div class="indgroup-label"><?= INDUSTRY_GROUPS[$g]['icon'] ?> <?= h(INDUSTRY_GROUPS[$g]['name']) ?></div>
    <div class="industries pick">
      <?php foreach ($list as $k => $it): ?>
        <label class="ind" title="<?= h($it['desc']) ?>">
          <input type="radio" name="industry" value="<?= $k ?>" <?= $ind === $k ? 'checked' : '' ?> required>
          <span><i><?= $it['icon'] ?></i><?= h($it['name']) ?><small><?= h($it['desc']) ?></small></span>
        </label>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <div class="label">2. Thông tin tiệm</div>
    <label>Tên tiệm<input name="shop_name" required value="<?= h(post('shop_name')) ?>" placeholder="VD: Mai Anh Nail"></label>
    <label>Tên chủ tiệm<input name="owner_name" required value="<?= h(post('owner_name')) ?>"></label>
    <label>Số điện thoại (dùng để đăng nhập)<input name="phone" inputmode="tel" required value="<?= h(post('phone')) ?>"></label>
    <label>Mật khẩu<input name="password" type="password" minlength="6" required></label>
    <button class="btn full">Tạo tài khoản và setup tiệm</button>
    <p class="consent">Bằng việc đăng ký, bạn đồng ý với <a href="<?= url('terms') ?>" target="_blank">Điều khoản sử dụng</a> và <a href="<?= url('privacy') ?>" target="_blank">Chính sách bảo mật</a>.
      Dữ liệu và doanh thu của tiệm là của bạn, chúng tôi không xem và không chia sẻ.</p>
  </form>
  <p>Đã có tài khoản? <a href="<?= url('login') ?>">Đăng nhập</a></p>
</div>
<?php layout_end();
