<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================================
// LICH SU THANH TOAN: mo bang ?trang=lichsuthanhtoan
// ========================================================

if (getStr('trang') === 'lichsuthanhtoan') {

$user = requireRole('customer');

[$payments, $hasNext] = paginate(
    "SELECT p.*, o.order_code, r.refund_amount, r.refunded_at
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     LEFT JOIN (SELECT order_id, SUM(refund_amount) AS refund_amount,
            MAX(refunded_at) AS refunded_at FROM support_requests
        WHERE status = 'refunded' GROUP BY order_id) r ON r.order_id = o.id
     WHERE o.user_id = ? ORDER BY p.id DESC",
    [(int) $user['id']]
);

pageStart('Lịch sử thanh toán', 'Các giao dịch trực tuyến của bạn.');
?>

<section class="manage-panel">
    <div class="table-wrap">
        <table class="manage-table">
            <thead>
                <tr><th>Đơn hàng</th><th>Số tiền</th><th>Trạng thái</th>
                    <th>Thời điểm thanh toán</th><th>Hoàn tiền</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($payments as $p): ?>
                <tr>
                    <td><strong><?= e($p['order_code']) ?></strong></td>
                    <td class="table-price"><?= money($p['amount']) ?></td>
                    <td><span class="payment-state payment-state-<?= e($p['status']) ?>">
                        <?= e(demoPaymentStatus($p['status'])) ?></span></td>
                    <td><?= e($p['paid_at'] ?? 'Chưa thanh toán') ?></td>
                    <td><?= $p['refunded_at']
                        ? money($p['refund_amount']) . '<br><small>' . e($p['refunded_at']) . '</small>'
                        : 'Không' ?></td>
                    <td><a class="action-edit"
                           href="<?= url((paidByWallet($p['order_id'])
                               ? 'frontend/shopping/donhang.php?id='
                               : 'frontend/thanh_toan/thanhtoan.php?id=') . $p['order_id']) ?>">Xem</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?>
                <tr><td colspan="6">Bạn chưa có giao dịch trực tuyến nào.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pager($hasNext) ?>
</section>

<?php
    pageEnd();
    exit;
}

// ========================================================
// TRANG CHINH
// ========================================================

$user = requireLogin();

if ($user['role'] !== 'admin' && !canShop($user)) {

    abortPage(403, 'Bạn không có quyền truy cập.');
}

$isAdmin = $user['role'] === 'admin' ? 1 : 0;

$userId = (int) $user['id'];

expireDemoPayments();

$pageTitle = $isAdmin
    ? 'Quản lý đơn hàng'
    : 'Đơn hàng của tôi';

autoReceive();

// ==============================
// 0. KHACH XAC NHAN DA NHAN HANG
// ==============================

if (postText('action') === 'receive') {

    handlePost(function () use ($isAdmin, $userId) {

        $orderId = postInt('order_id');
        $sellerId = postInt('seller_id');

        // Don phai thuoc chinh khach hang nay
        $order = $isAdmin ? null : dbRow(
            "SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE",
            [$orderId, $userId]
        );

        if (!$order || $order['status'] !== 'shipping') {
            throw new DomainException('Đơn hàng không ở trạng thái chờ nhận.');
        }

        // Hang cua he thong khong co buoc nguoi ban bao da giao
        if ($sellerId === 0) {
            dbRun(
                "UPDATE order_fulfilments SET status = 'completed'
                 WHERE order_id = ? AND seller_id = 0 AND status = 'shipping'",
                [$orderId]
            );
        }

        if (markReceived($orderId, $sellerId) !== 1) {
            throw new DomainException('Cửa hàng chưa báo giao xong phần hàng này.');
        }

        syncOrderStatus($orderId);

        audit('order_receive', 'order#' . $orderId, $order['order_code']);

        return 'Cảm ơn bạn đã xác nhận. Bạn có thể đánh giá sản phẩm ngay bây giờ.';

    }, function () {
        return 'frontend/shopping/donhang.php?id=' . postInt('order_id');
    });
}

