
<?php

require_once __DIR__ . '/functions.php';

$user = requireLogin();

if (!in_array(
    $user['role'],
    ['customer', 'seller'],
    true
)) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập.');
}

$userId = (int) $user['id'];

$pageTitle = 'Đăng ký bán hàng';

$error = '';

$message = takeShopMessage();

$shopName = '';
$description = '';

// =================================
// 1. XU LY YEU CAU DANG KY
// =================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $shopName = postText('shop_name');
    $description = postText('shop_description');

    $inTransaction = false;

    try {

        if (mb_strlen($shopName) < 3 ||
            mb_strlen($shopName) > 150) {

            throw new DomainException(
                'Tên cửa hàng phải từ 3 đến 150 ký tự.'
            );
        }

        if (mb_strlen($description) < 10 ||
            mb_strlen($description) > 2000) {

            throw new DomainException(
                'Mô tả phải từ 10 đến 2000 ký tự.'
            );
        }

        $conn->begin_transaction();
        $inTransaction = true;

        // Kiem tra lai tai khoan
        $stmt = $conn->prepare(
            "SELECT id, role, status
             FROM users
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $account = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$account ||
            $account['role'] !== 'customer' ||
            (int) $account['status'] !== 1) {

            throw new DomainException(
                'Tài khoản không đủ điều kiện đăng ký.'
            );
        }

        // Kiem tra yeu cau cu
        $stmt = $conn->prepare(
            "SELECT id, status
             FROM seller_requests
             WHERE user_id = ?
             FOR UPDATE"
        );

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $old = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if ($old && $old['status'] !== 'rejected') {

            throw new DomainException(
                'Bạn đã có yêu cầu đăng ký bán hàng.'
            );
        }

        if ($old) {

            // Gui lai yeu cau da bi tu choi
            $stmt = $conn->prepare(
                "UPDATE seller_requests
                 SET shop_name = ?,
                     shop_description = ?,
                     status = 'pending',
                     admin_note = NULL,
                     reviewed_by = NULL,
                     reviewed_at = NULL
                 WHERE user_id = ?"
            );

        } else {

            // Tao yeu cau moi
            $stmt = $conn->prepare(
                "INSERT INTO seller_requests
                 (shop_name, shop_description, user_id)
                 VALUES (?, ?, ?)"
            );
        }

        $stmt->bind_param(
            'ssi',
            $shopName,
            $description,
            $userId
        );

        $stmt->execute();
        $stmt->close();

        $conn->commit();
        $inTransaction = false;

        shopMessage(
            'Đã gửi yêu cầu. Vui lòng chờ Admin xét duyệt.'
        );

        redirect('dangkybanhang.php');

    } catch (DomainException $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        $error = $ex->getMessage();

    } catch (Throwable $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        error_log($ex->getMessage());

        $error = 'Không thể gửi yêu cầu đăng ký.';
    }
}

// =================================
// 2. LAY TRANG THAI YEU CAU
// =================================

$stmt = $conn->prepare(
    "SELECT * FROM seller_requests
     WHERE user_id = ?"
);

$stmt->bind_param('i', $userId);
$stmt->execute();

$request = $stmt->get_result()->fetch_assoc();

$stmt->close();

if ($request && !$error) {

    $shopName = $request['shop_name'];
    $description = $request['shop_description'];
}

$labels = [
    'pending' => 'Đang chờ xét duyệt',
    'approved' => 'Đã được phê duyệt',
    'rejected' => 'Yêu cầu bị từ chối'
];

require 'header.php';
?>

<main class="container shopping-page">

    <div class="breadcrumb">
        <a href="<?= url() ?>">Trang chủ</a>
        / Đăng ký bán hàng
    </div>

    <section class="seller-hero">

        <span class="eyebrow">SELLER CENTER</span>

        <h1>Bắt đầu kinh doanh cùng qlbanhang.</h1>

        <p>
            Tạo cửa hàng, quản lý sản phẩm
            và phát triển hoạt động bán hàng trực tuyến.
        </p>

    </section>

    <section class="checkout-panel seller-request-panel">

        <h2>
            <i class="fa-solid fa-store"></i>
            Đăng ký trở thành người bán
        </h2>

        <?php if ($error): ?>

            <div class="alert alert-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($message): ?>

            <div class="alert
                <?= $message['error']
                    ? 'alert-error'
                    : 'alert-success' ?>">

                <?= e($message['text']) ?>

            </div>

        <?php endif; ?>

        <?php if ($request): ?>

            <div class="seller-request-state">

                <strong>
                    <?= e($labels[$request['status']]) ?>
                </strong>

                <p>
                    Cửa hàng:
                    <?= e($request['shop_name']) ?>
                </p>

                <?php if ($request['admin_note']): ?>

                    <p>
                        Phản hồi của Admin:
                        <?= e($request['admin_note']) ?>
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <?php if ($user['role'] === 'seller'): ?>

            <div class="alert alert-success">
                Tài khoản của bạn đã có quyền bán hàng.
            </div>

            <a class="btn btn-primary"
               href="<?= url('seller/index.php') ?>">

                Truy cập kênh người bán

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php elseif (
            !$request ||
            $request['status'] === 'rejected'
        ): ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <div class="form-group">

                    <label>Họ và tên chủ cửa hàng</label>

                    <input value="<?= e($user['fullname']) ?>"
                           readonly>

                </div>

                <div class="form-group">

                    <label>Email</label>

                    <input value="<?= e($user['email']) ?>"
                           readonly>

                </div>

                <div class="form-group">

                    <label for="shop_name">
                        Tên cửa hàng
                    </label>

                    <input name="shop_name"
                           id="shop_name"
                           value="<?= e($shopName) ?>"
                           maxlength="150"
                           required
                           placeholder="Mint Lifestyle Store">

                </div>

                <div class="form-group">

                    <label for="shop_description">
                        Mô tả cửa hàng
                    </label>

                    <textarea name="shop_description"
                              id="shop_description"
                              rows="5"
                              maxlength="2000"
                              required><?= e($description) ?></textarea>

                </div>

                <div class="detail-note">

                    Yêu cầu sẽ được quản trị viên
                    xem xét trước khi cấp quyền Seller.

                </div>

                <button class="btn btn-primary"
                        type="submit">

                    Gửi yêu cầu đăng ký

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>

        <?php else: ?>

            <p>
                Bạn có thể quay lại trang này
                để kiểm tra kết quả xét duyệt.
            </p>

        <?php endif; ?>

    </section>

</main>

<?php require 'footer.php'; ?>
