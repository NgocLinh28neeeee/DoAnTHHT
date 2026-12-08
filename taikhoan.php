<?php

require_once __DIR__ . '/functions.php';

$user = requireLogin();

$pageTitle = 'Tài khoản của tôi';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = $_POST['action'] ?? '';

    // Cap nhat thong tin ca nhan
    if ($action === 'profile') {

        $fullname = trim((string) ($_POST['fullname'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        if (mb_strlen($fullname) < 2 ||
            mb_strlen($fullname) > 150) {

            $error = 'Họ tên không hợp lệ.';

        } elseif ($phone !== '' &&
            !preg_match('/^\+?[0-9]{9,15}$/', $phone)) {

            $error = 'Số điện thoại không hợp lệ.';

        } elseif (mb_strlen($address) > 255) {

            $error = 'Địa chỉ không được quá 255 ký tự.';

        } else {

            $stmt = $conn->prepare(
                "UPDATE users
                 SET fullname = ?, phone = ?, address = ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                'sssi',
                $fullname,
                $phone,
                $address,
                $user['id']
            );

            $stmt->execute();
            $stmt->close();

            $success = 'Cập nhật thông tin thành công.';

        }
    }

    // Doi mat khau
    if ($action === 'password') {

        $old = (string) ($_POST['old_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $conn->prepare(
            "SELECT password FROM users WHERE id = ?"
        );

        $stmt->bind_param('i', $user['id']);
        $stmt->execute();

        $account = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$account ||
            !password_verify($old, $account['password'])) {

            $error = 'Mật khẩu hiện tại không chính xác.';

        } elseif (mb_strlen($new) < 8 ||
                  strlen($new) > 72) {

            $error = 'Mật khẩu mới phải có ít nhất 8 ký tự và không quá 72 byte.';

        } elseif ($new !== $confirm) {

            $error = 'Mật khẩu xác nhận không khớp.';

        } else {

            $hash = password_hash($new, PASSWORD_DEFAULT);

            $stmt = $conn->prepare(
                "UPDATE users SET password = ? WHERE id = ?"
            );

            $stmt->bind_param(
                'si',
                $hash,
                $user['id']
            );

            $stmt->execute();
            $stmt->close();

            session_regenerate_id(true);

            $success = 'Đổi mật khẩu thành công.';

        }
    }

    $user = requireLogin();
}

require 'header.php';

?>

<main class="container account-container">

    <div class="breadcrumb">

        <a href="<?= url() ?>">Trang chủ</a>
        / Tài khoản của tôi

    </div>

    <div class="account-layout">

        <!-- Menu tai khoan -->
        <aside class="account-sidebar">

            <div class="account-avatar">
                <i class="fa-regular fa-user"></i>
            </div>

            <h3><?= e($user['fullname']) ?></h3>

            <p><?= e(ucfirst($user['role'])) ?></p>

            <div class="account-menu">

                <?php if ($user['role'] === 'customer'): ?>

                    <a href="<?= url('dangkybanhang.php') ?>">

                        <i class="fa-solid fa-store"></i>

                        Đăng ký bán hàng

                    </a>

                <?php elseif ($user['role'] === 'seller'): ?>

                    <a href="<?= url('seller/index.php') ?>">

                        <i class="fa-solid fa-store"></i>

                        Kênh người bán

                    </a>

                <?php endif; ?>

                <?php if ($user['role'] === 'customer'): ?>

                    <a href="<?= url('donhang.php') ?>">

                        <i class="fa-solid fa-bag-shopping"></i>

                        Đơn hàng của tôi

                    </a>

                    <a href="<?= url('giohang.php') ?>">

                        <i class="fa-solid fa-cart-shopping"></i>

                        Giỏ hàng của tôi

                    </a>

                    <a href="<?= url('yeuthich.php') ?>">

                        <i class="fa-regular fa-heart"></i>

                        Sản phẩm yêu thích

                    </a>

                <?php endif; ?>


                <a href="#profile">
                    <i class="fa-regular fa-id-card"></i>
                    Thông tin cá nhân
                </a>

                <a href="#change-password">
                    <i class="fa-solid fa-lock"></i>
                    Đổi mật khẩu
                </a>

            </div>

        </aside>

        <div class="account-content">

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <!-- Thong tin ca nhan -->
            <section class="account-panel" id="profile">

                <h2>Hồ sơ của tôi</h2>

                <p class="auth-subtitle">
                    Quản lý thông tin tài khoản của bạn.
                </p>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrfToken()) ?>">

                    <input type="hidden"
                           name="action"
                           value="profile">

                    <div class="form-group">

                        <label for="fullname">Họ và tên</label>

                        <input type="text"
                               id="fullname"
                               name="fullname"
                               value="<?= e($user['fullname']) ?>"
                               maxlength="150"
                               required>

                    </div>

                    <div class="form-group">

                        <label>Email</label>

                        <input type="email"
                               value="<?= e($user['email']) ?>"
                               readonly>

                    </div>

                    <div class="form-group">

                        <label for="phone">Số điện thoại</label>

                        <input type="tel"
                               id="phone"
                               name="phone"
                               value="<?= e($user['phone']) ?>"
                               maxlength="20">

                    </div>

                    <div class="form-group">

                        <label for="address">Địa chỉ</label>

                        <textarea id="address"
                                  name="address"
                                  rows="3"
                                  maxlength="255"><?= e($user['address']) ?></textarea>

                    </div>

                    <button type="submit"
                            class="btn btn-primary">

                        Lưu thay đổi

                    </button>

                </form>

            </section>

            <!-- Doi mat khau -->
            <section class="account-panel"
                     id="change-password">

                <h2>Đổi mật khẩu</h2>

                <p class="auth-subtitle">
                    Cập nhật mật khẩu bảo vệ tài khoản.
                </p>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrfToken()) ?>">

                    <input type="hidden"
                           name="action"
                           value="password">

                    <div class="form-group">

                        <label>Mật khẩu hiện tại</label>

                        <input type="password"
                               name="old_password"
                               autocomplete="current-password"
                               required>

                    </div>

                    <div class="form-group">

                        <label>Mật khẩu mới</label>

                        <input type="password"
                               name="new_password"
                               minlength="8"
                               autocomplete="new-password"
                               required>

                    </div>

                    <div class="form-group">

                        <label>Xác nhận mật khẩu mới</label>

                        <input type="password"
                               name="confirm_password"
                               autocomplete="new-password"
                               required>

                    </div>

                    <button type="submit"
                            class="btn btn-primary">

                        Đổi mật khẩu

                    </button>

                </form>

            </section>

        </div>

    </div>

</main>

<?php require 'footer.php'; ?>