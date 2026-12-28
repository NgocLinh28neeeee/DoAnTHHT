<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================
// QUAN LY NGUOI DUNG - CHI ADMIN
// ========================================

$admin = requireRole('admin');
$adminId = (int) $admin['id'];

$roleLabels = [
    'customer' => 'Khách hàng',
    'seller' => 'Người bán',
    'admin' => 'Quản trị viên'
];

// Khong cho mat Admin cuoi cung
function guardLastAdmin($target)
{
    if ($target['role'] !== 'admin' || !(int) $target['status']) {
        return;
    }

    $others = dbAll(
        "SELECT id FROM users WHERE role = 'admin' AND status = 1
         AND id <> ? FOR UPDATE",
        [(int) $target['id']]
    );

    if (!$others) {
        throw new DomainException(
            'Đây là quản trị viên cuối cùng, không thể khóa, xóa hoặc hạ quyền.'
        );
    }
}

handlePost(function ($action) use ($admin, $adminId, $roleLabels) {

    $id = postInt('user_id');

    // ---- Tao tai khoan ----

    if ($action === 'create' || $action === 'update') {

        $name = postText('fullname');
        $email = postText('email');
        $phoneText = postText('phone');
        $phone = vnPhone($phoneText);
        $address = postText('address');

        if ($phoneText !== '' && $phone === '') {
            throw new DomainException(PHONE_ERROR);
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 ||
            mb_strlen($address) > 255) {

            throw new DomainException('Họ tên, email hoặc địa chỉ không hợp lệ.');
        }

        if (dbVal("SELECT id FROM users WHERE email = ? AND id <> ?", [$email, $id])) {
            throw new DomainException('Email này đã được sử dụng.');
        }
    }

    if ($action === 'create') {

        $role = postText('role');
        $password = (string) ($_POST['password'] ?? '');

        if (!isset($roleLabels[$role])) {
            throw new DomainException('Vai trò không hợp lệ.');
        }

        if (mb_strlen($password) < 8 || strlen($password) > 72) {
            throw new DomainException('Mật khẩu phải từ 8 ký tự đến 72 byte.');
        }

        confirmPassword($admin);

        dbRun(
            "INSERT INTO users (fullname, email, password, phone, address, role, status)
             VALUES (?, ?, ?, ?, ?, ?, 1)",
            [$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone, $address, $role]
        );

        $id = (int) $GLOBALS['conn']->insert_id;

        if ($role === 'seller') {
            shopOf($id);
        }

        audit('user_create', 'user#' . $id, "$email, vai trò $role");

        return 'Đã tạo tài khoản.';
    }

    $target = dbRow(
        "SELECT * FROM users WHERE id = ? AND deleted_at IS NULL FOR UPDATE", [$id]
    );

    if (!$target) {
        throw new DomainException('Tài khoản không tồn tại.');
    }

    if ($action === 'update') {

        dbRun(
            "UPDATE users SET fullname = ?, email = ?, phone = ?, address = ? WHERE id = ?",
            [$name, $email, $phone, $address, $id]
        );

        audit('user_update', 'user#' . $id, $target['email'] . ' → ' . $email);

        return 'Đã cập nhật tài khoản.';
    }

    // ---- Cap lien ket dat lai mat khau ----

    if ($action === 'reset_link') {

        if (!(int) $target['status']) {
            throw new DomainException('Hãy mở khóa tài khoản trước.');
        }

        confirmPassword($admin);

        $token = bin2hex(random_bytes(32));

        dbRun(
            "UPDATE password_resets SET status = 'cancelled', token_hash = NULL
             WHERE user_id = ? AND status IN ('requested', 'issued')", [$id]
        );

        dbRun(
            "INSERT INTO password_resets (user_id, token_hash, expires_at, status)
             VALUES (?, ?, ?, 'issued')",
            [$id, hash('sha256', $token), time() + 1800]
        );

        audit('user_reset_link', 'user#' . $id, $target['email']);

        return 'Gửi liên kết này cho đúng chủ tài khoản (dùng một lần, hết hạn sau 30 phút): '
            . (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
            . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . url('frontend/dang_nhap/quenmatkhau.php?token=' . $token);
    }

    // ---- Cac thao tac duoi day khong duoc lam voi chinh minh ----

    if ($id === $adminId) {
        throw new DomainException('Bạn không thể tự khóa, xóa hoặc đổi quyền của mình.');
    }

    if ($action === 'lock' || $action === 'unlock') {

        if ($action === 'lock') {
            guardLastAdmin($target);
        }

        dbRun("UPDATE users SET status = ? WHERE id = ?", [$action === 'lock' ? 0 : 1, $id]);

        audit('user_' . $action, 'user#' . $id, $target['email']);

        return $action === 'lock' ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.';
    }

    if ($action === 'role') {

        $role = postText('role');

        if (!isset($roleLabels[$role]) || $role === $target['role']) {
            throw new DomainException('Hãy chọn một vai trò khác vai trò hiện tại.');
        }

        confirmPassword($admin);
        guardLastAdmin($target);

        if ($target['role'] === 'seller') {

            // Giu lich su, chi an san pham khoi trang ban hang
            dbRun("UPDATE products SET status = 0 WHERE seller_id = ?", [$id]);
            dbRun(
                "UPDATE seller_requests SET status = 'rejected', reviewed_by = ?,
                    reviewed_at = NOW(), admin_note = 'Đã thu hồi quyền bán hàng.'
                 WHERE user_id = ?",
                [$adminId, $id]
            );
        }

        dbRun("UPDATE users SET role = ? WHERE id = ?", [$role, $id]);

        if ($role === 'seller') {
            shopOf($id);
            dbRun(
                "UPDATE seller_requests SET status = 'approved', reviewed_by = ?,
                    reviewed_at = NOW() WHERE user_id = ?",
                [$adminId, $id]
            );
        }

        audit('user_role', 'user#' . $id,
            $target['email'] . ': ' . $target['role'] . ' → ' . $role);

        return 'Đã chuyển vai trò thành ' . $roleLabels[$role] . '.';
    }

    if ($action === 'delete') {

        confirmPassword($admin);
        guardLastAdmin($target);

        if (dbVal(
            "SELECT 1 FROM orders WHERE user_id = ?
             AND status NOT IN ('completed', 'cancelled') LIMIT 1", [$id]
        ) || dbVal(
            "SELECT 1 FROM order_fulfilments WHERE seller_id = ?
             AND status NOT IN ('completed', 'cancelled') LIMIT 1", [$id]
        )) {
            throw new DomainException('Tài khoản còn đơn hàng chưa hoàn tất nên chưa thể xóa.');
        }

        // Xoa thong tin ca nhan, giu lai don hang va giao dich de doi soat
        dbRun("UPDATE products SET status = 0 WHERE seller_id = ?", [$id]);

        foreach (['cart_items', 'favorites', 'addresses', 'voucher_saves', 'password_resets'] as $table) {
            dbRun("DELETE FROM $table WHERE user_id = ?", [$id]);
        }

        dbRun(
            "UPDATE users SET fullname = 'Tài khoản đã xóa', email = ?, password = ?,
                phone = NULL, address = NULL, status = 0, deleted_at = NOW()
             WHERE id = ?",
            ['deleted_' . $id . '@deleted.invalid',
                password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $id]
        );

        audit('user_delete', 'user#' . $id, $target['email'] . ', vai trò ' . $target['role']);

        return 'Đã xóa tài khoản. Đơn hàng và giao dịch cũ vẫn được giữ.';
    }

    return null;

}, function () {
    return 'frontend/admin/taikhoan.php' . (postInt('user_id') && postText('action') !== 'delete'
        ? '?id=' . postInt('user_id') : '');
});

// ---- Chi tiet ----

$detail = null;

if (getInt('id') > 0) {

    $detail = dbRow(
        "SELECT id, fullname, email, phone, address, role, status, created_at
         FROM users WHERE id = ? AND deleted_at IS NULL", [getInt('id')]
    );

    if (!$detail) {
        abortPage(404, 'Không tìm thấy tài khoản.');
    }

    $history = dbRow(
        "SELECT COUNT(*) AS orders,
                COALESCE(SUM(IF(status = 'completed', total, 0)), 0) AS spent
         FROM orders WHERE user_id = ?", [(int) $detail['id']]
    );
}

$form = $detail ?? ['id' => 0, 'fullname' => '', 'email' => '', 'phone' => '', 'address' => ''];
$role = isset($roleLabels[getStr('role')]) ? getStr('role') : '';
$keyword = '%' . getStr('q') . '%';

[$users, $hasNext] = paginate(
    "SELECT id, fullname, email, role, status, created_at FROM users
     WHERE deleted_at IS NULL AND (fullname LIKE ? OR email LIKE ?)
     AND (? = '' OR role = ?) ORDER BY id DESC",
    [$keyword, $keyword, $role, $role]
);

$resets = dbAll(
    "SELECT r.user_id, r.created_at, u.fullname, u.email FROM password_resets r
     JOIN users u ON u.id = r.user_id WHERE r.status = 'requested' ORDER BY r.id"
);

$creating = getStr('new') === '1';

// Dem so tai khoan cua tung vai tro
$roleCounts = array_column(dbAll(
    "SELECT role, COUNT(*) AS total FROM users WHERE deleted_at IS NULL GROUP BY role"
), 'total', 'role');

pageStart('Người dùng', 'Tạo, chỉnh sửa, khóa, xóa và phân quyền tài khoản.',
    '<a class="btn btn-primary" href="?new=1"><i class="fa-solid fa-plus"></i> Tạo tài khoản</a>');
?>

<?php foreach ($resets as $r): ?>
    <div class="alert alert-error">
        <?= e($r['fullname']) ?> (<?= e($r['email']) ?>) xin đặt lại mật khẩu lúc <?= e($r['created_at']) ?>.
        <a href="?id=<?= (int) $r['user_id'] ?>"><strong>Xử lý</strong></a>
    </div>
<?php endforeach; ?>

<?php if ($detail || $creating): ?>

    <section class="manage-panel">

        <h2><?= $detail ? e($detail['fullname']) : 'Tạo tài khoản mới' ?></h2>

        <?php if ($detail): ?>
            <p>
                <?= tag($roleLabels[$detail['role']], true) ?>
                <?= tag($detail['status'] ? 'Hoạt động' : 'Đã khóa', $detail['status']) ?>
                Tham gia <?= e($detail['created_at']) ?>,
                <?= (int) $history['orders'] ?> đơn hàng,
                đã mua <?= money($history['spent']) ?>
                <?php if ($detail['role'] === 'seller'): ?>
                    – <a href="<?= url('frontend/admin/nguoiban.php?id=' . $detail['id']) ?>"><strong>Xem cửa hàng</strong></a>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="user_id" value="<?= (int) $form['id'] ?>">
            <div class="manage-form-grid">
                <div class="form-group"><label for="fullname">Họ tên</label>
                    <input name="fullname" id="fullname" maxlength="150" value="<?= e($form['fullname']) ?>" required></div>
                <div class="form-group"><label for="email">Email</label>
                    <input type="email" name="email" id="email" maxlength="150" value="<?= e($form['email']) ?>" required></div>
                <div class="form-group"><label for="phone">Điện thoại</label>
                    <input type="tel" name="phone" id="phone" value="<?= e($form['phone']) ?>"></div>
                <div class="form-group"><label for="address">Địa chỉ</label>
                    <input name="address" id="address" maxlength="255" value="<?= e($form['address']) ?>"></div>
                <?php if (!$detail): ?>
                    <div class="form-group"><label for="role">Vai trò</label>
                        <select name="role" id="role">
                            <?php foreach ($roleLabels as $k => $label): ?>
                                <option value="<?= $k ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="form-group"><label for="password">Mật khẩu ban đầu</label>
                        <input type="password" name="password" id="password" minlength="8" autocomplete="new-password" required></div>
                    <div class="form-group"><label for="confirm">Mật khẩu của bạn (để xác nhận)</label>
                        <input type="password" name="confirm" id="confirm" autocomplete="current-password" required></div>
                <?php endif; ?>
            </div>
            <button class="btn btn-primary" name="action" value="<?= $detail ? 'update' : 'create' ?>">
                <?= $detail ? 'Lưu thông tin' : 'Tạo tài khoản' ?></button>
        </form>

        <?php if ($detail): ?>

            <h2 class="panel-gap">Quyền và bảo mật</h2>

            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="user_id" value="<?= (int) $detail['id'] ?>">
                <div class="manage-form-grid">
                    <div class="form-group"><label for="newrole">Vai trò mới</label>
                        <select name="role" id="newrole">
                            <?php foreach ($roleLabels as $k => $label): ?>
                                <option value="<?= $k ?>" <?= $detail['role'] === $k ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="form-group"><label for="confirm">Mật khẩu của bạn (để xác nhận)</label>
                        <input type="password" name="confirm" id="confirm" autocomplete="current-password" required></div>
                </div>
                <button class="btn btn-primary" name="action" value="role">Đổi vai trò</button>
                <button class="btn btn-outline" name="action" value="reset_link">Cấp liên kết đặt lại mật khẩu</button>
                <button class="btn btn-danger-outline" name="action" value="delete"
                        onclick="return confirm('Xóa tài khoản này? Thông tin cá nhân sẽ bị xóa.')">Xóa tài khoản</button>
            </form>

        <?php endif; ?>

    </section>

<?php endif; ?>

<section class="manage-panel">

    <div class="table-tools">

        <nav class="table-tabs" aria-label="Lọc theo vai trò">
            <?php foreach (['' => 'Tất cả'] + $roleLabels as $k => $label): ?>
                <a href="?<?= e(http_build_query(array_filter([
                    'role' => $k, 'q' => getStr('q')
                ]))) ?>" class="<?= $role === $k ? 'is-on' : '' ?>">
                    <?= $label ?> <b><?= $k === ''
                        ? array_sum($roleCounts) : (int) ($roleCounts[$k] ?? 0) ?></b></a>
            <?php endforeach; ?>
        </nav>

        <form method="GET" class="table-find">
            <?php if ($role !== ''): ?>
                <input type="hidden" name="role" value="<?= $role ?>">
            <?php endif; ?>
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" name="q" value="<?= e(getStr('q')) ?>"
                   placeholder="Tìm họ tên hoặc email" aria-label="Tìm tài khoản">
        </form>

    </div>

    <div class="table-wrap">
        <table class="manage-table dash-table">
            <thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Ngày tham gia</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><div class="dash-person">
                        <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($u['fullname'], 0, 1))) ?></span>
                        <span><strong><?= e($u['fullname']) ?></strong>
                            <small><?= e($u['email']) ?></small></span>
                    </div></td>
                    <td><span class="role-tag role-<?= e($u['role']) ?>"><?= e($roleLabels[$u['role']] ?? $u['role']) ?></span></td>
                    <td><?= e(date('d/m/Y', strtotime($u['created_at']))) ?></td>
                    <td><?= tag($u['status'] ? 'Hoạt động' : 'Đã khóa', $u['status']) ?></td>
                    <td><form method="POST" class="table-actions">
                        <?= csrfField() ?>
                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                        <a class="action-icon is-edit" href="?id=<?= (int) $u['id'] ?>"
                           title="Xem và sửa" aria-label="Xem và sửa"><i class="fa-solid fa-pen"></i></a>
                        <?php if ((int) $u['id'] !== $adminId): ?>
                            <button class="action-icon <?= $u['status'] ? 'is-delete' : 'is-view' ?>"
                                    name="action" value="<?= $u['status'] ? 'lock' : 'unlock' ?>"
                                    title="<?= $u['status'] ? 'Khóa' : 'Mở khóa' ?>"
                                    aria-label="<?= $u['status'] ? 'Khóa' : 'Mở khóa' ?>"
                                    onclick="return confirm('<?= $u['status'] ? 'Khóa' : 'Mở khóa' ?> tài khoản này?')">
                                <i class="fa-solid <?= $u['status'] ? 'fa-lock' : 'fa-lock-open' ?>"></i></button>
                        <?php endif; ?>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$users): ?><tr><td colspan="5">Không tìm thấy tài khoản.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?= pager($hasNext) ?>

</section>

<?php pageEnd(); ?>