// ==============================
// 1. XU LY CAP NHAT DON HANG
// ==============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $orderId = (int) postText('order_id');

    $action = postText('action');

    $inTransaction = false;

    try {

        $conn->begin_transaction();
        $inTransaction = true;

        // Kiem tra quyen va khoa don hang
        $stmt = $conn->prepare(
            "SELECT * FROM orders
             WHERE id = ?
             AND (? = 1 OR user_id = ?)
             FOR UPDATE"
        );

        $stmt->bind_param(
            'iii', $orderId, $isAdmin, $userId
        );

        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$order) {
            throw new DomainException(
                'Không tìm thấy đơn hàng được phép quản lý.'
            );
        }

        // Kiem tra dieu kien xu ly don hang
        if ($order['payment_method'] === 'online') {

            if (!$isAdmin ||
                $order['payment_status'] !== 'paid' ||
                !in_array(
                    $action,
                    ['confirm', 'ship', 'complete'],
                    true
                )) {

                throw new DomainException(
                    'Đơn trực tuyến chưa thanh toán hoặc '
                    . 'không được phép thực hiện thao tác này.'
                );
            }
        }

        $status = $order['status'];
        $payment = $order['payment_status'];

        // --------------------------
        // HUY DON HANG
        // --------------------------

        if ($action === 'cancel') {

            $allowed = $status === 'pending'
                || ($isAdmin && $status === 'confirmed');

            if (!$allowed || $payment !== 'unpaid') {

                throw new DomainException(
                    'Đơn hàng không còn đủ điều kiện hủy.'
                );
            }

            // Da co cua hang bat dau xu ly thi khong tu huy duoc nua
            $busy = (int) dbVal(
                "SELECT COUNT(*) FROM order_fulfilments
                 WHERE order_id = ? AND FIELD(status, 'pending',
                    'confirmed', 'shipping', 'completed') > ?",
                [$orderId, $isAdmin ? 2 : 1]
            );

            if ($busy > 0) {
                throw new DomainException(
                    'Người bán đã xử lý đơn. Vui lòng gửi yêu cầu hủy.'
                );
            }

            // Hoan ton kho va luot voucher
            restoreOrder($order, 'Hoàn kho đơn');

            $status = 'cancelled';

        } elseif (
            $isAdmin &&
            $action === 'confirm' &&
            $status === 'pending'
        ) {

            $status = 'confirmed';

        } elseif (
            $isAdmin &&
            $action === 'ship' &&
            $status === 'confirmed'
        ) {

            $status = 'shipping';

        } elseif (
            $isAdmin &&
            $action === 'complete' &&
            $status === 'shipping'
        ) {

            // Chi danh dau sau khi giao va thu tien
            if ($order['payment_method'] === 'cod' &&
                postText('received_money') !== '1') {

                throw new DomainException(
                    'Cần xác nhận đã giao hàng và thu đủ tiền COD.'
                );
            }

            $status = 'completed';
            $payment = 'paid';

        } else {

            throw new DomainException(
                'Không được phép chuyển trạng thái này.'
            );
        }

        // Cap nhat trang thai
        $stmt = $conn->prepare(
            "UPDATE orders
             SET status = ?, payment_status = ?
             WHERE id = ?"
        );

        $stmt->bind_param(
            'ssi', $status, $payment, $orderId
        );

        $stmt->execute();
        $stmt->close();

        if ($status !== 'cancelled') {
            pushFulfilments($orderId, $status);
        }

        if ($isAdmin) {
            audit(
                'order_' . $action,
                'order#' . $orderId,
                $order['order_code'] . ': ' . $order['status']
                    . ' → ' . $status
            );
        }

        $conn->commit();
        $inTransaction = false;

        shopMessage(
            'Cập nhật đơn hàng thành công.'
        );

    } catch (DomainException $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        shopMessage($ex->getMessage(), true);

    } catch (Throwable $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        error_log($ex->getMessage());

        shopMessage(
            'Không thể cập nhật đơn hàng.',
            true
        );
    }

    redirect('frontend/shopping/donhang.php?id=' . $orderId);
}

// ==============================
// 2. XEM CHI TIET DON HANG
// ==============================

$selectedOrder = null;
$orderItems = [];

$detailId = (int) ($_GET['id'] ?? 0);

