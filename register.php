
<?php

require_once __DIR__ . '/functions.php';

if ($user = currentUser()) {
    redirectByRole($user['role']);
}

$pageTitle = 'Đăng ký';

$errors = [];

$fullname = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $fullname = trim((string) ($_POST['fullname'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    // Kiem tra ho ten
    if (mb_strlen($fullname) < 2 ||
        mb_strlen($fullname) > 150) {

        $errors[] = 'Họ tên phải có từ 2 đến 150 ký tự.';
    }

    // Kiem tra email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150) {

        $errors[] = 'Địa chỉ email không hợp lệ.';
    }

    // Kiem tra mat khau
    if (mb_strlen($password) < 8 ||
        strlen($password) > 72) {

        $errors[] = 'Mật khẩu phải có ít nhất 8 ký tự và không quá 72 byte.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Mật khẩu xác nhận không khớp.';
    }

    // Kiem tra email trung lap
    if (!$errors) {

        $stmt = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $stmt->bind_param('s', $email);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = 'Email này đã được sử dụng.';
        }

        $stmt->close();
    }

    // Them tai khoan vao CSDL
    if (!$errors) {

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = $conn->prepare(
            "INSERT INTO users
            (fullname, email, password, role, status)
            VALUES (?, ?, ?, 'customer', 1)"
        );

        $stmt->bind_param(
            'sss',
            $fullname,
            $email,
            $hashedPassword
        );

        try {

            $stmt->execute();
            $stmt->close();

            $_SESSION['success_message'] =
                'Đăng ký thành công! Vui lòng đăng nhập.';

            redirect('login.php');

        } catch (mysqli_sql_exception $ex) {

            if ($ex->getCode() === 1062) {
                $errors[] = 'Email này đã được sử dụng.';
            } else {
                error_log($ex->getMessage());
                $errors[] = 'Không thể tạo tài khoản.';
            }

        }
    }
}

require 'header.php';

?>

<main class="container auth-container">

    <section class="auth-layout">

        <!-- Hinh anh ben trai -->
        <div class="auth-visual">

            <span class="eyebrow">
                WELCOME TO QLBANHANG
            </span>

            <h1>
                Bắt đầu trải nghiệm
                mua sắm mới.
            </h1>

            <p>
                Khám phá những sản phẩm dành riêng
                cho phong cách sống của bạn.
            </p>

            <img src="<?= url('images/bag.jpg') ?>"
                 alt="Bộ sưu tập Mint">

            <span class="auth-caption">
                THE LIFESTYLE COLLECTION
            </span>

        </div>

        <!-- Form dang ky -->
        <div class="auth-form">

            <span class="eyebrow">
                CREATE YOUR ACCOUNT
            </span>

            <h2>Tạo tài khoản</h2>

            <p class="auth-subtitle">
                Đăng ký để bắt đầu mua sắm cùng qlbanhang.
            </p>

            <?php if ($errors): ?>

                <div class="alert alert-error">

                    <?php foreach ($errors as $error): ?>
                        <p><?= e($error) ?></p>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <form method="POST"
                  action="<?= url('register.php') ?>">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <div class="form-group">

                    <label for="fullname">Họ và tên</label>

                    <input type="text"
                           id="fullname"
                           name="fullname"
                           value="<?= e($fullname) ?>"
                           placeholder="Nhập họ và tên"
                           maxlength="150"
                           autocomplete="name"
                           required>

                </div>

                <div class="form-group">

                    <label for="email">Địa chỉ email</label>

                    <input type="email"
                           id="email"
                           name="email"
                           value="<?= e($email) ?>"
                           placeholder="example@email.com"
                           maxlength="150"
                           autocomplete="email"
                           required>

                </div>

                <div class="form-group">

                    <label for="password">Mật khẩu</label>

                    <div class="password-field">

                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="Ít nhất 8 ký tự"
                               minlength="8"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="password"
                                aria-label="Hiện mật khẩu">

                            <i class="fa-regular fa-eye"></i>

                        </button>

                    </div>

                </div>

                <div class="form-group">

                    <label for="confirm_password">
                        Xác nhận mật khẩu
                    </label>

                    <div class="password-field">

                        <input type="password"
                               id="confirm_password"
                               name="confirm_password"
                               placeholder="Nhập lại mật khẩu"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="confirm_password"
                                aria-label="Hiện mật khẩu">

                            <i class="fa-regular fa-eye"></i>

                        </button>

                    </div>

                </div>

                <button type="submit"
                        class="btn btn-primary auth-submit">

                    Đăng ký tài khoản

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>

            <p class="auth-switch">

                Đã có tài khoản?

                <a href="<?= url('login.php') ?>">
                    Đăng nhập
                </a>

            </p>

        </div>

    </section>

</main>

<?php require 'footer.php'; ?>
