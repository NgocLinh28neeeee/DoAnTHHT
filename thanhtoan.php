<?php

require_once __DIR__ . '/functions.php';

// ========================================
// 1. KIEM TRA QUYEN TRUY CAP
// ========================================

$user = requireLogin();

$isAdmin = $user['role'] === 'admin' ? 1 : 0;

if (!in_array(
    $user['role'],
    ['admin', 'customer'],
    true
)) {

    http_response_code(403);

    exit('Bạn không có quyền truy cập.');
}

$userId = (int) $user['id'];

$orderId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$orderId || $orderId < 1) {

    http_response_code(404);

    exit('Đơn hàng không tồn tại.');
}

// ========================================
// 2. KIEM TRA DON HANG
// ========================================

$stmt = $conn->prepare(
    "SELECT *
     FROM orders
     WHERE id = ?
     AND (? = 1 OR user_id = ?)
     AND payment_method = 'online'"
);

$stmt->bind_param(
    'iii',
    $orderId,
    $isAdmin,
    $userId
);

$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$order) {

    http_response_code(404);

    exit('Không tìm thấy đơn hàng trực tuyến.');
}

// ========================================
// 3. KIEM TRA THOI HAN THANH TOAN
// ========================================

finishDemoOrder($orderId);

$payment = getDemoPayment($orderId);

if (!$payment) {

    http_response_code(404);

    exit('Không tìm thấy giao dịch.');
}

// ========================================
// 4. API KIEM TRA TRANG THAI THANH TOAN
// ========================================

if (($_GET['status'] ?? '') === '1') {

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    header('Cache-Control: no-store');

    echo json_encode([

        'status' => $payment['status'],

        'remaining' => max(
            0,
            (int) $payment['expires_at'] - time()
        )

    ]);

    exit;
}

// ========================================
// 5. XU LY CAC NUT THANH TOAN
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    try {

        // Huy giao dich
        if ($action === 'cancel') {

            if (!finishDemoOrder($orderId, true)) {

                throw new DomainException(
                    'Giao dịch đã kết thúc.'
                );
            }

            shopMessage(
                'Đã kết thúc giao dịch và hoàn lại tồn kho.'
            );

        // Dat lai don hang
        } elseif ($action === 'retry' && !$isAdmin) {

            retryDemoOrder(
                $orderId,
                $userId
            );

            shopMessage(
                'Đã đưa sản phẩm trở lại giỏ hàng. '
                . 'Vui lòng kiểm tra giá và số lượng.'
            );

            redirect('giohang.php');

        // Mo phong webhook
        } elseif (!$isAdmin && in_array(
            $action,
            ['success', 'failed', 'replay'],
            true
        )) {

            // Gui lai webhook da thanh cong
            if ($action === 'replay') {

                if ($payment['status'] !== 'paid') {

                    throw new DomainException(
                        'Chỉ thử gửi lại webhook đã thành công.'
                    );
                }

            } elseif ($payment['status'] !== 'pending') {

                throw new DomainException(
                    'Giao dịch không còn chờ thanh toán.'
                );
            }

            // Gui thong bao thanh toan demo
            $result = sendDemoWebhook(
                $payment,
                $action !== 'failed'
            );

            shopMessage(
                'Kết quả webhook: '
                . ($result['message'] ?? 'OK')
            );

        } else {

            throw new DomainException(
                'Thao tác không hợp lệ.'
            );
        }

    } catch (DomainException $ex) {

        shopMessage(
            $ex->getMessage(),
            true
        );

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        shopMessage(
            'Không thể xử lý thanh toán Demo.',
            true
        );
    }

    redirect(
        'thanhtoan.php?id=' . $orderId
    );
}

// ========================================
// 6. CHUAN BI DU LIEU GIAO DIEN
// ========================================

$pageTitle = 'Thanh toán trực tuyến';

$message = takeShopMessage();

$pending = $payment['status'] === 'pending';

$paid = $payment['status'] === 'paid';

$remaining = max(
    0,
    (int) $payment['expires_at'] - time()
);

// Noi dung QR Demo
$qrText = 'QLBANHANG-DEMO:'
    . $payment['gateway_order_code']
    . ':'
    . $payment['amount']
    . ':VND';