if ($detailId > 0) {

    $stmt = $conn->prepare(
        "SELECT * FROM orders
         WHERE id = ?
         AND (? = 1 OR user_id = ?)"
    );

    $stmt->bind_param(
        'iii', $detailId, $isAdmin, $userId
    );

    $stmt->execute();

    $selectedOrder =
        $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$selectedOrder) {

        abortPage(404, 'Không tìm thấy đơn hàng.');
    }

    $stmt = $conn->prepare(
        "SELECT * FROM order_items
         WHERE order_id = ?
         ORDER BY id"
    );

    $stmt->bind_param('i', $detailId);
    $stmt->execute();

    $orderItems = $stmt->get_result()
                       ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    // Tien do cua tung cua hang trong don
    $fulfilments = dbAll(
        "SELECT f.*, COALESCE(s.name, 'Hệ thống') AS shop_name
         FROM order_fulfilments f
         LEFT JOIN shops s ON s.seller_id = f.seller_id
         WHERE f.order_id = ? ORDER BY f.id",
        [$detailId]
    );

    $requests = dbAll(
        "SELECT * FROM support_requests WHERE order_id = ? ORDER BY id DESC",
        [$detailId]
    );
}

// ==============================
// 3. TIM KIEM VA PHAN TRANG
// ==============================

$filter = isset($_GET['status']) &&
          is_string($_GET['status'])
    ? $_GET['status'] : '';

$allowedStatuses = [
    'pending', 'confirmed', 'shipping',
    'completed', 'cancelled'
];

if (!in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}

$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q']) : '';

$keyword = '%' . $search . '%';

$page = min(100000, max(1, (int) ($_GET['page'] ?? 1)));

$offset = ($page - 1) * 20;

$stmt = $conn->prepare(
    "SELECT * FROM orders
     WHERE (? = 1 OR user_id = ?)
     AND (? = '' OR status = ?)
     AND order_code LIKE ?
     ORDER BY id DESC
     LIMIT 21 OFFSET ?"
);

$stmt->bind_param(
    'iisssi',
    $isAdmin,
    $userId,
    $filter,
    $filter,
    $keyword,
    $offset
);

$stmt->execute();

$orders = $stmt->get_result()
               ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$hasNext = count($orders) > 20;

if ($hasNext) {
    array_pop($orders);
}

// So don cua tung trang thai, dung cho cac tab cua Admin
$statusCounts = $isAdmin ? array_column(dbAll(
    "SELECT status, COUNT(*) AS total FROM orders GROUP BY status"
), 'total', 'status') : [];

$message = takeShopMessage();

require __DIR__ . '/../giao_dien_chung/header.php';
?>

