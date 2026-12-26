<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

if ($user = currentUser()) {
    redirectByRole($user['role']);
}

$pageTitle = 'Đăng nhập';

$error = '';
$email = '';

$success = $_SESSION['success_message'] ?? '';

unset($_SESSION['success_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $password === '') {

        $error = 'Vui lòng nhập email và mật khẩu hợp lệ.';

    } else {

        $stmt = $conn->prepare(
            "SELECT id, fullname, email,
                    password, role, status
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param('s', $email);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if ($user &&
            password_verify($password, $user['password'])) {

            if ((int) $user['status'] !== 1) {

                $error = 'Tài khoản của bạn đã bị khóa.';

            } else {

                // Tao lai ID phien de tang bao mat
                session_regenerate_id(true);

                unset($_SESSION['password_mark']);
                $_SESSION['user_id'] = (int) $user['id'];

                unset($_SESSION['csrf_token']);

                // Quay lai trang dang xem do, chi trong web nay
                $next = (string) ($_SESSION['after_login'] ?? '');

                unset($_SESSION['after_login']);

                if ($user['role'] === 'customer' &&
                    strpos($next, BASE_URL) === 0 &&
                    strpos($next, '//') === false &&
                    strpos($next, '\\') === false) {

                    header('Location: ' . $next);
                    exit;
                }

                // Chuyen trang theo vai tro
                redirectByRole($user['role']);

            }

        } else {

            $error = 'Email hoặc mật khẩu không chính xác.';

        }
    }
}

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container auth-container">

    <section class="auth-layout">

        <!-- Hinh anh -->
        <div class="auth-visual auth-login-visual">

            <span class="eyebrow">
                THE MINT EXPERIENCE
            </span>

            <h1>Chào mừng trở lại.</h1>

            <p>
                Tiếp tục khám phá những sản phẩm
                phù hợp với phong cách của bạn.
            </p>

            <img src="<?= url('frontend/images/candle.jpg') ?>"
                 alt="Nến thơm Green Relax">

            <span class="auth-caption">
                DISCOVER YOUR EVERYDAY STYLE
            </span>

        </div>

        <!-- Form dang nhap -->
        <div class="auth-form">

            <span class="eyebrow">WELCOME BACK</span>

            <h2>Đăng nhập</h2>

            <p class="auth-subtitle">
                Vui lòng nhập thông tin tài khoản.
            </p>

            <?php if ($success): ?>

                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="alert alert-error">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <form method="POST"
                  action="<?= url('frontend/dang_nhap/login.php') ?>">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <div class="form-group">

                    <label for="email">Địa chỉ email</label>

                    <input type="email"
                           id="email"
                           name="email"
                           value="<?= e($email) ?>"
                           placeholder="example@email.com"
                           autocomplete="email"
                           maxlength="150"
                           required>

                </div>

                <div class="form-group">

                    <label for="password">Mật khẩu</label>

                    <div class="password-field">

                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="Nhập mật khẩu"
                               autocomplete="current-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="password"
                                aria-label="Hiện mật khẩu">

                            <i class="fa-regular fa-eye"></i>

                        </button>

                    </div>

                </div>

                <button type="submit"
                        class="btn btn-primary auth-submit">

                    Đăng nhập

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>

            <a href="<?= url('frontend/dang_nhap/quenmatkhau.php') ?>" class="auth-back">
                Quên mật khẩu?
            </a>

            <p class="auth-switch">

                Chưa có tài khoản?

                <a href="<?= url('frontend/dang_nhap/register.php') ?>">
                    Đăng ký ngay
                </a>

            </p>

            <a href="<?= url() ?>" class="auth-back">

                <i class="fa-solid fa-arrow-left"></i>
                Quay về trang chủ

            </a>

        </div>

    </section>

</main>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
