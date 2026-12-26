<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Khoi phuc mat khau.
// Web chua co may chu email nen Admin xac minh va cap lien ket mot lan.
$token = getStr('token');
$reset = null;

if ($token !== '') {

    $reset = preg_match('/^[a-f0-9]{64}$/', $token)
        ? dbRow(
            "SELECT r.id, r.user_id FROM password_resets r
             JOIN users u ON u.id = r.user_id AND u.status = 1
             WHERE r.token_hash = ? AND r.status = 'issued' AND r.expires_at > ?",
            [hash('sha256', $token), time()]
        )
        : null;

    if (!$reset) {
        abortPage(404, 'Liên kết không đúng, đã dùng hoặc đã hết hạn.');
    }
}

handlePost(function ($action) use ($reset) {

    if ($action === 'request') {

        $id = dbVal(
            "SELECT id FROM users WHERE email = ? AND status = 1",
            [postText('email')]
        );

        if ($id && !dbVal(
            "SELECT id FROM password_resets
             WHERE user_id = ? AND status = 'requested'",
            [(int) $id]
        )) {
            dbRun(
                "INSERT INTO password_resets (user_id) VALUES (?)",
                [(int) $id]
            );
        }

        // Cung mot cau tra loi de khong lo email nao co tai khoan
        return 'Nếu email có tài khoản, yêu cầu đã được gửi. '
            . 'Quản trị viên sẽ liên hệ để cấp liên kết đặt lại mật khẩu.';
    }

    if ($action === 'reset' && $reset) {

        $new = (string) ($_POST['new_password'] ?? '');

        if (mb_strlen($new) < 8 || strlen($new) > 72) {
            throw new DomainException('Mật khẩu phải từ 8 ký tự đến 72 byte.');
        }

        if ($new !== (string) ($_POST['confirm_password'] ?? '')) {
            throw new DomainException('Mật khẩu xác nhận không khớp.');
        }

        // Lien ket chi dung duoc mot lan
        if (dbRun(
            "UPDATE password_resets SET status = 'used', token_hash = NULL
             WHERE id = ? AND status = 'issued'",
            [(int) $reset['id']]
        ) !== 1) {
            throw new DomainException('Liên kết đã được sử dụng.');
        }

        dbRun(
            "UPDATE users SET password = ? WHERE id = ?",
            [password_hash($new, PASSWORD_DEFAULT), (int) $reset['user_id']]
        );

        return 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập.';
    }

    return null;

}, function () use ($token) {

    $failed = ($_SESSION['shop_message']['error'] ?? false) && $token !== '';

    return 'frontend/dang_nhap/quenmatkhau.php' . ($failed ? '?token=' . $token : '');
});

pageStart($reset ? 'Đặt lại mật khẩu' : 'Quên mật khẩu');
?>

<section class="manage-panel narrow-panel">

    <form method="POST">

        <?= csrfField() ?>

        <?php if ($reset): ?>

            <div class="form-group">
                <label for="new_password">Mật khẩu mới</label>
                <input type="password" name="new_password" id="new_password"
                       minlength="8" autocomplete="new-password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Nhập lại mật khẩu mới</label>
                <input type="password" name="confirm_password" id="confirm_password"
                       autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary" name="action" value="reset">Đặt lại mật khẩu</button>

        <?php else: ?>

            <p>Nhập email đăng ký. Quản trị viên sẽ xác minh rồi cấp liên kết đặt lại mật khẩu.</p>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" name="email" id="email" maxlength="150" required>
            </div>
            <button class="btn btn-primary" name="action" value="request">Gửi yêu cầu</button>

        <?php endif; ?>

    </form>

    <a class="continue-shopping" href="<?= url('frontend/dang_nhap/login.php') ?>">Về trang đăng nhập</a>

</section>

<?php pageEnd(); ?>