<main class="container shopping-page">

    <?php if ($isAdmin): ?>

    <div class="manage-heading">
        <div>
            <h1><?= e($pageTitle) ?></h1>
            <p>Toàn bộ đơn hàng trên hệ thống.</p>
        </div>
    </div>

    <?php else: ?>

    <div class="breadcrumb">

        <a href="<?= url() ?>">Trang chủ</a>
        / <?= e($pageTitle) ?>

    </div>

    <div class="section-heading">

        <div>
            <span class="eyebrow">ORDER MANAGEMENT</span>
            <h2><?= e($pageTitle) ?></h2>
        </div>

        <a href="<?= url('index.php#products') ?>">
            Tiếp tục mua sắm →
        </a>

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

    <!-- CHI TIET DON HANG -->

    <?php if ($selectedOrder): ?>

        <?php $o = $selectedOrder; ?>

        <div class="cart-layout order-detail-layout">

            <section class="checkout-panel">

                <div class="section-heading">

                    <div>
                        <span class="eyebrow">
                            ORDER DETAILS
                        </span>

                        <h2><?= e($o['order_code']) ?></h2>

                        <p><?= e($o['created_at']) ?></p>
                    </div>

                    <span class="order-status status-<?= e($o['status']) ?>">
                        <?= e(orderStageText($o)) ?>
                    </span>

                </div>

                <div class="shipping-address">

                    <h3>Thông tin nhận hàng</h3>

                    <p><strong><?= e($o['receiver_name']) ?></strong></p>

                    <p><?= e($o['receiver_phone']) ?></p>

                    <p><?= e($o['receiver_address']) ?></p>

                    <?php if ($o['note']): ?>
                        <p>Ghi chú: <?= e($o['note']) ?></p>
                    <?php endif; ?>

                </div>

                <h3>Sản phẩm đã đặt</h3>

                <?php foreach ($orderItems as $item): ?>

                    <div class="checkout-product">

                        <?php $image = productImage($item['image']); ?>

                        <?php if ($image): ?>

                            <img src="<?= e($image) ?>"
                                 alt="<?= e($item['product_name']) ?>">

                        <?php endif; ?>

                        <div>
                            <strong><?= e($item['product_name']) ?></strong>

                            <small>
                                <?= money($item['price']) ?>
                                × <?= (int) $item['quantity'] ?>
                            </small>
                        </div>

                        <span><?= money($item['line_total']) ?></span>

                    </div>

                <?php endforeach; ?>

                <h3>Tiến độ giao hàng</h3>

                <?php foreach ($fulfilments as $f): ?>

                    <div class="checkout-product">

                        <div>
                            <strong><?= e($f['shop_name']) ?></strong>

                            <small>
                                <?= $f['tracking_code']
                                    ? e($f['carrier'] . ' – ' . $f['tracking_code'])
                                    : 'Chưa có mã vận đơn' ?>
                            </small>
                        </div>

                        <span class="order-status status-<?= e($f['status']) ?>">
                            <?= e(fulfilmentText($f)) ?>
                        </span>

                    </div>

                    <?php
                    // Nut danh cho khach, theo dung buoc cua tung cua hang
                    $canReceive = !$isAdmin && $o['status'] === 'shipping' &&
                        !$f['received_at'] && (
                            $f['status'] === 'completed' ||
                            ((int) $f['seller_id'] === 0 && $f['status'] === 'shipping')
                        );
                    $canReview = !$isAdmin && $f['received_at'];
                    $canReturn = !$isAdmin && $f['status'] === 'completed' &&
                        dbVal(
                            "SELECT ? >= NOW() - INTERVAL ? DAY",
                            [$f['updated_at'], (int) setting('return_days', '15')]
                        );

                    foreach ($requests as $r) {
                        if ($r['type'] === 'return' && $r['status'] !== 'rejected' &&
                            in_array((int) $r['seller_id'], [0, (int) $f['seller_id']], true)) {
                            $canReturn = false;
                        }
                    }
                    ?>

                    <?php if ($canReceive || $canReview || $canReturn): ?>

                        <div class="receive-actions">

                            <?php if ($canReceive): ?>

                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="order_id"
                                           value="<?= (int) $o['id'] ?>">
                                    <input type="hidden" name="seller_id"
                                           value="<?= (int) $f['seller_id'] ?>">
                                    <button class="btn btn-primary"
                                            name="action" value="receive"
                                            onclick="return confirm('Bạn đã nhận đủ hàng và hàng không có vấn đề?')">
                                        Đã nhận được hàng
                                    </button>
                                </form>

                            <?php endif; ?>

                            <?php if ($canReview): ?>

                                <?php
                                $firstProduct = 0;

                                foreach ($orderItems as $item) {
                                    if ((int) $item['seller_id'] === (int) $f['seller_id']) {
                                        $firstProduct = (int) $item['product_id'];
                                        break;
                                    }
                                }
                                ?>

                                <a class="btn btn-primary"
                                   href="<?= url('frontend/products/danhgia.php#sp' . $firstProduct) ?>">
                                    Đánh giá sản phẩm
                                </a>

                            <?php endif; ?>

                            <?php if ($canReturn): ?>

                                <a class="btn btn-outline"
                                   href="<?= url('frontend/shopping/yeucau.php?order=' . $o['id']
                                       . '&type=return&seller=' . $f['seller_id']) ?>">
                                    Trả hàng / hoàn tiền
                                </a>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                <?php endforeach; ?>

                <?php if ($requests): ?>

                    <h3>Yêu cầu hỗ trợ</h3>

                    <?php foreach ($requests as $r): ?>

                        <div class="checkout-product">

                            <div>
                                <strong><?= e(requestTypeText($r['type'])) ?></strong>
                                <small><?= e($r['reason']) ?></small>
                            </div>

                            <span><?= e(requestStatusText($r['status'])) ?>
                                <?php if (!$isAdmin && $r['status'] === 'refunded'): ?>
                                    <a class="wallet-link" href="<?= url('frontend/account/taikhoan.php?trang=vi') ?>">Xem ví</a>
                                <?php endif; ?></span>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </section>

            <aside class="order-summary">

                <?php $byWallet = paidByWallet($o['id']); ?>

                <h2>Thông tin thanh toán</h2>

                <div class="summary-row">
                    <span>Phương thức</span>
                    <strong>
                        <?= $o['payment_method'] === 'cod'
                            ? 'COD' : ($byWallet ? e(walletName()) : 'Trực tuyến') ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Trạng thái</span>
                    <strong>
                        <?= e(paymentStatusText($o['payment_status'])) ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Tiền hàng</span>
                    <strong><?= money($o['subtotal']) ?></strong>
                </div>

                <div class="summary-row">
                    <span><?= e(shippingOptions()[$o['shipping_method']][0] ?? 'Vận chuyển') ?></span>
                    <strong><?= money($o['shipping_fee']) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Giảm giá <?= e($o['voucher_code'] ?? '') ?></span>
                    <strong>−<?= money($o['discount_amount']) ?></strong>
                </div>

                <div class="summary-total">
                    <span>Tổng tiền</span>
                    <strong><?= money($o['total']) ?></strong>
                </div>

                <?php if ($o['payment_method'] === 'online' && !$byWallet): ?>

                    <a class="btn btn-primary checkout-button"
                       href="<?= url(
                           'frontend/thanh_toan/thanhtoan.php?id=' . $o['id']
                       ) ?>">

                        <i class="fa-solid fa-qrcode"></i>

                        <?= $o['payment_status'] === 'unpaid'
                            ? 'Tiếp tục thanh toán'
                            : 'Xem giao dịch' ?>

                    </a>

                <?php endif; ?>

                <?php if (
                    $o['payment_method'] === 'cod' ||
                    (
                        $isAdmin &&
                        $o['payment_method'] === 'online' &&
                        $o['payment_status'] === 'paid'
                    )
                ): ?>

                    <form method="POST" class="order-actions">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrfToken()) ?>">

                        <input type="hidden"
                               name="order_id"
                               value="<?= (int) $o['id'] ?>">

                        <?php if ($isAdmin && $o['status'] === 'pending'): ?>

                            <button type="submit"
                                    name="action"
                                    value="confirm"
                                    class="btn btn-primary">
                                Xác nhận đơn hàng
                            </button>

                        <?php elseif ($isAdmin && $o['status'] === 'confirmed'): ?>

                            <button type="submit"
                                    name="action"
                                    value="ship"
                                    class="btn btn-primary">
                                Chuyển sang giao hàng
                            </button>

                        <?php elseif ($isAdmin && $o['status'] === 'shipping'): ?>

                            <?php if ($o['payment_method'] === 'cod'): ?>

                                <label class="confirm-money">

                                    <input type="checkbox"
                                           name="received_money"
                                           value="1"
                                           required>

                                    Đã giao hàng và thu đủ tiền COD.

                                </label>

                            <?php endif; ?>

                            <button type="submit"
                                    name="action"
                                    value="complete"
                                    class="btn btn-primary">
                                Hoàn thành đơn hàng
                            </button>

                        <?php endif; ?>

                        <?php if (
                            $o['payment_method'] === 'cod' &&
                            $o['payment_status'] === 'unpaid' &&
                            (
                                $o['status'] === 'pending' ||
                                ($isAdmin && $o['status'] === 'confirmed')
                            )
                        ): ?>

                            <button type="submit"
                                    name="action"
                                    value="cancel"
                                    class="btn btn-danger-outline"
                                    onclick="return confirm('Bạn có chắc chắn muốn hủy đơn hàng?')">
                                Hủy đơn hàng
                            </button>

                        <?php endif; ?>

                    </form>

                <?php endif; ?>

                <?php $can = $isAdmin ? [] : requestTypes($o); ?>

                <?php if ($isAdmin): ?>

                    <a class="btn btn-outline checkout-button"
                       href="<?= url('frontend/admin/yeucau.php?q='
                           . urlencode($o['order_code'])) ?>">
                        Xem yêu cầu của đơn này
                    </a>

                <?php elseif (in_array('return', $can, true)): ?>

                    <!-- CHI HIEN KHI HANG DA GIAO DEN NOI -->

                    <a class="btn btn-outline checkout-button"
                       href="<?= url('frontend/shopping/yeucau.php?type=return&order='
                           . $o['id']) ?>">
                        Đổi trả hoặc cần hỗ trợ
                    </a>

                <?php elseif (in_array('cancel', $can, true) &&
                    !($o['payment_method'] === 'cod' && $o['status'] === 'pending')): ?>

                    <!-- CHUA GIAO, KHONG TU HUY NGAY DUOC: GUI YEU CAU HUY.
                         Don COD cho xac nhan da co nut Huy don hang o tren. -->

                    <a class="btn btn-danger-outline checkout-button"
                       href="<?= url('frontend/shopping/yeucau.php?type=cancel&order='
                           . $o['id']) ?>">
                        Yêu cầu hủy đơn
                    </a>

                <?php endif; ?>

                <a class="continue-shopping"
                   href="<?= url('frontend/shopping/donhang.php') ?>">
                    ← Danh sách đơn hàng
                </a>

            </aside>

        </div>

    <?php endif; ?>

    <!-- DANH SACH DON HANG -->

    <?php $orderItems = orderProducts(array_column($orders, 'id')); ?>

    <section class="manage-panel">

        <h2><?= $isAdmin ? 'Danh sách đơn hàng' : 'Lịch sử đơn hàng' ?></h2>

        <?php if ($isAdmin): ?>

        <div class="table-tools">

            <nav class="table-tabs" aria-label="Lọc theo trạng thái">
                <?php foreach (array_merge([''], $allowedStatuses) as $s): ?>
                    <a href="?<?= e(http_build_query(array_filter([
                        'status' => $s, 'q' => $search
                    ]))) ?>" class="<?= $filter === $s ? 'is-on' : '' ?>">
                        <?= $s === '' ? 'Tất cả' : e(orderStatusText($s)) ?>
                        <b><?= $s === '' ? array_sum($statusCounts)
                            : (int) ($statusCounts[$s] ?? 0) ?></b></a>
                <?php endforeach; ?>
            </nav>

            <form method="GET" class="table-find">
                <?php if ($filter !== ''): ?>
                    <input type="hidden" name="status" value="<?= e($filter) ?>">
                <?php endif; ?>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= e($search) ?>"
                       placeholder="Tìm mã đơn hàng" aria-label="Tìm mã đơn hàng">
            </form>

        </div>

        <?php else: ?>

        <form method="GET" class="order-filter">

            <input type="search"
                   name="q"
                   value="<?= e($search) ?>"
                   placeholder="Tìm mã đơn hàng...">

            <select name="status">

                <option value="">Tất cả trạng thái</option>

                <?php foreach ($allowedStatuses as $s): ?>

                    <option value="<?= e($s) ?>"
                        <?= $filter === $s ? 'selected' : '' ?>>

                        <?= e(orderStatusText($s)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn btn-primary">
                Tìm kiếm
            </button>

        </form>

        <?php endif; ?>

        <div class="table-wrap">

            <table class="manage-table<?= $isAdmin ? ' dash-table' : '' ?>">

                <thead>
                    <tr>
                        <th>Đơn hàng</th>
                        <th>Ngày đặt</th>
                        <?php if ($isAdmin): ?>
                            <th>Người nhận</th>
                        <?php endif; ?>
                        <th>Tổng tiền</th>
                        <th>Thanh toán</th>
                        <th>Trạng thái</th>
                        <th>Chi tiết</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($orders as $o): ?>

                    <tr>

                        <td>
                            <?php printOrderProduct($orderItems[$o['id']] ?? [], $o['order_code']); ?>
                        </td>

                        <td><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></td>

                        <?php if ($isAdmin): ?>
                            <td><div class="dash-person">
                                <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($o['receiver_name'], 0, 1))) ?></span>
                                <?= e($o['receiver_name']) ?>
                            </div></td>
                        <?php endif; ?>

                        <td class="table-price">
                            <?= money($o['total']) ?>
                        </td>

                        <td>
                            <?= e(paymentStatusText($o['payment_status'])) ?>
                        </td>

                        <td>

                            <span class="order-status status-<?= e($o['status']) ?>">

                                <?= e(orderStageText($o)) ?>

                            </span>

                        </td>

                        <td>

                            <a class="action-edit"
                               href="<?= url('frontend/shopping/donhang.php?id=' . $o['id']) ?>">
                                Xem đơn
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$orders): ?>

                    <tr>
                        <td colspan="<?= $isAdmin ? 7 : 6 ?>">
                            Chưa có đơn hàng phù hợp.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="pagination">

            <?php if ($page > 1): ?>

                <a class="btn btn-outline"
                   href="?<?= e(http_build_query([
                       'q' => $search,
                       'status' => $filter,
                       'page' => $page - 1
                   ])) ?>">
                    Trang trước
                </a>

            <?php endif; ?>

            <span>Trang <?= $page ?></span>

            <?php if ($hasNext): ?>

                <a class="btn btn-outline"
                   href="?<?= e(http_build_query([
                       'q' => $search,
                       'status' => $filter,
                       'page' => $page + 1
                   ])) ?>">
                    Trang sau
                </a>

            <?php endif; ?>

        </div>

    </section>

</main>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>