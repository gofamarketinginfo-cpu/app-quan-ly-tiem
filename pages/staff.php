<?php
require_owner();
$sid = sid();
$limit = limit_of('users');
$count = (int)q('SELECT COUNT(*) FROM users WHERE shop_id = ? AND active = 1', [$sid])->fetchColumn();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $id = (int)post('id', 0);
    if ($action === 'toggle' && $id && $id !== (int)$me['id']) {
        $u = q('SELECT active FROM users WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
        if ($u && !$u['active'] && $count >= $limit) {
            flash(upgrade_note($limit . ' người dùng'), 'err');
        } elseif ($u) {
            q('UPDATE users SET active = 1 - active WHERE id = ? AND shop_id = ?', [$id, $sid]);
            log_activity('staff', ($u['active'] ? 'Khóa' : 'Mở lại') . ' tài khoản ' . q('SELECT name FROM users WHERE id = ?', [$id])->fetchColumn());
            flash('Đã cập nhật trạng thái.');
        }
    } elseif ($action === 'revenue' && $id && $id !== (int)$me['id']) {
        q("UPDATE users SET can_view_revenue = 1 - can_view_revenue WHERE id = ? AND shop_id = ? AND role = 'staff'", [$id, $sid]);
        $su = q('SELECT name, can_view_revenue FROM users WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
        if ($su) {
            log_activity('staff', ($su['can_view_revenue'] ? 'Cho phép ' : 'Bỏ quyền ') . $su['name'] . ' xem doanh thu');
        }
        flash('Đã cập nhật quyền xem doanh thu.');
    } elseif ($action === 'records' && $id && has_records()) {
        q("UPDATE users SET can_view_records = 1 - can_view_records WHERE id = ? AND shop_id = ? AND role = 'staff'", [$id, $sid]);
        $su = q('SELECT name, can_view_records FROM users WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
        if ($su) {
            log_activity('staff', ($su['can_view_records'] ? 'Cho phép ' : 'Bỏ quyền ') . $su['name'] . ' xem ' . mb_strtolower(record_type()['word']));
        }
        flash('Đã cập nhật quyền xem ' . mb_strtolower(record_type()['word']) . '.');
    } elseif ($action === 'bookable' && $id) {
        q('UPDATE users SET bookable = 1 - bookable WHERE id = ? AND shop_id = ?', [$id, $sid]);
        flash('Đã cập nhật.');
    } elseif ($action === 'password' && $id) {
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 6) {
            flash('Mật khẩu cần ít nhất 6 ký tự.', 'err', 'password');
        } else {
            q('UPDATE users SET password_hash = ?, pass_ver = pass_ver + 1 WHERE id = ? AND shop_id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id, $sid]);
            if ($id === (int)$me['id']) {
                $_SESSION['pv'] = (int)$me['pass_ver'] + 1; // máy đang dùng vẫn đăng nhập
            }
            $su = q('SELECT name, phone FROM users WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch();
            if ($su) {
                attempts_clear('login', $su['phone']);
                log_activity('password', 'Đặt lại mật khẩu cho ' . $su['name']);
            }
            flash('Đã đổi mật khẩu.');
        }
    } elseif ($action === 'add') {
        $name = post('name');
        $phone = normalize_phone(post('phone'));
        $pass = (string)($_POST['password'] ?? '');
        if ($count >= $limit) {
            flash(upgrade_note($limit . ' người dùng (tính cả chủ quán)'), 'err');
        } elseif ($name === '') {
            flash('Vui lòng nhập tên nhân viên.', 'err', 'name');
        } elseif (!valid_phone($phone)) {
            flash('Số điện thoại không hợp lệ (cần 10 số, bắt đầu bằng 0).', 'err', 'phone');
        } elseif (strlen($pass) < 6) {
            flash('Mật khẩu cần ít nhất 6 ký tự.', 'err', 'password');
        } elseif (q('SELECT 1 FROM users WHERE phone = ?', [$phone])->fetch()) {
            flash('Số điện thoại này đã có tài khoản.', 'err', 'phone');
        } else {
            q(
                "INSERT INTO users (shop_id, name, phone, password_hash, role, bookable) VALUES (?,?,?,?, 'staff', ?)",
                [$sid, $name, $phone, password_hash($pass, PASSWORD_DEFAULT), feature('booking') && post('bookable') === '1' ? 1 : 0]
            );
            log_activity('staff', 'Thêm nhân viên ' . $name . ' (' . $phone . ')');
            flash('Đã thêm nhân viên ' . $name . '.');
        }
    }
    redirect(url('staff'));
}

$rows = q('SELECT * FROM users WHERE shop_id = ? ORDER BY role, name', [$sid])->fetchAll();
layout_start('Nhân viên');
?>
<h1>Nhân viên <small class="muted"><?= $count ?>/<?= $limit >= 1000 ? '∞' : $limit ?></small></h1>
<form method="post" class="card grid">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label>Tên<input name="name" required></label>
  <label>Số điện thoại (đăng nhập)<input name="phone" inputmode="tel" required></label>
  <label>Mật khẩu<input name="password" type="password" minlength="6" required></label>
  <?php if (feature('booking')): ?><label>Nhận lịch hẹn<select name="bookable"><option value="1">Có</option><option value="0">Không</option></select></label><?php endif; ?>
  <div><button class="btn">Thêm nhân viên</button></div>
</form>
<div class="card hint">🔒 <b>Phân quyền:</b> nhân viên được bán hàng, tạo hóa đơn, thu tiền, xem hóa đơn trong ngày.
  Nhân viên <b>không</b> xem được doanh thu, báo cáo, hóa đơn ngày cũ và tổng tiền khách đã chi, trừ khi bạn bật cột <b>"Xem doanh thu"</b> cho người đó (VD: quản lý).
  <?php if (has_records()): ?>Cột <b>"Xem <?= h(mb_strtolower(record_type()['word'])) ?>"</b>: tắt với nhân viên không cần xem hồ sơ của khách (thông tin sức khỏe, liệu trình là dữ liệu nhạy cảm).<?php endif; ?>
  Đổi mật khẩu thì các máy đang đăng nhập bằng mật khẩu cũ sẽ tự đăng xuất.
  Chỉ chủ tiệm được sửa giá, hủy hóa đơn, quản lý nhân viên và cài đặt.</div>
<table class="tbl">
  <tr><th>Tên</th><th>Điện thoại</th><th>Vai trò</th><th>Xem doanh thu</th><?php if (has_records()): ?><th>Xem <?= h(mb_strtolower(record_type()['word'])) ?></th><?php endif; ?><?php if (feature('booking')): ?><th>Nhận lịch</th><?php endif; ?><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['active'] ? '' : 'off' ?>">
    <td><?= h($r['name']) ?></td>
    <td><?= h($r['phone']) ?></td>
    <td><?= $r['role'] === 'owner' ? 'Chủ quán' : 'Nhân viên' ?></td>
    <td><?php if ($r['role'] === 'owner'): ?><span class="tag paid">Luôn xem được</span><?php else: ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <button class="link" name="action" value="revenue" title="Bấm để đổi"><?= !empty($r['can_view_revenue']) ? '✅ Được xem' : '🚫 Không' ?></button></form><?php endif; ?></td>
    <?php if (has_records()): ?><td><?php if ($r['role'] === 'owner'): ?><span class="tag paid">Luôn xem được</span><?php else: ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <button class="link" name="action" value="records" title="Bấm để đổi"><?= !empty($r['can_view_records']) ? '✅ Được xem' : '🚫 Không' ?></button></form><?php endif; ?></td><?php endif; ?>
    <?php if (feature('booking')): ?><td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <button class="link" name="action" value="bookable"><?= $r['bookable'] ? 'Có' : 'Không' ?></button></form></td><?php endif; ?>
    <td class="r">
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <input name="password" type="password" placeholder="Mật khẩu mới" minlength="6" class="mini">
        <button class="link" name="action" value="password">Đổi MK</button></form>
      <?php if ($r['id'] != $me['id']): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <button class="link" name="action" value="toggle"><?= $r['active'] ? 'Khóa' : 'Mở khóa' ?></button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php layout_end();