require __DIR__ . '/header.php';

?>

<main class="container shopping-page">

    <!-- DUONG DAN -->

    <div class="breadcrumb">

        <a href="<?= url() ?>">
            Trang chủ
        </a>

        / Thanh toán

    </div>

    <!-- CAC BUOC DAT HANG -->

    <div class="checkout-steps">

        <div class="checkout-step active">

            <span>✓</span>

            Giỏ hàng

        </div>

        <div class="checkout-step active">

            <span>02</span>

            Thanh toán

        </div>

        <div class="checkout-step
            <?= $paid ? 'active' : '' ?>">

            <span>
                <?= $paid ? '✓' : '03' ?>
            </span>

            Hoàn tất

        </div>

    </div>

    <!-- THONG BAO -->

    <?php if ($message): ?>

        <div class="alert
            <?= $message['error']
                ? 'alert-error'
                : 'alert-success' ?>">

            <?= e($message['text']) ?>

        </div>

    <?php endif; ?>

    <div class="payment-layout">

        <!-- KHU VUC THANH TOAN -->

        <section class="payment-card">

            <span class="eyebrow">

                ONLINE PAYMENT — DEMO

            </span>

            <h1>Thanh toán đơn hàng</h1>

            <!-- SO TIEN -->

            <div class="payment-amount">

                <?= money($payment['amount']) ?>

            </div>

            <!-- TRANG THAI -->

            <div class="payment-state
                payment-state-<?= e($payment['status']) ?>">

                <?= e(
                    demoPaymentStatus(
                        $payment['status']
                    )
                ) ?>

            </div>

            <!-- GIAO DICH DANG CHO -->

            <?php if ($pending): ?>

                <!-- MA QR -->

                <div class="qr-box">

                    <div id="paymentQR"
                         data-qr="<?= e($qrText) ?>">
                    </div>

                    <small>
                        QLBANHANG DEMO QR
                    </small>

                </div>

                <p class="qr-description">

                    Mã QR dùng để minh họa,
                    không dùng để chuyển tiền.

                </p>

                <!-- DONG HO DEM NGUOC -->

                <div class="payment-timer">

                    <small>
                        Thời gian còn lại
                    </small>

                    <strong
                        id="paymentCountdown"

                        data-remaining="<?= $remaining ?>"

                        data-status-url="<?= e(
                            url(
                                'thanhtoan.php?id='
                                . $orderId
                                . '&status=1'
                            )
                        ) ?>">

                        <?= sprintf(
                            '%02d:%02d',
                            intdiv($remaining, 60),
                            $remaining % 60
                        ) ?>

                    </strong>

                </div>

                <!-- CAC NUT THANH TOAN -->

                <form
                    method="POST"
                    class="payment-demo-actions">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrfToken()) ?>">

                    <?php if (!$isAdmin): ?>

                        <!-- THANH CONG -->

                        <button
                            class="btn btn-primary"
                            type="submit"
                            name="action"
                            value="success">

                            <i class="fa-solid fa-circle-check"></i>

                            Mô phỏng thanh toán thành công

                        </button>

                        <!-- THAT BAI -->

                        <button
                            class="btn btn-danger-outline"
                            type="submit"
                            name="action"
                            value="failed">

                            Mô phỏng giao dịch thất bại

                        </button>

                    <?php endif; ?>

                    <!-- HUY THANH TOAN -->

                    <button
                        class="btn btn-outline"
                        type="submit"
                        name="action"
                        value="cancel"
                        onclick="return confirm(
                            'Hủy giao dịch Demo?'
                        )">

                        Hủy thanh toán

                    </button>

                </form>

            <!-- THANH TOAN THANH CONG -->

            <?php elseif ($paid): ?>

                <div class="payment-result success-result">

                    <i class="fa-solid fa-circle-check"></i>

                    <h2>

                        Thanh toán Demo thành công!

                    </h2>

                    <p>

                        Giao dịch đã được webhook xác minh
                        và cập nhật vào hệ thống.

                    </p>

                </div>

                <a
                    class="btn btn-primary"

                    href="<?= url(
                        'donhang.php?id=' . $orderId
                    ) ?>">

                    Xem chi tiết đơn hàng

                </a>

                <!-- KIEM THU WEBHOOK TRUNG LAP -->

                <?php if (!$isAdmin): ?>

                    <form
                        method="POST"
                        class="payment-demo-actions">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>">

                        <button
                            type="submit"
                            name="action"
                            value="replay"
                            class="btn btn-outline">

                            Gửi lại webhook để kiểm thử

                        </button>

                    </form>

                <?php endif; ?>

            <!-- THAT BAI HOAC HET HAN -->

            <?php else: ?>

                <div class="payment-result failed-result">

                    <i class="fa-solid fa-circle-xmark"></i>

                    <h2>

                        Giao dịch đã kết thúc

                    </h2>

                    <p>

                        Đơn hàng đã hủy.
                        Hệ thống đã hoàn lại tồn kho.

                    </p>

                </div>

                <?php if (!$isAdmin): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>">

                        <button
                            class="btn btn-primary"
                            type="submit"
                            name="action"
                            value="retry">

                            Đặt lại đơn hàng

                        </button>

                    </form>

                <?php endif; ?>

            <?php endif; ?>

        </section>

        <!-- ========================================
             THONG TIN GIAO DICH
        ========================================= -->

        <aside class="order-summary">

            <span class="eyebrow">

                TRANSACTION DETAILS

            </span>

            <h2>Thông tin giao dịch</h2>

            <!-- MA DON HANG -->

            <div class="payment-detail-row">

                <small>
                    Mã đơn hàng
                </small>

                <strong>

                    <?= e($order['order_code']) ?>

                </strong>

            </div>

            <!-- MA YEU CAU THANH TOAN -->

            <div class="payment-detail-row">

                <small>
                    Mã yêu cầu thanh toán
                </small>

                <strong>

                    <?= e(
                        $payment['gateway_order_code']
                    ) ?>

                </strong>

            </div>

            <!-- CONG THANH TOAN -->

            <div class="payment-detail-row">

                <small>
                    Cổng thanh toán
                </small>

                <strong>
                    Payment Demo
                </strong>

            </div>

            <!-- SO TIEN -->

            <div class="payment-detail-row">

                <small>Số tiền</small>

                <strong>

                    <?= money($payment['amount']) ?>

                </strong>

            </div>

            <!-- TRANG THAI -->

            <div class="payment-detail-row">

                <small>Trạng thái</small>

                <strong>

                    <?= e(
                        demoPaymentStatus(
                            $payment['status']
                        )
                    ) ?>

                </strong>

            </div>

            <!-- MA GIAO DICH -->

            <?php if ($payment['transaction_ref']): ?>

                <div class="payment-detail-row">

                    <small>
                        Mã giao dịch
                    </small>

                    <strong>

                        <?= e(
                            $payment['transaction_ref']
                        ) ?>

                    </strong>

                </div>

            <?php endif; ?>

            <!-- THOI DIEM THANH TOAN -->

            <?php if ($payment['paid_at']): ?>

                <div class="payment-detail-row">

                    <small>

                        Thời điểm xác nhận

                    </small>

                    <strong>

                        <?= e(
                            $payment['paid_at']
                        ) ?>

                    </strong>

                </div>

            <?php endif; ?>

            <!-- LUU Y -->

            <div class="detail-note">

                <i class="fa-solid fa-circle-info"></i>

                Đây là môi trường mô phỏng.
                Không có giao dịch ngân hàng thực tế.

            </div>

            <!-- KIEM TRA LAI TRANG THAI -->

            <a
                class="btn btn-outline checkout-button"

                href="<?= url(
                    'thanhtoan.php?id=' . $orderId
                ) ?>">

                <i class="fa-solid fa-rotate-right"></i>

                Kiểm tra trạng thái

            </a>

            <!-- QUAY LAI DON HANG -->

            <a
                class="continue-shopping"

                href="<?= url(
                    'donhang.php?id=' . $orderId
                ) ?>">

                Quay lại đơn hàng

            </a>

        </aside>

    </div>

</main>

<!-- THU VIEN TAO MA QR -->

<script src="<?= url('js/qrcode.min.js') ?>"></script>

<?php require __DIR__ . '/footer.php'; ?>